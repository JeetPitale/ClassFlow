<?php
/**
 * SQL Practice Question Generator
 *
 * Generates SQL draft questions grounded in extracted PDF text.
 * - Uses Gemini REST API when GEMINI_API_KEY is configured in environment.
 * - Uses OpenAI REST API when OPENAI_API_KEY is configured in environment.
 * - Otherwise uses a deterministic PDF-grounded generator that parses SQL
 *   schemas/fixtures and database topics directly from the extracted PDF text.
 *
 * Every generated query question has its reference solution executed inside
 * SqlSandbox to verify syntax and compute expected results for all visible and
 * hidden test cases before saving as a draft.
 */

require_once __DIR__ . '/SqlSandbox.php';

class SqlQuestionGenerator
{
    public const MAX_PDF_CONTEXT_CHARS = 18000;

    /**
     * Generate a set of draft SQL questions grounded in PDF text.
     *
     * @return array{ok: bool, mode: string, questions: array, error: ?string}
     */
    public static function generateFromText(
        string $extractedText,
        int $count = 5,
        int $semester = 1,
        string $setTitle = 'SQL Practice'
    ): array {
        $count = max(1, min(12, $count));
        $trimmed = trim($extractedText);
        if (strlen($trimmed) < 25) {
            return [
                'ok' => false,
                'mode' => 'none',
                'questions' => [],
                'error' => 'Extracted PDF text is too short to generate grounded SQL questions.'
            ];
        }

        $geminiKey = getenv('GEMINI_API_KEY') ?: '';
        $openaiKey = getenv('OPENAI_API_KEY') ?: '';

        if ($geminiKey !== '') {
            $llmResult = self::generateWithGemini($trimmed, $count, $semester, $setTitle, $geminiKey);
            if ($llmResult['ok']) {
                return $llmResult;
            }
            return $llmResult;
        }

        if ($openaiKey !== '') {
            $llmResult = self::generateWithOpenAI($trimmed, $count, $semester, $setTitle, $openaiKey);
            if ($llmResult['ok']) {
                return $llmResult;
            }
            return $llmResult;
        }

        return self::generateGroundedHeuristic($trimmed, $count);
    }

    /**
     * Regenerate a single draft question grounded in the PDF text.
     */
    public static function regenerateOne(
        string $extractedText,
        array $existingQuestion,
        array $otherPrompts,
        int $semester = 1,
        string $setTitle = 'SQL Practice'
    ): array {
        $targetCount = min(10, max(4, count($otherPrompts) + 2));
        $result = self::generateFromText($extractedText, $targetCount, $semester, $setTitle);
        if (!$result['ok'] || empty($result['questions'])) {
            return [
                'ok' => false,
                'mode' => $result['mode'] ?? 'none',
                'question' => null,
                'error' => $result['error'] ?? 'Failed to regenerate question.'
            ];
        }

        $existingNorm = strtolower(trim($existingQuestion['prompt'] ?? ''));
        $otherNorms = array_map(fn($p) => strtolower(trim((string) $p)), $otherPrompts);
        $targetTopic = strtolower(trim($existingQuestion['topic'] ?? ''));

        // Prefer a verified candidate with same topic and different prompt
        foreach ($result['questions'] as $q) {
            $pNorm = strtolower(trim($q['prompt']));
            if ($pNorm !== $existingNorm && !in_array($pNorm, $otherNorms, true)) {
                if ($targetTopic !== '' && strtolower(trim($q['topic'])) === $targetTopic) {
                    return ['ok' => true, 'mode' => $result['mode'], 'question' => $q, 'error' => null];
                }
            }
        }

        // Otherwise any verified candidate with a distinct prompt
        foreach ($result['questions'] as $q) {
            $pNorm = strtolower(trim($q['prompt']));
            if ($pNorm !== $existingNorm && !in_array($pNorm, $otherNorms, true)) {
                return ['ok' => true, 'mode' => $result['mode'], 'question' => $q, 'error' => null];
            }
        }

        // Fall back to first question differing from current prompt
        foreach ($result['questions'] as $q) {
            if (strtolower(trim($q['prompt'])) !== $existingNorm) {
                return ['ok' => true, 'mode' => $result['mode'], 'question' => $q, 'error' => null];
            }
        }

        return [
            'ok' => true,
            'mode' => $result['mode'],
            'question' => $result['questions'][0],
            'error' => null
        ];
    }

    /**
     * Validate and compute expected outputs via SqlSandbox for every candidate question.
     * Drops invalid query questions; returns an error if zero valid questions remain.
     */
    public static function verifyCandidates(array $candidates, string $mode): array
    {
        $verified = [];
        $errors = [];

        foreach ($candidates as $idx => $raw) {
            $qType = in_array($raw['question_type'] ?? 'query', ['query', 'mcq', 'short_answer'], true)
                ? $raw['question_type']
                : 'query';
            $prompt = trim((string) ($raw['prompt'] ?? ''));
            $topic = trim((string) ($raw['topic'] ?? 'SQL'));
            $difficulty = in_array($raw['difficulty'] ?? 'Medium', ['Easy', 'Medium', 'Hard'], true)
                ? $raw['difficulty']
                : 'Medium';
            $points = max(1, (float) ($raw['points'] ?? ($difficulty === 'Easy' ? 5 : ($difficulty === 'Hard' ? 15 : 10))));
            $timeLimit = max(60, min(3600, (int) ($raw['time_limit_seconds'] ?? ($difficulty === 'Easy' ? 180 : ($difficulty === 'Hard' ? 420 : 300)))));
            $criteria = trim((string) ($raw['grading_criteria'] ?? 'Output rows must match the expected results for all test cases.'));
            $excerpt = isset($raw['source_excerpt']) ? trim((string) $raw['source_excerpt']) : null;

            if ($prompt === '') {
                $errors[] = "Question #" . ($idx + 1) . " had an empty prompt.";
                continue;
            }

            if ($qType === 'query') {
                $schemaSql = trim((string) ($raw['schema_sql'] ?? ''));
                $referenceSql = trim((string) ($raw['reference_sql'] ?? ''));
                $testCases = is_array($raw['test_cases'] ?? null) ? $raw['test_cases'] : [];
                $orderSensitive = !empty($raw['order_sensitive']) ? 1 : 0;
                $strictCols = !empty($raw['strict_column_names']) ? 1 : 0;

                if ($schemaSql === '' || $referenceSql === '' || empty($testCases)) {
                    $errors[] = "Query question #{$idx} missing schema, reference solution, or test cases.";
                    continue;
                }

                $verifiedTestCases = [];
                $tcFailed = false;
                foreach ($testCases as $tIdx => $tc) {
                    $fixtureSql = trim((string) ($tc['fixture_sql'] ?? ''));
                    if ($fixtureSql === '') {
                        $tcFailed = true;
                        $errors[] = "Question #{$idx} test case #{$tIdx} missing fixture SQL.";
                        break;
                    }
                    $run = SqlSandbox::verifyAndComputeExpected($schemaSql, $fixtureSql, $referenceSql, null, false);
                    if (!$run['ok']) {
                        $tcFailed = true;
                        $errors[] = "Question #{$idx} reference SQL failed verification: " . $run['error'];
                        break;
                    }
                    $verifiedTestCases[] = [
                        'name' => trim((string) ($tc['name'] ?? ($tIdx === 0 ? 'Sample Test' : 'Hidden Test ' . $tIdx))),
                        'description' => trim((string) ($tc['description'] ?? '')),
                        'fixture_sql' => $fixtureSql,
                        'verify_sql' => null,
                        'expected_result_json' => json_encode([
                            'columns' => $run['columns'],
                            'rows' => $run['rows'],
                        ]),
                        'weight' => max(0.5, (float) ($tc['weight'] ?? 1)),
                        'is_hidden' => !empty($tc['is_hidden']) ? 1 : 0,
                        'order_sensitive' => !empty($tc['order_sensitive']) ? 1 : $orderSensitive,
                        'strict_column_names' => !empty($tc['strict_column_names']) ? 1 : $strictCols,
                    ];
                }

                if ($tcFailed || empty($verifiedTestCases)) {
                    continue;
                }

                $verified[] = [
                    'question_type' => 'query',
                    'topic' => $topic,
                    'difficulty' => $difficulty,
                    'prompt' => $prompt,
                    'source_excerpt' => $excerpt,
                    'points' => $points,
                    'time_limit_seconds' => $timeLimit,
                    'grading_criteria' => $criteria,
                    'schema_sql' => $schemaSql,
                    'reference_sql' => $referenceSql,
                    'options_json' => null,
                    'correct_option' => null,
                    'rubric_keywords_json' => null,
                    'order_sensitive' => $orderSensitive,
                    'strict_column_names' => $strictCols,
                    'test_cases' => $verifiedTestCases,
                ];
            } elseif ($qType === 'mcq') {
                $options = array_values(array_filter(array_map('trim', is_array($raw['options'] ?? null) ? $raw['options'] : [])));
                $correctOpt = isset($raw['correct_option']) ? (int) $raw['correct_option'] : 0;
                if (count($options) < 2 || $correctOpt < 0 || $correctOpt >= count($options)) {
                    $errors[] = "MCQ question #{$idx} had invalid options.";
                    continue;
                }
                $verified[] = [
                    'question_type' => 'mcq',
                    'topic' => $topic,
                    'difficulty' => $difficulty,
                    'prompt' => $prompt,
                    'source_excerpt' => $excerpt,
                    'points' => $points,
                    'time_limit_seconds' => $timeLimit,
                    'grading_criteria' => $criteria,
                    'schema_sql' => null,
                    'reference_sql' => null,
                    'options_json' => json_encode($options),
                    'correct_option' => $correctOpt,
                    'rubric_keywords_json' => null,
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [],
                ];
            } else {
                $keywords = array_values(array_filter(array_map('trim', is_array($raw['rubric_keywords'] ?? null) ? $raw['rubric_keywords'] : [])));
                $verified[] = [
                    'question_type' => 'short_answer',
                    'topic' => $topic,
                    'difficulty' => $difficulty,
                    'prompt' => $prompt,
                    'source_excerpt' => $excerpt,
                    'points' => $points,
                    'time_limit_seconds' => $timeLimit,
                    'grading_criteria' => $criteria,
                    'schema_sql' => null,
                    'reference_sql' => null,
                    'options_json' => null,
                    'correct_option' => null,
                    'rubric_keywords_json' => json_encode($keywords),
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [],
                ];
            }
        }

        if (empty($verified)) {
            return [
                'ok' => false,
                'mode' => $mode,
                'questions' => [],
                'error' => 'Generation produced no valid, sandbox-verified questions. ' . implode(' ', array_slice($errors, 0, 3))
            ];
        }

        return [
            'ok' => true,
            'mode' => $mode,
            'questions' => $verified,
            'error' => null,
        ];
    }

    private static function buildLlmPrompt(string $text, int $count, int $semester, string $setTitle): string
    {
        $context = substr($text, 0, self::MAX_PDF_CONTEXT_CHARS);
        return <<<PROMPT
You are a database systems instructor creating SQL practice questions for Semester {$semester} ("{$setTitle}").
Generate exactly {$count} SQL practice questions strictly grounded in the course PDF text below.
Return ONLY a JSON object with a single top-level key "questions" containing an array of question objects.

Each question object must match this schema:
- "question_type": "query" (preferred for SQL query material) or "short_answer" (for conceptual theory)
- "topic": short topic name from the PDF (e.g. "Joins", "GROUP BY", "Normalization")
- "difficulty": "Easy" | "Medium" | "Hard"
- "prompt": clear student-facing question statement
- "source_excerpt": short verbatim snippet from the PDF that grounds this question (<= 240 chars)
- "points": number (5, 10, or 15)
- "time_limit_seconds": integer (180 to 480)
- "grading_criteria": concise rubric criteria
- "order_sensitive": boolean (true only when the prompt specifies an ORDER BY requirement)
- "strict_column_names": boolean (false unless specific column aliases are required)

For "query" questions (must use valid SQLite 3 syntax only!):
- "schema_sql": CREATE TABLE statements
- "reference_sql": single read-only SELECT or WITH query solving the prompt cleanly
- "test_cases": array of at least 2 objects:
  - Test 1: "is_hidden": false, "name": "Sample Dataset", "description": "Visible sample fixture", "fixture_sql": INSERT INTO statements, "weight": 1
  - Test 2: "is_hidden": true, "name": "Hidden Edge Cases", "description": "Alternate dataset", "fixture_sql": different INSERT INTO statements testing edge cases/ties/NULLs, "weight": 2

For "short_answer" questions:
- "rubric_keywords": array of 3-6 key terms/concepts grounded in the PDF expected in a strong answer.

If the PDF contains no SQL or database content, return {"error": "PDF does not contain SQL or database material."}.

PDF TEXT:
{$context}
PROMPT;
    }

    private static function generateWithGemini(string $text, int $count, int $semester, string $setTitle, string $apiKey): array
    {
        $model = getenv('GEMINI_MODEL') ?: 'gemini-2.5-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent?key=' . urlencode($apiKey);
        $payload = [
            'contents' => [
                ['parts' => [['text' => self::buildLlmPrompt($text, $count, $semester, $setTitle)]]]
            ],
            'generationConfig' => [
                'temperature' => 0.3,
                'responseMimeType' => 'application/json',
            ]
        ];

        $resp = self::httpPostJson($url, $payload, []);
        if (!$resp['ok']) {
            return ['ok' => false, 'mode' => 'gemini', 'questions' => [], 'error' => 'Gemini generation failed: ' . $resp['error']];
        }

        $body = json_decode($resp['body'], true);
        $rawText = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return self::parseAndVerifyLlmJson($rawText, 'gemini');
    }

    private static function generateWithOpenAI(string $text, int $count, int $semester, string $setTitle, string $apiKey): array
    {
        $model = getenv('OPENAI_MODEL') ?: 'gpt-4o-mini';
        $payload = [
            'model' => $model,
            'temperature' => 0.3,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => 'Return valid JSON only matching the requested schema.'],
                ['role' => 'user', 'content' => self::buildLlmPrompt($text, $count, $semester, $setTitle)],
            ]
        ];

        $resp = self::httpPostJson(
            'https://api.openai.com/v1/chat/completions',
            $payload,
            ['Authorization: Bearer ' . $apiKey]
        );
        if (!$resp['ok']) {
            return ['ok' => false, 'mode' => 'openai', 'questions' => [], 'error' => 'OpenAI generation failed: ' . $resp['error']];
        }

        $body = json_decode($resp['body'], true);
        $rawText = $body['choices'][0]['message']['content'] ?? '';
        return self::parseAndVerifyLlmJson($rawText, 'openai');
    }

    private static function parseAndVerifyLlmJson(string $rawText, string $mode): array
    {
        $rawText = trim($rawText);
        if (strpos($rawText, '```') === 0) {
            $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawText);
        }

        $decoded = json_decode($rawText, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'mode' => $mode, 'questions' => [], 'error' => 'AI provider returned invalid JSON. No questions were saved or published.'];
        }
        if (!empty($decoded['error'])) {
            return ['ok' => false, 'mode' => $mode, 'questions' => [], 'error' => (string) $decoded['error']];
        }
        if (!isset($decoded['questions']) || !is_array($decoded['questions']) || empty($decoded['questions'])) {
            return ['ok' => false, 'mode' => $mode, 'questions' => [], 'error' => 'AI provider returned no questions. Please retry or check the PDF content.'];
        }

        return self::verifyCandidates($decoded['questions'], $mode);
    }

    private static function httpPostJson(string $url, array $payload, array $extraHeaders): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'body' => '', 'error' => 'cURL extension is not available.'];
        }

        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 35);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr !== '') {
            return ['ok' => false, 'body' => '', 'error' => $curlErr];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            $errJson = json_decode((string) $body, true);
            $msg = $errJson['error']['message'] ?? ("HTTP {$httpCode}");
            return ['ok' => false, 'body' => '', 'error' => $msg];
        }

        return ['ok' => true, 'body' => (string) $body, 'error' => null];
    }

    /**
     * Deterministic PDF-grounded generator used when no LLM API key is configured.
     * Parses embedded CREATE TABLE schemas/INSERT fixtures first; also detects
     * SQL/database concepts and builds sandbox-verified practice questions grounded
     * in the PDF's actual excerpts.
     */
    private static function generateGroundedHeuristic(string $text, int $count): array
    {
        $candidates = [];
        $lower = strtolower($text);

        // 1. Check whether the PDF actually discusses SQL / databases
        $sqlSignals = [
            'select', 'where', 'join', 'group by', 'having', 'order by', 'subquery',
            'sql', 'database', 'table', 'primary key', 'foreign key', 'normaliz',
            'schema', 'query', 'aggregate', 'count(', 'sum(', 'avg(', 'distinct',
            'index', 'transaction', 'acid', 'insert into', 'create table', 'union',
            'relational', 'rdbms', 'view', 'null'
        ];
        $matchedSignals = 0;
        foreach ($sqlSignals as $sig) {
            if (strpos($lower, $sig) !== false) {
                $matchedSignals++;
            }
        }
        if ($matchedSignals < 2) {
            return [
                'ok' => false,
                'mode' => 'grounded_heuristic',
                'questions' => [],
                'error' => 'The uploaded PDF does not contain recognizable SQL or database concepts to generate grounded questions from. Please upload SQL/database material (or configure GEMINI_API_KEY / OPENAI_API_KEY for LLM generation).'
            ];
        }

        // 2. Try extracting embedded CREATE TABLE schemas directly from the PDF
        $extractedTables = self::extractCreateTables($text);
        $extractedInserts = self::extractInsertStatements($text);
        if (!empty($extractedTables)) {
            $candidates = array_merge($candidates, self::buildQuestionsFromExtractedSchema($extractedTables, $extractedInserts, $text));
        }

        // 3. Build concept-grounded query questions for SQL clauses mentioned in the PDF
        $bank = self::conceptQuestionTemplates();
        foreach ($bank as $tpl) {
            if (count($candidates) >= $count + 2) {
                break;
            }
            $excerpt = self::findMatchingExcerpt($text, $tpl['keywords']);
            if ($excerpt === null) {
                continue;
            }
            // Avoid duplicating exact same topic if schema questions already covered it
            $alreadyHasPrompt = false;
            foreach ($candidates as $existing) {
                if (strtolower($existing['prompt']) === strtolower($tpl['prompt'])) {
                    $alreadyHasPrompt = true;
                    break;
                }
            }
            if ($alreadyHasPrompt) {
                continue;
            }
            $q = $tpl['question'];
            $q['source_excerpt'] = $excerpt;
            $candidates[] = $q;
        }

        // 4. Add conceptual short-answer questions if PDF mentions theory topics
        $theoryBank = self::theoryQuestionTemplates();
        foreach ($theoryBank as $tpl) {
            if (count($candidates) >= $count + 2) {
                break;
            }
            $excerpt = self::findMatchingExcerpt($text, $tpl['keywords']);
            if ($excerpt === null) {
                continue;
            }
            $q = $tpl['question'];
            $q['source_excerpt'] = $excerpt;
            $candidates[] = $q;
        }

        // Limit to requested count while prioritizing verified query questions
        $result = self::verifyCandidates($candidates, 'grounded_heuristic');
        if (!$result['ok']) {
            return $result;
        }

        $result['questions'] = array_slice($result['questions'], 0, $count);
        return $result;
    }

    /**
     * Extract SQLite-compatible CREATE TABLE statements from PDF text if present.
     */
    private static function extractCreateTables(string $text): array
    {
        $tables = [];
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*\((.*?)\)\s*;/is', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $name = $m[1];
                $body = preg_replace('/\s+/', ' ', trim($m[2]));
                $ddl = "CREATE TABLE {$name} ({$body});";
                $cols = [];
                foreach (explode(',', $body) as $part) {
                    $part = trim($part);
                    if ($part === '') {
                        continue;
                    }
                    if (preg_match('/^(PRIMARY|FOREIGN|UNIQUE|CHECK|CONSTRAINT)\b/i', $part)) {
                        continue;
                    }
                    if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s+([A-Za-z]+)/', $part, $cm)) {
                        $cols[] = ['name' => $cm[1], 'type' => strtoupper($cm[2])];
                    }
                }
                if (!empty($cols)) {
                    $tables[] = ['name' => $name, 'ddl' => $ddl, 'columns' => $cols];
                }
            }
        }
        return $tables;
    }

    private static function extractInsertStatements(string $text): array
    {
        $inserts = [];
        if (preg_match_all('/INSERT\s+INTO\s+[A-Za-z_][A-Za-z0-9_]*[^;]*;/is', $text, $matches)) {
            foreach ($matches[0] as $ins) {
                $inserts[] = preg_replace('/\s+/', ' ', trim($ins));
            }
        }
        return $inserts;
    }

    private static function buildQuestionsFromExtractedSchema(array $tables, array $inserts, string $fullText): array
    {
        $questions = [];
        $schemaSql = implode("\n", array_column($tables, 'ddl'));
        $baseFixture = implode("\n", $inserts);

        if ($baseFixture === '') {
            // Cannot auto-verify arbitrary extracted schema cleanly without valid INSERT fixtures
            return [];
        }

        // Verify the extracted schema + fixtures actually execute cleanly in SQLite
        $smoke = SqlSandbox::verifyAndComputeExpected($schemaSql, $baseFixture, 'SELECT 1;');
        if (!$smoke['ok']) {
            return [];
        }

        $primary = $tables[0];
        $tableName = $primary['name'];
        $cols = $primary['columns'];
        $colNames = array_column($cols, 'name');
        $excerpt = self::findMatchingExcerpt($fullText, [$tableName, 'CREATE TABLE']) ?? substr($primary['ddl'], 0, 220);

        // Q1: Count total rows (works on any non-empty extracted table)
        $questions[] = [
            'question_type' => 'query',
            'topic' => 'Aggregate Functions',
            'difficulty' => 'Easy',
            'prompt' => "Using the `{$tableName}` table from the uploaded material, write a SQL query to return the total number of rows.",
            'source_excerpt' => $excerpt,
            'points' => 5,
            'time_limit_seconds' => 180,
            'grading_criteria' => 'Must return a single row and single column equal to the row count in ' . $tableName . '. Column alias is flexible.',
            'schema_sql' => $schemaSql,
            'reference_sql' => "SELECT COUNT(*) AS total_rows FROM {$tableName};",
            'order_sensitive' => 0,
            'strict_column_names' => 0,
            'test_cases' => [
                [
                    'name' => 'PDF Schema Sample',
                    'description' => 'Fixtures extracted directly from the uploaded PDF.',
                    'fixture_sql' => $baseFixture,
                    'weight' => 1,
                    'is_hidden' => 0,
                ],
                [
                    'name' => 'Empty Table Check',
                    'description' => 'Checks query behavior with zero rows.',
                    'fixture_sql' => '-- No rows inserted',
                    'weight' => 1,
                    'is_hidden' => 1,
                ]
            ]
        ];

        // Q2: Select first two columns ordered if >= 2 columns exist
        if (count($colNames) >= 2) {
            $c1 = $colNames[0];
            $c2 = $colNames[1];
            $questions[] = [
                'question_type' => 'query',
                'topic' => 'SELECT & ORDER BY',
                'difficulty' => 'Easy',
                'prompt' => "From the `{$tableName}` table, select `{$c1}` and `{$c2}`, ordered by `{$c1}` ascending.",
                'source_excerpt' => $excerpt,
                'points' => 5,
                'time_limit_seconds' => 180,
                'grading_criteria' => 'Must return the two requested columns sorted ascending by ' . $c1 . '.',
                'schema_sql' => $schemaSql,
                'reference_sql' => "SELECT {$c1}, {$c2} FROM {$tableName} ORDER BY {$c1} ASC;",
                'order_sensitive' => 1,
                'strict_column_names' => 0,
                'test_cases' => [
                    [
                        'name' => 'PDF Schema Sample',
                        'description' => 'Fixtures extracted directly from the uploaded PDF.',
                        'fixture_sql' => $baseFixture,
                        'weight' => 2,
                        'is_hidden' => 0,
                    ]
                ]
            ];
        }

        // Q3: Distinct values on a text column if present
        $textCol = null;
        $numCol = null;
        foreach ($cols as $col) {
            if ($textCol === null && preg_match('/CHAR|TEXT|STR/i', $col['type'])) {
                $textCol = $col['name'];
            }
            if ($numCol === null && preg_match('/INT|REAL|NUM|DEC|FLOAT|DOUBLE/i', $col['type'])) {
                $numCol = $col['name'];
            }
        }
        if ($textCol !== null) {
            $questions[] = [
                'question_type' => 'query',
                'topic' => 'DISTINCT',
                'difficulty' => 'Easy',
                'prompt' => "Write a SQL query to retrieve all unique values of `{$textCol}` from `{$tableName}`, sorted alphabetically.",
                'source_excerpt' => $excerpt,
                'points' => 5,
                'time_limit_seconds' => 180,
                'grading_criteria' => 'Must eliminate duplicate values and sort ascending.',
                'schema_sql' => $schemaSql,
                'reference_sql' => "SELECT DISTINCT {$textCol} FROM {$tableName} ORDER BY {$textCol} ASC;",
                'order_sensitive' => 1,
                'strict_column_names' => 0,
                'test_cases' => [
                    [
                        'name' => 'PDF Schema Sample',
                        'description' => 'Fixtures extracted from PDF.',
                        'fixture_sql' => $baseFixture,
                        'weight' => 2,
                        'is_hidden' => 0,
                    ]
                ]
            ];
        }
        if ($textCol !== null && $numCol !== null) {
            $questions[] = [
                'question_type' => 'query',
                'topic' => 'GROUP BY & Aggregation',
                'difficulty' => 'Medium',
                'prompt' => "For each `{$textCol}` in `{$tableName}`, compute the sum of `{$numCol}`.",
                'source_excerpt' => $excerpt,
                'points' => 10,
                'time_limit_seconds' => 300,
                'grading_criteria' => 'Must group by ' . $textCol . ' and accurately aggregate ' . $numCol . '. Row order is flexible.',
                'schema_sql' => $schemaSql,
                'reference_sql' => "SELECT {$textCol}, SUM({$numCol}) AS total_{$numCol} FROM {$tableName} GROUP BY {$textCol};",
                'order_sensitive' => 0,
                'strict_column_names' => 0,
                'test_cases' => [
                    [
                        'name' => 'PDF Schema Sample',
                        'description' => 'Fixtures extracted from PDF.',
                        'fixture_sql' => $baseFixture,
                        'weight' => 2,
                        'is_hidden' => 0,
                    ]
                ]
            ];
        }

        return $questions;
    }

    private static function findMatchingExcerpt(string $text, array $keywords): ?string
    {
        $sentences = preg_split('/(?<=[\.\!\?\n])\s+/', $text);
        foreach ($keywords as $kw) {
            $kwLower = strtolower($kw);
            foreach ($sentences as $s) {
                $clean = trim(preg_replace('/\s+/', ' ', $s));
                if (strlen($clean) >= 15 && strpos(strtolower($clean), $kwLower) !== false) {
                    return strlen($clean) > 240 ? substr($clean, 0, 237) . '...' : $clean;
                }
            }
        }
        return null;
    }

    private static function conceptQuestionTemplates(): array
    {
        $empSchema = "CREATE TABLE departments (id INTEGER PRIMARY KEY, name TEXT NOT NULL);\n"
            . "CREATE TABLE employees (id INTEGER PRIMARY KEY, name TEXT NOT NULL, dept_id INTEGER, salary REAL NOT NULL, manager_id INTEGER, hired_year INTEGER, FOREIGN KEY (dept_id) REFERENCES departments(id));";
        $empFixture1 = "INSERT INTO departments VALUES (1, 'Engineering'), (2, 'Sales'), (3, 'HR');\n"
            . "INSERT INTO employees VALUES (1, 'Asha', 1, 95000, NULL, 2020), (2, 'Rohan', 1, 82000, 1, 2022), (3, 'Meera', 2, 68000, NULL, 2021), (4, 'Vikram', 2, 72000, 3, 2023), (5, 'Neha', 3, 60000, NULL, 2019);";
        $empFixture2 = "INSERT INTO departments VALUES (10, 'Platform'), (20, 'Finance'), (30, 'Design');\n"
            . "INSERT INTO employees VALUES (10, 'Kabir', 10, 110000, NULL, 2018), (11, 'Sana', 10, 90000, 10, 2021), (12, 'Dev', 10, 88000, 10, 2022), (13, 'Ira', 20, 75000, NULL, 2020), (14, 'Tara', 30, 75000, NULL, 2024);";

        $orderSchema = "CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, city TEXT);\n"
            . "CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, amount REAL NOT NULL, status TEXT NOT NULL, FOREIGN KEY (customer_id) REFERENCES customers(id));";
        $orderFixture1 = "INSERT INTO customers VALUES (1, 'Ananya', 'Mumbai'), (2, 'Karan', 'Delhi'), (3, 'Priya', 'Pune');\n"
            . "INSERT INTO orders VALUES (1, 1, 250, 'paid'), (2, 1, 150, 'paid'), (3, 2, 300, 'cancelled'), (4, 2, 500, 'paid');";
        $orderFixture2 = "INSERT INTO customers VALUES (1, 'Zoya', 'Bengaluru'), (2, 'Arjun', 'Chennai'), (3, 'Diya', 'Kochi');\n"
            . "INSERT INTO orders VALUES (1, 1, 100, 'paid'), (2, 3, 400, 'paid'), (3, 3, 250, 'paid'), (4, 1, 90, 'pending');";

        return [
            [
                'keywords' => ['where', 'filter', 'condition', 'comparison'],
                'prompt' => 'Return the names and salaries of all employees earning more than 70000, ordered by salary descending and then name ascending.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'WHERE & Filtering',
                    'difficulty' => 'Easy',
                    'prompt' => 'Return the names and salaries of all employees earning more than 70000, ordered by salary descending and then name ascending.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Must filter strictly greater than 70000 and sort by salary DESC, name ASC. Column aliases are flexible.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => 'SELECT name, salary FROM employees WHERE salary > 70000 ORDER BY salary DESC, name ASC;',
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Standard employees table.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Tie-breaking Hidden Test', 'description' => 'Tests tie-break ordering on equal salaries.', 'fixture_sql' => $empFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['inner join', 'left join', 'join', 'foreign key'],
                'prompt' => 'List each employee name along with their department name. Include only employees belonging to a matching department.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'JOINS',
                    'difficulty' => 'Easy',
                    'prompt' => 'List each employee name along with their department name. Include only employees belonging to a matching department.',
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => 'Must join employees to departments on dept_id = id. Any equivalent INNER JOIN or WHERE join passes; row order is flexible.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => 'SELECT e.name AS employee_name, d.name AS department_name FROM employees e INNER JOIN departments d ON e.dept_id = d.id;',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Employees & departments sample.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Alternate Departments', 'description' => 'Tests join key matching on new IDs.', 'fixture_sql' => $empFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['left join', 'outer join', 'no orders', 'is null', 'null'],
                'prompt' => 'Find the names of all customers who have never placed a paid order.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'LEFT JOIN / NULL Handling',
                    'difficulty' => 'Medium',
                    'prompt' => 'Find the names of all customers who have never placed a paid order.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => 'Must handle customers with zero orders and customers with only non-paid orders (NOT EXISTS, LEFT JOIN ... IS NULL, or NOT IN all pass).',
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "SELECT c.name FROM customers c WHERE NOT EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = c.id AND o.status = 'paid');",
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Includes cancelled order and customer with no orders.', 'fixture_sql' => $orderFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Pending & Missing Orders', 'description' => 'Tests pending status and missing orders.', 'fixture_sql' => $orderFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['group by', 'aggregate', 'sum(', 'count(', 'avg('],
                'prompt' => 'For each department name, show the department name and total salary paid to its employees.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'GROUP BY & Aggregation',
                    'difficulty' => 'Medium',
                    'prompt' => 'For each department name, show the department name and total salary paid to its employees.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => 'Must group by department and compute SUM(salary). Row order and aliases are flexible.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => 'SELECT d.name, SUM(e.salary) AS total_salary FROM departments d JOIN employees e ON e.dept_id = d.id GROUP BY d.id, d.name;',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Three departments with employees.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Alternate Salary Distribution', 'description' => 'Hidden dataset verifying GROUP BY sums.', 'fixture_sql' => $empFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['having', 'group by', 'paid'],
                'prompt' => 'Return customer names and their total paid order amount for customers whose total paid orders exceed 300.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'HAVING & Filtering Groups',
                    'difficulty' => 'Medium',
                    'prompt' => "Return customer names and their total paid order amount for customers whose total paid orders exceed 300.",
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => "Must filter status = 'paid' before aggregation and apply HAVING SUM(amount) > 300 (strictly greater). Equivalent CTE/subquery solutions pass.",
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "SELECT c.name, SUM(o.amount) AS total_paid FROM customers c JOIN orders o ON o.customer_id = c.id WHERE o.status = 'paid' GROUP BY c.id, c.name HAVING SUM(o.amount) > 300;",
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Includes cancelled order that must be excluded.', 'fixture_sql' => $orderFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Boundary Hidden Test', 'description' => 'Tests pending orders and > 300 threshold.', 'fixture_sql' => $orderFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['subquery', 'nested', 'average', 'avg('],
                'prompt' => 'Find the names and salaries of employees who earn strictly above the average salary of all employees.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'Subqueries',
                    'difficulty' => 'Medium',
                    'prompt' => 'Find the names and salaries of employees who earn strictly above the average salary of all employees.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => 'Must dynamically compare each salary against AVG(salary) (subquery or CTE). Hardcoded constants fail hidden test cases.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => 'SELECT name, salary FROM employees WHERE salary > (SELECT AVG(salary) FROM employees);',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Standard employees dataset.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Alternate Salaries', 'description' => 'Prevents hardcoded averages.', 'fixture_sql' => "INSERT INTO departments VALUES (1, 'Eng'), (2, 'Ops'); INSERT INTO employees VALUES (1, 'Kabir', 1, 110000, NULL, 2018), (2, 'Sana', 1, 90000, 1, 2021), (3, 'Dev', 1, 86000, 1, 2022), (4, 'Ira', 2, 80000, NULL, 2020), (5, 'Tara', 2, 64000, NULL, 2024);", 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['distinct', 'unique', 'duplicate', 'order by'],
                'prompt' => 'Return all distinct cities of customers who have placed at least one paid order, ordered alphabetically.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'DISTINCT & ORDER BY',
                    'difficulty' => 'Easy',
                    'prompt' => 'Return all distinct cities of customers who have placed at least one paid order, ordered alphabetically.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Must return unique city values with paid orders sorted ascending.',
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "SELECT DISTINCT c.city FROM customers c JOIN orders o ON o.customer_id = c.id WHERE o.status = 'paid' ORDER BY c.city ASC;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Two cities with paid orders.', 'fixture_sql' => $orderFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Dataset', 'description' => 'Checks duplicate elimination & order.', 'fixture_sql' => $orderFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['self join', 'manager', 'hierarchy', 'correlated'],
                'prompt' => 'Find the name of each employee who earns strictly more than their manager.',
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'Self Join',
                    'difficulty' => 'Hard',
                    'prompt' => 'Find the name of each employee who earns strictly more than their manager.',
                    'points' => 15,
                    'time_limit_seconds' => 420,
                    'grading_criteria' => 'Must compare employee.salary against manager.salary via self-join or subquery.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => 'SELECT e.name FROM employees e JOIN employees m ON e.manager_id = m.id WHERE e.salary > m.salary;',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'No employee out-earns their manager.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Out-Earning Case', 'description' => 'Employee earns more than assigned manager.', 'fixture_sql' => "INSERT INTO departments VALUES (1, 'Eng'); INSERT INTO employees VALUES (1, 'Lead', 1, 90000, NULL, 2020), (2, 'Dev', 1, 105000, 1, 2022), (3, 'Junior', 1, 70000, 1, 2023);", 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
        ];
    }

    private static function theoryQuestionTemplates(): array
    {
        return [
            [
                'keywords' => ['normaliz', '1nf', '2nf', '3nf', 'bcnf'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'Normalization',
                    'difficulty' => 'Medium',
                    'prompt' => 'Explain the purpose of database normalization and briefly distinguish between 2NF and 3NF based on your course material.',
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => 'Full credit awarded for mentioning redundancy reduction, partial dependency (2NF), transitive dependency (3NF), and primary key dependency.',
                    'rubric_keywords' => ['redundancy', 'partial', 'transitive', 'dependency'],
                ]
            ],
            [
                'keywords' => ['acid', 'atomicity', 'consistency', 'isolation', 'durability', 'transaction'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'Transactions & ACID',
                    'difficulty' => 'Easy',
                    'prompt' => 'Name and briefly describe the four ACID properties of a relational database transaction.',
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => 'Awards proportional credit for clearly explaining Atomicity, Consistency, Isolation, and Durability.',
                    'rubric_keywords' => ['atomicity', 'consistency', 'isolation', 'durability'],
                ]
            ],
            [
                'keywords' => ['index', 'b-tree', 'performance'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'Indexing',
                    'difficulty' => 'Easy',
                    'prompt' => 'What is a database index, how does it improve read performance, and what trade-off does it introduce on writes?',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks for lookup/search speedup, storage overhead, and slower insert/update/delete writes.',
                    'rubric_keywords' => ['lookup', 'storage', 'insert', 'update'],
                ]
            ],
            [
                'keywords' => ['primary key', 'foreign key', 'referential integrity'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'Keys & Constraints',
                    'difficulty' => 'Easy',
                    'prompt' => 'Distinguish between a primary key and a foreign key and explain how referential integrity is maintained.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks for unique identifier, non-null constraint, referencing parent table, and referential integrity.',
                    'rubric_keywords' => ['unique', 'null', 'reference', 'integrity'],
                ]
            ],
        ];
    }
}
