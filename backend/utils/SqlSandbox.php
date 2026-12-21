<?php
/**
 * Disposable Isolated SQL Execution Sandbox & Result-Based Grader
 *
 * Executes untrusted student SQL inside a brand-new, per-execution in-memory
 * SQLite database with strict engine-level authorizer restrictions, PRAGMA
 * resource limits, lexical validation, and zero access to production Turso DB,
 * filesystem files, or other students' attempts.
 */

class SqlSandbox
{
    public const MAX_QUERY_LENGTH = 16384;
    public const MAX_ROWS = 500;
    public const MAX_OUTPUT_BYTES = 262144; // 256 KB
    public const MAX_EXEC_MS = 1500;
    public const MAX_PAGE_COUNT = 1024; // ~4 MB with 4 KB SQLite page size
    public const MAX_TABLE_REFS = 12;
    public const FLOAT_TOLERANCE = 1e-6;

    private const BLOCKED_FUNCTIONS = [
        'load_extension',
        'fts3_tokenizer',
        'randomblob',
        'zeroblob',
        'writefile',
        'readfile',
        'edit',
        'sqlar_compress',
        'sqlar_uncompress',
        'sqlite_compileoption_get',
        'sqlite_compileoption_used',
        'sqlite_source_id',
        'sqlite_offset',
    ];

    /**
     * Strip SQL comments while preserving string literals and quoted identifiers.
     * Also returns tokens (single-char delimiters and bare words) for validation.
     */
    public static function sanitizeAndInspect(string $sql): array
    {
        if (strpos($sql, "\0") !== false) {
            return ['ok' => false, 'error' => 'Query contains invalid null bytes.', 'error_type' => 'blocked_statement'];
        }

        if (strlen($sql) > self::MAX_QUERY_LENGTH) {
            return [
                'ok' => false,
                'error' => 'Query exceeds maximum allowed length of ' . self::MAX_QUERY_LENGTH . ' bytes.',
                'error_type' => 'resource_limit'
            ];
        }

        $len = strlen($sql);
        $i = 0;
        $cleaned = '';
        $statements = [];
        $current = '';
        $words = [];
        $wordBuf = '';
        $hasCodeInCurrent = false;

        $flushWord = function () use (&$wordBuf, &$words) {
            if ($wordBuf !== '') {
                $words[] = strtoupper($wordBuf);
                $wordBuf = '';
            }
        };

        while ($i < $len) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            // Single-line comment --
            if ($ch === '-' && $next === '-') {
                $flushWord();
                $i += 2;
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $current .= ' ';
                $cleaned .= ' ';
                continue;
            }

            // Block comment /* ... */
            if ($ch === '/' && $next === '*') {
                $flushWord();
                $i += 2;
                $closed = false;
                while ($i < $len) {
                    if ($sql[$i] === '*' && ($i + 1 < $len) && $sql[$i + 1] === '/') {
                        $i += 2;
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    return ['ok' => false, 'error' => 'Unterminated block comment in SQL.', 'error_type' => 'sql_error'];
                }
                $current .= ' ';
                $cleaned .= ' ';
                continue;
            }

            // Single-quoted string literal
            if ($ch === "'") {
                $flushWord();
                $hasCodeInCurrent = true;
                $start = $i;
                $i++;
                $closed = false;
                while ($i < $len) {
                    if ($sql[$i] === "'") {
                        if ($i + 1 < $len && $sql[$i + 1] === "'") {
                            $i += 2;
                            continue;
                        }
                        $i++;
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    return ['ok' => false, 'error' => 'Unterminated string literal in SQL.', 'error_type' => 'sql_error'];
                }
                $literal = substr($sql, $start, $i - $start);
                $current .= $literal;
                $cleaned .= $literal;
                continue;
            }

            // Double-quoted or backtick identifier
            if ($ch === '"' || $ch === '`') {
                $flushWord();
                $hasCodeInCurrent = true;
                $quote = $ch;
                $start = $i;
                $i++;
                $closed = false;
                while ($i < $len) {
                    if ($sql[$i] === $quote) {
                        if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                            $i += 2;
                            continue;
                        }
                        $i++;
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    return ['ok' => false, 'error' => 'Unterminated quoted identifier in SQL.', 'error_type' => 'sql_error'];
                }
                $ident = substr($sql, $start, $i - $start);
                $current .= $ident;
                $cleaned .= $ident;
                continue;
            }

            // Bracket-quoted identifier [col]
            if ($ch === '[') {
                $flushWord();
                $hasCodeInCurrent = true;
                $start = $i;
                $i++;
                $closed = false;
                while ($i < $len) {
                    if ($sql[$i] === ']') {
                        $i++;
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    return ['ok' => false, 'error' => 'Unterminated bracket identifier in SQL.', 'error_type' => 'sql_error'];
                }
                $ident = substr($sql, $start, $i - $start);
                $current .= $ident;
                $cleaned .= $ident;
                continue;
            }

            // Statement separator
            if ($ch === ';') {
                $flushWord();
                if ($hasCodeInCurrent && trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
                $hasCodeInCurrent = false;
                $cleaned .= ';';
                $i++;
                continue;
            }

            // Bare identifier / keyword
            if (ctype_alnum($ch) || $ch === '_') {
                $wordBuf .= $ch;
                $hasCodeInCurrent = true;
            } else {
                $flushWord();
                if (!ctype_space($ch)) {
                    $hasCodeInCurrent = true;
                }
            }

            $current .= $ch;
            $cleaned .= $ch;
            $i++;
        }

        $flushWord();
        if ($hasCodeInCurrent && trim($current) !== '') {
            $statements[] = trim($current);
        }

        return [
            'ok' => true,
            'cleaned' => trim($cleaned),
            'statements' => $statements,
            'words' => $words,
        ];
    }

    /**
     * Validate untrusted student SQL before handing it to the disposable SQLite engine.
     */
    public static function validateStudentSql(string $sql, bool $allowMutations = false): array
    {
        $parsed = self::sanitizeAndInspect($sql);
        if (!$parsed['ok']) {
            return $parsed;
        }

        $statements = $parsed['statements'];
        if (empty($statements)) {
            return ['ok' => false, 'error' => 'SQL query cannot be empty.', 'error_type' => 'sql_error'];
        }

        $words = $parsed['words'];

        // Always block dangerous administrative / host-touching / DoS keywords
        $alwaysBlocked = [
            'ATTACH', 'DETACH', 'PRAGMA', 'VACUUM', 'REINDEX', 'ANALYZE',
            'EXPLAIN', 'SAVEPOINT', 'RELEASE', 'BEGIN', 'COMMIT', 'ROLLBACK',
            'TRIGGER', 'RECURSIVE', 'VIRTUAL', 'LOAD_EXTENSION',
        ];

        foreach ($words as $w) {
            if (in_array($w, $alwaysBlocked, true)) {
                return [
                    'ok' => false,
                    'error' => "Disallowed SQL keyword detected: {$w}.",
                    'error_type' => 'blocked_statement'
                ];
            }
            if (in_array(strtolower($w), self::BLOCKED_FUNCTIONS, true)) {
                return [
                    'ok' => false,
                    'error' => "Disallowed SQL function detected: {$w}.",
                    'error_type' => 'blocked_statement'
                ];
            }
        }

        // Prevent runaway cross-join explosions
        $tableRefCount = 0;
        foreach ($words as $w) {
            if ($w === 'FROM' || $w === 'JOIN') {
                $tableRefCount++;
            }
        }
        if ($tableRefCount > self::MAX_TABLE_REFS) {
            return [
                'ok' => false,
                'error' => 'Query exceeds maximum allowed table references (' . self::MAX_TABLE_REFS . ').',
                'error_type' => 'resource_limit'
            ];
        }

        if (!$allowMutations) {
            if (count($statements) > 1) {
                return [
                    'ok' => false,
                    'error' => 'Only a single SELECT or WITH query statement is allowed.',
                    'error_type' => 'blocked_statement'
                ];
            }

            $firstWord = $words[0] ?? '';
            if ($firstWord !== 'SELECT' && $firstWord !== 'WITH') {
                return [
                    'ok' => false,
                    'error' => 'Only read-only SELECT or WITH queries are allowed for this question.',
                    'error_type' => 'blocked_statement'
                ];
            }

            $mutationKeywords = ['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE'];
            foreach ($words as $w) {
                if (in_array($w, $mutationKeywords, true)) {
                    return [
                        'ok' => false,
                        'error' => "Write/DDL keyword '{$w}' is not allowed for read-only query questions.",
                        'error_type' => 'blocked_statement'
                    ];
                }
            }
        } else {
            if (count($statements) > 10) {
                return [
                    'ok' => false,
                    'error' => 'Too many SQL statements submitted (maximum 10).',
                    'error_type' => 'resource_limit'
                ];
            }
        }

        return [
            'ok' => true,
            'statements' => $statements,
        ];
    }

    /**
     * Execute SQL against a brand-new disposable in-memory SQLite database.
     * Each invocation creates and destroys its own isolated RAM database.
     */
    public static function executeQuery(
        string $schemaSql,
        string $fixtureSql,
        string $studentSql,
        ?string $verifySql = null,
        bool $allowMutations = false,
        bool $isTrustedReference = false
    ): array {
        $startTime = microtime(true);

        if (!$isTrustedReference) {
            $validation = self::validateStudentSql($studentSql, $allowMutations);
            if (!$validation['ok']) {
                return [
                    'ok' => false,
                    'error' => $validation['error'],
                    'error_type' => $validation['error_type'],
                    'columns' => [],
                    'rows' => [],
                    'row_count' => 0,
                    'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                    'truncated' => false,
                ];
            }
            $studentStatements = $validation['statements'];
        } else {
            $parsedRef = self::sanitizeAndInspect($studentSql);
            if (!$parsedRef['ok'] || empty($parsedRef['statements'])) {
                return [
                    'ok' => false,
                    'error' => $parsedRef['error'] ?? 'Reference SQL is empty.',
                    'error_type' => $parsedRef['error_type'] ?? 'sql_error',
                    'columns' => [],
                    'rows' => [],
                    'row_count' => 0,
                    'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                    'truncated' => false,
                ];
            }
            $studentStatements = $parsedRef['statements'];
        }

        // Apply best-effort PHP execution timeout guard
        if (function_exists('set_time_limit')) {
            @set_time_limit(5);
        }

        if (class_exists('SQLite3')) {
            return self::executeWithSqlite3(
                $schemaSql,
                $fixtureSql,
                $studentStatements,
                $verifySql,
                $allowMutations,
                $startTime
            );
        }

        if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return self::executeWithPdoSqlite(
                $schemaSql,
                $fixtureSql,
                $studentStatements,
                $verifySql,
                $allowMutations,
                $startTime
            );
        }

        return [
            'ok' => false,
            'error' => 'SQLite sandbox extension is not available on this server (requires sqlite3 or pdo_sqlite).',
            'error_type' => 'sandbox_unavailable',
            'columns' => [],
            'rows' => [],
            'row_count' => 0,
            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
            'truncated' => false,
        ];
    }

    /**
     * Primary engine: PHP SQLite3 with C-level authorizer callback & strict PRAGMAs.
     */
    private static function executeWithSqlite3(
        string $schemaSql,
        string $fixtureSql,
        array $studentStatements,
        ?string $verifySql,
        bool $allowMutations,
        float $startTime
    ): array {
        $db = null;
        try {
            $db = new SQLite3(':memory:');
            $db->enableExceptions(true);
            $db->busyTimeout(500);

            // Engine-level resource caps before loading fixtures
            $db->exec('PRAGMA trusted_schema = OFF');
            $db->exec('PRAGMA foreign_keys = ON');
            $db->exec('PRAGMA recursive_triggers = OFF');
            $db->exec('PRAGMA temp_store = MEMORY');
            $db->exec('PRAGMA max_page_count = ' . self::MAX_PAGE_COUNT);

            // Seed disposable schema + fixture data
            if (trim($schemaSql) !== '') {
                $db->exec($schemaSql);
            }
            if (trim($fixtureSql) !== '') {
                $db->exec($fixtureSql);
            }

            if (!$allowMutations) {
                $db->exec('PRAGMA query_only = ON');
            }

            // Install SQLite engine authorizer before executing untrusted SQL
            if (method_exists($db, 'setAuthorizer')) {
                $allowedReadActions = array_filter([
                    defined('SQLite3::SELECT') ? SQLite3::SELECT : null,
                    defined('SQLite3::READ') ? SQLite3::READ : null,
                    defined('SQLite3::FUNCTION') ? SQLite3::FUNCTION : null,
                ], fn($v) => $v !== null);

                $allowedWriteActions = array_filter([
                    defined('SQLite3::INSERT') ? SQLite3::INSERT : null,
                    defined('SQLite3::UPDATE') ? SQLite3::UPDATE : null,
                    defined('SQLite3::DELETE') ? SQLite3::DELETE : null,
                    defined('SQLite3::CREATE_TABLE') ? SQLite3::CREATE_TABLE : null,
                    defined('SQLite3::CREATE_INDEX') ? SQLite3::CREATE_INDEX : null,
                    defined('SQLite3::DROP_TABLE') ? SQLite3::DROP_TABLE : null,
                    defined('SQLite3::DROP_INDEX') ? SQLite3::DROP_INDEX : null,
                    defined('SQLite3::ALTER_TABLE') ? SQLite3::ALTER_TABLE : null,
                ], fn($v) => $v !== null);

                $blockedFunctions = self::BLOCKED_FUNCTIONS;

                $db->setAuthorizer(function (int $action, ...$args) use ($allowedReadActions, $allowedWriteActions, $allowMutations, $blockedFunctions) {
                    $fnAction = defined('SQLite3::FUNCTION') ? SQLite3::FUNCTION : 31;
                    $readAction = defined('SQLite3::READ') ? SQLite3::READ : 20;

                    if ($action === $fnAction) {
                        $fnName = strtolower((string) ($args[1] ?? $args[0] ?? ''));
                        if (in_array($fnName, $blockedFunctions, true)) {
                            return SQLite3::DENY;
                        }
                        return SQLite3::OK;
                    }

                    if (in_array($action, $allowedReadActions, true)) {
                        if ($action === $readAction) {
                            $dbName = $args[2] ?? 'main';
                            if ($dbName !== null && $dbName !== '' && strtolower($dbName) !== 'main') {
                                return SQLite3::DENY;
                            }
                        }
                        return SQLite3::OK;
                    }

                    if ($allowMutations && in_array($action, $allowedWriteActions, true)) {
                        return SQLite3::OK;
                    }

                    return SQLite3::DENY;
                });
            }

            $columns = [];
            $rows = [];
            $totalBytes = 0;

            if ($allowMutations) {
                foreach ($studentStatements as $stmtSql) {
                    $db->exec($stmtSql);
                    if ((microtime(true) - $startTime) * 1000 > self::MAX_EXEC_MS) {
                        throw new RuntimeException('RESOURCE_LIMIT:Query exceeded maximum execution time.');
                    }
                }
                if ($verifySql !== null && trim($verifySql) !== '') {
                    // Remove authorizer restriction strictly for trusted teacher verify_sql
                    if (method_exists($db, 'setAuthorizer')) {
                        $db->setAuthorizer(null);
                    }
                    $db->exec('PRAGMA query_only = ON');
                    $result = $db->query($verifySql);
                } else {
                    $result = false;
                }
            } else {
                $result = $db->query($studentStatements[0]);
            }

            if ($result instanceof SQLite3Result) {
                $numCols = $result->numColumns();
                for ($c = 0; $c < $numCols; $c++) {
                    $columns[] = (string) $result->columnName($c);
                }

                while (($row = $result->fetchArray(SQLITE3_NUM)) !== false) {
                    if ((microtime(true) - $startTime) * 1000 > self::MAX_EXEC_MS) {
                        $result->finalize();
                        return [
                            'ok' => false,
                            'error' => 'Query exceeded the ' . self::MAX_EXEC_MS . 'ms execution time limit.',
                            'error_type' => 'resource_limit',
                            'columns' => [],
                            'rows' => [],
                            'row_count' => 0,
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => false,
                        ];
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        $result->finalize();
                        return [
                            'ok' => false,
                            'error' => 'Result exceeds maximum allowed row limit (' . self::MAX_ROWS . ' rows). Add filters or LIMIT.',
                            'error_type' => 'resource_limit',
                            'columns' => $columns,
                            'rows' => $rows,
                            'row_count' => count($rows),
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => true,
                        ];
                    }

                    $normalizedRow = [];
                    foreach ($row as $cell) {
                        if (is_string($cell) && strlen($cell) > 4096) {
                            $result->finalize();
                            return [
                                'ok' => false,
                                'error' => 'A result cell exceeds the maximum allowed size.',
                                'error_type' => 'resource_limit',
                                'columns' => [],
                                'rows' => [],
                                'row_count' => 0,
                                'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                                'truncated' => true,
                            ];
                        }
                        $normalizedRow[] = $cell;
                    }

                    $totalBytes += strlen(json_encode($normalizedRow));
                    if ($totalBytes > self::MAX_OUTPUT_BYTES) {
                        $result->finalize();
                        return [
                            'ok' => false,
                            'error' => 'Result set exceeds maximum allowed output size (256 KB).',
                            'error_type' => 'resource_limit',
                            'columns' => $columns,
                            'rows' => $rows,
                            'row_count' => count($rows),
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => true,
                        ];
                    }

                    $rows[] = $normalizedRow;
                }
                $result->finalize();
            }

            return [
                'ok' => true,
                'error' => null,
                'error_type' => null,
                'columns' => $columns,
                'rows' => $rows,
                'row_count' => count($rows),
                'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'truncated' => false,
            ];
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $errorType = 'sql_error';
            if (strpos($msg, 'RESOURCE_LIMIT:') === 0) {
                $msg = substr($msg, strlen('RESOURCE_LIMIT:'));
                $errorType = 'resource_limit';
            } elseif (stripos($msg, 'not authorized') !== false || stripos($msg, 'readonly') !== false) {
                $errorType = 'blocked_statement';
            } elseif (stripos($msg, 'database or disk is full') !== false) {
                $msg = 'Query exceeded disposable sandbox memory limit.';
                $errorType = 'resource_limit';
            }

            return [
                'ok' => false,
                'error' => $msg,
                'error_type' => $errorType,
                'columns' => [],
                'rows' => [],
                'row_count' => 0,
                'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'truncated' => false,
            ];
        } finally {
            if ($db instanceof SQLite3) {
                $db->close();
            }
        }
    }

    /**
     * Fallback engine: PDO SQLite in-memory (still protected by lexical validator + PRAGMAs).
     */
    private static function executeWithPdoSqlite(
        string $schemaSql,
        string $fixtureSql,
        array $studentStatements,
        ?string $verifySql,
        bool $allowMutations,
        float $startTime
    ): array {
        $pdo = null;
        try {
            $pdo = new PDO('sqlite::memory:');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('PRAGMA trusted_schema = OFF');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA recursive_triggers = OFF');
            $pdo->exec('PRAGMA temp_store = MEMORY');
            $pdo->exec('PRAGMA max_page_count = ' . self::MAX_PAGE_COUNT);

            if (trim($schemaSql) !== '') {
                $pdo->exec($schemaSql);
            }
            if (trim($fixtureSql) !== '') {
                $pdo->exec($fixtureSql);
            }

            if (!$allowMutations) {
                $pdo->exec('PRAGMA query_only = ON');
            }

            $stmt = null;
            if ($allowMutations) {
                foreach ($studentStatements as $stmtSql) {
                    $pdo->exec($stmtSql);
                    if ((microtime(true) - $startTime) * 1000 > self::MAX_EXEC_MS) {
                        throw new RuntimeException('RESOURCE_LIMIT:Query exceeded maximum execution time.');
                    }
                }
                if ($verifySql !== null && trim($verifySql) !== '') {
                    $pdo->exec('PRAGMA query_only = ON');
                    $stmt = $pdo->query($verifySql);
                }
            } else {
                $stmt = $pdo->query($studentStatements[0]);
            }

            $columns = [];
            $rows = [];
            $totalBytes = 0;

            if ($stmt instanceof PDOStatement) {
                $colCount = $stmt->columnCount();
                for ($c = 0; $c < $colCount; $c++) {
                    $meta = $stmt->getColumnMeta($c);
                    $columns[] = (string) ($meta['name'] ?? "col_{$c}");
                }

                while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                    if ((microtime(true) - $startTime) * 1000 > self::MAX_EXEC_MS) {
                        return [
                            'ok' => false,
                            'error' => 'Query exceeded the ' . self::MAX_EXEC_MS . 'ms execution time limit.',
                            'error_type' => 'resource_limit',
                            'columns' => [],
                            'rows' => [],
                            'row_count' => 0,
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => false,
                        ];
                    }
                    if (count($rows) >= self::MAX_ROWS) {
                        return [
                            'ok' => false,
                            'error' => 'Result exceeds maximum allowed row limit (' . self::MAX_ROWS . ' rows).',
                            'error_type' => 'resource_limit',
                            'columns' => $columns,
                            'rows' => $rows,
                            'row_count' => count($rows),
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => true,
                        ];
                    }
                    $totalBytes += strlen(json_encode($row));
                    if ($totalBytes > self::MAX_OUTPUT_BYTES) {
                        return [
                            'ok' => false,
                            'error' => 'Result set exceeds maximum allowed output size (256 KB).',
                            'error_type' => 'resource_limit',
                            'columns' => $columns,
                            'rows' => $rows,
                            'row_count' => count($rows),
                            'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                            'truncated' => true,
                        ];
                    }
                    $rows[] = $row;
                }
            }

            return [
                'ok' => true,
                'error' => null,
                'error_type' => null,
                'columns' => $columns,
                'rows' => $rows,
                'row_count' => count($rows),
                'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'truncated' => false,
            ];
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $errorType = 'sql_error';
            if (strpos($msg, 'RESOURCE_LIMIT:') === 0) {
                $msg = substr($msg, strlen('RESOURCE_LIMIT:'));
                $errorType = 'resource_limit';
            }
            return [
                'ok' => false,
                'error' => $msg,
                'error_type' => $errorType,
                'columns' => [],
                'rows' => [],
                'row_count' => 0,
                'elapsed_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'truncated' => false,
            ];
        } finally {
            $pdo = null;
        }
    }

    /**
     * Compute expected output from a trusted teacher reference SQL query.
     */
    public static function verifyAndComputeExpected(
        string $schemaSql,
        string $fixtureSql,
        string $referenceSql,
        ?string $verifySql = null,
        bool $allowMutations = false
    ): array {
        return self::executeQuery($schemaSql, $fixtureSql, $referenceSql, $verifySql, $allowMutations, true);
    }

    /**
     * Normalize a scalar cell value for order/alias-tolerant comparison.
     */
    private static function normalizeCell($val): array
    {
        if ($val === null) {
            return ['type' => 'null', 'value' => null];
        }
        if (is_int($val) || is_float($val)) {
            return ['type' => 'num', 'value' => (float) $val];
        }
        if (is_bool($val)) {
            return ['type' => 'num', 'value' => $val ? 1.0 : 0.0];
        }
        return ['type' => 'str', 'value' => (string) $val];
    }

    private static function cellsEqual($a, $b): bool
    {
        $na = self::normalizeCell($a);
        $nb = self::normalizeCell($b);

        if ($na['type'] !== $nb['type']) {
            return false;
        }
        if ($na['type'] === 'null') {
            return true;
        }
        if ($na['type'] === 'num') {
            return abs($na['value'] - $nb['value']) <= self::FLOAT_TOLERANCE;
        }
        return $na['value'] === $nb['value'];
    }

    private static function canonicalRowKey(array $row): string
    {
        $parts = [];
        foreach ($row as $cell) {
            $norm = self::normalizeCell($cell);
            if ($norm['type'] === 'null') {
                $parts[] = 'N';
            } elseif ($norm['type'] === 'num') {
                // Round to tolerance precision for stable sort key
                $parts[] = 'D:' . sprintf('%.6f', $norm['value']);
            } else {
                $parts[] = 'S:' . $norm['value'];
            }
        }
        return json_encode($parts);
    }

    private static function rowsEqual(array $rowA, array $rowB): bool
    {
        if (count($rowA) !== count($rowB)) {
            return false;
        }
        $n = count($rowA);
        for ($i = 0; $i < $n; $i++) {
            if (!self::cellsEqual($rowA[$i], $rowB[$i])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Compare query results semantically so equivalent alternative SQL queries pass.
     */
    public static function compareResults(
        array $actualColumns,
        array $actualRows,
        array $expectedColumns,
        array $expectedRows,
        bool $orderSensitive = false,
        bool $strictColumnNames = false
    ): array {
        $expectedColCount = count($expectedColumns);
        $actualColCount = count($actualColumns);

        if ($actualColCount !== $expectedColCount) {
            return [
                'passed' => false,
                'reason' => 'column_count_mismatch',
                'message' => "Expected {$expectedColCount} column(s), got {$actualColCount}."
            ];
        }

        $actualLower = array_map(fn($c) => strtolower(trim((string) $c)), $actualColumns);
        $expectedLower = array_map(fn($c) => strtolower(trim((string) $c)), $expectedColumns);

        // Build column permutation to handle reordered columns when names match cleanly
        $colOrder = range(0, $expectedColCount - 1);
        $hasUniqueExpected = count(array_unique($expectedLower)) === $expectedColCount;
        $hasUniqueActual = count(array_unique($actualLower)) === $actualColCount;

        if ($strictColumnNames) {
            $sortedA = $actualLower;
            $sortedE = $expectedLower;
            sort($sortedA);
            sort($sortedE);
            if ($sortedA !== $sortedE) {
                return [
                    'passed' => false,
                    'reason' => 'column_name_mismatch',
                    'message' => 'Column names do not match the required output columns.'
                ];
            }
            if ($hasUniqueExpected && $hasUniqueActual) {
                $indexByActual = array_flip($actualLower);
                $colOrder = [];
                foreach ($expectedLower as $colName) {
                    $colOrder[] = $indexByActual[$colName];
                }
            } elseif ($actualLower !== $expectedLower) {
                return [
                    'passed' => false,
                    'reason' => 'column_name_mismatch',
                    'message' => 'Column names do not match the required order.'
                ];
            }
        } else {
            // Even when aliases aren't strict, align by name if column name sets match identically
            if ($hasUniqueExpected && $hasUniqueActual) {
                $sortedA = $actualLower;
                $sortedE = $expectedLower;
                sort($sortedA);
                sort($sortedE);
                if ($sortedA === $sortedE) {
                    $indexByActual = array_flip($actualLower);
                    $colOrder = [];
                    foreach ($expectedLower as $colName) {
                        $colOrder[] = $indexByActual[$colName];
                    }
                }
            }
        }

        // Remap actual rows according to column alignment
        $alignedActual = [];
        foreach ($actualRows as $row) {
            $mapped = [];
            foreach ($colOrder as $srcIdx) {
                $mapped[] = $row[$srcIdx] ?? null;
            }
            $alignedActual[] = $mapped;
        }

        if (count($alignedActual) !== count($expectedRows)) {
            return [
                'passed' => false,
                'reason' => 'row_count_mismatch',
                'message' => 'Expected ' . count($expectedRows) . ' row(s), got ' . count($alignedActual) . '.'
            ];
        }

        if ($orderSensitive) {
            for ($i = 0; $i < count($expectedRows); $i++) {
                if (!self::rowsEqual($alignedActual[$i], $expectedRows[$i])) {
                    return [
                        'passed' => false,
                        'reason' => 'order_or_value_mismatch',
                        'message' => 'Row ' . ($i + 1) . ' does not match the expected ordered result.'
                    ];
                }
            }
            return [
                'passed' => true,
                'reason' => 'passed',
                'message' => 'Output matches expected result (including row order).'
            ];
        }

        // Order-insensitive multiset comparison (preserves duplicate counts!)
        $actualSorted = $alignedActual;
        $expectedSorted = $expectedRows;
        usort($actualSorted, fn($a, $b) => strcmp(self::canonicalRowKey($a), self::canonicalRowKey($b)));
        usort($expectedSorted, fn($a, $b) => strcmp(self::canonicalRowKey($a), self::canonicalRowKey($b)));

        for ($i = 0; $i < count($expectedSorted); $i++) {
            if (!self::rowsEqual($actualSorted[$i], $expectedSorted[$i])) {
                return [
                    'passed' => false,
                    'reason' => 'value_mismatch',
                    'message' => 'Query results do not match the expected dataset rows.'
                ];
            }
        }

        return [
            'passed' => true,
            'reason' => 'passed',
            'message' => 'Output matches expected result.'
        ];
    }

    /**
     * Grade a single question (query, mcq, or short_answer) and return sanitized feedback.
     * Hidden test case fixtures, expected rows, and reference solutions are NEVER exposed.
     */
    public static function gradeQuestion(
        array $question,
        array $testCases,
        string $answerText,
        ?int $selectedOption = null,
        bool $includeHiddenDetails = false
    ): array {
        $maxPoints = max(0.0, (float) ($question['points'] ?? 0));
        $type = $question['question_type'] ?? 'query';

        if ($type === 'mcq') {
            $correct = isset($question['correct_option']) ? (int) $question['correct_option'] : -1;
            $chosen = $selectedOption !== null ? (int) $selectedOption : -1;
            $isCorrect = ($chosen === $correct && $correct >= 0);
            return [
                'score' => $isCorrect ? $maxPoints : 0.0,
                'max_score' => $maxPoints,
                'status' => $isCorrect ? 'correct' : 'incorrect',
                'feedback' => [
                    'type' => 'mcq',
                    'passed' => $isCorrect,
                    'summary' => $isCorrect ? 'Correct option selected.' : 'Incorrect option selected.',
                    'criteria' => $question['grading_criteria'] ?? '',
                ],
            ];
        }

        if ($type === 'short_answer') {
            $keywords = [];
            if (!empty($question['rubric_keywords_json'])) {
                $decoded = json_decode($question['rubric_keywords_json'], true);
                if (is_array($decoded)) {
                    $keywords = array_values(array_filter(array_map('trim', $decoded)));
                }
            }

            $normalizedAnswer = strtolower(trim($answerText));
            if ($normalizedAnswer === '') {
                return [
                    'score' => 0.0,
                    'max_score' => $maxPoints,
                    'status' => 'incorrect',
                    'feedback' => [
                        'type' => 'short_answer',
                        'passed' => false,
                        'matched_criteria' => 0,
                        'total_criteria' => count($keywords),
                        'summary' => 'No answer submitted.',
                        'criteria' => $question['grading_criteria'] ?? '',
                    ],
                ];
            }

            if (empty($keywords)) {
                $wordCount = str_word_count($normalizedAnswer);
                $earned = $wordCount >= 8 ? round($maxPoints * 0.5, 2) : 0.0;
                return [
                    'score' => $earned,
                    'max_score' => $maxPoints,
                    'status' => $earned > 0 ? 'partial' : 'incorrect',
                    'feedback' => [
                        'type' => 'short_answer',
                        'passed' => false,
                        'matched_criteria' => 0,
                        'total_criteria' => 0,
                        'summary' => 'No automated rubric keywords configured; awarded provisional credit for review.',
                        'criteria' => $question['grading_criteria'] ?? '',
                    ],
                ];
            }

            $matched = 0;
            foreach ($keywords as $kw) {
                $kwLower = strtolower($kw);
                if ($kwLower !== '' && strpos($normalizedAnswer, $kwLower) !== false) {
                    $matched++;
                }
            }

            $fraction = $matched / count($keywords);
            $score = round($maxPoints * $fraction, 2);
            $status = ($matched === count($keywords)) ? 'correct' : ($matched > 0 ? 'partial' : 'incorrect');

            return [
                'score' => $score,
                'max_score' => $maxPoints,
                'status' => $status,
                'feedback' => [
                    'type' => 'short_answer',
                    'passed' => $matched === count($keywords),
                    'matched_criteria' => $matched,
                    'total_criteria' => count($keywords),
                    'summary' => "Matched {$matched} of " . count($keywords) . " configured grading concept(s).",
                    'criteria' => $question['grading_criteria'] ?? '',
                ],
            ];
        }

        // Default: executable SQL query question graded against test case expected results
        if (trim($answerText) === '') {
            return [
                'score' => 0.0,
                'max_score' => $maxPoints,
                'status' => 'incorrect',
                'feedback' => [
                    'type' => 'query',
                    'passed_count' => 0,
                    'total_count' => count($testCases),
                    'summary' => 'No SQL query submitted.',
                    'criteria' => $question['grading_criteria'] ?? '',
                    'test_results' => [],
                ],
            ];
        }

        if (empty($testCases)) {
            return [
                'score' => 0.0,
                'max_score' => $maxPoints,
                'status' => 'error',
                'feedback' => [
                    'type' => 'query',
                    'passed_count' => 0,
                    'total_count' => 0,
                    'summary' => 'No grading test cases configured for this question.',
                    'criteria' => $question['grading_criteria'] ?? '',
                    'test_results' => [],
                ],
            ];
        }

        $schemaSql = (string) ($question['schema_sql'] ?? '');
        $allowMutations = ($type === 'dml' || $type === 'ddl');
        $totalWeight = 0.0;
        $earnedWeight = 0.0;
        $passedCount = 0;
        $results = [];

        foreach ($testCases as $idx => $tc) {
            $weight = max(0.01, (float) ($tc['weight'] ?? 1));
            $totalWeight += $weight;
            $isHidden = !empty($tc['is_hidden']);
            $orderSensitive = !empty($tc['order_sensitive']) || !empty($question['order_sensitive']);
            $strictCols = !empty($tc['strict_column_names']) || !empty($question['strict_column_names']);
            $expected = json_decode($tc['expected_result_json'] ?? 'null', true);

            if (!is_array($expected) || !isset($expected['columns']) || !isset($expected['rows'])) {
                $results[] = [
                    'name' => $isHidden ? 'Hidden Test ' . ($idx + 1) : ($tc['name'] ?? 'Sample Test ' . ($idx + 1)),
                    'is_hidden' => $isHidden,
                    'passed' => false,
                    'reason' => 'invalid_test_case',
                    'message' => 'Test case expected result is missing or invalid.',
                    'weight' => $weight,
                    'earned_weight' => 0,
                ];
                continue;
            }

            $exec = self::executeQuery(
                $schemaSql,
                (string) ($tc['fixture_sql'] ?? ''),
                $answerText,
                $tc['verify_sql'] ?? null,
                $allowMutations,
                false
            );

            if (!$exec['ok']) {
                $item = [
                    'name' => $isHidden ? 'Hidden Test ' . ($idx + 1) : ($tc['name'] ?? 'Sample Test ' . ($idx + 1)),
                    'is_hidden' => $isHidden,
                    'passed' => false,
                    'reason' => $exec['error_type'] ?? 'sql_error',
                    'message' => $exec['error'],
                    'elapsed_ms' => $exec['elapsed_ms'],
                    'weight' => $weight,
                    'earned_weight' => 0,
                ];
                $results[] = $item;
                continue;
            }

            $cmp = self::compareResults(
                $exec['columns'],
                $exec['rows'],
                $expected['columns'],
                $expected['rows'],
                $orderSensitive,
                $strictCols
            );

            if ($cmp['passed']) {
                $passedCount++;
                $earnedWeight += $weight;
            }

            $item = [
                'name' => $isHidden ? 'Hidden Test ' . ($idx + 1) : ($tc['name'] ?? 'Sample Test ' . ($idx + 1)),
                'is_hidden' => $isHidden,
                'passed' => $cmp['passed'],
                'reason' => $cmp['reason'],
                'message' => $cmp['message'],
                'elapsed_ms' => $exec['elapsed_ms'],
                'weight' => $weight,
                'earned_weight' => $cmp['passed'] ? $weight : 0,
            ];

            // Only expose expected/actual preview for visible tests (or teachers explicitly requesting details)
            if (!$isHidden || $includeHiddenDetails) {
                $item['expected_preview'] = [
                    'columns' => $expected['columns'],
                    'rows' => array_slice($expected['rows'], 0, 20),
                    'row_count' => count($expected['rows']),
                ];
                $item['actual_preview'] = [
                    'columns' => $exec['columns'],
                    'rows' => array_slice($exec['rows'], 0, 20),
                    'row_count' => count($exec['rows']),
                ];
            }

            $results[] = $item;
        }

        $score = $totalWeight > 0 ? round(($earnedWeight / $totalWeight) * $maxPoints, 2) : 0.0;
        $totalTests = count($testCases);
        $status = ($passedCount === $totalTests) ? 'correct' : ($passedCount > 0 ? 'partial' : 'incorrect');

        return [
            'score' => $score,
            'max_score' => $maxPoints,
            'status' => $status,
            'feedback' => [
                'type' => 'query',
                'passed_count' => $passedCount,
                'total_count' => $totalTests,
                'summary' => "Passed {$passedCount} of {$totalTests} test case(s) ({$score} / {$maxPoints} pts).",
                'criteria' => $question['grading_criteria'] ?? '',
                'test_results' => $results,
            ],
        ];
    }

    /**
     * Run student SQL against visible sample test cases only (never touches hidden tests).
     */
    public static function runSampleTests(array $question, array $visibleTestCases, string $studentSql): array
    {
        $schemaSql = (string) ($question['schema_sql'] ?? '');
        $allowMutations = in_array($question['question_type'] ?? 'query', ['dml', 'ddl'], true);

        if (trim($studentSql) === '') {
            return [
                'ok' => false,
                'error' => 'Please enter a SQL query before running.',
                'results' => [],
            ];
        }

        if (empty($visibleTestCases)) {
            $exec = self::executeQuery($schemaSql, '', $studentSql, null, $allowMutations, false);
            return [
                'ok' => $exec['ok'],
                'error' => $exec['error'],
                'error_type' => $exec['error_type'],
                'preview' => [
                    'columns' => $exec['columns'],
                    'rows' => array_slice($exec['rows'], 0, 50),
                    'row_count' => $exec['row_count'],
                    'elapsed_ms' => $exec['elapsed_ms'],
                ],
                'results' => [],
            ];
        }

        $results = [];
        $firstError = null;
        $firstPreview = null;

        foreach ($visibleTestCases as $idx => $tc) {
            $orderSensitive = !empty($tc['order_sensitive']) || !empty($question['order_sensitive']);
            $strictCols = !empty($tc['strict_column_names']) || !empty($question['strict_column_names']);
            $expected = json_decode($tc['expected_result_json'] ?? 'null', true);

            $exec = self::executeQuery(
                $schemaSql,
                (string) ($tc['fixture_sql'] ?? ''),
                $studentSql,
                $tc['verify_sql'] ?? null,
                $allowMutations,
                false
            );

            if ($idx === 0) {
                $firstPreview = [
                    'columns' => $exec['columns'],
                    'rows' => array_slice($exec['rows'], 0, 50),
                    'row_count' => $exec['row_count'],
                    'elapsed_ms' => $exec['elapsed_ms'],
                ];
            }

            if (!$exec['ok']) {
                if ($firstError === null) {
                    $firstError = $exec['error'];
                }
                $results[] = [
                    'name' => $tc['name'] ?? 'Sample Test ' . ($idx + 1),
                    'passed' => false,
                    'reason' => $exec['error_type'] ?? 'sql_error',
                    'message' => $exec['error'],
                    'elapsed_ms' => $exec['elapsed_ms'],
                    'expected_preview' => is_array($expected) ? [
                        'columns' => $expected['columns'] ?? [],
                        'rows' => array_slice($expected['rows'] ?? [], 0, 20),
                        'row_count' => count($expected['rows'] ?? []),
                    ] : null,
                    'actual_preview' => null,
                ];
                continue;
            }

            $cmp = is_array($expected) && isset($expected['columns'], $expected['rows'])
                ? self::compareResults($exec['columns'], $exec['rows'], $expected['columns'], $expected['rows'], $orderSensitive, $strictCols)
                : ['passed' => false, 'reason' => 'invalid_test_case', 'message' => 'Expected output unavailable.'];

            $results[] = [
                'name' => $tc['name'] ?? 'Sample Test ' . ($idx + 1),
                'passed' => $cmp['passed'],
                'reason' => $cmp['reason'],
                'message' => $cmp['message'],
                'elapsed_ms' => $exec['elapsed_ms'],
                'expected_preview' => is_array($expected) ? [
                    'columns' => $expected['columns'] ?? [],
                    'rows' => array_slice($expected['rows'] ?? [], 0, 20),
                    'row_count' => count($expected['rows'] ?? []),
                ] : null,
                'actual_preview' => [
                    'columns' => $exec['columns'],
                    'rows' => array_slice($exec['rows'], 0, 20),
                    'row_count' => count($exec['rows']),
                ],
            ];
        }

        return [
            'ok' => $firstError === null,
            'error' => $firstError,
            'preview' => $firstPreview,
            'results' => $results,
        ];
    }
}
