<?php
require_once __DIR__ . '/../models/Quiz.php';
require_once __DIR__ . '/../models/Student.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/JWTHandler.php';
require_once __DIR__ . '/../utils/QuizAiGenerator.php';

class QuizController
{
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

    private static function requireManager($quiz = null): array
    {
        $decoded = self::requireAuth();
        if (!in_array($decoded['role'], ['teacher', 'admin'], true)) {
            Response::forbidden('Only teachers or admins can manage quizzes');
        }
        if ($quiz && $decoded['role'] !== 'admin' && (int) $quiz['created_by_teacher_id'] !== (int) $decoded['user_id']) {
            Response::forbidden('You can only modify quizzes you created');
        }
        return $decoded;
    }

    private static function requireEligibleStudent(array $quiz): array
    {
        $decoded = self::requireAuth();
        if ($decoded['role'] !== 'student') {
            Response::forbidden('Only students can access this quiz endpoint');
        }
        if (($quiz['status'] ?? 'published') !== 'published') {
            Response::notFound('Quiz not found');
        }
        $studentModel = new Student();
        $student = $studentModel->findById($decoded['user_id']);
        if (!$student) {
            Response::unauthorized('Student account not found');
        }
        $quizSem = (int) ($quiz['semester'] ?? 0);
        if ($quizSem !== 0 && (int) $student['semester'] !== $quizSem) {
            Response::forbidden('This examination is not assigned to your semester');
        }
        if (!empty($quiz['scheduled_at']) && strtotime($quiz['scheduled_at']) > time()) {
            Response::forbidden('This examination is not yet open');
        }
        $decoded['student'] = $student;
        return $decoded;
    }

    public static function index()
    {
        $decoded = self::requireAuth();
        $quiz = new Quiz();
        $quizzes = [];

        if ($decoded['role'] === 'student') {
            $studentModel = new Student();
            $student = $studentModel->findById($decoded['user_id']);
            if ($student) {
                $quizzes = $quiz->getBySemester($student['semester']);
            }
        } elseif ($decoded['role'] === 'teacher') {
            $quizzes = $quiz->getByTeacher($decoded['user_id']);
        } elseif ($decoded['role'] === 'admin') {
            $quizzes = $quiz->getAll();
        } else {
            Response::forbidden('Access denied');
        }

        Response::success($quizzes);
    }

    public static function store()
    {
        try {
            $decoded = self::requireManager();
            $data = json_decode(file_get_contents("php://input"));

            if (!isset($data->title) || trim((string) $data->title) === '' || !isset($data->duration) || !isset($data->maxMarks)) {
                Response::error('Missing required fields');
                return;
            }

            $title = trim((string) $data->title);
            $semester = isset($data->semester) ? (int) $data->semester : 1;
            $quiz = new Quiz();

            // Prevent duplicate quiz entries for the same title + semester
            if ($quiz->findDuplicate($title, $semester)) {
                Response::error("A quiz titled \"{$title}\" already exists for this semester.", 409);
            }

            $quiz->title = $title;
            $quiz->description = $data->description ?? '';
            $quiz->duration_minutes = (int) $data->duration;
            $quiz->total_marks = (int) $data->maxMarks;
            $quiz->semester = $semester;
            $quiz->created_by_teacher_id = (int) $decoded['user_id'];
            $quiz->scheduled_at = !empty($data->scheduledAt) ? date('Y-m-d H:i:s', strtotime($data->scheduledAt)) : null;
            $quiz->subject = trim((string) ($data->subject ?? 'General')) ?: 'General';
            $quiz->difficulty = trim((string) ($data->difficulty ?? 'Mixed')) ?: 'Mixed';
            $quiz->negative_marking = max(0, (float) ($data->negativeMarking ?? $data->negative_marking ?? 0));
            $quiz->easy_percentage = isset($data->easyPercentage) ? (int) $data->easyPercentage : (isset($data->easy_percentage) ? (int) $data->easy_percentage : 50);
            $quiz->moderate_percentage = isset($data->moderatePercentage) ? (int) $data->moderatePercentage : (isset($data->moderate_percentage) ? (int) $data->moderate_percentage : 50);
            $quiz->randomize_questions = !empty($data->randomizeQuestions) || !empty($data->randomize_questions) ? 1 : 0;
            $quiz->randomize_options = !empty($data->randomizeOptions) || !empty($data->randomize_options) ? 1 : 0;
            $quiz->require_guidelines = isset($data->requireGuidelines) ? ($data->requireGuidelines ? 1 : 0) : (isset($data->require_guidelines) ? ($data->require_guidelines ? 1 : 0) : 1);
            $quiz->instructions_json = isset($data->instructions)
                ? (is_string($data->instructions) ? $data->instructions : json_encode($data->instructions))
                : null;

            if ($quiz->create()) {
                Response::success($quiz->findById($quiz->id), 'Quiz created successfully', 201);
            } else {
                Response::error('Failed to create quiz');
            }
        } catch (Exception $e) {
            error_log("Error in store quiz: " . $e->getMessage());
            Response::error('Failed to create quiz: ' . $e->getMessage(), 500);
        }
    }

    public static function show($id)
    {
        $decoded = self::requireAuth();
        $quiz = new Quiz();
        $data = $quiz->findById($id);
        if (!$data) {
            Response::notFound('Quiz not found');
        }
        if ($decoded['role'] === 'student') {
            self::requireEligibleStudent($data);
        } elseif ($decoded['role'] === 'teacher' && ($data['status'] ?? 'published') !== 'published') {
            self::requireManager($data);
        }
        Response::success($data);
    }

    public static function update($id)
    {
        $data = json_decode(file_get_contents("php://input"));
        $quiz = new Quiz();
        $existing = $quiz->findById($id);

        if (!$existing) {
            Response::notFound('Quiz not found');
        }

        self::requireManager($existing);

        $title = isset($data->title) ? trim((string) $data->title) : (string) $existing['title'];
        $semester = isset($data->semester) ? (int) $data->semester : (int) $existing['semester'];
        if ($title === '') {
            Response::validationError(['title' => 'Title cannot be empty']);
        }
        if ($quiz->findDuplicate($title, $semester, (int) $id)) {
            Response::error("Another quiz titled \"{$title}\" already exists for this semester.", 409);
        }

        $quiz->id = (int) $id;
        $quiz->title = $title;
        $quiz->description = $data->description ?? $existing['description'];
        $quiz->duration_minutes = (int) ($data->duration ?? $data->duration_minutes ?? $existing['duration_minutes']);
        $quiz->total_marks = (int) ($data->maxMarks ?? $data->total_marks ?? $existing['total_marks']);
        $quiz->semester = $semester;
        $quiz->scheduled_at = isset($data->scheduledAt)
            ? (!empty($data->scheduledAt) ? date('Y-m-d H:i:s', strtotime($data->scheduledAt)) : null)
            : $existing['scheduled_at'];
        $quiz->subject = trim((string) ($data->subject ?? $existing['subject'] ?? 'General')) ?: 'General';
        $quiz->difficulty = trim((string) ($data->difficulty ?? $existing['difficulty'] ?? 'Mixed')) ?: 'Mixed';
        $quiz->negative_marking = isset($data->negativeMarking)
            ? max(0, (float) $data->negativeMarking)
            : (isset($data->negative_marking) ? max(0, (float) $data->negative_marking) : (float) ($existing['negative_marking'] ?? 0));
        $quiz->easy_percentage = isset($data->easyPercentage)
            ? (int) $data->easyPercentage
            : (isset($data->easy_percentage) ? (int) $data->easy_percentage : (int) ($existing['easy_percentage'] ?? 50));
        $quiz->moderate_percentage = isset($data->moderatePercentage)
            ? (int) $data->moderatePercentage
            : (isset($data->moderate_percentage) ? (int) $data->moderate_percentage : (int) ($existing['moderate_percentage'] ?? 50));
        $quiz->randomize_questions = isset($data->randomizeQuestions)
            ? ($data->randomizeQuestions ? 1 : 0)
            : (isset($data->randomize_questions) ? ($data->randomize_questions ? 1 : 0) : (int) ($existing['randomize_questions'] ?? 0));
        $quiz->randomize_options = isset($data->randomizeOptions)
            ? ($data->randomizeOptions ? 1 : 0)
            : (isset($data->randomize_options) ? ($data->randomize_options ? 1 : 0) : (int) ($existing['randomize_options'] ?? 0));
        $quiz->require_guidelines = isset($data->requireGuidelines)
            ? ($data->requireGuidelines ? 1 : 0)
            : (isset($data->require_guidelines) ? ($data->require_guidelines ? 1 : 0) : (int) ($existing['require_guidelines'] ?? 1));
        $quiz->instructions_json = isset($data->instructions)
            ? (is_string($data->instructions) ? $data->instructions : json_encode($data->instructions))
            : ($existing['instructions_json'] ?? null);

        if ($quiz->update()) {
            Response::success($quiz->findById($id), 'Quiz updated successfully');
        } else {
            Response::error('Failed to update quiz');
        }
    }

    public static function destroy($id)
    {
        $quiz = new Quiz();
        $existing = $quiz->findById($id);

        if (!$existing) {
            Response::notFound('Quiz not found');
        }

        self::requireManager($existing);

        $quiz->id = (int) $id;
        if ($quiz->delete()) {
            Response::success(null, 'Quiz deleted successfully');
        } else {
            Response::error('Failed to delete quiz');
        }
    }

    public static function getQuestions($id)
    {
        $decoded = self::requireAuth();
        $quiz = new Quiz();
        $quizData = $quiz->findById($id);
        if (!$quizData) {
            Response::notFound('Quiz not found');
        }

        if ($decoded['role'] === 'student') {
            self::requireEligibleStudent($quizData);
            $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, (int) $decoded['user_id']);
            // Only return answers to students AFTER submission (for StudentMarks review)
            $isCompleted = $attempt && ($attempt['status'] ?? 'submitted') !== 'in_progress';
            if (!$isCompleted) {
                Response::forbidden('Use the Pre-Examination Guidelines page and Start Examination to begin this quiz.');
            }
        } elseif ($decoded['role'] === 'teacher' && ($quizData['status'] ?? 'published') !== 'published') {
            self::requireManager($quizData);
        }

        $questions = $quiz->getQuestions($id);

        $mappedQuestions = array_map(function ($q) {
            return [
                'id' => $q['id'],
                'quiz_id' => $q['quiz_id'],
                'question' => $q['question_text'],
                'question_type' => $q['question_type'] ?? 'multiple_choice',
                'options' => json_decode($q['options_json'] ?? '[]'),
                'correctAnswer' => $q['correct_answer'],
                'marks' => $q['marks'],
                'topic' => $q['topic'] ?? 'General',
                'difficulty' => $q['difficulty'] ?? 'Easy',
                'explanation' => $q['explanation'] ?? '',
                'acceptedAnswers' => $q['accepted_answers_json'] ? json_decode($q['accepted_answers_json']) : null,
                'sourceReference' => $q['source_reference'] ?? '',
                'markingCriteria' => $q['marking_criteria'] ?? '',
            ];
        }, $questions);

        Response::success($mappedQuestions);
    }

    public static function addQuestion($quiz_id)
    {
        try {
            $quiz = new Quiz();
            $existingQuiz = $quiz->findById($quiz_id);
            if (!$existingQuiz) {
                Response::notFound('Quiz not found');
            }
            self::requireManager($existingQuiz);

            $data = json_decode(file_get_contents("php://input"));

            if (!isset($data->question) || !isset($data->correctAnswer) || !isset($data->marks)) {
                Response::error('Missing required fields');
                return;
            }

            $qType = $data->question_type ?? $data->questionType ?? 'multiple_choice';
            $options = $data->options ?? [];

            $questionId = $quiz->addQuestion(
                $quiz_id,
                $data->question,
                $options,
                $data->correctAnswer,
                $data->marks,
                $qType,
                $data->topic ?? 'General',
                $data->difficulty ?? 'Easy',
                $data->explanation ?? '',
                $data->acceptedAnswers ?? $data->accepted_answers ?? null,
                $data->sourceReference ?? $data->source_reference ?? '',
                $data->markingCriteria ?? $data->marking_criteria ?? ''
            );

            if ($questionId) {
                Response::success([
                    'id' => $questionId,
                    'question' => $data->question,
                    'question_type' => $qType,
                    'options' => $options,
                    'correct_answer' => $data->correctAnswer,
                    'marks' => $data->marks,
                    'topic' => $data->topic ?? 'General',
                    'difficulty' => $data->difficulty ?? 'Easy',
                    'explanation' => $data->explanation ?? '',
                    'sourceReference' => $data->sourceReference ?? $data->source_reference ?? '',
                    'markingCriteria' => $data->markingCriteria ?? $data->marking_criteria ?? '',
                ], 'Question added successfully', 201);
            } else {
                Response::error('Failed to add question');
            }
        } catch (Exception $e) {
            error_log("Error in addQuestion: " . $e->getMessage());
            Response::error('Failed to add question: ' . $e->getMessage(), 500);
        }
    }

    public static function bulkAddQuestions($quizId)
    {
        $quiz = new Quiz();
        $existingQuiz = $quiz->findById($quizId);
        if (!$existingQuiz) {
            Response::notFound('Quiz not found');
        }
        self::requireManager($existingQuiz);

        $data = json_decode(file_get_contents("php://input"), true);
        if (!is_array($data)) {
            Response::error('Invalid data format. Expected array of questions.');
            return;
        }

        if ($quiz->addQuestions($quizId, $data)) {
            Response::success(['count' => count($data)], 'Questions added successfully', 201);
        } else {
            Response::error('Failed to add questions');
        }
    }

    public static function deleteQuestion($quizId, $questionId)
    {
        $quiz = new Quiz();
        $existingQuiz = $quiz->findById($quizId);
        if (!$existingQuiz) {
            Response::notFound('Quiz not found');
        }
        self::requireManager($existingQuiz);

        if ($quiz->deleteQuestion($questionId)) {
            Response::success(null, 'Question deleted successfully');
        } else {
            Response::error('Failed to delete question. DB Error.');
        }
    }

    public static function updateQuestion($quizId, $questionId)
    {
        $quiz = new Quiz();
        $existingQuiz = $quiz->findById($quizId);
        if (!$existingQuiz) {
            Response::notFound('Quiz not found');
        }
        self::requireManager($existingQuiz);

        $data = json_decode(file_get_contents("php://input"));
        if (!isset($data->question) || !isset($data->correctAnswer) || !isset($data->marks)) {
            Response::error('Missing required fields');
            return;
        }

        if ($quiz->updateQuestion(
            $questionId,
            $data->question,
            $data->options ?? [],
            $data->correctAnswer,
            $data->marks,
            $data->question_type ?? $data->questionType ?? null,
            $data->topic ?? null,
            $data->difficulty ?? null,
            $data->explanation ?? null,
            $data->acceptedAnswers ?? $data->accepted_answers ?? null,
            $data->sourceReference ?? $data->source_reference ?? null,
            $data->markingCriteria ?? $data->marking_criteria ?? null
        )) {
            Response::success(null, 'Question updated successfully');
        } else {
            Response::error('Failed to update question');
        }
    }

    // ---- Pre-Examination Guidelines, Timed Attempt Start, Auto-Save & Results ----

    public static function guidelines($id): void
    {
        $quiz = new Quiz();
        $quizData = $quiz->findById($id);
        if (!$quizData) {
            Response::notFound('Quiz not found');
        }

        $decoded = self::requireAuth();
        $attempt = null;
        if ($decoded['role'] === 'student') {
            self::requireEligibleStudent($quizData);
            $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, (int) $decoded['user_id']);
        }

        $questions = $quiz->getQuestions($id);
        $typeBreakdown = [];
        $computedMaxMarks = 0;
        $topics = [];
        foreach ($questions as $q) {
            $type = $q['question_type'] ?? 'multiple_choice';
            $marks = (float) ($q['marks'] ?? 1);
            $computedMaxMarks += $marks;
            if (!isset($typeBreakdown[$type])) {
                $typeBreakdown[$type] = ['type' => $type, 'count' => 0, 'marks' => 0];
            }
            $typeBreakdown[$type]['count']++;
            $typeBreakdown[$type]['marks'] += $marks;
            $t = trim((string) ($q['topic'] ?? 'General'));
            if ($t !== '' && !in_array($t, $topics, true)) {
                $topics[] = $t;
            }
        }

        $customInstructions = [];
        if (!empty($quizData['instructions_json'])) {
            $parsedInst = json_decode($quizData['instructions_json'], true);
            if (is_array($parsedInst)) {
                $customInstructions = $parsedInst;
            }
        }

        Response::success([
            'id' => (int) $quizData['id'],
            'title' => $quizData['title'],
            'description' => $quizData['description'],
            'subject' => $quizData['subject'] ?? 'General',
            'difficulty' => $quizData['difficulty'] ?? 'Mixed',
            'semester' => (int) $quizData['semester'],
            'duration_minutes' => (int) $quizData['duration_minutes'],
            'total_marks' => (int) ($quizData['total_marks'] ?: $computedMaxMarks),
            'question_count' => count($questions),
            'negative_marking' => (float) ($quizData['negative_marking'] ?? 0),
            'easy_percentage' => (int) ($quizData['easy_percentage'] ?? 50),
            'moderate_percentage' => (int) ($quizData['moderate_percentage'] ?? 50),
            'randomize_questions' => !empty($quizData['randomize_questions']),
            'randomize_options' => !empty($quizData['randomize_options']),
            'require_guidelines' => isset($quizData['require_guidelines']) ? !empty($quizData['require_guidelines']) : true,
            'question_type_breakdown' => array_values($typeBreakdown),
            'topics' => $topics,
            'custom_instructions' => $customInstructions,
            'existing_attempt' => $attempt ? [
                'id' => (int) $attempt['id'],
                'status' => $attempt['status'] ?? 'submitted',
                'deadline_at' => $attempt['deadline_at'] !== null ? (int) $attempt['deadline_at'] : null,
            ] : null,
            'server_now' => time(),
        ]);
    }

    private static function seededOrder(array $items, int $seed): array
    {
        $n = count($items);
        if ($n <= 1) {
            return $items;
        }
        $state = ($seed & 0x7FFFFFFF) ?: 7919;
        for ($i = $n - 1; $i > 0; $i--) {
            $state = (int) (($state * 1103515245 + 12345) & 0x7FFFFFFF);
            $j = $state % ($i + 1);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }
        return $items;
    }

    private static function sanitizeQuestionsForExam(array $quizData, array $questions, ?array $orderIds, int $attemptId): array
    {
        $byId = [];
        foreach ($questions as $q) {
            $byId[(int) $q['id']] = $q;
        }

        $ordered = [];
        if (!empty($orderIds)) {
            foreach ($orderIds as $qid) {
                if (isset($byId[(int) $qid])) {
                    $ordered[] = $byId[(int) $qid];
                    unset($byId[(int) $qid]);
                }
            }
        }
        foreach ($byId as $remaining) {
            $ordered[] = $remaining;
        }

        $randomizeOptions = !empty($quizData['randomize_options']);

        return array_values(array_map(function ($q) use ($randomizeOptions, $attemptId) {
            $rawOptions = json_decode($q['options_json'] ?? '[]', true);
            if (!is_array($rawOptions)) {
                $rawOptions = [];
            }
            $optionItems = [];
            foreach ($rawOptions as $origIdx => $optText) {
                $optionItems[] = ['index' => (int) $origIdx, 'text' => $optText];
            }

            $qType = $q['question_type'] ?? 'multiple_choice';
            // Randomize options for MCQs/competency when enabled (preserve canonical order for True/False & Assertion-Reasoning)
            if ($randomizeOptions && in_array($qType, ['multiple_choice', 'competency_based'], true) && count($optionItems) > 1) {
                $optionItems = self::seededOrder($optionItems, ($attemptId * 131) ^ ((int) $q['id'] * 997));
            }

            return [
                'id' => (int) $q['id'],
                'quiz_id' => (int) $q['quiz_id'],
                'question' => $q['question_text'],
                'question_type' => $qType,
                'options' => $optionItems,
                'marks' => (int) $q['marks'],
                'topic' => $q['topic'] ?? 'General',
                'difficulty' => $q['difficulty'] ?? 'Easy',
            ];
        }, $ordered));
    }

    public static function start($id): void
    {
        $quiz = new Quiz();
        $quizData = $quiz->findById($id);
        if (!$quizData) {
            Response::notFound('Quiz not found');
        }

        $studentAuth = self::requireEligibleStudent($quizData);
        $studentId = (int) $studentAuth['user_id'];
        $questions = $quiz->getQuestions($id);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, $studentId);

        // If already submitted, immediately return the completed result
        if ($attempt && ($attempt['status'] ?? 'submitted') !== 'in_progress') {
            $storedAnswers = json_decode($attempt['answers_json'] ?? '{}', true) ?: [];
            $eval = $quiz->evaluateAttempt($quizData, $questions, $storedAnswers);
            Response::success([
                'already_completed' => true,
                'result' => self::formatResultResponse($quizData, $attempt, $eval),
            ]);
        }

        $now = time();
        if (!$attempt) {
            $requireGuidelines = isset($quizData['require_guidelines']) ? !empty($quizData['require_guidelines']) : true;
            if ($requireGuidelines && empty($data['guidelines_accepted'])) {
                Response::validationError(['guidelines' => 'You must accept the examination instructions and guidelines before starting.']);
            }

            $qIds = array_map(fn($q) => (int) $q['id'], $questions);
            if (!empty($quizData['randomize_questions']) && count($qIds) > 1) {
                $qIds = self::seededOrder($qIds, random_int(1, 1000000));
            }

            $durationSec = max(60, ((int) $quizData['duration_minutes']) * 60);
            $deadlineAt = $now + $durationSec;
            $attempt = $quiz->createInProgressAttempt((int) $id, $studentId, (int) $quizData['total_marks'], $deadlineAt, $qIds);
            if (!$attempt) {
                Response::serverError('Failed to start examination attempt');
            }
        } else {
            // If existing in-progress attempt expired while away, finalize it automatically
            $deadline = $attempt['deadline_at'] !== null ? (int) $attempt['deadline_at'] : null;
            if ($deadline !== null && $now > ($deadline + 5)) {
                $drafts = json_decode($attempt['draft_answers_json'] ?? '{}', true) ?: [];
                $eval = $quiz->evaluateAttempt($quizData, $questions, $drafts);
                $quiz->finalizeExistingAttempt((int) $attempt['id'], $eval, 'timed_out');
                $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, $studentId);
                Response::success([
                    'already_completed' => true,
                    'result' => self::formatResultResponse($quizData, $attempt, $eval),
                ]);
            }
        }

        $orderIds = json_decode($attempt['question_order_json'] ?? '[]', true);
        if (!is_array($orderIds)) {
            $orderIds = [];
        }
        $draftAnswers = json_decode($attempt['draft_answers_json'] ?? '{}', true);
        if (!is_array($draftAnswers)) {
            $draftAnswers = [];
        }

        $sanitizedQuestions = self::sanitizeQuestionsForExam($quizData, $questions, $orderIds, (int) $attempt['id']);

        Response::success([
            'already_completed' => false,
            'server_now' => $now,
            'attempt' => [
                'id' => (int) $attempt['id'],
                'status' => $attempt['status'],
                'deadline_at' => $attempt['deadline_at'] !== null ? (int) $attempt['deadline_at'] : null,
                'draft_answers' => $draftAnswers,
            ],
            'quiz' => [
                'id' => (int) $quizData['id'],
                'title' => $quizData['title'],
                'description' => $quizData['description'],
                'subject' => $quizData['subject'] ?? 'General',
                'difficulty' => $quizData['difficulty'] ?? 'Mixed',
                'duration_minutes' => (int) $quizData['duration_minutes'],
                'total_marks' => (int) $quizData['total_marks'],
                'negative_marking' => (float) ($quizData['negative_marking'] ?? 0),
                'randomize_questions' => !empty($quizData['randomize_questions']),
                'randomize_options' => !empty($quizData['randomize_options']),
            ],
            'questions' => $sanitizedQuestions,
        ]);
    }

    public static function saveDraft($id): void
    {
        $quiz = new Quiz();
        $quizData = $quiz->findById($id);
        if (!$quizData) {
            Response::notFound('Quiz not found');
        }
        $studentAuth = self::requireEligibleStudent($quizData);
        $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, (int) $studentAuth['user_id']);
        if (!$attempt || ($attempt['status'] ?? 'submitted') !== 'in_progress') {
            Response::error('No active examination attempt found', 409);
        }

        $now = time();
        if ($attempt['deadline_at'] !== null && $now > ((int) $attempt['deadline_at'] + 5)) {
            Response::error('Examination time has expired', 409);
        }

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $answers = is_array($data['answers'] ?? null) ? $data['answers'] : [];

        $quiz->saveDraftAnswers((int) $attempt['id'], $answers);
        Response::success(['saved_at' => $now], 'Progress saved');
    }

    public static function submitAttempt($id)
    {
        try {
            $quiz = new Quiz();
            $quizData = $quiz->findById($id);
            if (!$quizData) {
                Response::notFound('Quiz not found');
            }
            $studentAuth = self::requireEligibleStudent($quizData);
            $studentId = (int) $studentAuth['user_id'];

            $existing = $quiz->getAttemptByQuizAndStudent((int) $id, $studentId);
            $questions = $quiz->getQuestions($id);

            if ($existing && ($existing['status'] ?? 'submitted') !== 'in_progress') {
                $stored = json_decode($existing['answers_json'] ?? '{}', true) ?: [];
                $eval = $quiz->evaluateAttempt($quizData, $questions, $stored);
                Response::success([
                    'score' => $eval['score'],
                    'result' => self::formatResultResponse($quizData, $existing, $eval),
                ], 'Quiz already submitted');
            }

            $data = json_decode(file_get_contents("php://input"), true) ?: [];
            $now = time();
            $isPastGrace = ($existing && $existing['deadline_at'] !== null && $now > ((int) $existing['deadline_at'] + 5));

            if ($isPastGrace) {
                $answers = json_decode($existing['draft_answers_json'] ?? '{}', true) ?: [];
            } else {
                $answers = is_array($data['answers'] ?? null) ? $data['answers'] : (json_decode($existing['draft_answers_json'] ?? '{}', true) ?: []);
            }

            $status = !empty($data['violation_reason'])
                ? 'tab_switch_submitted'
                : (!empty($data['timed_out']) || $isPastGrace ? 'timed_out' : 'submitted');

            $eval = $quiz->evaluateAttempt($quizData, $questions, $answers);

            if ($quiz->submitAttempt($id, $studentId, $eval['score'], $answers, $eval, $status)) {
                require_once __DIR__ . '/../utils/NotificationHelper.php';
                NotificationHelper::createQuizGradeNotification(
                    $studentId,
                    $quizData['title'],
                    $eval['score'],
                    $eval['max_marks']
                );

                $finalAttempt = $quiz->getAttemptByQuizAndStudent((int) $id, $studentId);
                Response::success([
                    'score' => $eval['score'],
                    'result' => self::formatResultResponse($quizData, $finalAttempt ?: [], $eval),
                ], 'Quiz submitted successfully', 201);
            } else {
                Response::error('Failed to submit quiz');
            }
        } catch (\Throwable $e) {
            error_log("Error in submitAttempt: " . $e->getMessage());
            Response::error('Failed to submit quiz: ' . $e->getMessage(), 500);
        }
    }

    public static function result($id): void
    {
        $decoded = self::requireAuth();
        $quiz = new Quiz();
        $quizData = $quiz->findById($id);
        if (!$quizData) {
            Response::notFound('Quiz not found');
        }

        $targetStudentId = (int) $decoded['user_id'];
        if ($decoded['role'] === 'student') {
            self::requireEligibleStudent($quizData);
        } elseif (in_array($decoded['role'], ['teacher', 'admin'], true) && isset($_GET['student_id'])) {
            $targetStudentId = (int) $_GET['student_id'];
        } else {
            Response::forbidden('Access denied');
        }

        $attempt = $quiz->getAttemptByQuizAndStudent((int) $id, $targetStudentId);
        if (!$attempt) {
            Response::notFound('Quiz attempt not found');
        }
        if (($attempt['status'] ?? 'submitted') === 'in_progress') {
            Response::error('Results are available after submission', 409);
        }

        $questions = $quiz->getQuestions($id);
        $answers = json_decode($attempt['answers_json'] ?? '{}', true) ?: [];
        $eval = $quiz->evaluateAttempt($quizData, $questions, $answers);

        Response::success(self::formatResultResponse($quizData, $attempt, $eval));
    }

    private static function formatResultResponse(array $quizData, array $attempt, array $eval): array
    {
        return [
            'quiz' => [
                'id' => (int) $quizData['id'],
                'title' => $quizData['title'],
                'subject' => $quizData['subject'] ?? 'General',
                'difficulty' => $quizData['difficulty'] ?? 'Mixed',
                'duration_minutes' => (int) $quizData['duration_minutes'],
                'total_marks' => (int) $quizData['total_marks'],
                'negative_marking' => (float) ($quizData['negative_marking'] ?? 0),
            ],
            'attempt' => [
                'id' => isset($attempt['id']) ? (int) $attempt['id'] : null,
                'status' => $attempt['status'] ?? 'submitted',
                'submitted_at' => $attempt['submitted_at'] ?? null,
            ],
            'summary' => [
                'score' => $eval['score'],
                'max_marks' => $eval['max_marks'],
                'percentage' => $eval['percentage'],
                'accuracy' => $eval['accuracy'],
                'correct_count' => $eval['correct_count'],
                'incorrect_count' => $eval['incorrect_count'],
                'unanswered_count' => $eval['unanswered_count'],
                'total_questions' => $eval['total_questions'],
            ],
            'topic_breakdown' => $eval['topic_breakdown'],
            'questions' => $eval['review_items'],
        ];
    }

    public static function myAttempts()
    {
        $decoded = self::requireAuth();
        if ($decoded['role'] !== 'student') {
            Response::forbidden('Access denied');
        }

        $quiz = new Quiz();
        $attempts = $quiz->getStudentAttempts($decoded['user_id']);
        Response::success($attempts);
    }

    public static function history()
    {
        $decoded = self::requireAuth();
        if ($decoded['role'] !== 'teacher' && $decoded['role'] !== 'admin') {
            Response::forbidden('Access denied');
        }

        $quiz = new Quiz();
        $attempts = ($decoded['role'] === 'admin')
            ? $quiz->getAllQuizAttempts()
            : $quiz->getTeacherQuizAttempts($decoded['user_id']);
        Response::success($attempts);
    }

    // ---- Create Quiz with AI (PDF Upload -> Draft Review -> Publish) ----

    public static function generateWithAi(): void
    {
        try {
            $decoded = self::requireManager();

            if (!isset($_FILES['pdf']) || !is_array($_FILES['pdf'])) {
                Response::error('Please attach a PDF file containing study notes, chapters, or a question bank.', 400);
            }

            $file = $_FILES['pdf'];
            $uploadErr = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $msg = $uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE
                    ? 'Uploaded PDF exceeds maximum server upload size limit (10 MB).'
                    : 'PDF upload failed (error code ' . $uploadErr . '). Please try again.';
                Response::error($msg, 400);
            }

            $origName = basename((string) ($file['name'] ?? 'document.pdf'));
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                Response::error('Only PDF (.pdf) documents are supported for AI quiz generation.', 400);
            }

            $fileSize = (int) ($file['size'] ?? 0);
            if ($fileSize <= 0 || $fileSize > PdfExtractor::MAX_FILE_SIZE) {
                Response::error('PDF size must be between 1 byte and 10 MB.', 400);
            }

            $pdfBytes = @file_get_contents($file['tmp_name']);
            if ($pdfBytes === false || strlen($pdfBytes) === 0) {
                Response::error('Failed to read uploaded PDF bytes.', 400);
            }

            $rawTitle = trim((string) ($_POST['title'] ?? ''));
            $fallbackTitle = preg_replace('/\.pdf$/i', '', $origName);
            $fallbackTitle = trim(preg_replace('/[_-]+/', ' ', (string) $fallbackTitle));
            $title = substr($rawTitle !== '' ? $rawTitle : ($fallbackTitle !== '' ? $fallbackTitle : 'AI Generated Quiz'), 0, 180);

            $semester = isset($_POST['semester']) ? (int) $_POST['semester'] : 1;
            if ($semester < 0 || $semester > 8) {
                Response::error('Semester must be between 0 (All Semesters) and 8.', 400);
            }

            $gradeClass = substr(trim((string) ($_POST['grade_class'] ?? $_POST['grade'] ?? '')), 0, 120);
            $topic = substr(trim((string) ($_POST['topic'] ?? 'General')), 0, 150) ?: 'General';
            $subject = substr(trim((string) ($_POST['subject'] ?? '')), 0, 150);
            if ($subject === '') {
                $subject = $topic !== 'General' ? $topic : 'General';
            }
            $language = substr(trim((string) ($_POST['language'] ?? 'English')), 0, 60) ?: 'English';
            $customInstructions = substr(trim((string) ($_POST['custom_instructions'] ?? '')), 0, 500);
            $description = substr(trim((string) ($_POST['description'] ?? '')), 0, 1000);

            $questionCount = max(1, min(30, (int) ($_POST['question_count'] ?? 10)));
            $difficulty = trim((string) ($_POST['difficulty'] ?? 'Moderate')) ?: 'Moderate';
            $duration = max(5, min(300, (int) ($_POST['duration'] ?? max(15, $questionCount))));
            $totalMarks = max($questionCount, min(500, (int) ($_POST['maxMarks'] ?? $_POST['total_marks'] ?? $questionCount)));
            $negativeMarking = max(0.0, min(10.0, (float) ($_POST['negativeMarking'] ?? $_POST['negative_marking'] ?? 0)));

            $randomizeQuestions = !empty($_POST['randomizeQuestions']) && !in_array((string) $_POST['randomizeQuestions'], ['0', 'false', 'off'], true) ? 1 : 0;
            $randomizeOptions = !empty($_POST['randomizeOptions']) && !in_array((string) $_POST['randomizeOptions'], ['0', 'false', 'off'], true) ? 1 : 0;
            $requireGuidelines = (!isset($_POST['requireGuidelines']) || !in_array((string) $_POST['requireGuidelines'], ['0', 'false', 'off'], true)) ? 1 : 0;
            $scheduledAt = !empty($_POST['scheduledAt']) ? date('Y-m-d H:i:s', strtotime((string) $_POST['scheduledAt'])) : null;

            $rawTypes = $_POST['question_types'] ?? ['multiple_choice', 'true_false', 'fill_in_blank'];
            if (is_string($rawTypes)) {
                $decodedTypes = json_decode($rawTypes, true);
                $rawTypes = is_array($decodedTypes) ? $decodedTypes : array_filter(array_map('trim', explode(',', $rawTypes)));
            }
            $questionTypes = QuizAiGenerator::normalizeQuestionTypes($rawTypes);

            $idempotencyKey = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['idempotency_key'] ?? ''));
            $quizModel = new Quiz();

            // Retry deduplication: return existing AI draft if identical retry token was already saved
            if ($idempotencyKey !== '') {
                $existingByKey = $quizModel->findByIdempotencyKey((int) $decoded['user_id'], $idempotencyKey);
                if ($existingByKey) {
                    $existingQs = self::formatQuestionsForTeacher($quizModel->getQuestions((int) $existingByKey['id']));
                    $meta = json_decode($existingByKey['ai_source_metadata_json'] ?? '{}', true) ?: [];
                    Response::success([
                        'quiz' => $existingByKey,
                        'questions' => $existingQs,
                        'mode' => $existingByKey['ai_generation_mode'] ?? 'grounded_pdf',
                        'page_count' => (int) ($meta['page_count'] ?? 1),
                        'ocr_used' => !empty($meta['ocr_used']),
                        'insufficient_material' => !empty($meta['insufficient_material']),
                        'sufficiency_note' => $meta['sufficiency_note'] ?? '',
                        'deduplicated' => true,
                    ], 'Existing AI draft retrieved (retry deduplicated)', 200);
                }
            }

            if ($quizModel->findDuplicate($title, $semester)) {
                Response::error("A quiz titled \"{$title}\" already exists for this semester. Please choose a different title.", 409);
            }

            $extracted = QuizAiGenerator::extractDocumentContent($pdfBytes);
            if (!$extracted['ok']) {
                Response::error($extracted['error'] ?: 'Failed to extract readable text from uploaded PDF.', 422);
            }

            $gen = QuizAiGenerator::generate($extracted['text'], [
                'title' => $title,
                'topic' => $topic,
                'grade_class' => $gradeClass,
                'question_count' => $questionCount,
                'difficulty' => $difficulty,
                'language' => $language,
                'custom_instructions' => $customInstructions,
                'question_types' => $questionTypes,
                'total_marks' => $totalMarks,
            ]);

            if (!$gen['ok'] || empty($gen['questions'])) {
                Response::error($gen['error'] ?: 'Could not generate schema-validated questions from this PDF.', 422);
            }

            $actualMarksSum = 0;
            foreach ($gen['questions'] as $gq) {
                $actualMarksSum += max(1, (int) ($gq['marks'] ?? 1));
            }

            $easyPct = 50;
            $modPct = 50;
            if (strcasecmp($difficulty, 'Easy') === 0) {
                $easyPct = 100;
                $modPct = 0;
            } elseif (strcasecmp($difficulty, 'Moderate') === 0) {
                $easyPct = 20;
                $modPct = 80;
            } elseif (strcasecmp($difficulty, 'Hard') === 0) {
                $easyPct = 0;
                $modPct = 100;
            } elseif (stripos($difficulty, 'Easy to Moderate') !== false) {
                $easyPct = 60;
                $modPct = 40;
            }

            $metaPayload = [
                'idempotency_key' => $idempotencyKey,
                'grade_class' => $gradeClass,
                'topic' => $topic,
                'language' => $language,
                'custom_instructions' => $customInstructions,
                'question_types' => $questionTypes,
                'file_name' => $origName,
                'page_count' => (int) ($extracted['page_count'] ?? 1),
                'ocr_used' => !empty($extracted['ocr_used']),
                'extracted_chars' => strlen((string) $extracted['text']),
                'insufficient_material' => !empty($gen['insufficient_material']),
                'sufficiency_note' => (string) ($gen['sufficiency_note'] ?? ''),
                'requested_count' => $questionCount,
                'generated_count' => count($gen['questions']),
                'source_hash' => hash('sha256', $pdfBytes),
            ];

            $quizModel->title = $title;
            $quizModel->description = $description !== '' ? $description : "AI-generated draft from {$origName}" . ($gradeClass !== '' ? " ({$gradeClass})" : '');
            $quizModel->duration_minutes = $duration;
            $quizModel->total_marks = $actualMarksSum > 0 ? $actualMarksSum : $totalMarks;
            $quizModel->created_by_teacher_id = (int) $decoded['user_id'];
            $quizModel->semester = $semester;
            $quizModel->scheduled_at = $scheduledAt;
            $quizModel->subject = $subject;
            $quizModel->difficulty = $difficulty;
            $quizModel->negative_marking = $negativeMarking;
            $quizModel->easy_percentage = $easyPct;
            $quizModel->moderate_percentage = $modPct;
            $quizModel->randomize_questions = $randomizeQuestions;
            $quizModel->randomize_options = $randomizeOptions;
            $quizModel->require_guidelines = $requireGuidelines;
            $quizModel->status = 'draft';
            $quizModel->is_ai_generated = 1;
            $quizModel->ai_generation_mode = (string) ($gen['mode'] ?? 'grounded_pdf');
            $quizModel->ai_source_metadata_json = json_encode($metaPayload);

            $draftQuizId = $quizModel->createAiDraftWithQuestionsAndDoc($gen['questions'], [
                'file_name' => $origName,
                'file_size' => strlen($pdfBytes),
                'file_data' => base64_encode($pdfBytes),
                'extracted_text' => (string) $extracted['text'],
                'page_count' => (int) ($extracted['page_count'] ?? 1),
            ]);

            if (!$draftQuizId) {
                Response::error('Failed to persist AI draft quiz to the database.', 500);
            }

            $createdQuiz = $quizModel->findById($draftQuizId);
            $createdQuestions = self::formatQuestionsForTeacher($quizModel->getQuestions($draftQuizId));

            Response::success([
                'quiz' => $createdQuiz,
                'questions' => $createdQuestions,
                'mode' => $gen['mode'],
                'page_count' => (int) ($extracted['page_count'] ?? 1),
                'ocr_used' => !empty($extracted['ocr_used']),
                'extracted_chars' => strlen((string) $extracted['text']),
                'insufficient_material' => !empty($gen['insufficient_material']),
                'sufficiency_note' => (string) ($gen['sufficiency_note'] ?? ''),
                'deduplicated' => false,
            ], 'AI draft quiz generated successfully. Review before publishing.', 201);
        } catch (Throwable $e) {
            error_log('QuizController::generateWithAi error: ' . $e->getMessage());
            Response::error('AI quiz generation failed: ' . $e->getMessage(), 500);
        }
    }

    public static function regenerateAiQuestion($quizId, $questionId): void
    {
        try {
            $quizModel = new Quiz();
            $existingQuiz = $quizModel->findById($quizId);
            if (!$existingQuiz) {
                Response::notFound('Quiz not found');
            }
            self::requireManager($existingQuiz);

            $doc = $quizModel->getAiDocument((int) $quizId);
            if (!$doc || empty($doc['extracted_text'])) {
                Response::error('No source PDF document is associated with this quiz for regeneration.', 400);
            }

            $allQuestions = $quizModel->getQuestions($quizId);
            $target = null;
            $otherPrompts = [];
            foreach ($allQuestions as $row) {
                if ((int) $row['id'] === (int) $questionId) {
                    $target = $row;
                } else {
                    $otherPrompts[] = (string) ($row['question_text'] ?? '');
                }
            }

            if (!$target) {
                Response::notFound('Question not found in this quiz');
            }

            $meta = json_decode($existingQuiz['ai_source_metadata_json'] ?? '{}', true) ?: [];
            $regen = QuizAiGenerator::regenerateSingleQuestion($doc['extracted_text'], $target, $otherPrompts, [
                'title' => $existingQuiz['title'],
                'topic' => $target['topic'] ?? ($meta['topic'] ?? 'General'),
                'grade_class' => $meta['grade_class'] ?? '',
                'difficulty' => $target['difficulty'] ?? ($existingQuiz['difficulty'] ?? 'Moderate'),
                'language' => $meta['language'] ?? 'English',
                'custom_instructions' => $meta['custom_instructions'] ?? '',
            ]);

            if (!$regen['ok'] || empty($regen['question'])) {
                Response::error($regen['error'] ?: 'Could not regenerate a distinct question from the PDF.', 422);
            }

            $q = $regen['question'];
            $ok = $quizModel->updateQuestion(
                (int) $questionId,
                $q['question'],
                $q['options'],
                $q['correct_answer'] ?? $q['correctAnswer'] ?? '0',
                $q['marks'],
                $q['question_type'],
                $q['topic'],
                $q['difficulty'],
                $q['explanation'],
                $q['accepted_answers'] ?? $q['acceptedAnswers'] ?? null,
                $q['source_reference'] ?? '',
                $q['marking_criteria'] ?? ''
            );

            if (!$ok) {
                Response::error('Failed to update regenerated question.', 500);
            }

            $refreshed = self::formatQuestionsForTeacher($quizModel->getQuestions($quizId));
            $updatedItem = null;
            foreach ($refreshed as $item) {
                if ((int) $item['id'] === (int) $questionId) {
                    $updatedItem = $item;
                    break;
                }
            }

            Response::success([
                'question' => $updatedItem,
                'mode' => $regen['mode'],
            ], 'Question regenerated cleanly from uploaded PDF.');
        } catch (Throwable $e) {
            error_log('QuizController::regenerateAiQuestion error: ' . $e->getMessage());
            Response::error('Failed to regenerate question: ' . $e->getMessage(), 500);
        }
    }

    public static function publishDraft($id): void
    {
        $quizModel = new Quiz();
        $existingQuiz = $quizModel->findById($id);
        if (!$existingQuiz) {
            Response::notFound('Quiz not found');
        }
        self::requireManager($existingQuiz);

        $questions = $quizModel->getQuestions($id);
        if (empty($questions)) {
            Response::error('Cannot publish an empty quiz. Add or generate at least one question first.', 422);
        }

        $data = json_decode(file_get_contents("php://input")) ?: (object) [];
        $scheduledAt = isset($data->scheduledAt) && !empty($data->scheduledAt)
            ? date('Y-m-d H:i:s', strtotime((string) $data->scheduledAt))
            : null;

        // Sync total marks to match reviewed/edited questions if requested or if unset
        $qMarksSum = 0;
        foreach ($questions as $q) {
            $qMarksSum += max(1, (int) ($q['marks'] ?? 1));
        }
        if ($qMarksSum > 0 && (!isset($data->syncTotalMarks) || $data->syncTotalMarks)) {
            $quizModel->id = (int) $id;
            $quizModel->title = $existingQuiz['title'];
            $quizModel->description = $existingQuiz['description'] ?? '';
            $quizModel->duration_minutes = (int) $existingQuiz['duration_minutes'];
            $quizModel->total_marks = $qMarksSum;
            $quizModel->semester = (int) $existingQuiz['semester'];
            $quizModel->scheduled_at = $scheduledAt ?? $existingQuiz['scheduled_at'];
            $quizModel->subject = $existingQuiz['subject'] ?? 'General';
            $quizModel->difficulty = $existingQuiz['difficulty'] ?? 'Mixed';
            $quizModel->negative_marking = (float) ($existingQuiz['negative_marking'] ?? 0);
            $quizModel->easy_percentage = (int) ($existingQuiz['easy_percentage'] ?? 50);
            $quizModel->moderate_percentage = (int) ($existingQuiz['moderate_percentage'] ?? 50);
            $quizModel->randomize_questions = !empty($existingQuiz['randomize_questions']) ? 1 : 0;
            $quizModel->randomize_options = !empty($existingQuiz['randomize_options']) ? 1 : 0;
            $quizModel->require_guidelines = isset($existingQuiz['require_guidelines']) ? ((int) $existingQuiz['require_guidelines']) : 1;
            $quizModel->instructions_json = $existingQuiz['instructions_json'] ?? null;
            $quizModel->update();
        }

        if ($quizModel->publishDraft((int) $id, $scheduledAt)) {
            Response::success($quizModel->findById($id), 'Quiz published to students successfully');
        } else {
            Response::error('Failed to publish quiz');
        }
    }

    public static function downloadAiPdf($id): void
    {
        $quizModel = new Quiz();
        $existingQuiz = $quizModel->findById($id);
        if (!$existingQuiz) {
            Response::notFound('Quiz not found');
        }
        self::requireManager($existingQuiz);

        $doc = $quizModel->getAiDocument((int) $id);
        if (!$doc || empty($doc['file_data'])) {
            Response::notFound('No source PDF attached to this quiz');
        }

        $bytes = base64_decode((string) $doc['file_data'], true);
        if ($bytes === false || $bytes === '') {
            Response::error('Stored PDF data is corrupted', 500);
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($doc['file_name'] ?? 'source.pdf'));
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $bytes;
        exit();
    }

    private static function formatQuestionsForTeacher(array $questions): array
    {
        return array_map(function ($q) {
            return [
                'id' => $q['id'],
                'quiz_id' => $q['quiz_id'],
                'question' => $q['question_text'],
                'question_type' => $q['question_type'] ?? 'multiple_choice',
                'options' => json_decode($q['options_json'] ?? '[]'),
                'correctAnswer' => $q['correct_answer'],
                'marks' => $q['marks'],
                'topic' => $q['topic'] ?? 'General',
                'difficulty' => $q['difficulty'] ?? 'Easy',
                'explanation' => $q['explanation'] ?? '',
                'acceptedAnswers' => $q['accepted_answers_json'] ? json_decode($q['accepted_answers_json']) : null,
                'sourceReference' => $q['source_reference'] ?? '',
                'markingCriteria' => $q['marking_criteria'] ?? '',
            ];
        }, $questions);
    }
}
