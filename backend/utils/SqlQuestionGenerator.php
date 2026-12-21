<?php
/**
 * SQL Practice Question Generator
 *
 * Generates SQL draft questions grounded in extracted PDF text.
 * - Uses Gemini REST API when GEMINI_API_KEY is configured in environment.
 * - Uses OpenAI REST API when OPENAI_API_KEY is configured in environment.
 * - Otherwise uses a deterministic PDF-grounded generator that parses SQL
 *   schemas/fixtures (including Oracle-style types) and SQL/CRUD/database
 *   concepts directly from the extracted PDF text.
 *
 * Supports variation seeds and excluded prompts so "Regenerate All" and
 * single-question "Regenerate" produce genuinely different verified drafts.
 * Every generated executable SQL question has its reference solution executed
 * inside SqlSandbox before being returned.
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
        string $setTitle = 'SQL Practice',
        array $excludePrompts = [],
        ?int $variationSeed = null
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

        if ($variationSeed === null) {
            try {
                $variationSeed = random_int(1, 1000000);
            } catch (Throwable $e) {
                $variationSeed = (int) (microtime(true) * 1000) & 0x7FFFFFFF;
            }
        }

        $geminiKey = getenv('GEMINI_API_KEY') ?: '';
        $openaiKey = getenv('OPENAI_API_KEY') ?: '';

        if (strpos($trimmed, 'TOPIC:') === 0) {
            $topicText = trim(substr($trimmed, 6));
            return self::generateFromTopic($topicText, $count, $semester, 'Mixed', $setTitle, $excludePrompts, $variationSeed);
        }

        if ($geminiKey !== '') {
            return self::generateWithGemini($trimmed, $count, $semester, $setTitle, $geminiKey, $excludePrompts, $variationSeed);
        }

        if ($openaiKey !== '') {
            return self::generateWithOpenAI($trimmed, $count, $semester, $setTitle, $openaiKey, $excludePrompts, $variationSeed);
        }

        return self::generateGroundedHeuristic($trimmed, $count, $excludePrompts, $variationSeed);
    }

    /**
     * Generate draft SQL questions directly from a teacher-supplied topic.
     * Uses Gemini/OpenAI when configured, or ranks verified SQL templates by topic.
     *
     * @return array{ok: bool, mode: string, questions: array, error: ?string}
     */
    public static function generateFromTopic(
        string $topic,
        int $count = 5,
        int $semester = 1,
        string $difficulty = 'Mixed',
        string $setTitle = 'SQL Practice',
        array $excludePrompts = [],
        ?int $variationSeed = null
    ): array {
        $topic = trim(preg_replace('/\s+/', ' ', $topic));
        $count = max(1, min(12, $count));
        $difficulty = in_array($difficulty, ['Mixed', 'Easy', 'Medium', 'Hard'], true) ? $difficulty : 'Mixed';

        if (strlen($topic) < 2) {
            return [
                'ok' => false,
                'mode' => 'none',
                'questions' => [],
                'error' => 'Please enter a valid SQL topic (at least 2 characters).'
            ];
        }

        if ($variationSeed === null) {
            try {
                $variationSeed = random_int(1, 1000000);
            } catch (Throwable $e) {
                $variationSeed = (int) (microtime(true) * 1000) & 0x7FFFFFFF;
            }
        }

        $geminiKey = getenv('GEMINI_API_KEY') ?: '';
        $openaiKey = getenv('OPENAI_API_KEY') ?: '';
        $prompt = self::buildTopicLlmPrompt($topic, $count, $semester, $difficulty, $setTitle, $excludePrompts, $variationSeed);

        if ($geminiKey !== '') {
            $model = getenv('GEMINI_MODEL') ?: 'gemini-2.5-flash';
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent?key=' . urlencode($geminiKey);
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'temperature' => empty($excludePrompts) ? 0.4 : 0.75,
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

        if ($openaiKey !== '') {
            $model = getenv('OPENAI_MODEL') ?: 'gpt-4o-mini';
            $payload = [
                'model' => $model,
                'temperature' => empty($excludePrompts) ? 0.4 : 0.75,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Return valid JSON only matching the requested schema.'],
                    ['role' => 'user', 'content' => $prompt],
                ]
            ];
            $resp = self::httpPostJson(
                'https://api.openai.com/v1/chat/completions',
                $payload,
                ['Authorization: Bearer ' . $openaiKey]
            );
            if (!$resp['ok']) {
                return ['ok' => false, 'mode' => 'openai', 'questions' => [], 'error' => 'OpenAI generation failed: ' . $resp['error']];
            }
            $body = json_decode($resp['body'], true);
            $rawText = $body['choices'][0]['message']['content'] ?? '';
            return self::parseAndVerifyLlmJson($rawText, 'openai');
        }

        return self::generateTopicHeuristic($topic, $count, $difficulty, $excludePrompts, $variationSeed);
    }

    private static function buildTopicLlmPrompt(
        string $topic,
        int $count,
        int $semester,
        string $difficulty,
        string $setTitle,
        array $excludePrompts = [],
        int $variationSeed = 1
    ): string {
        $avoidSection = '';
        if (!empty($excludePrompts)) {
            $lines = array_map(fn($p) => '- ' . substr(trim((string) $p), 0, 200), array_slice($excludePrompts, 0, 12));
            $avoidSection = "\nREGENERATION REQUIREMENT (variation seed {$variationSeed}):\nDo NOT repeat or closely paraphrase any of these prompts:\n" . implode("\n", $lines) . "\n";
        }
        $diffNote = $difficulty === 'Mixed'
            ? 'Include a progressive mix of Easy and Medium (plus optional Hard) questions.'
            : "Set every question's difficulty to \"{$difficulty}\".";

        return <<<PROMPT
You are a database systems instructor creating SQL practice questions for Semester {$semester} ("{$setTitle}") on the topic: "{$topic}".
Generate exactly {$count} simple, clean, beginner-friendly SQL practice questions focused directly on "{$topic}".
{$diffNote}
{$avoidSection}
Return ONLY a JSON object with a single top-level key "questions" containing an array of question objects.

Each question object must match this schema:
- "question_type": "query" (for SELECT/WITH), "dml" (for INSERT/UPDATE/DELETE), or "short_answer" (only if the topic is purely conceptual theory)
- "topic": concise subtopic name
- "difficulty": "Easy" | "Medium" | "Hard"
- "prompt": short, clear student-facing question statement
- "source_excerpt": "Topic: {$topic}"
- "points": number (5, 10, or 15)
- "time_limit_seconds": integer (180 to 420)
- "grading_criteria": short one-sentence criteria
- "order_sensitive": boolean (true only when the prompt specifies an ORDER BY requirement)
- "strict_column_names": boolean (false unless specific aliases are explicitly required)

For "query" questions (simple, valid SQLite 3 syntax only!):
- "schema_sql": clean CREATE TABLE statements
- "reference_sql": simple, easy-to-read single SELECT or WITH query
- "test_cases": array of at least 2 objects (1 visible sample with "is_hidden": false, weight 1; 1 hidden edge-case test with "is_hidden": true, weight 2), each with "name", "description", "fixture_sql", "weight", "is_hidden".

For "dml" questions (SQLite 3 syntax only):
- "schema_sql": clean CREATE TABLE statements
- "reference_sql": simple INSERT, UPDATE, or DELETE statement
- "test_cases": array of at least 2 objects, each with "fixture_sql", "verify_sql" (SELECT verifying resulting rows), "weight", "is_hidden".

For "short_answer" questions:
- "rubric_keywords": array of 3-5 key terms.

If the topic is completely unrelated to SQL or databases, return {"error": "Topic is not related to SQL or databases."}.
PROMPT;
    }

    private static function generateTopicHeuristic(
        string $topic,
        int $count,
        string $difficulty,
        array $excludePrompts,
        int $variationSeed
    ): array {
        $topicLower = strtolower($topic);
        $topicWords = array_values(array_filter(preg_split('/[^a-z0-9]+/', $topicLower), fn($w) => strlen($w) >= 2));

        $isBroadSql = (strpos($topicLower, 'sql') !== false || strpos($topicLower, 'database') !== false || strpos($topicLower, 'dbms') !== false || strpos($topicLower, 'rdbms') !== false || strpos($topicLower, 'query') !== false || strpos($topicLower, 'basics') !== false);

        $allPool = [];
        foreach (self::conceptQuestionTemplates($variationSeed) as $tpl) {
            $q = $tpl['question'];
            $q['source_excerpt'] = "Topic: {$topic}";
            $allPool[] = ['q' => $q, 'kw' => $tpl['keywords']];
        }
        foreach (self::theoryQuestionTemplates() as $tpl) {
            $q = $tpl['question'];
            $q['source_excerpt'] = "Topic: {$topic}";
            $allPool[] = ['q' => $q, 'kw' => $tpl['keywords']];
        }

        $scored = [];
        $anySpecificMatch = false;
        foreach ($allPool as $item) {
            $q = $item['q'];
            $haystack = strtolower($q['topic'] . ' ' . $q['prompt'] . ' ' . implode(' ', $item['kw']));
            $score = 0;

            if (strpos($topicLower, 'crud') !== false || strpos($topicLower, 'curd') !== false) {
                if (in_array($q['question_type'], ['dml', 'ddl'], true) || strpos(strtolower($q['topic']), 'filtering') !== false) {
                    $score += 6;
                }
            }
            if (strpos(strtolower($q['topic']), $topicLower) !== false || strpos($topicLower, strtolower($q['topic'])) !== false) {
                $score += 8;
            }
            foreach ($topicWords as $w) {
                if (in_array($w, ['sql', 'and', 'the', 'for', 'with', 'using', 'practice', 'questions', 'basics'], true)) {
                    continue;
                }
                if (strpos(strtolower($q['topic']), $w) !== false) {
                    $score += 4;
                } elseif (strpos($haystack, $w) !== false) {
                    $score += 2;
                }
            }

            if ($score > 0) {
                $anySpecificMatch = true;
            }
            if ($difficulty !== 'Mixed' && $q['difficulty'] === $difficulty) {
                $score += 1;
            }

            $scored[] = ['score' => $score, 'q' => $q];
        }

        if (!$anySpecificMatch && !$isBroadSql) {
            return [
                'ok' => false,
                'mode' => 'topic_heuristic',
                'questions' => [],
                'error' => "Topic \"{$topic}\" did not match built-in SQL templates. Try a SQL topic such as Joins, GROUP BY, HAVING, Subqueries, CRUD, INSERT/UPDATE/DELETE, WHERE, Constraints, Normalization, or ACID — or set GEMINI_API_KEY / OPENAI_API_KEY on the server for full AI topic generation."
            ];
        }

        $matchedCandidates = array_map(fn($x) => $x['q'], array_values(array_filter($scored, fn($x) => $x['score'] > 0)));
        if (count($matchedCandidates) < $count) {
            // Fill remaining slots from the broader SQL pool (preferring requested difficulty)
            $rest = array_values(array_filter($scored, fn($x) => $x['score'] === 0));
            $rest = self::seededShuffle($rest, $variationSeed + 31);
            if ($difficulty !== 'Mixed') {
                usort($rest, fn($a, $b) => ($b['q']['difficulty'] === $difficulty ? 1 : 0) <=> ($a['q']['difficulty'] === $difficulty ? 1 : 0));
            }
            foreach ($rest as $r) {
                $matchedCandidates[] = $r['q'];
            }
        }

        // Verify in SqlSandbox before choosing fresh vs excluded
        $verified = self::verifyCandidates($matchedCandidates, 'topic_heuristic');
        if (!$verified['ok']) {
            return $verified;
        }

        $excludedNorms = array_map([self::class, 'normalizePrompt'], $excludePrompts);
        $fresh = [];
        $seen = [];
        foreach ($verified['questions'] as $q) {
            if (in_array(self::normalizePrompt($q['prompt']), $excludedNorms, true)) {
                $seen[] = $q;
            } else {
                $fresh[] = $q;
            }
        }

        // Keep top topic relevance while shuffling ties with variationSeed
        $topCount = min(count($fresh), max($count, 6));
        $freshTop = self::seededShuffle(array_slice($fresh, 0, $topCount), $variationSeed);
        $freshRest = self::seededShuffle(array_slice($fresh, $topCount), $variationSeed + 17);
        $seen = self::seededShuffle($seen, $variationSeed + 97);

        $ordered = array_merge($freshTop, $freshRest, $seen);
        $verified['questions'] = array_slice($ordered, 0, $count);
        return $verified;
    }

    /**
     * Regenerate a single draft question grounded in the PDF text, excluding the
     * current prompt and sibling prompts whenever alternatives exist.
     */
    public static function regenerateOne(
        string $extractedText,
        array $existingQuestion,
        array $otherPrompts,
        int $semester = 1,
        string $setTitle = 'SQL Practice',
        ?int $variationSeed = null
    ): array {
        $existingPrompt = (string) ($existingQuestion['prompt'] ?? '');
        $excludePrompts = array_values(array_filter(array_merge([$existingPrompt], $otherPrompts), fn($p) => trim((string) $p) !== ''));

        $result = self::generateFromText($extractedText, 12, $semester, $setTitle, $excludePrompts, $variationSeed);
        if (!$result['ok'] || empty($result['questions'])) {
            return [
                'ok' => false,
                'mode' => $result['mode'] ?? 'none',
                'question' => null,
                'error' => $result['error'] ?? 'Failed to regenerate question.'
            ];
        }

        $existingNorm = self::normalizePrompt($existingPrompt);
        $otherNorms = array_map([self::class, 'normalizePrompt'], $otherPrompts);
        $targetTopic = strtolower(trim((string) ($existingQuestion['topic'] ?? '')));

        // 1. Prefer a fresh verified candidate not in existing or siblings with same topic
        foreach ($result['questions'] as $q) {
            $pNorm = self::normalizePrompt($q['prompt']);
            if ($pNorm !== $existingNorm && !in_array($pNorm, $otherNorms, true)) {
                if ($targetTopic !== '' && strtolower(trim($q['topic'])) === $targetTopic) {
                    return ['ok' => true, 'mode' => $result['mode'], 'question' => $q, 'error' => null];
                }
            }
        }

        // 2. Otherwise any fresh verified candidate distinct from existing and siblings
        foreach ($result['questions'] as $q) {
            $pNorm = self::normalizePrompt($q['prompt']);
            if ($pNorm !== $existingNorm && !in_array($pNorm, $otherNorms, true)) {
                return ['ok' => true, 'mode' => $result['mode'], 'question' => $q, 'error' => null];
            }
        }

        // 3. Fallback: anything differing from current prompt
        foreach ($result['questions'] as $q) {
            if (self::normalizePrompt($q['prompt']) !== $existingNorm) {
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
     * Drops invalid executable SQL questions; returns an error if zero valid questions remain.
     */
    public static function verifyCandidates(array $candidates, string $mode): array
    {
        $verified = [];
        $errors = [];

        foreach ($candidates as $idx => $raw) {
            $qType = in_array($raw['question_type'] ?? 'query', ['query', 'dml', 'ddl', 'mcq', 'short_answer'], true)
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

            if (in_array($qType, ['query', 'dml', 'ddl'], true)) {
                $schemaSql = trim((string) ($raw['schema_sql'] ?? ''));
                $referenceSql = trim((string) ($raw['reference_sql'] ?? ''));
                $testCases = is_array($raw['test_cases'] ?? null) ? $raw['test_cases'] : [];
                $orderSensitive = !empty($raw['order_sensitive']) ? 1 : 0;
                $strictCols = !empty($raw['strict_column_names']) ? 1 : 0;
                $allowMutations = in_array($qType, ['dml', 'ddl'], true);

                if ($schemaSql === '' || $referenceSql === '' || empty($testCases)) {
                    $errors[] = "SQL question #{$idx} missing schema, reference solution, or test cases.";
                    continue;
                }

                $verifiedTestCases = [];
                $tcFailed = false;
                foreach ($testCases as $tIdx => $tc) {
                    $fixtureSql = trim((string) ($tc['fixture_sql'] ?? ''));
                    $verifySql = isset($tc['verify_sql']) && trim((string) $tc['verify_sql']) !== '' ? trim((string) $tc['verify_sql']) : null;
                    if ($fixtureSql === '' && !$allowMutations) {
                        $tcFailed = true;
                        $errors[] = "Question #{$idx} test case #{$tIdx} missing fixture SQL.";
                        break;
                    }
                    if ($allowMutations && $verifySql === null) {
                        $tcFailed = true;
                        $errors[] = "DML/DDL question #{$idx} test case #{$tIdx} missing verify_sql.";
                        break;
                    }
                    $run = SqlSandbox::verifyAndComputeExpected($schemaSql, $fixtureSql, $referenceSql, $verifySql, $allowMutations);
                    if (!$run['ok']) {
                        $tcFailed = true;
                        $errors[] = "Question #{$idx} reference SQL failed verification: " . $run['error'];
                        break;
                    }
                    $verifiedTestCases[] = [
                        'name' => trim((string) ($tc['name'] ?? ($tIdx === 0 ? 'Sample Test' : 'Hidden Test ' . $tIdx))),
                        'description' => trim((string) ($tc['description'] ?? '')),
                        'fixture_sql' => $fixtureSql,
                        'verify_sql' => $verifySql,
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
                    'question_type' => $qType,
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

    private static function buildLlmPrompt(
        string $text,
        int $count,
        int $semester,
        string $setTitle,
        array $excludePrompts = [],
        int $variationSeed = 1
    ): string {
        $context = substr($text, 0, self::MAX_PDF_CONTEXT_CHARS);
        $avoidSection = '';
        if (!empty($excludePrompts)) {
            $lines = array_map(fn($p) => '- ' . substr(trim((string) $p), 0, 200), array_slice($excludePrompts, 0, 12));
            $avoidSection = "\nREGENERATION REQUIREMENT (variation seed {$variationSeed}):\nDo NOT repeat or closely paraphrase any of these previously generated prompts. Produce genuinely new questions from the PDF:\n" . implode("\n", $lines) . "\n";
        }

        return <<<PROMPT
You are a database systems instructor creating SQL practice questions for Semester {$semester} ("{$setTitle}").
Generate exactly {$count} SQL practice questions strictly grounded in the course PDF text below.
{$avoidSection}
Return ONLY a JSON object with a single top-level key "questions" containing an array of question objects.

Each question object must match this schema:
- "question_type": "query" (for SELECT/WITH), "dml" (for INSERT/UPDATE/DELETE), or "short_answer" (for conceptual theory)
- "topic": short topic name from the PDF (e.g. "Joins", "GROUP BY", "INSERT & DEFAULT", "UPDATE", "DELETE")
- "difficulty": "Easy" | "Medium" | "Hard"
- "prompt": clear student-facing question statement
- "source_excerpt": short verbatim snippet from the PDF that grounds this question (<= 240 chars)
- "points": number (5, 10, or 15)
- "time_limit_seconds": integer (180 to 480)
- "grading_criteria": concise rubric criteria
- "order_sensitive": boolean (true only when the prompt specifies an ORDER BY requirement)
- "strict_column_names": boolean (false unless specific column aliases are required)

For "query" questions (must use valid SQLite 3 syntax, simple and beginner-friendly SQL!):
- "schema_sql": CREATE TABLE statements
- "reference_sql": single read-only SELECT or WITH query solving the prompt cleanly
- "test_cases": array of at least 2 objects (1 visible sample with "is_hidden": false, weight 1; 1 hidden edge-case test with "is_hidden": true, weight 2), each with "name", "description", "fixture_sql", "weight", "is_hidden".

For "dml" questions (SQLite 3 syntax only):
- "schema_sql": CREATE TABLE statements
- "reference_sql": INSERT, UPDATE, or DELETE statement(s)
- "test_cases": array of at least 2 objects, each with "fixture_sql", "verify_sql" (a SELECT query verifying resulting rows), "weight", "is_hidden".

For "short_answer" questions:
- "rubric_keywords": array of 3-6 key terms/concepts grounded in the PDF expected in a strong answer.

If the PDF contains no SQL or database content, return {"error": "PDF does not contain SQL or database material."}.

PDF TEXT:
{$context}
PROMPT;
    }

    private static function generateWithGemini(
        string $text,
        int $count,
        int $semester,
        string $setTitle,
        string $apiKey,
        array $excludePrompts = [],
        int $variationSeed = 1
    ): array {
        $model = getenv('GEMINI_MODEL') ?: 'gemini-2.5-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent?key=' . urlencode($apiKey);
        $payload = [
            'contents' => [
                ['parts' => [['text' => self::buildLlmPrompt($text, $count, $semester, $setTitle, $excludePrompts, $variationSeed)]]]
            ],
            'generationConfig' => [
                'temperature' => empty($excludePrompts) ? 0.35 : 0.7,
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

    private static function generateWithOpenAI(
        string $text,
        int $count,
        int $semester,
        string $setTitle,
        string $apiKey,
        array $excludePrompts = [],
        int $variationSeed = 1
    ): array {
        $model = getenv('OPENAI_MODEL') ?: 'gpt-4o-mini';
        $payload = [
            'model' => $model,
            'temperature' => empty($excludePrompts) ? 0.35 : 0.7,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => 'Return valid JSON only matching the requested schema.'],
                ['role' => 'user', 'content' => self::buildLlmPrompt($text, $count, $semester, $setTitle, $excludePrompts, $variationSeed)],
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

    private static function normalizePrompt(string $prompt): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $prompt)));
    }

    /**
     * Deterministic Fisher-Yates shuffle using a local LCG (avoids mutating global RNG state).
     */
    private static function seededShuffle(array $items, int $seed): array
    {
        $n = count($items);
        if ($n <= 1) {
            return $items;
        }
        $state = ($seed & 0x7FFFFFFF) ?: 1337;
        for ($i = $n - 1; $i > 0; $i--) {
            $state = (int) (($state * 1103515245 + 12345) & 0x7FFFFFFF);
            $j = $state % ($i + 1);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }
        return $items;
    }

    /**
     * Deterministic PDF-grounded generator used when no LLM API key is configured.
     * Collects ALL matching candidates (embedded schemas + CRUD/DML + SELECT queries
     * + conceptual theory), prioritizes prompts NOT in $excludePrompts, and shuffles
     * deterministically with $variationSeed so regeneration yields fresh questions.
     */
    private static function generateGroundedHeuristic(
        string $text,
        int $count,
        array $excludePrompts = [],
        int $variationSeed = 1
    ): array {
        $candidates = [];
        $lower = strtolower($text);

        // 1. Check whether the PDF actually discusses SQL / databases
        $sqlSignals = [
            'select', 'insert', 'update', 'delete', 'crud', 'join', 'group by',
            'having', 'order by', 'subquery', 'sql', 'database', 'table',
            'primary key', 'foreign key', 'normaliz', 'schema', 'query',
            'aggregate', 'count(', 'sum(', 'avg(', 'distinct', 'index',
            'transaction', 'acid', 'create table', 'alter table', 'default',
            'check', 'constraint', 'union', 'relational', 'rdbms', 'view',
            'null', 'truncate', 'drop table', 'varchar', 'oracle'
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

        $seenPrompts = [];
        $pushCandidate = function (array $q) use (&$candidates, &$seenPrompts) {
            $norm = self::normalizePrompt($q['prompt'] ?? '');
            if ($norm === '' || isset($seenPrompts[$norm])) {
                return;
            }
            $seenPrompts[$norm] = true;
            $candidates[] = $q;
        };

        // 2. Try extracting embedded CREATE TABLE schemas (including Oracle syntax) directly from PDF
        $extractedTables = self::extractCreateTables($text);
        $extractedInserts = self::extractInsertStatements($text);
        if (!empty($extractedTables)) {
            foreach (self::buildQuestionsFromExtractedSchema($extractedTables, $extractedInserts, $text) as $q) {
                $pushCandidate($q);
            }
        }

        // 3. Collect ALL concept-grounded SQL/CRUD templates matched in the PDF
        foreach (self::conceptQuestionTemplates($variationSeed) as $tpl) {
            $excerpt = self::findMatchingExcerpt($text, $tpl['keywords'], !empty($tpl['strict_sql_match']));
            if ($excerpt === null) {
                continue;
            }
            $q = $tpl['question'];
            $q['source_excerpt'] = $excerpt;
            $pushCandidate($q);
        }

        // 4. Collect ALL matching conceptual short-answer templates
        foreach (self::theoryQuestionTemplates() as $tpl) {
            $excerpt = self::findMatchingExcerpt($text, $tpl['keywords'], false);
            if ($excerpt === null) {
                continue;
            }
            $q = $tpl['question'];
            $q['source_excerpt'] = $excerpt;
            $pushCandidate($q);
        }

        // 5. Verify EVERY candidate in SqlSandbox first before partitioning fresh vs excluded
        $verified = self::verifyCandidates($candidates, 'grounded_heuristic');
        if (!$verified['ok']) {
            return $verified;
        }

        $excludedNorms = array_map([self::class, 'normalizePrompt'], $excludePrompts);
        $fresh = [];
        $previouslyShown = [];

        foreach ($verified['questions'] as $q) {
            if (in_array(self::normalizePrompt($q['prompt']), $excludedNorms, true)) {
                $previouslyShown[] = $q;
            } else {
                $fresh[] = $q;
            }
        }

        // Shuffle deterministically with $variationSeed and ALWAYS prefer fresh prompts first
        $fresh = self::seededShuffle($fresh, $variationSeed);
        $previouslyShown = self::seededShuffle($previouslyShown, $variationSeed + 97);

        // Keep executable SQL questions ahead of pure theory when we have plenty of fresh ones,
        // while still shuffling within each bucket so every regeneration feels genuinely varied.
        $freshSql = array_values(array_filter($fresh, fn($q) => in_array($q['question_type'], ['query', 'dml', 'ddl'], true)));
        $freshTheory = array_values(array_filter($fresh, fn($q) => !in_array($q['question_type'], ['query', 'dml', 'ddl'], true)));
        $ordered = array_merge($freshSql, $freshTheory, $previouslyShown);

        $verified['questions'] = array_slice($ordered, 0, $count);
        return $verified;
    }

    /**
     * Normalize common Oracle / MySQL column types to SQLite 3 compatible DDL.
     */
    private static function normalizeDdlForSqlite(string $body): string
    {
        $ddl = preg_replace('/\bVARCHAR2\s*\(\s*\d+\s*\)/i', 'TEXT', $body);
        $ddl = preg_replace('/\bNVARCHAR2\s*\(\s*\d+\s*\)/i', 'TEXT', $ddl);
        $ddl = preg_replace('/\bVARCHAR\s*\(\s*\d+\s*\)/i', 'TEXT', $ddl);
        $ddl = preg_replace('/\bCHAR\s*\(\s*\d+\s*\)/i', 'TEXT', $ddl);
        $ddl = preg_replace('/\bNUMBER\s*\(\s*\d+\s*,\s*\d+\s*\)/i', 'REAL', $ddl);
        $ddl = preg_replace('/\bNUMBER\s*\(\s*\d+\s*\)/i', 'INTEGER', $ddl);
        $ddl = preg_replace('/\bNUMBER\b/i', 'REAL', $ddl);
        $ddl = preg_replace('/\bSYSDATE\b/i', "CURRENT_DATE", $ddl);
        $ddl = preg_replace('/\bENABLE\b/i', '', $ddl);
        return trim(preg_replace('/\s+/', ' ', $ddl));
    }

    /**
     * Extract SQLite-compatible CREATE TABLE statements from PDF text if present.
     */
    private static function extractCreateTables(string $text): array
    {
        $tables = [];
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*\(([^;]+?)\)\s*;?/is', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $name = $m[1];
                $rawBody = self::normalizeDdlForSqlite($m[2]);
                // Trim trailing unbalanced parenthesis noise from line wraps
                $ddl = "CREATE TABLE {$name} ({$rawBody});";
                $cols = [];
                foreach (explode(',', $rawBody) as $part) {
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
                $clean = preg_replace('/\bSYSDATE\b/i', "CURRENT_DATE", $ins);
                $inserts[] = preg_replace('/\s+/', ' ', trim($clean));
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
            return [];
        }

        $smoke = SqlSandbox::verifyAndComputeExpected($schemaSql, $baseFixture, 'SELECT 1;');
        if (!$smoke['ok']) {
            return [];
        }

        $primary = $tables[0];
        $tableName = $primary['name'];
        $cols = $primary['columns'];
        $colNames = array_column($cols, 'name');
        $excerpt = self::findMatchingExcerpt($fullText, [$tableName, 'CREATE TABLE'], false) ?? substr($primary['ddl'], 0, 220);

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
                ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted directly from the uploaded PDF.', 'fixture_sql' => $baseFixture, 'weight' => 1, 'is_hidden' => 0],
                ['name' => 'Empty Table Check', 'description' => 'Checks query behavior with zero rows.', 'fixture_sql' => '-- No rows inserted', 'weight' => 1, 'is_hidden' => 1],
            ]
        ];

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
                    ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted directly from the uploaded PDF.', 'fixture_sql' => $baseFixture, 'weight' => 2, 'is_hidden' => 0],
                ]
            ];
            $questions[] = [
                'question_type' => 'query',
                'topic' => 'SELECT & ORDER BY',
                'difficulty' => 'Easy',
                'prompt' => "From the `{$tableName}` table, select `{$c1}` and `{$c2}`, ordered by `{$c1}` descending.",
                'source_excerpt' => $excerpt,
                'points' => 5,
                'time_limit_seconds' => 180,
                'grading_criteria' => 'Must return the two requested columns sorted descending by ' . $c1 . '.',
                'schema_sql' => $schemaSql,
                'reference_sql' => "SELECT {$c1}, {$c2} FROM {$tableName} ORDER BY {$c1} DESC;",
                'order_sensitive' => 1,
                'strict_column_names' => 0,
                'test_cases' => [
                    ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted directly from the uploaded PDF.', 'fixture_sql' => $baseFixture, 'weight' => 2, 'is_hidden' => 0],
                ]
            ];
        }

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
                    ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted from PDF.', 'fixture_sql' => $baseFixture, 'weight' => 2, 'is_hidden' => 0],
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
                    ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted from PDF.', 'fixture_sql' => $baseFixture, 'weight' => 2, 'is_hidden' => 0],
                ]
            ];
            $questions[] = [
                'question_type' => 'query',
                'topic' => 'Aggregate Functions',
                'difficulty' => 'Medium',
                'prompt' => "For each `{$textCol}` in `{$tableName}`, compute the average of `{$numCol}`.",
                'source_excerpt' => $excerpt,
                'points' => 10,
                'time_limit_seconds' => 300,
                'grading_criteria' => 'Must group by ' . $textCol . ' and compute AVG(' . $numCol . ').',
                'schema_sql' => $schemaSql,
                'reference_sql' => "SELECT {$textCol}, AVG({$numCol}) AS avg_{$numCol} FROM {$tableName} GROUP BY {$textCol};",
                'order_sensitive' => 0,
                'strict_column_names' => 0,
                'test_cases' => [
                    ['name' => 'PDF Schema Sample', 'description' => 'Fixtures extracted from PDF.', 'fixture_sql' => $baseFixture, 'weight' => 2, 'is_hidden' => 0],
                ]
            ];
        }

        return $questions;
    }

    /**
     * Find the highest-scoring sentence/excerpt matching the given keywords.
     * When $strictSqlMatch is true, rejects generic English prose matches like
     * "Where status is (default)" unless SQL syntax context is present.
     */
    private static function findMatchingExcerpt(string $text, array $keywords, bool $strictSqlMatch = false): ?string
    {
        $sentences = preg_split('/(?<=[\.\!\?\n])\s+/', $text);
        $bestScore = 0;
        $bestExcerpt = null;

        foreach ($sentences as $s) {
            $clean = trim(preg_replace('/\s+/', ' ', $s));
            if (strlen($clean) < 12) {
                continue;
            }
            $sLower = strtolower($clean);
            $score = 0;
            foreach ($keywords as $kw) {
                $kwLower = strtolower($kw);
                if ($kwLower === 'where' && $strictSqlMatch) {
                    // Require actual SQL WHERE pattern (not prose like "Where status is (default)")
                    if (
                        preg_match('/\b(select|update|delete|from)\b.*\bwhere\b/i', $clean)
                        || preg_match('/\bwhere\s+[a-z_][a-z0-9_]*\s*(=|!=|<>|>|<|>=|<=|\bin\b|\blike\b|\bbetween\b|\bis\s+(?:not\s+)?null\b)/i', $clean)
                    ) {
                        $score += 3;
                    }
                    continue;
                }
                if (strpos($sLower, $kwLower) !== false) {
                    $score += strlen($kwLower) >= 6 ? 2 : 1;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestExcerpt = strlen($clean) > 240 ? substr($clean, 0, 237) . '...' : $clean;
            }
        }

        return $bestExcerpt;
    }

    /**
     * Rich pool of verified SQL query & CRUD (DML) templates.
     * Uses $variationSeed to rotate threshold/ordering variants where applicable so
     * repeat regenerations return genuinely different questions and expected outputs.
     */
    private static function conceptQuestionTemplates(int $variationSeed = 1): array
    {
        $empSchema = "CREATE TABLE departments (id INTEGER PRIMARY KEY, name TEXT NOT NULL);\n"
            . "CREATE TABLE employees (id INTEGER PRIMARY KEY, name TEXT NOT NULL, dept_id INTEGER, salary REAL NOT NULL, manager_id INTEGER, hired_year INTEGER, FOREIGN KEY (dept_id) REFERENCES departments(id));";
        $empFixture1 = "INSERT INTO departments VALUES (1, 'Engineering'), (2, 'Sales'), (3, 'HR');\n"
            . "INSERT INTO employees VALUES (1, 'Asha', 1, 95000, NULL, 2020), (2, 'Rohan', 1, 82000, 1, 2022), (3, 'Meera', 2, 68000, NULL, 2021), (4, 'Vikram', 2, 72000, 3, 2023), (5, 'Neha', 3, 60000, NULL, 2019);";
        $empFixture2 = "INSERT INTO departments VALUES (10, 'Platform'), (20, 'Finance'), (30, 'Design');\n"
            . "INSERT INTO employees VALUES (10, 'Kabir', 10, 110000, NULL, 2018), (11, 'Sana', 10, 90000, 10, 2021), (12, 'Dev', 10, 88000, 10, 2022), (13, 'Ira', 20, 75000, NULL, 2020), (14, 'Tara', 30, 75000, NULL, 2024);";

        $orderSchema = "CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, city TEXT);\n"
            . "CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, amount REAL NOT NULL, status TEXT NOT NULL DEFAULT 'pending', FOREIGN KEY (customer_id) REFERENCES customers(id));";
        $orderFixture1 = "INSERT INTO customers VALUES (1, 'Ananya', 'Mumbai'), (2, 'Karan', 'Delhi'), (3, 'Priya', 'Pune');\n"
            . "INSERT INTO orders VALUES (1, 1, 250, 'paid'), (2, 1, 150, 'paid'), (3, 2, 300, 'cancelled'), (4, 2, 500, 'paid');";
        $orderFixture2 = "INSERT INTO customers VALUES (1, 'Zoya', 'Bengaluru'), (2, 'Arjun', 'Chennai'), (3, 'Diya', 'Kochi');\n"
            . "INSERT INTO orders VALUES (1, 1, 100, 'paid'), (2, 3, 400, 'paid'), (3, 3, 250, 'paid'), (4, 1, 90, 'pending');";

        $productSchema = "CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT NOT NULL, price REAL NOT NULL CHECK (price > 0), stock INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'active');";
        $productFixture1 = "INSERT INTO products VALUES (1, 'Keyboard', 'Peripherals', 1200, 25, 'active'), (2, 'Monitor', 'Displays', 15000, 8, 'active'), (3, 'Mouse', 'Peripherals', 600, 0, 'inactive'), (4, 'Laptop Stand', 'Accessories', 1800, 14, 'active');";
        $productFixture2 = "INSERT INTO products VALUES (10, 'Webcam', 'Peripherals', 3200, 5, 'active'), (11, 'Cable', 'Accessories', 250, 40, 'active'), (12, 'Dock', 'Accessories', 5400, 0, 'inactive'), (13, 'Tablet', 'Displays', 22000, 3, 'active');";

        $salThresholds = [65000, 70000, 75000, 80000];
        $salCut = $salThresholds[$variationSeed % count($salThresholds)];
        $topN = [2, 3][$variationSeed % 2];

        return [
            // --- CRUD / DML Templates (for Oracle / Lab / INSERT / UPDATE / DELETE PDFs!) ---
            [
                'keywords' => ['insert', 'default', 'values', 'crud', 'create'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'INSERT & DEFAULT',
                    'difficulty' => 'Easy',
                    'prompt' => "Insert a new product with id = 5, name = 'USB Hub', category = 'Accessories', price = 950, and stock = 12. Do NOT supply the `status` column so the table's DEFAULT value ('active') is used.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Inserts row 5 with the exact name, category, price, and stock, leaving `status` to default to 'active'.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "INSERT INTO products (id, name, category, price, stock) VALUES (5, 'USB Hub', 'Accessories', 950, 12);",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Verifies row 5 is inserted with default status.', 'fixture_sql' => $productFixture1, 'verify_sql' => 'SELECT id, name, category, price, stock, status FROM products ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Alternate Inventory', 'description' => 'Verifies insert works on another dataset.', 'fixture_sql' => $productFixture2, 'verify_sql' => 'SELECT id, name, category, price, stock, status FROM products ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['insert', 'default', 'order', 'status', 'crud'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'INSERT & DEFAULT',
                    'difficulty' => 'Easy',
                    'prompt' => "Insert a new order with id = 5, customer_id = 3, and amount = 320 into `orders`. Omit `status` so its DEFAULT ('pending') is applied.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Must insert order 5 using the explicit column list so `status` receives its DEFAULT value ('pending').",
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "INSERT INTO orders (id, customer_id, amount) VALUES (5, 3, 320);",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Orders', 'description' => 'Verifies default status on inserted order.', 'fixture_sql' => $orderFixture1, 'verify_sql' => 'SELECT id, customer_id, amount, status FROM orders ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Alternate Orders', 'description' => 'Verifies insert across datasets.', 'fixture_sql' => $orderFixture2, 'verify_sql' => 'SELECT id, customer_id, amount, status FROM orders ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['update', 'set', 'modify', 'crud', 'status'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'UPDATE Statement',
                    'difficulty' => 'Easy',
                    'prompt' => "Update `products` to set `status` = 'out_of_stock' for every product whose `stock` equals 0.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Only zero-stock rows should change to 'out_of_stock'; all other rows remain unchanged.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "UPDATE products SET status = 'out_of_stock' WHERE stock = 0;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Updates product 3 only.', 'fixture_sql' => $productFixture1, 'verify_sql' => 'SELECT id, name, stock, status FROM products ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Inventory', 'description' => 'Checks conditional WHERE filter on another dataset.', 'fixture_sql' => $productFixture2, 'verify_sql' => 'SELECT id, name, stock, status FROM products ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['update', 'set', 'increase', 'salary', 'amount', 'price'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'UPDATE with Calculation',
                    'difficulty' => 'Medium',
                    'prompt' => "Give a 10% price increase (`price * 1.10`) to all products in the 'Peripherals' category.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Must multiply price by 1.10 strictly for category = 'Peripherals' without altering other categories.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "UPDATE products SET price = price * 1.10 WHERE category = 'Peripherals';",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Raises Keyboard and Mouse prices by 10%.', 'fixture_sql' => $productFixture1, 'verify_sql' => 'SELECT id, name, price FROM products ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Inventory', 'description' => 'Verifies category filter and calculation.', 'fixture_sql' => $productFixture2, 'verify_sql' => 'SELECT id, name, price FROM products ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['delete', 'remove', 'crud', 'cancelled', 'inactive'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'DELETE Statement',
                    'difficulty' => 'Easy',
                    'prompt' => "Delete all orders whose `status` is 'cancelled' from the `orders` table.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Removes only rows where status = 'cancelled'; paid and pending orders must remain untouched.",
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "DELETE FROM orders WHERE status = 'cancelled';",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Orders', 'description' => 'Deletes order 3 (cancelled).', 'fixture_sql' => $orderFixture1, 'verify_sql' => 'SELECT id, customer_id, amount, status FROM orders ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'No Cancelled Orders', 'description' => 'Verifies no paid or pending rows are deleted.', 'fixture_sql' => $orderFixture2, 'verify_sql' => 'SELECT id, customer_id, amount, status FROM orders ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['delete', 'remove', 'stock', 'inactive', 'zero'],
                'question' => [
                    'question_type' => 'dml',
                    'topic' => 'DELETE with Condition',
                    'difficulty' => 'Easy',
                    'prompt' => "Delete all products that are both `'inactive'` and have `stock = 0`.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Must apply both conditions (`status = 'inactive' AND stock = 0`).",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "DELETE FROM products WHERE status = 'inactive' AND stock = 0;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Removes inactive out-of-stock item.', 'fixture_sql' => $productFixture1, 'verify_sql' => 'SELECT id, name, status, stock FROM products ORDER BY id ASC;', 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Mixed Status Hidden Test', 'description' => 'Ensures active items with stock 0 are NOT deleted.', 'fixture_sql' => "INSERT INTO products VALUES (1, 'Cable', 'Acc', 100, 0, 'active'), (2, 'Old Mouse', 'Per', 200, 0, 'inactive'), (3, 'Stand', 'Acc', 500, 4, 'inactive');", 'verify_sql' => 'SELECT id, name, status, stock FROM products ORDER BY id ASC;', 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],

            // --- SELECT / Read Query Templates ---
            [
                'keywords' => ['where', 'filter', 'condition', 'comparison'],
                'strict_sql_match' => true,
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'WHERE & Filtering',
                    'difficulty' => 'Easy',
                    'prompt' => "Return the names and salaries of all employees earning more than {$salCut}, ordered by salary descending and then name ascending.",
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => "Must filter strictly greater than {$salCut} and sort by salary DESC, name ASC. Column aliases are flexible.",
                    'schema_sql' => $empSchema,
                    'reference_sql' => "SELECT name, salary\nFROM employees\nWHERE salary > {$salCut}\nORDER BY salary DESC, name ASC;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Standard employees table.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Tie-breaking Hidden Test', 'description' => 'Tests tie-break ordering on equal salaries.', 'fixture_sql' => $empFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['default', 'status', 'select', 'active', 'products'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'Filtering & Projection',
                    'difficulty' => 'Easy',
                    'prompt' => "List the `name` and `price` of all `'active'` products with `stock > 0`, ordered by `price` ascending.",
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => "Must filter status = 'active' AND stock > 0, sorted by price ASC.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "SELECT name, price FROM products WHERE status = 'active' AND stock > 0 ORDER BY price ASC;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Filters out inactive/zero-stock products.', 'fixture_sql' => $productFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Inventory', 'description' => 'Verifies filtering and ordering.', 'fixture_sql' => $productFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['order by', 'limit', 'top', 'highest', 'sort', 'select'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'ORDER BY & LIMIT',
                    'difficulty' => 'Easy',
                    'prompt' => "Return the names and prices of the top {$topN} most expensive products, ordered from highest to lowest price.",
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => "Must order by price DESC and limit output to {$topN} rows.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "SELECT name, price FROM products ORDER BY price DESC LIMIT {$topN};",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Returns highest-priced items.', 'fixture_sql' => $productFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Inventory', 'description' => 'Tests sorting & LIMIT on alternate data.', 'fixture_sql' => $productFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['between', 'range', 'like', 'price', 'select', 'table'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'Range Filtering (BETWEEN)',
                    'difficulty' => 'Easy',
                    'prompt' => "Return the names and categories of all products priced between 500 and 5000 inclusive.",
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => "Must include both boundary values (500 <= price <= 5000). Row order is flexible.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => 'SELECT name, category FROM products WHERE price BETWEEN 500 AND 5000;',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Standard product prices.', 'fixture_sql' => $productFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Boundary Hidden Test', 'description' => 'Tests inclusive boundaries 500 and 5000.', 'fixture_sql' => "INSERT INTO products VALUES (1, 'ExactLow', 'A', 500, 1, 'active'), (2, 'ExactHigh', 'B', 5000, 1, 'active'), (3, 'Below', 'A', 499, 1, 'active'), (4, 'Above', 'B', 5001, 1, 'active');", 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['case', 'conditional', 'label', 'classify', 'status', 'check'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'CASE Expressions',
                    'difficulty' => 'Medium',
                    'prompt' => "Return each product's `name` and a derived label (`'High'` if `price >= 5000`, otherwise `'Standard'`), ordered by `name` ascending.",
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => "Must classify price >= 5000 as 'High' and below 5000 as 'Standard', sorted by name ASC.",
                    'schema_sql' => $productSchema,
                    'reference_sql' => "SELECT name, CASE WHEN price >= 5000 THEN 'High' ELSE 'Standard' END AS tier FROM products ORDER BY name ASC;",
                    'order_sensitive' => 1,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Monitor is High, others Standard.', 'fixture_sql' => $productFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Boundary', 'description' => 'Verifies >= 5000 boundary.', 'fixture_sql' => $productFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['inner join', 'left join', 'join', 'foreign key'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'JOINS',
                    'difficulty' => 'Easy',
                    'prompt' => 'List each employee name along with their department name. Include only employees belonging to a matching department.',
                    'points' => 10,
                    'time_limit_seconds' => 240,
                    'grading_criteria' => 'Must join employees to departments on dept_id = id. Any equivalent INNER JOIN or WHERE join passes; row order is flexible.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => "SELECT e.name, d.name\nFROM employees e\nJOIN departments d ON e.dept_id = d.id;",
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
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'LEFT JOIN / NULL Handling',
                    'difficulty' => 'Medium',
                    'prompt' => 'Find the names of all customers who have never placed a paid order.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => 'Must handle customers with zero orders and customers with only non-paid orders (NOT EXISTS, LEFT JOIN ... IS NULL, or NOT IN all pass).',
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "SELECT name\nFROM customers\nWHERE id NOT IN (\n  SELECT customer_id FROM orders WHERE status = 'paid'\n);",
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
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'GROUP BY & Aggregation',
                    'difficulty' => 'Medium',
                    'prompt' => 'For each department name, show the department name and total salary paid to its employees.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => 'Must group by department and compute SUM(salary). Row order and aliases are flexible.',
                    'schema_sql' => $empSchema,
                    'reference_sql' => "SELECT d.name, SUM(e.salary)\nFROM departments d\nJOIN employees e ON e.dept_id = d.id\nGROUP BY d.name;",
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Dataset', 'description' => 'Three departments with employees.', 'fixture_sql' => $empFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Alternate Salary Distribution', 'description' => 'Hidden dataset verifying GROUP BY sums.', 'fixture_sql' => $empFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['group by', 'category', 'count', 'inventory', 'table'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'GROUP BY & COUNT',
                    'difficulty' => 'Easy',
                    'prompt' => 'Show each product `category` and the count of products in that category.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Must group by category and count rows accurately. Row order and aliases are flexible.',
                    'schema_sql' => $productSchema,
                    'reference_sql' => 'SELECT category, COUNT(*) AS product_count FROM products GROUP BY category;',
                    'order_sensitive' => 0,
                    'strict_column_names' => 0,
                    'test_cases' => [
                        ['name' => 'Sample Inventory', 'description' => 'Three categories.', 'fixture_sql' => $productFixture1, 'weight' => 1, 'is_hidden' => 0],
                        ['name' => 'Hidden Inventory', 'description' => 'Verifies counts across alternate inventory.', 'fixture_sql' => $productFixture2, 'weight' => 2, 'is_hidden' => 1],
                    ]
                ]
            ],
            [
                'keywords' => ['having', 'group by', 'paid'],
                'question' => [
                    'question_type' => 'query',
                    'topic' => 'HAVING & Filtering Groups',
                    'difficulty' => 'Medium',
                    'prompt' => 'Return customer names and their total paid order amount for customers whose total paid orders exceed 300.',
                    'points' => 10,
                    'time_limit_seconds' => 300,
                    'grading_criteria' => "Must filter status = 'paid' before aggregation and apply HAVING SUM(amount) > 300 (strictly greater). Equivalent CTE/subquery solutions pass.",
                    'schema_sql' => $orderSchema,
                    'reference_sql' => "SELECT c.name, SUM(o.amount)\nFROM customers c\nJOIN orders o ON o.customer_id = c.id\nWHERE o.status = 'paid'\nGROUP BY c.name\nHAVING SUM(o.amount) > 300;",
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
                'keywords' => ['default', 'check', 'not null', 'constraint'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'SQL Constraints (DEFAULT & CHECK)',
                    'difficulty' => 'Easy',
                    'prompt' => 'Explain the difference between DEFAULT, NOT NULL, and CHECK constraints in SQL table definitions, including when a DEFAULT value is applied during an INSERT.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks for omitting the column during INSERT to apply DEFAULT, disallowing NULLs, and validating conditions via CHECK.',
                    'rubric_keywords' => ['default', 'null', 'check', 'insert'],
                ]
            ],
            [
                'keywords' => ['delete', 'truncate', 'drop', 'rollback'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'DELETE vs TRUNCATE vs DROP',
                    'difficulty' => 'Easy',
                    'prompt' => 'Compare DELETE, TRUNCATE, and DROP in terms of row filtering, table structure retention, and DDL vs DML classification.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks for DML vs DDL classification, WHERE clause support in DELETE, and structure removal in DROP.',
                    'rubric_keywords' => ['dml', 'ddl', 'where', 'structure'],
                ]
            ],
            [
                'keywords' => ['where', 'having', 'group by'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'WHERE vs HAVING',
                    'difficulty' => 'Easy',
                    'prompt' => 'Explain when to use WHERE versus HAVING in a SQL query containing GROUP BY.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks that WHERE filters individual rows before grouping while HAVING filters aggregated groups after GROUP BY.',
                    'rubric_keywords' => ['row', 'group', 'aggregate', 'before'],
                ]
            ],
            [
                'keywords' => ['inner join', 'left join', 'outer join', 'join'],
                'question' => [
                    'question_type' => 'short_answer',
                    'topic' => 'INNER JOIN vs LEFT JOIN',
                    'difficulty' => 'Easy',
                    'prompt' => 'Compare INNER JOIN and LEFT JOIN and explain how unmatched rows are represented in the result set.',
                    'points' => 5,
                    'time_limit_seconds' => 180,
                    'grading_criteria' => 'Checks for matching-only rows in INNER JOIN and unmatched left rows filled with NULL in LEFT JOIN.',
                    'rubric_keywords' => ['matching', 'unmatched', 'null', 'left'],
                ]
            ],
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
