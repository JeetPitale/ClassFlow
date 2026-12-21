<?php
/**
 * SQL Practice Controller
 *
 * Enforces server-side authentication, ownership, semester isolation,
 * draft/PDF/reference/hidden-test privacy, isolated disposable SQL execution,
 * server-persisted per-question timers, and result-based partial-credit grading.
 */

require_once __DIR__ . '/../models/SqlPractice.php';
require_once __DIR__ . '/../models/Student.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/JWTHandler.php';
require_once __DIR__ . '/../utils/PdfExtractor.php';
require_once __DIR__ . '/../utils/SqlQuestionGenerator.php';
require_once __DIR__ . '/../utils/SqlSandbox.php';

class SqlPracticeController
{
    public const TIMER_GRACE_SECONDS = 5;

    private static function requireAuth(): array
    {
        $headers = getClassFlowHeaders();
        $authHeader = $headers['Authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $token = str_replace('Bearer ', '', $authHeader);
        $decoded = JWTHandler::validateToken($token);

        if (!$decoded) {
            Response::unauthorized('Invalid or missing authentication token');
        }
        return $decoded;
    }

    private static function requireTeacherOrAdmin(): array
    {
        $decoded = self::requireAuth();
        if (!in_array($decoded['role'], ['teacher', 'admin'], true)) {
            Response::forbidden('Only teachers can manage SQL Practice sets');
        }
        return $decoded;
    }

    private static function requireStudent(): array
    {
        $decoded = self::requireAuth();
        if ($decoded['role'] !== 'student') {
            Response::forbidden('Only students can access this endpoint');
        }
        $studentModel = new Student();
        $student = $studentModel->findById($decoded['user_id']);
        if (!$student) {
            Response::unauthorized('Student account not found');
        }
        $decoded['student'] = $student;
        return $decoded;
    }

    private static function validateSemester($rawSemester): int
    {
        $sem = filter_var($rawSemester, FILTER_VALIDATE_INT);
        if ($sem === false || $sem < 1 || $sem > 8) {
            Response::validationError(['semester' => 'Please select a valid semester (1 to 8).']);
        }
        return (int) $sem;
    }

    /**
     * Note: The existing ClassFlow schema has no per-teacher semester assignment table;
     * matching QuizController/MaterialController/AssignmentController, teachers manage
     * sets they own across semesters 1–8 and admins can access all sets.
     */
    private static function verifyTeacherCanManageSet(array $decoded, $set): void
    {
        if (!$set) {
            Response::notFound('SQL Practice set not found');
        }
        if ($decoded['role'] !== 'admin' && (int) $set['created_by_teacher_id'] !== (int) $decoded['user_id']) {
            Response::forbidden('You do not have permission to manage this SQL Practice set');
        }
    }

    private static function verifyStudentCanAccessSet(array $studentAuth, $set): void
    {
        // Hide unpublished drafts as 404 so students cannot enumerate draft set IDs
        if (!$set || ($set['status'] ?? '') !== 'published') {
            Response::notFound('SQL Practice set not found');
        }
        $studentSem = (int) ($studentAuth['student']['semester'] ?? 0);
        $setSem = (int) ($set['semester'] ?? -1);
        if ($studentSem !== $setSem) {
            Response::forbidden('This SQL Practice set is not assigned to your semester');
        }
    }

    // ---- List & Show ----

    public static function index(): void
    {
        $decoded = self::requireAuth();
        $model = new SqlPractice();

        if ($decoded['role'] === 'student') {
            $studentModel = new Student();
            $student = $studentModel->findById($decoded['user_id']);
            if (!$student) {
                Response::success([]);
            }
            $sets = $model->getPublishedSetsBySemester((int) $student['semester'], (int) $student['id']);
            Response::success($sets);
        }

        if ($decoded['role'] === 'teacher') {
            Response::success($model->getSetsByTeacher((int) $decoded['user_id']));
        }

        if ($decoded['role'] === 'admin') {
            Response::success($model->getAllSets());
        }

        Response::forbidden('Access denied');
    }

    public static function show($id): void
    {
        $decoded = self::requireAuth();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);

        if ($decoded['role'] === 'student') {
            $studentAuth = self::requireStudent();
            self::verifyStudentCanAccessSet($studentAuth, $set);

            $questions = $model->getQuestionsBySet((int) $id, false);
            $totalPoints = 0.0;
            $totalSeconds = 0;
            foreach ($questions as $q) {
                $totalPoints += (float) $q['points'];
                $totalSeconds += (int) $q['time_limit_seconds'];
            }
            $attempt = $model->getAttemptBySetAndStudent((int) $id, (int) $decoded['user_id']);

            Response::success([
                'id' => (int) $set['id'],
                'title' => $set['title'],
                'description' => $set['description'],
                'semester' => (int) $set['semester'],
                'status' => $set['status'],
                'teacher_name' => $set['teacher_name'] ?? null,
                'published_at' => $set['published_at'],
                'question_count' => count($questions),
                'total_points' => $totalPoints,
                'total_time_seconds' => $totalSeconds,
                'attempt' => $attempt ? [
                    'id' => (int) $attempt['id'],
                    'status' => $attempt['status'],
                    'score' => (float) $attempt['score'],
                    'max_score' => (float) $attempt['max_score'],
                    'submitted_at' => $attempt['submitted_at'],
                ] : null,
            ]);
        }

        self::verifyTeacherCanManageSet($decoded, $set);
        $questions = $model->getQuestionsBySet((int) $id, true);
        // Do not send huge base64 PDF blobs inline; teachers fetch via /pdf endpoint
        $set['questions'] = $questions;
        $set['has_extracted_text'] = !empty($set['extracted_text']);
        $set['extracted_text_preview'] = $set['extracted_text'] ? substr($set['extracted_text'], 0, 1200) : '';
        unset($set['extracted_text']);
        Response::success($set);
    }

    // ---- Teacher PDF Upload & Generation ----

    public static function generateFromPdf(): void
    {
        $decoded = self::requireTeacherOrAdmin();

        $semester = self::validateSemester($_POST['semester'] ?? null);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $questionCount = max(1, min(12, (int) ($_POST['question_count'] ?? 5)));

        if (!isset($_FILES['pdf'])) {
            Response::validationError(['pdf' => 'Please upload a PDF file.']);
        }

        $file = $_FILES['pdf'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errCode = $file['error'] ?? -1;
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'The uploaded PDF exceeds the server upload size limit.',
                UPLOAD_ERR_FORM_SIZE => 'The uploaded PDF exceeds the form size limit.',
                UPLOAD_ERR_PARTIAL => 'The PDF upload was interrupted. Please try again.',
                UPLOAD_ERR_NO_FILE => 'Please select a PDF file to upload.',
            ];
            Response::error($messages[$errCode] ?? 'PDF upload failed (code ' . $errCode . ').', 400);
        }

        $originalName = basename((string) ($file['name'] ?? 'document.pdf'));
        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'pdf') {
            Response::validationError(['pdf' => 'Only PDF (.pdf) files are accepted.']);
        }

        if (!isset($file['tmp_name']) || !is_file($file['tmp_name'])) {
            Response::error('Uploaded file could not be read on the server.', 400);
        }

        $pdfBytes = file_get_contents($file['tmp_name']);
        if ($pdfBytes === false) {
            Response::error('Failed to read uploaded PDF contents.', 500);
        }

        // 1. Extract text strictly before saving or generating anything
        $extraction = PdfExtractor::extractText($pdfBytes);
        if (!$extraction['ok']) {
            Response::error($extraction['error'], 422, ['stage' => 'pdf_extraction']);
        }

        if ($title === '') {
            $title = pathinfo($originalName, PATHINFO_FILENAME) . ' - SQL Practice';
        }

        // 2. Generate grounded, sandbox-verified draft questions (never auto-published!)
        $generation = SqlQuestionGenerator::generateFromText(
            $extraction['text'],
            $questionCount,
            $semester,
            $title
        );
        if (!$generation['ok']) {
            Response::error($generation['error'], 422, [
                'stage' => 'question_generation',
                'mode' => $generation['mode'] ?? 'none',
            ]);
        }

        // 3. Atomically save draft set, private PDF, and verified draft questions
        $model = new SqlPractice();
        $setId = $model->createSetWithDrafts(
            [
                'title' => $title,
                'description' => $description,
                'semester' => $semester,
                'created_by_teacher_id' => (int) $decoded['user_id'],
                'extracted_text' => $extraction['text'],
                'generation_mode' => $generation['mode'],
            ],
            [
                'file_name' => $originalName,
                'file_size' => strlen($pdfBytes),
                'base64_data' => base64_encode($pdfBytes),
            ],
            $generation['questions']
        );

        if (!$setId) {
            Response::serverError('Failed to save generated SQL Practice drafts. Nothing was published.');
        }

        $savedSet = $model->findSetById($setId);
        $savedSet['questions'] = $model->getQuestionsBySet($setId, true);
        $savedSet['extracted_text_preview'] = substr($extraction['text'], 0, 1200);
        unset($savedSet['extracted_text']);

        Response::success($savedSet, 'Draft SQL questions generated for review. Review carefully before publishing.', 201);
    }

    public static function generateFromTopic(): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $data = json_decode(file_get_contents('php://input'), true) ?: [];

        $semester = self::validateSemester($data['semester'] ?? null);
        $topic = trim((string) ($data['topic'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $difficulty = in_array($data['difficulty'] ?? 'Mixed', ['Mixed', 'Easy', 'Medium', 'Hard'], true)
            ? $data['difficulty']
            : 'Mixed';
        $questionCount = max(1, min(12, (int) ($data['question_count'] ?? 5)));

        if (strlen($topic) < 2 || strlen($topic) > 160) {
            Response::validationError(['topic' => 'Please enter a SQL topic between 2 and 160 characters.']);
        }

        if ($title === '') {
            $title = $topic . ' - SQL Practice';
        }
        if ($description === '') {
            $description = "AI-generated SQL practice on {$topic}.";
        }

        $generation = SqlQuestionGenerator::generateFromTopic(
            $topic,
            $questionCount,
            $semester,
            $difficulty,
            $title
        );
        if (!$generation['ok']) {
            Response::error($generation['error'], 422, [
                'stage' => 'topic_generation',
                'mode' => $generation['mode'] ?? 'none',
            ]);
        }

        $model = new SqlPractice();
        $setId = $model->createSetWithDrafts(
            [
                'title' => $title,
                'description' => $description,
                'semester' => $semester,
                'created_by_teacher_id' => (int) $decoded['user_id'],
                'extracted_text' => 'TOPIC: ' . $topic,
                'generation_mode' => $generation['mode'],
            ],
            null,
            $generation['questions']
        );

        if (!$setId) {
            Response::serverError('Failed to save generated SQL Practice drafts. Nothing was published.');
        }

        $savedSet = $model->findSetById($setId);
        $savedSet['questions'] = $model->getQuestionsBySet($setId, true);
        unset($savedSet['extracted_text']);

        Response::success($savedSet, 'Draft SQL questions generated from topic. Review carefully before publishing.', 201);
    }

    public static function updateSet($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);
        self::verifyTeacherCanManageSet($decoded, $set);

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = isset($data['title']) ? trim((string) $data['title']) : (string) $set['title'];
        $description = isset($data['description']) ? trim((string) $data['description']) : (string) $set['description'];
        $semester = isset($data['semester']) ? self::validateSemester($data['semester']) : (int) $set['semester'];

        if ($title === '') {
            Response::validationError(['title' => 'Title cannot be empty.']);
        }

        if ($model->updateSet((int) $id, $title, $description, $semester)) {
            Response::success(['id' => (int) $id, 'title' => $title, 'description' => $description, 'semester' => $semester], 'SQL Practice set updated.');
        } else {
            Response::error('Failed to update SQL Practice set.');
        }
    }

    public static function deleteSet($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($model->deleteSet((int) $id)) {
            Response::success(null, 'SQL Practice set deleted.');
        } else {
            Response::error('Failed to delete SQL Practice set.');
        }
    }

    /**
     * Private teacher/admin-only PDF download. Students and other teachers receive 403.
     */
    public static function downloadPdf($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);
        self::verifyTeacherCanManageSet($decoded, $set);

        $pdf = $model->getPdf((int) $id);
        if (!$pdf || empty($pdf['file_data'])) {
            Response::notFound('Source PDF not found for this set.');
        }

        $bytes = base64_decode($pdf['file_data']);
        $cleanName = preg_replace('/[^a-zA-Z0-9.\-_]/', '_', $pdf['file_name'] ?: 'source.pdf');

        if (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $cleanName . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit();
    }

    public static function regenerateSet($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] !== 'draft') {
            Response::error('Only draft sets can be regenerated. Published sets are locked to protect active student attempts.', 409);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $questionCount = max(1, min(12, (int) ($data['question_count'] ?? 5)));

        $text = (string) ($set['extracted_text'] ?? '');
        if ($text === '') {
            $pdf = $model->getPdf((int) $id);
            if ($pdf && !empty($pdf['file_data'])) {
                $extraction = PdfExtractor::extractText(base64_decode($pdf['file_data']));
                if (!$extraction['ok']) {
                    Response::error($extraction['error'], 422, ['stage' => 'pdf_extraction']);
                }
                $text = $extraction['text'];
            } else {
                Response::error('No source PDF text available to regenerate from.', 422);
            }
        }

        $previousQuestions = $model->getQuestionsBySet((int) $id, false);
        $excludePrompts = array_map(fn($q) => (string) ($q['prompt'] ?? ''), $previousQuestions);
        $variationSeed = random_int(1, 1000000);

        $generation = SqlQuestionGenerator::generateFromText(
            $text,
            $questionCount,
            (int) $set['semester'],
            (string) $set['title'],
            $excludePrompts,
            $variationSeed
        );
        if (!$generation['ok']) {
            // Preserve existing drafts untouched on failure!
            Response::error($generation['error'], 422, ['stage' => 'question_generation']);
        }

        if (!$model->replaceDraftQuestions((int) $id, $generation['questions'], $generation['mode'])) {
            Response::serverError('Failed to replace draft questions. Existing drafts were kept.');
        }

        $prevNorms = array_map(fn($p) => strtolower(trim(preg_replace('/\s+/', ' ', $p))), $excludePrompts);
        $changedCount = 0;
        foreach ($generation['questions'] as $gq) {
            $gNorm = strtolower(trim(preg_replace('/\s+/', ' ', (string) ($gq['prompt'] ?? ''))));
            if (!in_array($gNorm, $prevNorms, true)) {
                $changedCount++;
            }
        }

        $updated = $model->findSetById((int) $id);
        $updated['questions'] = $model->getQuestionsBySet((int) $id, true);
        $updated['changed_count'] = $changedCount;
        $updated['total_count'] = count($generation['questions']);
        unset($updated['extracted_text']);
        Response::success(
            $updated,
            $changedCount > 0
                ? "Replaced {$changedCount} of " . count($generation['questions']) . " draft question(s) with new questions."
                : 'No additional unique questions matched this PDF without an LLM key (GEMINI_API_KEY / OPENAI_API_KEY).'
        );
    }

    public static function publishSet($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $id);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] === 'published') {
            Response::error('This SQL Practice set is already published.', 409);
        }

        self::validateSemester($set['semester']);
        $questions = $model->getQuestionsBySet((int) $id, true);
        if (empty($questions)) {
            Response::error('Cannot publish an empty set. Add or generate at least one question first.', 422);
        }

        // Re-verify every question & query test case before allowing publish
        $validationErrors = [];
        foreach ($questions as $idx => $q) {
            $label = 'Question ' . ($idx + 1);
            if (trim((string) $q['prompt']) === '') {
                $validationErrors[] = "{$label}: Prompt is empty.";
            }
            if ((float) $q['points'] <= 0) {
                $validationErrors[] = "{$label}: Points must be greater than 0.";
            }
            if ((int) $q['time_limit_seconds'] < 60) {
                $validationErrors[] = "{$label}: Time limit must be at least 60 seconds.";
            }
            if (in_array($q['question_type'] ?? 'query', ['query', 'dml', 'ddl'], true)) {
                if (trim((string) $q['schema_sql']) === '' || trim((string) $q['reference_sql']) === '') {
                    $validationErrors[] = "{$label}: SQL questions require schema SQL and a reference solution.";
                    continue;
                }
                $testCases = $q['test_cases'] ?? [];
                if (empty($testCases)) {
                    $validationErrors[] = "{$label}: At least one test case is required.";
                    continue;
                }
                $allowMut = in_array($q['question_type'] ?? 'query', ['dml', 'ddl'], true);
                foreach ($testCases as $tIdx => $tc) {
                    $run = SqlSandbox::verifyAndComputeExpected(
                        (string) $q['schema_sql'],
                        (string) $tc['fixture_sql'],
                        (string) $q['reference_sql'],
                        $tc['verify_sql'] ?? null,
                        $allowMut
                    );
                    if (!$run['ok']) {
                        $validationErrors[] = "{$label} Test " . ($tIdx + 1) . ": " . $run['error'];
                    }
                }
            } elseif (($q['question_type'] ?? '') === 'mcq') {
                $opts = json_decode($q['options_json'] ?? '[]', true);
                if (!is_array($opts) || count($opts) < 2) {
                    $validationErrors[] = "{$label}: MCQ questions need at least 2 options.";
                }
            }
        }

        if (!empty($validationErrors)) {
            Response::validationError($validationErrors, 'Cannot publish set until all validation checks pass.');
        }

        if ($model->publishSet((int) $id)) {
            $published = $model->findSetById((int) $id);
            unset($published['extracted_text']);
            Response::success($published, 'SQL Practice set published to Semester ' . $set['semester'] . '.');
        } else {
            Response::serverError('Failed to publish SQL Practice set.');
        }
    }

    // ---- Draft Question CRUD ----

    private static function validateAndPrepareQuestionPayload(array $data): array
    {
        $qType = in_array($data['question_type'] ?? 'query', ['query', 'dml', 'ddl', 'mcq', 'short_answer'], true)
            ? $data['question_type']
            : 'query';
        $topic = trim((string) ($data['topic'] ?? 'SQL'));
        $difficulty = in_array($data['difficulty'] ?? 'Medium', ['Easy', 'Medium', 'Hard'], true)
            ? $data['difficulty']
            : 'Medium';
        $prompt = trim((string) ($data['prompt'] ?? ''));
        $points = (float) ($data['points'] ?? 10);
        $timeLimit = (int) ($data['time_limit_seconds'] ?? 300);
        $criteria = trim((string) ($data['grading_criteria'] ?? ''));

        if ($prompt === '') {
            Response::validationError(['prompt' => 'Question prompt is required.']);
        }
        if ($points <= 0) {
            Response::validationError(['points' => 'Points must be greater than 0.']);
        }
        if ($timeLimit < 60 || $timeLimit > 3600) {
            Response::validationError(['time_limit_seconds' => 'Time limit must be between 60 and 3600 seconds.']);
        }

        $prepared = [
            'question_type' => $qType,
            'topic' => $topic !== '' ? $topic : 'SQL',
            'difficulty' => $difficulty,
            'prompt' => $prompt,
            'source_excerpt' => isset($data['source_excerpt']) ? trim((string) $data['source_excerpt']) : null,
            'points' => $points,
            'time_limit_seconds' => $timeLimit,
            'grading_criteria' => $criteria,
            'schema_sql' => null,
            'reference_sql' => null,
            'options_json' => null,
            'correct_option' => null,
            'rubric_keywords_json' => null,
            'order_sensitive' => !empty($data['order_sensitive']) ? 1 : 0,
            'strict_column_names' => !empty($data['strict_column_names']) ? 1 : 0,
            'test_cases' => [],
        ];

        if (in_array($qType, ['query', 'dml', 'ddl'], true)) {
            $schemaSql = trim((string) ($data['schema_sql'] ?? ''));
            $referenceSql = trim((string) ($data['reference_sql'] ?? ''));
            $rawTestCases = is_array($data['test_cases'] ?? null) ? $data['test_cases'] : [];
            $allowMut = in_array($qType, ['dml', 'ddl'], true);

            if ($schemaSql === '' || $referenceSql === '') {
                Response::validationError(['sql' => 'Schema SQL and reference SQL solution are required for SQL questions.']);
            }
            if (empty($rawTestCases)) {
                Response::validationError(['test_cases' => 'At least one test case with fixture SQL is required.']);
            }

            $verifiedCases = [];
            foreach ($rawTestCases as $tIdx => $tc) {
                $fixtureSql = trim((string) ($tc['fixture_sql'] ?? ''));
                $verifySql = isset($tc['verify_sql']) && trim((string) $tc['verify_sql']) !== '' ? trim((string) $tc['verify_sql']) : null;
                if ($fixtureSql === '' && !$allowMut) {
                    Response::validationError(['test_cases' => 'Test case #' . ($tIdx + 1) . ' requires fixture SQL.']);
                }
                if ($allowMut && $verifySql === null) {
                    Response::validationError(['test_cases' => 'DML/DDL test case #' . ($tIdx + 1) . ' requires a verification SELECT query (verify_sql).']);
                }
                $run = SqlSandbox::verifyAndComputeExpected($schemaSql, $fixtureSql, $referenceSql, $verifySql, $allowMut);
                if (!$run['ok']) {
                    Response::validationError([
                        'reference_sql' => 'Reference solution failed on test case #' . ($tIdx + 1) . ': ' . $run['error']
                    ], 'Reference SQL failed sandbox verification.');
                }
                $verifiedCases[] = [
                    'name' => trim((string) ($tc['name'] ?? ('Test Case ' . ($tIdx + 1)))),
                    'description' => trim((string) ($tc['description'] ?? '')),
                    'fixture_sql' => $fixtureSql,
                    'verify_sql' => isset($tc['verify_sql']) && trim((string) $tc['verify_sql']) !== '' ? trim((string) $tc['verify_sql']) : null,
                    'expected_result_json' => json_encode([
                        'columns' => $run['columns'],
                        'rows' => $run['rows'],
                    ]),
                    'weight' => max(0.5, (float) ($tc['weight'] ?? 1)),
                    'is_hidden' => !empty($tc['is_hidden']) ? 1 : 0,
                    'order_sensitive' => !empty($tc['order_sensitive']) ? 1 : $prepared['order_sensitive'],
                    'strict_column_names' => !empty($tc['strict_column_names']) ? 1 : $prepared['strict_column_names'],
                ];
            }

            $prepared['schema_sql'] = $schemaSql;
            $prepared['reference_sql'] = $referenceSql;
            $prepared['test_cases'] = $verifiedCases;
        } elseif ($qType === 'mcq') {
            $options = array_values(array_filter(array_map('trim', is_array($data['options'] ?? null) ? $data['options'] : [])));
            $correctOption = isset($data['correct_option']) ? (int) $data['correct_option'] : 0;
            if (count($options) < 2 || $correctOption < 0 || $correctOption >= count($options)) {
                Response::validationError(['options' => 'MCQ questions require at least 2 options and a valid correct option index.']);
            }
            $prepared['options_json'] = json_encode($options);
            $prepared['correct_option'] = $correctOption;
        } else {
            $keywords = $data['rubric_keywords'] ?? [];
            if (is_string($keywords)) {
                $keywords = explode(',', $keywords);
            }
            $keywords = array_values(array_filter(array_map('trim', is_array($keywords) ? $keywords : [])));
            $prepared['rubric_keywords_json'] = json_encode($keywords);
        }

        return $prepared;
    }

    public static function addQuestion($setId): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] !== 'draft') {
            Response::error('Cannot modify questions on a published set.', 409);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $prepared = self::validateAndPrepareQuestionPayload($data);
        $existing = $model->getQuestionsBySet((int) $setId, false);
        $qid = $model->insertQuestionAndTestCases((int) $setId, count($existing), $prepared, 1);

        Response::success($model->getQuestionById($qid, true), 'Draft question added and verified.', 201);
    }

    public static function updateQuestion($setId, $questionId): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] !== 'draft') {
            Response::error('Cannot modify questions on a published set.', 409);
        }

        $existing = $model->getQuestionById((int) $questionId, false);
        if (!$existing || (int) $existing['set_id'] !== (int) $setId) {
            Response::notFound('Question not found in this set.');
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $prepared = self::validateAndPrepareQuestionPayload($data);
        if ($prepared['source_excerpt'] === null) {
            $prepared['source_excerpt'] = $existing['source_excerpt'];
        }

        if ($model->replaceQuestionAndTestCases((int) $questionId, $prepared)) {
            Response::success($model->getQuestionById((int) $questionId, true), 'Question updated and re-verified.');
        } else {
            Response::serverError('Failed to update question.');
        }
    }

    public static function deleteQuestion($setId, $questionId): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] !== 'draft') {
            Response::error('Cannot delete questions from a published set.', 409);
        }

        $existing = $model->getQuestionById((int) $questionId, false);
        if (!$existing || (int) $existing['set_id'] !== (int) $setId) {
            Response::notFound('Question not found in this set.');
        }

        if ($model->deleteQuestion((int) $questionId)) {
            Response::success(null, 'Question deleted.');
        } else {
            Response::error('Failed to delete question.');
        }
    }

    public static function regenerateQuestion($setId, $questionId): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyTeacherCanManageSet($decoded, $set);

        if ($set['status'] !== 'draft') {
            Response::error('Cannot regenerate questions on a published set.', 409);
        }

        $existing = $model->getQuestionById((int) $questionId, false);
        if (!$existing || (int) $existing['set_id'] !== (int) $setId) {
            Response::notFound('Question not found in this set.');
        }

        $text = (string) ($set['extracted_text'] ?? '');
        if ($text === '') {
            Response::error('No source PDF text available to regenerate from.', 422);
        }

        $allQuestions = $model->getQuestionsBySet((int) $setId, false);
        $otherPrompts = [];
        foreach ($allQuestions as $q) {
            if ((int) $q['id'] !== (int) $questionId) {
                $otherPrompts[] = $q['prompt'];
            }
        }

        $regen = SqlQuestionGenerator::regenerateOne(
            $text,
            $existing,
            $otherPrompts,
            (int) $set['semester'],
            (string) $set['title'],
            random_int(1, 1000000)
        );
        if (!$regen['ok'] || empty($regen['question'])) {
            Response::error($regen['error'] ?? 'Failed to regenerate question.', 422);
        }

        if ($model->replaceQuestionAndTestCases((int) $questionId, $regen['question'])) {
            Response::success($model->getQuestionById((int) $questionId, true), 'Question regenerated and verified.');
        } else {
            Response::serverError('Failed to save regenerated question.');
        }
    }

    public static function setAttempts($setId): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyTeacherCanManageSet($decoded, $set);

        $attempts = $model->getAttemptsBySet((int) $setId);
        Response::success($attempts);
    }

    // ---- Student Exam & Isolated Attempt Flow ----

    private static function loadAuthorizedStudentAttempt(SqlPractice $model, int $attemptId, array $studentAuth): array
    {
        $attempt = $model->getAttemptById($attemptId);
        if (!$attempt) {
            Response::notFound('Attempt not found.');
        }
        if ((int) $attempt['student_id'] !== (int) $studentAuth['user_id']) {
            Response::forbidden('You cannot access another student\'s attempt.');
        }
        $set = $model->findSetById((int) $attempt['set_id']);
        self::verifyStudentCanAccessSet($studentAuth, $set);

        return ['attempt' => $attempt, 'set' => $set];
    }

    /**
     * Automatically grade & lock any in-progress questions whose server-side deadline has passed.
     * Prevents refresh/reconnect from ever resetting elapsed time.
     */
    private static function syncExpiredQuestions(SqlPractice $model, array &$attempt, array $questions): bool
    {
        if ($attempt['status'] !== 'in_progress') {
            return false;
        }

        $now = time();
        $aqRows = $model->getAttemptQuestions((int) $attempt['id']);
        $aqByQid = [];
        foreach ($aqRows as $row) {
            $aqByQid[(int) $row['question_id']] = $row;
        }

        $changed = false;
        $allLocked = !empty($questions);

        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $aq = $aqByQid[$qid] ?? null;
            if (!$aq) {
                $allLocked = false;
                continue;
            }

            if (in_array($aq['status'], ['submitted', 'timed_out', 'graded'], true)) {
                continue;
            }

            if ($aq['deadline_at'] !== null && $now > ((int) $aq['deadline_at'] + self::TIMER_GRACE_SECONDS)) {
                $graded = SqlSandbox::gradeQuestion(
                    $q,
                    $q['test_cases'] ?? [],
                    (string) ($aq['answer_text'] ?? ''),
                    $aq['selected_option'] !== null ? (int) $aq['selected_option'] : null,
                    false
                );
                $model->finalizeAttemptQuestion(
                    (int) $attempt['id'],
                    $qid,
                    'timed_out',
                    $graded['score'],
                    $graded['max_score'],
                    $graded['feedback'],
                    true
                );
                $changed = true;
            } else {
                $allLocked = false;
            }
        }

        if ($changed) {
            $totalScore = $model->recomputeAttemptScore((int) $attempt['id']);
            $attempt['score'] = $totalScore;
        }

        if ($allLocked && !empty($questions)) {
            $totalScore = $model->recomputeAttemptScore((int) $attempt['id']);
            $maxScore = 0.0;
            foreach ($questions as $q) {
                $maxScore += (float) $q['points'];
            }
            $model->finalizeAttempt((int) $attempt['id'], 'timed_out', $totalScore, $maxScore, 'all_questions_expired');
            $attempt['status'] = 'timed_out';
            $attempt['score'] = $totalScore;
            $attempt['submitted_at'] = $now;
            return true;
        }

        return $changed;
    }

    private static function buildAttemptPayload(SqlPractice $model, array $set, array $attempt, array $questions): array
    {
        $now = time();
        $aqRows = $model->getAttemptQuestions((int) $attempt['id']);
        $aqByQid = [];
        foreach ($aqRows as $r) {
            $aqByQid[(int) $r['question_id']] = $r;
        }

        $sanitizedQuestions = [];
        foreach ($questions as $idx => $q) {
            $qid = (int) $q['id'];
            $visibleTests = array_values(array_filter($q['test_cases'] ?? [], fn($tc) => empty($tc['is_hidden'])));
            $sq = SqlPractice::sanitizeQuestionForStudent($q, $visibleTests);
            $aq = $aqByQid[$qid] ?? null;

            $remaining = null;
            if ($aq && $aq['deadline_at'] !== null) {
                $remaining = max(0, (int) $aq['deadline_at'] - $now);
            } else {
                $remaining = (int) $q['time_limit_seconds'];
            }

            $sq['attempt_state'] = [
                'status' => $aq['status'] ?? 'not_started',
                'started_at' => $aq && $aq['started_at'] !== null ? (int) $aq['started_at'] : null,
                'deadline_at' => $aq && $aq['deadline_at'] !== null ? (int) $aq['deadline_at'] : null,
                'remaining_seconds' => $remaining,
                'timed_out' => $aq ? !empty($aq['timed_out']) : false,
                'answer_text' => $aq['answer_text'] ?? '',
                'selected_option' => $aq && $aq['selected_option'] !== null ? (int) $aq['selected_option'] : null,
                'score' => $aq && $aq['score'] !== null ? (float) $aq['score'] : null,
                'max_score' => (float) $q['points'],
                'feedback' => $aq && !empty($aq['feedback_json']) ? json_decode($aq['feedback_json'], true) : null,
                'submitted_at' => $aq && $aq['submitted_at'] !== null ? (int) $aq['submitted_at'] : null,
            ];

            $sanitizedQuestions[] = $sq;
        }

        return [
            'server_now' => $now,
            'set' => [
                'id' => (int) $set['id'],
                'title' => $set['title'],
                'description' => $set['description'],
                'semester' => (int) $set['semester'],
                'teacher_name' => $set['teacher_name'] ?? null,
            ],
            'attempt' => [
                'id' => (int) $attempt['id'],
                'status' => $attempt['status'],
                'current_question_index' => (int) $attempt['current_question_index'],
                'score' => (float) $attempt['score'],
                'max_score' => (float) $attempt['max_score'],
                'violation_reason' => $attempt['violation_reason'],
                'started_at' => (int) $attempt['started_at'],
                'submitted_at' => $attempt['submitted_at'] !== null ? (int) $attempt['submitted_at'] : null,
            ],
            'questions' => $sanitizedQuestions,
        ];
    }

    public static function startOrResumeAttempt($setId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $set = $model->findSetById((int) $setId);
        self::verifyStudentCanAccessSet($studentAuth, $set);

        $questions = $model->getQuestionsBySet((int) $setId, true);
        if (empty($questions)) {
            Response::error('This SQL Practice set has no questions.', 422);
        }

        $attempt = $model->getAttemptBySetAndStudent((int) $setId, (int) $studentAuth['user_id']);
        if (!$attempt) {
            $attempt = $model->createAttempt(
                (int) $setId,
                (int) $studentAuth['user_id'],
                (int) $studentAuth['student']['semester'],
                $questions
            );
            if (!$attempt) {
                Response::serverError('Could not initialize isolated attempt.');
            }
        }

        // Auto-expire questions whose server deadline elapsed while away/offline
        self::syncExpiredQuestions($model, $attempt, $questions);

        // If attempt is still active, ensure the current question's timer is started
        if ($attempt['status'] === 'in_progress') {
            $idx = max(0, min(count($questions) - 1, (int) $attempt['current_question_index']));
            $currentQ = $questions[$idx];
            $model->openAttemptQuestion(
                (int) $attempt['id'],
                (int) $currentQ['id'],
                (int) $currentQ['time_limit_seconds'],
                $idx
            );
            $attempt = $model->getAttemptById((int) $attempt['id']);
        }

        Response::success(self::buildAttemptPayload($model, $set, $attempt, $questions));
    }

    public static function openQuestion($attemptId, $questionId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $ctx = self::loadAuthorizedStudentAttempt($model, (int) $attemptId, $studentAuth);
        $attempt = $ctx['attempt'];
        $set = $ctx['set'];

        if ($attempt['status'] !== 'in_progress') {
            Response::error('This attempt is already finalized.', 409);
        }

        $questions = $model->getQuestionsBySet((int) $set['id'], true);
        self::syncExpiredQuestions($model, $attempt, $questions);
        if ($attempt['status'] !== 'in_progress') {
            Response::success(self::buildAttemptPayload($model, $set, $attempt, $questions), 'Attempt finalized due to timer expiry.');
        }

        $targetIdx = -1;
        $targetQ = null;
        foreach ($questions as $idx => $q) {
            if ((int) $q['id'] === (int) $questionId) {
                $targetIdx = $idx;
                $targetQ = $q;
                break;
            }
        }
        if (!$targetQ) {
            Response::notFound('Question not found in this attempt.');
        }

        $aq = $model->openAttemptQuestion((int) $attemptId, (int) $questionId, (int) $targetQ['time_limit_seconds'], $targetIdx);
        $now = time();
        $remaining = $aq && $aq['deadline_at'] !== null ? max(0, (int) $aq['deadline_at'] - $now) : (int) $targetQ['time_limit_seconds'];

        Response::success([
            'server_now' => $now,
            'question_id' => (int) $questionId,
            'current_question_index' => $targetIdx,
            'started_at' => $aq && $aq['started_at'] !== null ? (int) $aq['started_at'] : null,
            'deadline_at' => $aq && $aq['deadline_at'] !== null ? (int) $aq['deadline_at'] : null,
            'remaining_seconds' => $remaining,
            'status' => $aq['status'] ?? 'in_progress',
        ]);
    }

    public static function saveQuestionAnswer($attemptId, $questionId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $ctx = self::loadAuthorizedStudentAttempt($model, (int) $attemptId, $studentAuth);
        $attempt = $ctx['attempt'];
        $set = $ctx['set'];

        if ($attempt['status'] !== 'in_progress') {
            Response::error('Attempt already submitted.', 409);
        }

        $aq = $model->getAttemptQuestion((int) $attemptId, (int) $questionId);
        if (!$aq) {
            Response::notFound('Question not found in this attempt.');
        }
        if (in_array($aq['status'], ['submitted', 'timed_out', 'graded'], true)) {
            Response::error('This question is already locked.', 409);
        }

        $now = time();
        if ($aq['deadline_at'] !== null && $now > ((int) $aq['deadline_at'] + self::TIMER_GRACE_SECONDS)) {
            $questions = $model->getQuestionsBySet((int) $set['id'], true);
            self::syncExpiredQuestions($model, $attempt, $questions);
            Response::error('Time limit expired for this question. Your last saved answer has been graded.', 409);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $answerText = isset($data['answer_text']) ? (string) $data['answer_text'] : (string) ($aq['answer_text'] ?? '');
        $selectedOption = array_key_exists('selected_option', $data) && $data['selected_option'] !== null
            ? (int) $data['selected_option']
            : ($aq['selected_option'] !== null ? (int) $aq['selected_option'] : null);

        if (strlen($answerText) > SqlSandbox::MAX_QUERY_LENGTH) {
            Response::validationError(['answer_text' => 'Answer exceeds maximum allowed length.']);
        }

        $model->saveAttemptQuestionAnswer((int) $attemptId, (int) $questionId, $answerText, $selectedOption);
        Response::success(['saved_at' => $now, 'question_id' => (int) $questionId], 'Answer saved.');
    }

    public static function runQuestionSample($attemptId, $questionId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $ctx = self::loadAuthorizedStudentAttempt($model, (int) $attemptId, $studentAuth);
        $attempt = $ctx['attempt'];
        $set = $ctx['set'];

        if ($attempt['status'] !== 'in_progress') {
            Response::error('Attempt already submitted.', 409);
        }

        $question = $model->getQuestionById((int) $questionId, false);
        if (!$question || (int) $question['set_id'] !== (int) $set['id']) {
            Response::notFound('Question not found in this set.');
        }

        $aq = $model->getAttemptQuestion((int) $attemptId, (int) $questionId);
        if (!$aq || in_array($aq['status'], ['submitted', 'timed_out', 'graded'], true)) {
            Response::error('This question is already locked.', 409);
        }

        $now = time();
        if ($aq['deadline_at'] !== null && $now > ((int) $aq['deadline_at'] + self::TIMER_GRACE_SECONDS)) {
            Response::error('Time limit expired for this question.', 409);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $sql = isset($data['answer_text']) ? (string) $data['answer_text'] : (string) ($aq['answer_text'] ?? '');

        // Save student's current query alongside running it
        $model->saveAttemptQuestionAnswer((int) $attemptId, (int) $questionId, $sql, null);
        $model->touchLastRun((int) $attemptId, (int) $questionId);

        // Fetch ONLY visible sample test cases (is_hidden = 0)!
        $visibleTestCases = $model->getTestCasesByQuestion((int) $questionId, false);
        $runResult = SqlSandbox::runSampleTests($question, $visibleTestCases, $sql);

        Response::success($runResult);
    }

    public static function submitQuestion($attemptId, $questionId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $ctx = self::loadAuthorizedStudentAttempt($model, (int) $attemptId, $studentAuth);
        $attempt = $ctx['attempt'];
        $set = $ctx['set'];

        if ($attempt['status'] !== 'in_progress') {
            Response::error('Attempt is already finalized.', 409);
        }

        $questions = $model->getQuestionsBySet((int) $set['id'], true);
        $targetQ = null;
        foreach ($questions as $q) {
            if ((int) $q['id'] === (int) $questionId) {
                $targetQ = $q;
                break;
            }
        }
        if (!$targetQ) {
            Response::notFound('Question not found in this set.');
        }

        $aq = $model->getAttemptQuestion((int) $attemptId, (int) $questionId);
        if (!$aq) {
            Response::notFound('Question state not found.');
        }

        if (in_array($aq['status'], ['submitted', 'timed_out', 'graded'], true)) {
            Response::success([
                'question_id' => (int) $questionId,
                'status' => $aq['status'],
                'score' => (float) $aq['score'],
                'max_score' => (float) $aq['max_score'],
                'feedback' => $aq['feedback_json'] ? json_decode($aq['feedback_json'], true) : null,
                'attempt_status' => $attempt['status'],
                'attempt_score' => (float) $attempt['score'],
            ], 'Question was already submitted.');
        }

        $now = time();
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $isTimeout = !empty($data['timed_out']) || ($aq['deadline_at'] !== null && $now > (int) $aq['deadline_at']);
        $isPastGrace = ($aq['deadline_at'] !== null && $now > ((int) $aq['deadline_at'] + self::TIMER_GRACE_SECONDS));

        // Only accept fresh answer bytes if within deadline + grace period
        if (!$isPastGrace) {
            $answerText = array_key_exists('answer_text', $data) ? (string) $data['answer_text'] : (string) ($aq['answer_text'] ?? '');
            $selectedOption = array_key_exists('selected_option', $data) && $data['selected_option'] !== null
                ? (int) $data['selected_option']
                : ($aq['selected_option'] !== null ? (int) $aq['selected_option'] : null);
        } else {
            $answerText = (string) ($aq['answer_text'] ?? '');
            $selectedOption = $aq['selected_option'] !== null ? (int) $aq['selected_option'] : null;
        }

        $graded = SqlSandbox::gradeQuestion(
            $targetQ,
            $targetQ['test_cases'] ?? [],
            $answerText,
            $selectedOption,
            false // NEVER expose hidden test fixtures/expected/reference answers to student!
        );

        $qStatus = $isTimeout ? 'timed_out' : 'submitted';
        $model->finalizeAttemptQuestion(
            (int) $attemptId,
            (int) $questionId,
            $qStatus,
            $graded['score'],
            $graded['max_score'],
            $graded['feedback'],
            $isTimeout,
            $answerText,
            $selectedOption
        );

        $totalScore = $model->recomputeAttemptScore((int) $attemptId);

        // If every question is now finalized, close the attempt too
        $allAq = $model->getAttemptQuestions((int) $attemptId);
        $allDone = true;
        foreach ($allAq as $row) {
            if (!in_array($row['status'], ['submitted', 'timed_out', 'graded'], true)) {
                $allDone = false;
                break;
            }
        }
        $attemptStatus = $attempt['status'];
        if ($allDone) {
            $maxScore = 0.0;
            foreach ($questions as $q) {
                $maxScore += (float) $q['points'];
            }
            $attemptStatus = 'submitted';
            $model->finalizeAttempt((int) $attemptId, $attemptStatus, $totalScore, $maxScore, null);
        }

        Response::success([
            'question_id' => (int) $questionId,
            'status' => $qStatus,
            'timed_out' => $isTimeout,
            'score' => $graded['score'],
            'max_score' => $graded['max_score'],
            'feedback' => $graded['feedback'],
            'attempt_status' => $attemptStatus,
            'attempt_score' => $totalScore,
        ], $isTimeout ? 'Question time expired and answer graded.' : 'Question submitted and graded.');
    }

    public static function submitAttempt($attemptId): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $ctx = self::loadAuthorizedStudentAttempt($model, (int) $attemptId, $studentAuth);
        $attempt = $ctx['attempt'];
        $set = $ctx['set'];

        if ($attempt['status'] !== 'in_progress') {
            Response::success(self::buildResultsPayload($model, $set, $attempt, false), 'Attempt already submitted.');
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $reason = isset($data['violation_reason']) ? trim((string) $data['violation_reason']) : null;
        $submittedStatus = ($reason === 'tab_switch')
            ? 'tab_switch_submitted'
            : (!empty($data['timed_out']) ? 'timed_out' : 'submitted');

        $incomingAnswers = is_array($data['answers'] ?? null) ? $data['answers'] : [];
        $questions = $model->getQuestionsBySet((int) $set['id'], true);
        $aqRows = $model->getAttemptQuestions((int) $attemptId);
        $aqByQid = [];
        foreach ($aqRows as $row) {
            $aqByQid[(int) $row['question_id']] = $row;
        }

        $now = time();
        $totalScore = 0.0;
        $maxScore = 0.0;

        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $maxScore += (float) $q['points'];
            $aq = $aqByQid[$qid] ?? null;

            if ($aq && in_array($aq['status'], ['submitted', 'timed_out', 'graded'], true)) {
                $totalScore += (float) ($aq['score'] ?? 0);
                continue;
            }

            $isPastGrace = ($aq && $aq['deadline_at'] !== null && $now > ((int) $aq['deadline_at'] + self::TIMER_GRACE_SECONDS));
            $incoming = $incomingAnswers[(string) $qid] ?? $incomingAnswers[$qid] ?? null;

            $answerText = $aq ? (string) ($aq['answer_text'] ?? '') : '';
            $selectedOption = ($aq && $aq['selected_option'] !== null) ? (int) $aq['selected_option'] : null;

            if (!$isPastGrace && is_array($incoming)) {
                if (array_key_exists('answer_text', $incoming)) {
                    $answerText = (string) $incoming['answer_text'];
                }
                if (array_key_exists('selected_option', $incoming) && $incoming['selected_option'] !== null) {
                    $selectedOption = (int) $incoming['selected_option'];
                }
            }

            $graded = SqlSandbox::gradeQuestion(
                $q,
                $q['test_cases'] ?? [],
                $answerText,
                $selectedOption,
                false
            );

            $qFinalStatus = $isPastGrace ? 'timed_out' : 'submitted';
            $model->finalizeAttemptQuestion(
                (int) $attemptId,
                $qid,
                $qFinalStatus,
                $graded['score'],
                $graded['max_score'],
                $graded['feedback'],
                $isPastGrace,
                $answerText,
                $selectedOption
            );

            $totalScore += $graded['score'];
        }

        $totalScore = round($totalScore, 2);
        $maxScore = round($maxScore, 2);
        $model->finalizeAttempt((int) $attemptId, $submittedStatus, $totalScore, $maxScore, $reason);

        $updatedAttempt = $model->getAttemptById((int) $attemptId);
        Response::success(
            self::buildResultsPayload($model, $set, $updatedAttempt, false),
            $submittedStatus === 'tab_switch_submitted'
                ? 'Tab switch detected. Attempt automatically submitted and graded.'
                : 'SQL Practice submitted and graded.'
        );
    }

    public static function getAttemptResults($attemptId): void
    {
        $decoded = self::requireAuth();
        $model = new SqlPractice();
        $attempt = $model->getAttemptById((int) $attemptId);
        if (!$attempt) {
            Response::notFound('Attempt not found.');
        }

        $set = $model->findSetById((int) $attempt['set_id']);
        $isTeacherViewer = false;

        if ($decoded['role'] === 'student') {
            $studentAuth = self::requireStudent();
            if ((int) $attempt['student_id'] !== (int) $studentAuth['user_id']) {
                Response::forbidden('You cannot view another student\'s results.');
            }
            self::verifyStudentCanAccessSet($studentAuth, $set);
        } elseif ($decoded['role'] === 'teacher' || $decoded['role'] === 'admin') {
            self::verifyTeacherCanManageSet($decoded, $set);
            $isTeacherViewer = true;
        } else {
            Response::forbidden('Access denied.');
        }

        if ($attempt['status'] === 'in_progress') {
            Response::error('Results are released after the attempt is submitted.', 409);
        }

        Response::success(self::buildResultsPayload($model, $set, $attempt, $isTeacherViewer));
    }

    public static function myAttempts(): void
    {
        $studentAuth = self::requireStudent();
        $model = new SqlPractice();
        $rows = $model->getAttemptsByStudent((int) $studentAuth['user_id']);
        $studentSem = (int) $studentAuth['student']['semester'];

        // Strictly return attempts for student's current semester only
        $filtered = [];
        foreach ($rows as $r) {
            if ((int) $r['semester'] !== $studentSem) {
                continue;
            }
            $max = (float) ($r['max_score'] ?? 0);
            $score = (float) ($r['score'] ?? 0);
            $r['percentage'] = $max > 0 ? round(($score / $max) * 100) : 0;
            $filtered[] = $r;
        }

        Response::success($filtered);
    }

    private static function buildResultsPayload(SqlPractice $model, array $set, array $attempt, bool $isTeacherViewer): array
    {
        $questions = $model->getQuestionsBySet((int) $set['id'], true);
        $aqRows = $model->getAttemptQuestions((int) $attempt['id']);
        $aqByQid = [];
        foreach ($aqRows as $row) {
            $aqByQid[(int) $row['question_id']] = $row;
        }

        $items = [];
        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $aq = $aqByQid[$qid] ?? null;
            $feedback = ($aq && !empty($aq['feedback_json'])) ? json_decode($aq['feedback_json'], true) : null;

            // Extra defense-in-depth: strip any preview details on hidden tests for students
            if (!$isTeacherViewer && is_array($feedback) && isset($feedback['test_results']) && is_array($feedback['test_results'])) {
                foreach ($feedback['test_results'] as &$tr) {
                    if (!empty($tr['is_hidden'])) {
                        unset($tr['expected_preview'], $tr['actual_preview'], $tr['fixture_sql']);
                    }
                }
                unset($tr);
            }

            $visibleExpectedOutputs = [];
            if (in_array($q['question_type'] ?? 'query', ['query', 'dml', 'ddl'], true)) {
                foreach ($q['test_cases'] ?? [] as $tc) {
                    if (!empty($tc['is_hidden']) && !$isTeacherViewer) {
                        continue;
                    }
                    $expectedDecoded = json_decode($tc['expected_result_json'] ?? 'null', true);
                    if (is_array($expectedDecoded) && isset($expectedDecoded['columns'], $expectedDecoded['rows'])) {
                        $visibleExpectedOutputs[] = [
                            'name' => !empty($tc['is_hidden']) ? (($tc['name'] ?? 'Hidden Test') . ' (Hidden)') : ($tc['name'] ?? 'Sample Test'),
                            'is_hidden' => !empty($tc['is_hidden']),
                            'expected_preview' => [
                                'columns' => $expectedDecoded['columns'],
                                'rows' => array_slice($expectedDecoded['rows'], 0, 20),
                                'row_count' => count($expectedDecoded['rows']),
                            ],
                        ];
                    }
                }
            }

            $item = [
                'question_id' => $qid,
                'question_type' => $q['question_type'],
                'topic' => $q['topic'],
                'difficulty' => $q['difficulty'],
                'prompt' => $q['prompt'],
                'grading_criteria' => $q['grading_criteria'],
                'student_answer' => $aq['answer_text'] ?? '',
                'selected_option' => $aq && $aq['selected_option'] !== null ? (int) $aq['selected_option'] : null,
                'status' => $aq['status'] ?? 'not_started',
                'timed_out' => $aq ? !empty($aq['timed_out']) : false,
                'score' => $aq && $aq['score'] !== null ? (float) $aq['score'] : 0.0,
                'max_score' => (float) $q['points'],
                'feedback' => $feedback,
                'visible_expected_outputs' => $visibleExpectedOutputs,
            ];

            // Reference SQL is released ONLY after an attempt is finalized (getAttemptResults blocks in_progress).
            // Drafts, source PDFs, and hidden test fixtures/expected outputs remain private to teachers/admins.
            if (in_array($q['question_type'] ?? 'query', ['query', 'dml', 'ddl'], true)) {
                $item['reference_sql'] = $q['reference_sql'];
            }

            // Only teachers/admins see hidden test details and private MCQ correct option metadata
            if ($isTeacherViewer) {
                $item['correct_option'] = $q['correct_option'] !== null ? (int) $q['correct_option'] : null;
            }

            $items[] = $item;
        }

        $score = (float) ($attempt['score'] ?? 0);
        $maxScore = (float) ($attempt['max_score'] ?? 0);
        $percentage = $maxScore > 0 ? min(100, round(($score / $maxScore) * 100)) : 0;

        return [
            'attempt' => [
                'id' => (int) $attempt['id'],
                'set_id' => (int) $attempt['set_id'],
                'status' => $attempt['status'],
                'score' => $score,
                'max_score' => $maxScore,
                'percentage' => $percentage,
                'violation_reason' => $attempt['violation_reason'],
                'started_at' => (int) $attempt['started_at'],
                'submitted_at' => $attempt['submitted_at'] !== null ? (int) $attempt['submitted_at'] : null,
            ],
            'set' => [
                'id' => (int) $set['id'],
                'title' => $set['title'],
                'description' => $set['description'],
                'semester' => (int) $set['semester'],
                'teacher_name' => $set['teacher_name'] ?? null,
            ],
            'questions' => $items,
        ];
    }
}
