<?php
/**
 * Quiz Model
 * ClassFlow LMS Backend (Turso libSQL / SQLite compatible)
 */

require_once __DIR__ . '/../config/database.php';

class Quiz
{
    private $conn;
    private $table_name = "quizzes";
    private $questions_table = "quiz_questions";
    private $attempts_table = "quiz_attempts";
    private $documents_table = "quiz_ai_documents";
    private static $schemaChecked = false;

    public $id;
    public $title;
    public $description;
    public $duration_minutes;
    public $total_marks;
    public $created_by_teacher_id;
    public $semester;
    public $scheduled_at;
    public $subject = 'General';
    public $difficulty = 'Mixed';
    public $negative_marking = 0;
    public $easy_percentage = 50;
    public $moderate_percentage = 50;
    public $randomize_questions = 0;
    public $randomize_options = 0;
    public $require_guidelines = 1;
    public $instructions_json = null;
    public $status = 'published';
    public $is_ai_generated = 0;
    public $ai_generation_mode = null;
    public $ai_source_metadata_json = null;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->ensureEnhancedColumns();
    }

    /**
     * Additive, idempotent schema check matching add_quiz_exam_enhancements.sql.
     */
    private function ensureEnhancedColumns(): void
    {
        if (self::$schemaChecked || !$this->conn) {
            return;
        }

        $tableAdditions = [
            'quizzes' => [
                'subject' => "ALTER TABLE quizzes ADD COLUMN subject VARCHAR(150) DEFAULT 'General'",
                'difficulty' => "ALTER TABLE quizzes ADD COLUMN difficulty VARCHAR(100) DEFAULT 'Mixed'",
                'negative_marking' => "ALTER TABLE quizzes ADD COLUMN negative_marking REAL DEFAULT 0",
                'easy_percentage' => "ALTER TABLE quizzes ADD COLUMN easy_percentage INTEGER DEFAULT 50",
                'moderate_percentage' => "ALTER TABLE quizzes ADD COLUMN moderate_percentage INTEGER DEFAULT 50",
                'randomize_questions' => "ALTER TABLE quizzes ADD COLUMN randomize_questions BOOLEAN DEFAULT 0",
                'randomize_options' => "ALTER TABLE quizzes ADD COLUMN randomize_options BOOLEAN DEFAULT 0",
                'require_guidelines' => "ALTER TABLE quizzes ADD COLUMN require_guidelines BOOLEAN DEFAULT 1",
                'instructions_json' => "ALTER TABLE quizzes ADD COLUMN instructions_json TEXT DEFAULT NULL",
                'status' => "ALTER TABLE quizzes ADD COLUMN status VARCHAR(25) DEFAULT 'published'",
                'is_ai_generated' => "ALTER TABLE quizzes ADD COLUMN is_ai_generated BOOLEAN DEFAULT 0",
                'ai_generation_mode' => "ALTER TABLE quizzes ADD COLUMN ai_generation_mode VARCHAR(50) DEFAULT NULL",
                'ai_source_metadata_json' => "ALTER TABLE quizzes ADD COLUMN ai_source_metadata_json TEXT DEFAULT NULL",
            ],
            'quiz_questions' => [
                'topic' => "ALTER TABLE quiz_questions ADD COLUMN topic VARCHAR(150) DEFAULT 'General'",
                'difficulty' => "ALTER TABLE quiz_questions ADD COLUMN difficulty VARCHAR(30) DEFAULT 'Easy'",
                'explanation' => "ALTER TABLE quiz_questions ADD COLUMN explanation TEXT DEFAULT ''",
                'accepted_answers_json' => "ALTER TABLE quiz_questions ADD COLUMN accepted_answers_json TEXT DEFAULT NULL",
                'source_reference' => "ALTER TABLE quiz_questions ADD COLUMN source_reference VARCHAR(180) DEFAULT ''",
                'marking_criteria' => "ALTER TABLE quiz_questions ADD COLUMN marking_criteria TEXT DEFAULT ''",
            ],
            'quiz_attempts' => [
                'question_order_json' => "ALTER TABLE quiz_attempts ADD COLUMN question_order_json TEXT DEFAULT NULL",
                'draft_answers_json' => "ALTER TABLE quiz_attempts ADD COLUMN draft_answers_json TEXT DEFAULT NULL",
                'topic_breakdown_json' => "ALTER TABLE quiz_attempts ADD COLUMN topic_breakdown_json TEXT DEFAULT NULL",
                'accuracy' => "ALTER TABLE quiz_attempts ADD COLUMN accuracy REAL DEFAULT 0",
                'correct_count' => "ALTER TABLE quiz_attempts ADD COLUMN correct_count INTEGER DEFAULT 0",
                'incorrect_count' => "ALTER TABLE quiz_attempts ADD COLUMN incorrect_count INTEGER DEFAULT 0",
                'unanswered_count' => "ALTER TABLE quiz_attempts ADD COLUMN unanswered_count INTEGER DEFAULT 0",
                'status' => "ALTER TABLE quiz_attempts ADD COLUMN status VARCHAR(30) DEFAULT 'submitted'",
                'guidelines_accepted_at' => "ALTER TABLE quiz_attempts ADD COLUMN guidelines_accepted_at TIMESTAMP NULL DEFAULT NULL",
                'deadline_at' => "ALTER TABLE quiz_attempts ADD COLUMN deadline_at INTEGER NULL DEFAULT NULL",
            ],
        ];

        try {
            foreach ($tableAdditions as $table => $cols) {
                $stmt = $this->conn->prepare("PRAGMA table_info({$table})");
                $stmt->execute();
                $existing = [];
                foreach ($stmt->fetchAll() as $row) {
                    $existing[$row['name']] = true;
                }
                foreach ($cols as $colName => $ddl) {
                    if (!isset($existing[$colName])) {
                        $this->conn->exec($ddl);
                    }
                }
            }
            $this->conn->exec(
                "CREATE TABLE IF NOT EXISTS quiz_ai_documents (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    quiz_id INTEGER NOT NULL UNIQUE,
                    teacher_id INTEGER NOT NULL,
                    file_name VARCHAR(255) NOT NULL,
                    file_size INTEGER NOT NULL,
                    file_data LONGTEXT NOT NULL,
                    extracted_text LONGTEXT NOT NULL,
                    page_count INTEGER NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
                )"
            );
            self::$schemaChecked = true;
        } catch (Throwable $e) {
            error_log('Quiz ensureEnhancedColumns warning: ' . $e->getMessage());
        }
    }

    public function getAll()
    {
        $query = "SELECT q.*, t.name as teacher_name,
                  (SELECT COUNT(*) FROM " . $this->questions_table . " WHERE quiz_id = q.id) as question_count
                  FROM " . $this->table_name . " q
                  LEFT JOIN teachers t ON q.created_by_teacher_id = t.id
                  ORDER BY q.created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getBySemester($semester)
    {
        $query = "SELECT q.*, t.name as teacher_name,
                  (SELECT COUNT(*) FROM " . $this->questions_table . " WHERE quiz_id = q.id) as question_count
                  FROM " . $this->table_name . " q
                  LEFT JOIN teachers t ON q.created_by_teacher_id = t.id
                  WHERE (q.semester = :semester OR q.semester = 0)
                  AND COALESCE(q.status, 'published') = 'published'
                  AND (q.scheduled_at IS NULL OR q.scheduled_at <= NOW())
                  ORDER BY q.created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":semester", (int) $semester);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getByTeacher($teacher_id)
    {
        $query = "SELECT q.*, t.name as teacher_name,
                  (SELECT COUNT(*) FROM " . $this->questions_table . " WHERE quiz_id = q.id) as question_count
                  FROM " . $this->table_name . " q
                  LEFT JOIN teachers t ON q.created_by_teacher_id = t.id
                  WHERE q.created_by_teacher_id = :teacher_id
                  ORDER BY q.created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":teacher_id", (int) $teacher_id);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById($id)
    {
        $query = "SELECT q.*, t.name as teacher_name,
                  (SELECT COUNT(*) FROM " . $this->questions_table . " WHERE quiz_id = q.id) as question_count
                  FROM " . $this->table_name . " q
                  LEFT JOIN teachers t ON q.created_by_teacher_id = t.id
                  WHERE q.id = :id LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":id", (int) $id);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function findDuplicate(string $title, int $semester, ?int $excludeId = null)
    {
        $sql = "SELECT id, title, semester FROM " . $this->table_name . "
                WHERE LOWER(TRIM(title)) = LOWER(TRIM(:title))
                AND semester = :semester";
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
        }
        $sql .= " LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(":title", $title);
        $stmt->bindValue(":semester", $semester);
        if ($excludeId !== null) {
            $stmt->bindValue(":exclude_id", $excludeId);
        }
        $stmt->execute();
        return $stmt->fetch();
    }

    public function findByIdempotencyKey(int $teacherId, string $key)
    {
        if (trim($key) === '') {
            return false;
        }
        $sql = "SELECT q.* FROM " . $this->table_name . " q
                WHERE q.created_by_teacher_id = :tid
                AND q.ai_source_metadata_json LIKE :needle
                ORDER BY q.id DESC LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(":tid", $teacherId);
        $stmt->bindValue(":needle", '%"idempotency_key":"' . $key . '"%');
        $stmt->execute();
        return $stmt->fetch();
    }

    public function create()
    {
        $query = "INSERT INTO " . $this->table_name . "
                  (title, description, duration_minutes, total_marks, created_by_teacher_id,
                   semester, scheduled_at, subject, difficulty, negative_marking,
                   easy_percentage, moderate_percentage, randomize_questions, randomize_options,
                   require_guidelines, instructions_json, status, is_ai_generated,
                   ai_generation_mode, ai_source_metadata_json)
                  VALUES
                  (:title, :description, :duration_minutes, :total_marks, :created_by_teacher_id,
                   :semester, :scheduled_at, :subject, :difficulty, :negative_marking,
                   :easy_percentage, :moderate_percentage, :randomize_questions, :randomize_options,
                   :require_guidelines, :instructions_json, :status, :is_ai_generated,
                   :ai_generation_mode, :ai_source_metadata_json)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":title", (string) $this->title);
        $stmt->bindValue(":description", (string) ($this->description ?? ''));
        $stmt->bindValue(":duration_minutes", (int) $this->duration_minutes);
        $stmt->bindValue(":total_marks", (int) $this->total_marks);
        $stmt->bindValue(":created_by_teacher_id", (int) $this->created_by_teacher_id);
        $stmt->bindValue(":semester", (int) $this->semester);
        $stmt->bindValue(":scheduled_at", $this->scheduled_at);
        $stmt->bindValue(":subject", (string) ($this->subject ?? 'General'));
        $stmt->bindValue(":difficulty", (string) ($this->difficulty ?? 'Mixed'));
        $stmt->bindValue(":negative_marking", (float) ($this->negative_marking ?? 0));
        $stmt->bindValue(":easy_percentage", (int) ($this->easy_percentage ?? 50));
        $stmt->bindValue(":moderate_percentage", (int) ($this->moderate_percentage ?? 50));
        $stmt->bindValue(":randomize_questions", $this->randomize_questions ? 1 : 0);
        $stmt->bindValue(":randomize_options", $this->randomize_options ? 1 : 0);
        $stmt->bindValue(":require_guidelines", $this->require_guidelines ? 1 : 0);
        $stmt->bindValue(":instructions_json", $this->instructions_json);
        $stmt->bindValue(":status", in_array($this->status, ['draft', 'published'], true) ? $this->status : 'published');
        $stmt->bindValue(":is_ai_generated", $this->is_ai_generated ? 1 : 0);
        $stmt->bindValue(":ai_generation_mode", $this->ai_generation_mode);
        $stmt->bindValue(":ai_source_metadata_json", $this->ai_source_metadata_json);

        if ($stmt->execute()) {
            $this->id = $this->conn->lastInsertId();
            return true;
        }
        return false;
    }

    public function update()
    {
        $query = "UPDATE " . $this->table_name . "
                  SET title = :title,
                      description = :description,
                      duration_minutes = :duration_minutes,
                      total_marks = :total_marks,
                      semester = :semester,
                      scheduled_at = :scheduled_at,
                      subject = :subject,
                      difficulty = :difficulty,
                      negative_marking = :negative_marking,
                      easy_percentage = :easy_percentage,
                      moderate_percentage = :moderate_percentage,
                      randomize_questions = :randomize_questions,
                      randomize_options = :randomize_options,
                      require_guidelines = :require_guidelines,
                      instructions_json = :instructions_json,
                      updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":title", (string) $this->title);
        $stmt->bindValue(":description", (string) ($this->description ?? ''));
        $stmt->bindValue(":duration_minutes", (int) $this->duration_minutes);
        $stmt->bindValue(":total_marks", (int) $this->total_marks);
        $stmt->bindValue(":semester", (int) $this->semester);
        $stmt->bindValue(":scheduled_at", $this->scheduled_at);
        $stmt->bindValue(":subject", (string) ($this->subject ?? 'General'));
        $stmt->bindValue(":difficulty", (string) ($this->difficulty ?? 'Mixed'));
        $stmt->bindValue(":negative_marking", (float) ($this->negative_marking ?? 0));
        $stmt->bindValue(":easy_percentage", (int) ($this->easy_percentage ?? 50));
        $stmt->bindValue(":moderate_percentage", (int) ($this->moderate_percentage ?? 50));
        $stmt->bindValue(":randomize_questions", $this->randomize_questions ? 1 : 0);
        $stmt->bindValue(":randomize_options", $this->randomize_options ? 1 : 0);
        $stmt->bindValue(":require_guidelines", $this->require_guidelines ? 1 : 0);
        $stmt->bindValue(":instructions_json", $this->instructions_json);
        $stmt->bindValue(":id", (int) $this->id);

        return $stmt->execute();
    }

    public function delete()
    {
        $qDoc = "DELETE FROM " . $this->documents_table . " WHERE quiz_id = :id";
        $sDoc = $this->conn->prepare($qDoc);
        $sDoc->bindValue(":id", (int) $this->id);
        $sDoc->execute();

        $q1 = "DELETE FROM " . $this->attempts_table . " WHERE quiz_id = :id";
        $s1 = $this->conn->prepare($q1);
        $s1->bindValue(":id", (int) $this->id);
        $s1->execute();

        $query = "DELETE FROM " . $this->questions_table . " WHERE quiz_id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":id", (int) $this->id);
        $stmt->execute();

        $query = "DELETE FROM " . $this->table_name . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":id", (int) $this->id);
        return $stmt->execute();
    }

    public function getQuestions($quiz_id)
    {
        $query = "SELECT * FROM " . $this->questions_table . " WHERE quiz_id = :quiz_id ORDER BY id ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":quiz_id", (int) $quiz_id);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function addQuestion(
        $quiz_id,
        $question,
        $options,
        $correct_answer,
        $marks,
        $question_type = 'multiple_choice',
        $topic = 'General',
        $difficulty = 'Easy',
        $explanation = '',
        $accepted_answers = null,
        $source_reference = '',
        $marking_criteria = ''
    ) {
        $allowedTypes = ['multiple_choice', 'true_false', 'fill_in_blank', 'assertion_reasoning', 'competency_based', 'short_answer'];
        $qType = in_array($question_type, $allowedTypes, true) ? $question_type : 'multiple_choice';

        $query = "INSERT INTO " . $this->questions_table . "
                  (quiz_id, question_text, options_json, correct_answer, marks, question_type,
                   topic, difficulty, explanation, accepted_answers_json, source_reference, marking_criteria)
                  VALUES
                  (:quiz_id, :question, :options, :correct_answer, :marks, :question_type,
                   :topic, :difficulty, :explanation, :accepted_answers_json, :source_reference, :marking_criteria)";
        $stmt = $this->conn->prepare($query);

        $optionsJson = is_string($options) ? $options : json_encode($options ?? []);
        $acceptedJson = $accepted_answers === null ? null : (is_string($accepted_answers) ? $accepted_answers : json_encode($accepted_answers));

        $stmt->bindValue(":quiz_id", (int) $quiz_id);
        $stmt->bindValue(":question", (string) $question);
        $stmt->bindValue(":options", $optionsJson);
        $stmt->bindValue(":correct_answer", (string) $correct_answer);
        $stmt->bindValue(":marks", (int) $marks);
        $stmt->bindValue(":question_type", $qType);
        $stmt->bindValue(":topic", (string) ($topic ?: 'General'));
        $stmt->bindValue(":difficulty", (string) ($difficulty ?: 'Easy'));
        $stmt->bindValue(":explanation", (string) ($explanation ?? ''));
        $stmt->bindValue(":accepted_answers_json", $acceptedJson);
        $stmt->bindValue(":source_reference", (string) ($source_reference ?? ''));
        $stmt->bindValue(":marking_criteria", (string) ($marking_criteria ?? ''));

        if ($stmt->execute()) {
            return $this->conn->lastInsertId();
        }
        return false;
    }

    public function addQuestions($quiz_id, $questions)
    {
        try {
            $this->conn->beginTransaction();
            $ids = [];

            foreach ($questions as $q) {
                $qid = $this->addQuestion(
                    $quiz_id,
                    $q['question'] ?? $q['question_text'] ?? '',
                    $q['options'] ?? [],
                    $q['correctAnswer'] ?? $q['correct_answer'] ?? '0',
                    $q['marks'] ?? 1,
                    $q['questionType'] ?? $q['question_type'] ?? 'multiple_choice',
                    $q['topic'] ?? 'General',
                    $q['difficulty'] ?? 'Easy',
                    $q['explanation'] ?? '',
                    $q['acceptedAnswers'] ?? $q['accepted_answers'] ?? null,
                    $q['sourceReference'] ?? $q['source_reference'] ?? '',
                    $q['markingCriteria'] ?? $q['marking_criteria'] ?? ''
                );
                if ($qid) {
                    $ids[] = $qid;
                }
            }

            $this->conn->commit();
            return $ids;
        } catch (Exception $e) {
            try {
                $this->conn->rollBack();
            } catch (Throwable $ignored) {
            }
            return false;
        }
    }

    public function deleteQuestion($id)
    {
        $query = "DELETE FROM " . $this->questions_table . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":id", (int) $id);
        return $stmt->execute();
    }

    public function updateQuestion(
        $question_id,
        $question,
        $options,
        $correct_answer,
        $marks,
        $question_type = null,
        $topic = null,
        $difficulty = null,
        $explanation = null,
        $accepted_answers = null,
        $source_reference = null,
        $marking_criteria = null
    ) {
        $existingStmt = $this->conn->prepare("SELECT * FROM " . $this->questions_table . " WHERE id = :id LIMIT 1");
        $existingStmt->bindValue(":id", (int) $question_id);
        $existingStmt->execute();
        $existing = $existingStmt->fetch();
        if (!$existing) {
            return false;
        }

        $allowedTypes = ['multiple_choice', 'true_false', 'fill_in_blank', 'assertion_reasoning', 'competency_based', 'short_answer'];
        $finalType = ($question_type !== null && in_array($question_type, $allowedTypes, true))
            ? $question_type
            : ($existing['question_type'] ?? 'multiple_choice');

        $query = "UPDATE " . $this->questions_table . "
                  SET question_text = :question,
                      options_json = :options,
                      correct_answer = :correct_answer,
                      marks = :marks,
                      question_type = :question_type,
                      topic = :topic,
                      difficulty = :difficulty,
                      explanation = :explanation,
                      accepted_answers_json = :accepted_answers_json,
                      source_reference = :source_reference,
                      marking_criteria = :marking_criteria
                  WHERE id = :id";
        $stmt = $this->conn->prepare($query);

        $optionsJson = is_string($options) ? $options : json_encode($options ?? []);
        $acceptedJson = $accepted_answers === null
            ? ($existing['accepted_answers_json'] ?? null)
            : (is_string($accepted_answers) ? $accepted_answers : json_encode($accepted_answers));

        $stmt->bindValue(":id", (int) $question_id);
        $stmt->bindValue(":question", (string) $question);
        $stmt->bindValue(":options", $optionsJson);
        $stmt->bindValue(":correct_answer", (string) $correct_answer);
        $stmt->bindValue(":marks", (int) $marks);
        $stmt->bindValue(":question_type", $finalType);
        $stmt->bindValue(":topic", (string) ($topic ?? $existing['topic'] ?? 'General'));
        $stmt->bindValue(":difficulty", (string) ($difficulty ?? $existing['difficulty'] ?? 'Easy'));
        $stmt->bindValue(":explanation", (string) ($explanation ?? $existing['explanation'] ?? ''));
        $stmt->bindValue(":accepted_answers_json", $acceptedJson);
        $stmt->bindValue(":source_reference", (string) ($source_reference ?? $existing['source_reference'] ?? ''));
        $stmt->bindValue(":marking_criteria", (string) ($marking_criteria ?? $existing['marking_criteria'] ?? ''));

        return $stmt->execute();
    }

    public function createAiDraftWithQuestionsAndDoc(array $questions, array $docData): ?int
    {
        try {
            $this->conn->beginTransaction();

            $this->status = 'draft';
            $this->is_ai_generated = 1;
            if (!$this->create()) {
                throw new Exception('Failed to create AI draft quiz record.');
            }
            $quizId = (int) $this->id;

            foreach ($questions as $q) {
                $qid = $this->addQuestion(
                    $quizId,
                    $q['question'] ?? '',
                    $q['options'] ?? [],
                    $q['correct_answer'] ?? $q['correctAnswer'] ?? '0',
                    $q['marks'] ?? 1,
                    $q['question_type'] ?? 'multiple_choice',
                    $q['topic'] ?? 'General',
                    $q['difficulty'] ?? 'Moderate',
                    $q['explanation'] ?? '',
                    $q['accepted_answers'] ?? $q['acceptedAnswers'] ?? null,
                    $q['source_reference'] ?? '',
                    $q['marking_criteria'] ?? ''
                );
                if (!$qid) {
                    throw new Exception('Failed to store generated quiz question.');
                }
            }

            $docStmt = $this->conn->prepare(
                "INSERT INTO " . $this->documents_table . "
                 (quiz_id, teacher_id, file_name, file_size, file_data, extracted_text, page_count)
                 VALUES
                 (:quiz_id, :teacher_id, :file_name, :file_size, :file_data, :extracted_text, :page_count)"
            );
            $docStmt->bindValue(":quiz_id", $quizId);
            $docStmt->bindValue(":teacher_id", (int) $this->created_by_teacher_id);
            $docStmt->bindValue(":file_name", (string) ($docData['file_name'] ?? 'document.pdf'));
            $docStmt->bindValue(":file_size", (int) ($docData['file_size'] ?? 0));
            $docStmt->bindValue(":file_data", (string) ($docData['file_data'] ?? ''));
            $docStmt->bindValue(":extracted_text", (string) ($docData['extracted_text'] ?? ''));
            $docStmt->bindValue(":page_count", max(1, (int) ($docData['page_count'] ?? 1)));
            if (!$docStmt->execute()) {
                throw new Exception('Failed to store private Quiz AI source PDF.');
            }

            $this->conn->commit();
            return $quizId;
        } catch (Throwable $e) {
            try {
                $this->conn->rollBack();
            } catch (Throwable $ignored) {
            }
            error_log('createAiDraftWithQuestionsAndDoc error: ' . $e->getMessage());
            return null;
        }
    }

    public function getAiDocument(int $quizId)
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM " . $this->documents_table . " WHERE quiz_id = :qid LIMIT 1"
        );
        $stmt->bindValue(":qid", $quizId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function publishDraft(int $quizId, ?string $scheduledAt = null): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table_name . "
             SET status = 'published',
                 scheduled_at = COALESCE(:scheduled_at, scheduled_at),
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->bindValue(":id", $quizId);
        $stmt->bindValue(":scheduled_at", $scheduledAt);
        return $stmt->execute();
    }

    // ---- Attempts, Auto-Save, Server-Timed Start & Rich Objective Evaluation ----

    public function getAttemptByQuizAndStudent(int $quizId, int $studentId)
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM " . $this->attempts_table . "
             WHERE quiz_id = :qid AND student_id = :sid
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->bindValue(":qid", $quizId);
        $stmt->bindValue(":sid", $studentId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function createInProgressAttempt(int $quizId, int $studentId, int $totalMarks, int $deadlineAt, array $questionOrder): ?array
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO " . $this->attempts_table . "
             (quiz_id, student_id, answers_json, draft_answers_json, score, total_marks,
              status, question_order_json, guidelines_accepted_at, deadline_at, started_at)
             VALUES
             (:qid, :sid, '{}', '{}', 0, :total_marks,
              'in_progress', :qorder, CURRENT_TIMESTAMP, :deadline_at, CURRENT_TIMESTAMP)"
        );
        $stmt->bindValue(":qid", $quizId);
        $stmt->bindValue(":sid", $studentId);
        $stmt->bindValue(":total_marks", $totalMarks);
        $stmt->bindValue(":qorder", json_encode(array_values($questionOrder)));
        $stmt->bindValue(":deadline_at", $deadlineAt);

        if ($stmt->execute()) {
            return $this->getAttemptByQuizAndStudent($quizId, $studentId);
        }
        return null;
    }

    public function saveDraftAnswers(int $attemptId, array $draftAnswers): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->attempts_table . "
             SET draft_answers_json = :drafts
             WHERE id = :id AND status = 'in_progress'"
        );
        $stmt->bindValue(":drafts", json_encode($draftAnswers));
        $stmt->bindValue(":id", $attemptId);
        return $stmt->execute();
    }

    public function finalizeExistingAttempt(int $attemptId, array $evalResult, string $status = 'submitted'): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->attempts_table . "
             SET answers_json = :answers_json,
                 draft_answers_json = :draft_answers_json,
                 score = :score,
                 total_marks = :total_marks,
                 topic_breakdown_json = :topic_breakdown_json,
                 accuracy = :accuracy,
                 correct_count = :correct_count,
                 incorrect_count = :incorrect_count,
                 unanswered_count = :unanswered_count,
                 status = :status,
                 submitted_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->bindValue(":answers_json", json_encode($evalResult['normalized_answers']));
        $stmt->bindValue(":draft_answers_json", json_encode($evalResult['normalized_answers']));
        $stmt->bindValue(":score", $evalResult['score']);
        $stmt->bindValue(":total_marks", $evalResult['max_marks']);
        $stmt->bindValue(":topic_breakdown_json", json_encode($evalResult['topic_breakdown']));
        $stmt->bindValue(":accuracy", $evalResult['accuracy']);
        $stmt->bindValue(":correct_count", $evalResult['correct_count']);
        $stmt->bindValue(":incorrect_count", $evalResult['incorrect_count']);
        $stmt->bindValue(":unanswered_count", $evalResult['unanswered_count']);
        $stmt->bindValue(":status", $status);
        $stmt->bindValue(":id", $attemptId);
        return $stmt->execute();
    }

    public function submitAttempt($quiz_id, $student_id, $score, $answers, ?array $evalResult = null, string $status = 'submitted')
    {
        $existing = $this->getAttemptByQuizAndStudent((int) $quiz_id, (int) $student_id);
        if ($existing && ($existing['status'] ?? 'submitted') === 'in_progress' && $evalResult !== null) {
            return $this->finalizeExistingAttempt((int) $existing['id'], $evalResult, $status);
        }

        $query = "INSERT INTO " . $this->attempts_table . "
                  (quiz_id, student_id, answers_json, draft_answers_json, score, total_marks,
                   topic_breakdown_json, accuracy, correct_count, incorrect_count, unanswered_count,
                   status, submitted_at)
                  VALUES
                  (:quiz_id, :student_id, :answers, :drafts, :score, :total_marks,
                   :topic_breakdown, :accuracy, :correct_count, :incorrect_count, :unanswered_count,
                   :status, NOW())";
        $stmt = $this->conn->prepare($query);

        $answersJson = json_encode($evalResult ? $evalResult['normalized_answers'] : $answers);
        $stmt->bindValue(":quiz_id", (int) $quiz_id);
        $stmt->bindValue(":student_id", (int) $student_id);
        $stmt->bindValue(":answers", $answersJson);
        $stmt->bindValue(":drafts", $answersJson);
        $stmt->bindValue(":score", $evalResult ? $evalResult['score'] : $score);
        $stmt->bindValue(":total_marks", $evalResult ? $evalResult['max_marks'] : 0);
        $stmt->bindValue(":topic_breakdown", $evalResult ? json_encode($evalResult['topic_breakdown']) : '[]');
        $stmt->bindValue(":accuracy", $evalResult ? $evalResult['accuracy'] : 0);
        $stmt->bindValue(":correct_count", $evalResult ? $evalResult['correct_count'] : 0);
        $stmt->bindValue(":incorrect_count", $evalResult ? $evalResult['incorrect_count'] : 0);
        $stmt->bindValue(":unanswered_count", $evalResult ? $evalResult['unanswered_count'] : 0);
        $stmt->bindValue(":status", $status);

        return $stmt->execute();
    }

    public function getStudentAttempts($student_id)
    {
        $query = "SELECT qa.*, q.title as quiz_title, q.total_marks as max_marks,
                  q.duration_minutes, q.subject, q.difficulty, q.negative_marking
                  FROM " . $this->attempts_table . " qa
                  JOIN " . $this->table_name . " q ON qa.quiz_id = q.id
                  WHERE qa.student_id = :student_id
                  AND (qa.status IS NULL OR qa.status != 'in_progress')
                  ORDER BY qa.submitted_at DESC, qa.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":student_id", (int) $student_id);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAllQuizAttempts()
    {
        $query = "SELECT qa.*, q.title as quiz_title, s.name as student_name, q.total_marks as max_marks
                  FROM " . $this->attempts_table . " qa
                  JOIN " . $this->table_name . " q ON qa.quiz_id = q.id
                  JOIN students s ON qa.student_id = s.id
                  WHERE qa.status IS NULL OR qa.status != 'in_progress'
                  ORDER BY qa.submitted_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getTeacherQuizAttempts($teacher_id)
    {
        $query = "SELECT qa.*, q.title as quiz_title, s.name as student_name, q.total_marks as max_marks
                  FROM " . $this->attempts_table . " qa
                  JOIN " . $this->table_name . " q ON qa.quiz_id = q.id
                  JOIN students s ON qa.student_id = s.id
                  WHERE q.created_by_teacher_id = :teacher_id
                  AND (qa.status IS NULL OR qa.status != 'in_progress')
                  ORDER BY qa.submitted_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":teacher_id", (int) $teacher_id);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private static function normalizeTextAnswer(string $val): string
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', $val)));
        // Allow optional trailing parentheses on App Lab block names like onEvent() vs onEvent
        return rtrim($clean, '.');
    }

    /**
     * Evaluate all question types objectively and compute score, accuracy,
     * topic-wise breakdown, and per-question review items with explanations.
     */
    public function evaluateAttempt(array $quiz, array $questions, $studentAnswers): array
    {
        $raw = is_array($studentAnswers) ? $studentAnswers : (array) $studentAnswers;
        $negativeMarking = max(0.0, (float) ($quiz['negative_marking'] ?? 0));

        $score = 0.0;
        $maxMarks = 0.0;
        $correctCount = 0;
        $incorrectCount = 0;
        $unansweredCount = 0;
        $topicStats = [];
        $reviewItems = [];
        $normalizedAnswers = [];

        $rawKeys = array_keys($raw);
        $hasZeroKey = array_key_exists(0, $raw) || array_key_exists('0', $raw);
        $qIdSet = [];
        foreach ($questions as $qItem) {
            $qIdSet[(string) $qItem['id']] = true;
        }
        $hasPrefixedKeys = false;
        foreach ($rawKeys as $rk) {
            if (is_string($rk) && strpos($rk, 'q_') === 0) {
                $hasPrefixedKeys = true;
                break;
            }
        }
        $allKeysAreSmallIndices = !$hasPrefixedKeys && !empty($rawKeys) && array_reduce($rawKeys, function ($carry, $k) use ($questions) {
            return $carry && is_numeric($k) && (int) $k >= 0 && (int) $k < count($questions);
        }, true);
        // Treat purely 0-indexed positional maps (legacy TakeQuiz submissions) carefully
        $preferIndexLookup = !$hasPrefixedKeys && ($hasZeroKey || ($allKeysAreSmallIndices && !array_reduce($rawKeys, fn($c, $k) => $c || isset($qIdSet[(string) $k]), false)));

        foreach ($questions as $index => $q) {
            $qid = (int) $q['id'];
            $qType = $q['question_type'] ?? 'multiple_choice';
            $topic = trim((string) ($q['topic'] ?? 'General')) ?: 'General';
            $difficulty = $q['difficulty'] ?? 'Easy';
            $marks = (float) ($q['marks'] ?? 1);
            $maxMarks += $marks;

            $options = json_decode($q['options_json'] ?? '[]', true);
            if (!is_array($options)) {
                $options = [];
            }

            // Support q_<id>, <id>, and legacy 0-based index maps without key collisions
            $ans = null;
            if (array_key_exists('q_' . $qid, $raw)) {
                $ans = $raw['q_' . $qid];
            } elseif (!$preferIndexLookup && array_key_exists((string) $qid, $raw)) {
                $ans = $raw[(string) $qid];
            } elseif (!$preferIndexLookup && array_key_exists($qid, $raw)) {
                $ans = $raw[$qid];
            } elseif (array_key_exists((string) $index, $raw)) {
                $ans = $raw[(string) $index];
            } elseif (array_key_exists($index, $raw)) {
                $ans = $raw[$index];
            }

            $normalizedAnswers['q_' . $qid] = $ans;

            if (!isset($topicStats[$topic])) {
                $topicStats[$topic] = [
                    'topic' => $topic,
                    'total_questions' => 0,
                    'correct_questions' => 0,
                    'incorrect_questions' => 0,
                    'unanswered_questions' => 0,
                    'earned_marks' => 0.0,
                    'max_marks' => 0.0,
                ];
            }
            $topicStats[$topic]['total_questions']++;
            $topicStats[$topic]['max_marks'] += $marks;

            $isUnanswered = ($ans === null || $ans === '' || (is_string($ans) && trim($ans) === ''));
            $isCorrect = false;
            $studentDisplay = 'Not answered';
            $correctDisplay = (string) ($q['correct_answer'] ?? '');

            if ($qType === 'fill_in_blank' || $qType === 'short_answer') {
                $accepted = [];
                if (!empty($q['accepted_answers_json'])) {
                    $decodedAcc = json_decode($q['accepted_answers_json'], true);
                    if (is_array($decodedAcc)) {
                        $accepted = $decodedAcc;
                    }
                }
                if (empty($accepted) && $correctDisplay !== '') {
                    $accepted = [$correctDisplay];
                }
                if (!$isUnanswered) {
                    $studentDisplay = trim((string) $ans);
                    $normStudent = self::normalizeTextAnswer($studentDisplay);
                    foreach ($accepted as $acc) {
                        if (self::normalizeTextAnswer((string) $acc) === $normStudent) {
                            $isCorrect = true;
                            break;
                        }
                    }
                    // For descriptive short_answer questions, accept responses covering >=65% of core rubric/expected terms
                    if (!$isCorrect && $qType === 'short_answer' && strlen($normStudent) >= 6) {
                        $refKeywords = array_values(array_unique(array_filter(
                            explode(' ', self::normalizeTextAnswer($correctDisplay)),
                            fn($w) => strlen($w) >= 4
                        )));
                        if (count($refKeywords) >= 2) {
                            $matched = 0;
                            foreach ($refKeywords as $kw) {
                                if (strpos($normStudent, $kw) !== false) {
                                    $matched++;
                                }
                            }
                            if (($matched / count($refKeywords)) >= 0.65) {
                                $isCorrect = true;
                            }
                        }
                    }
                }
            } else {
                // Option-based objective question (multiple_choice, true_false, assertion_reasoning, competency_based)
                $correctIdx = (int) ($q['correct_answer'] ?? -1);
                $correctDisplay = isset($options[$correctIdx]) ? (string) $options[$correctIdx] : (string) $correctIdx;

                if (!$isUnanswered) {
                    if (is_numeric($ans)) {
                        $chosenIdx = (int) $ans;
                        $studentDisplay = isset($options[$chosenIdx]) ? (string) $options[$chosenIdx] : (string) $chosenIdx;
                        $isCorrect = ($chosenIdx === $correctIdx && $correctIdx >= 0);
                    } else {
                        $studentDisplay = trim((string) $ans);
                        $isCorrect = (self::normalizeTextAnswer($studentDisplay) === self::normalizeTextAnswer($correctDisplay));
                    }
                }
            }

            $earned = 0.0;
            if ($isUnanswered) {
                $unansweredCount++;
                $topicStats[$topic]['unanswered_questions']++;
            } elseif ($isCorrect) {
                $correctCount++;
                $earned = $marks;
                $score += $marks;
                $topicStats[$topic]['correct_questions']++;
                $topicStats[$topic]['earned_marks'] += $marks;
            } else {
                $incorrectCount++;
                $earned = -$negativeMarking;
                $score -= $negativeMarking;
                $topicStats[$topic]['incorrect_questions']++;
                $topicStats[$topic]['earned_marks'] -= $negativeMarking;
            }

            $reviewItems[] = [
                'question_id' => $qid,
                'question' => $q['question_text'],
                'question_type' => $qType,
                'topic' => $topic,
                'difficulty' => $difficulty,
                'options' => $options,
                'marks' => $marks,
                'earned_marks' => round($earned, 2),
                'student_answer' => $ans,
                'student_answer_display' => $studentDisplay,
                'correct_answer' => $q['correct_answer'],
                'correct_answer_display' => $correctDisplay,
                'is_correct' => $isCorrect,
                'is_unanswered' => $isUnanswered,
                'explanation' => $q['explanation'] ?? '',
            ];
        }

        $score = max(0.0, round($score, 2));
        $quizMax = (float) ($quiz['total_marks'] ?? $maxMarks);
        if ($quizMax > 0 && $score > $quizMax && $maxMarks <= $quizMax) {
            $score = $quizMax;
        }
        $effectiveMax = $maxMarks > 0 ? $maxMarks : $quizMax;
        $totalCount = count($questions);
        $percentage = $effectiveMax > 0 ? min(100, round(($score / $effectiveMax) * 100, 1)) : 0;
        $accuracy = $totalCount > 0 ? round(($correctCount / $totalCount) * 100, 1) : 0;

        $topicBreakdown = [];
        foreach ($topicStats as $t) {
            $t['earned_marks'] = max(0.0, round($t['earned_marks'], 2));
            $t['percentage'] = $t['total_questions'] > 0
                ? round(($t['correct_questions'] / $t['total_questions']) * 100, 1)
                : 0;
            $topicBreakdown[] = $t;
        }

        return [
            'score' => $score,
            'max_marks' => $effectiveMax,
            'percentage' => $percentage,
            'accuracy' => $accuracy,
            'correct_count' => $correctCount,
            'incorrect_count' => $incorrectCount,
            'unanswered_count' => $unansweredCount,
            'total_questions' => $totalCount,
            'topic_breakdown' => $topicBreakdown,
            'review_items' => $reviewItems,
            'normalized_answers' => $normalizedAnswers,
        ];
    }

    public function gradeQuiz($quiz_id, $student_answers)
    {
        $quiz = $this->findById($quiz_id) ?: [];
        $questions = $this->getQuestions($quiz_id);
        $eval = $this->evaluateAttempt($quiz, $questions, $student_answers);
        return $eval['score'];
    }
}
