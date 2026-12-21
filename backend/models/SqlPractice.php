<?php
/**
 * SQL Practice Model
 * ClassFlow LMS Backend (SQLite / Turso libSQL compatible)
 */

require_once __DIR__ . '/../config/database.php';

class SqlPractice
{
    private $conn;
    private static $tablesEnsured = false;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->ensureTablesExist();
    }

    /**
     * Additive, idempotent table creation matching backend/migrations/add_sql_practice_tables.sql.
     * Mirrors FileStorage::ensureTableExists() pattern.
     */
    private function ensureTablesExist(): void
    {
        if (self::$tablesEnsured || !$this->conn) {
            return;
        }

        $statements = [
            "CREATE TABLE IF NOT EXISTS `sql_practice_sets` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `title` VARCHAR(255) NOT NULL,
              `description` TEXT DEFAULT '',
              `semester` INTEGER NOT NULL,
              `created_by_teacher_id` INTEGER NOT NULL,
              `status` VARCHAR(20) NOT NULL DEFAULT 'draft',
              `pdf_original_name` VARCHAR(255) DEFAULT NULL,
              `pdf_size` INTEGER DEFAULT NULL,
              `extracted_text` TEXT DEFAULT NULL,
              `generation_mode` VARCHAR(50) DEFAULT 'manual',
              `generation_status` VARCHAR(30) DEFAULT 'succeeded',
              `generation_error` TEXT DEFAULT NULL,
              `published_at` TIMESTAMP NULL DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_sets_semester_status` ON `sql_practice_sets` (`semester`, `status`)",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_sets_teacher` ON `sql_practice_sets` (`created_by_teacher_id`)",
            "CREATE TABLE IF NOT EXISTS `sql_practice_pdfs` (
              `set_id` INTEGER PRIMARY KEY,
              `file_name` VARCHAR(255) NOT NULL,
              `mime_type` VARCHAR(100) NOT NULL DEFAULT 'application/pdf',
              `file_size` INTEGER NOT NULL,
              `file_data` LONGTEXT NOT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`set_id`) REFERENCES `sql_practice_sets`(`id`) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS `sql_practice_questions` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `set_id` INTEGER NOT NULL,
              `order_index` INTEGER NOT NULL DEFAULT 0,
              `question_type` VARCHAR(30) NOT NULL DEFAULT 'query',
              `topic` VARCHAR(120) NOT NULL,
              `difficulty` VARCHAR(20) NOT NULL DEFAULT 'Easy',
              `prompt` TEXT NOT NULL,
              `source_excerpt` TEXT DEFAULT NULL,
              `points` REAL NOT NULL DEFAULT 10,
              `time_limit_seconds` INTEGER NOT NULL DEFAULT 300,
              `grading_criteria` TEXT DEFAULT '',
              `schema_sql` TEXT DEFAULT NULL,
              `reference_sql` TEXT DEFAULT NULL,
              `options_json` TEXT DEFAULT NULL,
              `correct_option` INTEGER DEFAULT NULL,
              `rubric_keywords_json` TEXT DEFAULT NULL,
              `order_sensitive` BOOLEAN NOT NULL DEFAULT 0,
              `strict_column_names` BOOLEAN NOT NULL DEFAULT 0,
              `is_draft` BOOLEAN NOT NULL DEFAULT 1,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`set_id`) REFERENCES `sql_practice_sets`(`id`) ON DELETE CASCADE
            )",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_questions_set` ON `sql_practice_questions` (`set_id`, `order_index`)",
            "CREATE TABLE IF NOT EXISTS `sql_practice_test_cases` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `question_id` INTEGER NOT NULL,
              `name` VARCHAR(120) NOT NULL DEFAULT 'Test Case',
              `description` TEXT DEFAULT '',
              `fixture_sql` TEXT NOT NULL,
              `verify_sql` TEXT DEFAULT NULL,
              `expected_result_json` TEXT DEFAULT NULL,
              `weight` REAL NOT NULL DEFAULT 1,
              `is_hidden` BOOLEAN NOT NULL DEFAULT 1,
              `order_sensitive` BOOLEAN NOT NULL DEFAULT 0,
              `strict_column_names` BOOLEAN NOT NULL DEFAULT 0,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`question_id`) REFERENCES `sql_practice_questions`(`id`) ON DELETE CASCADE
            )",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_test_cases_question` ON `sql_practice_test_cases` (`question_id`)",
            "CREATE TABLE IF NOT EXISTS `sql_practice_attempts` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `set_id` INTEGER NOT NULL,
              `student_id` INTEGER NOT NULL,
              `semester_snapshot` INTEGER NOT NULL,
              `isolation_key` VARCHAR(64) NOT NULL,
              `status` VARCHAR(30) NOT NULL DEFAULT 'in_progress',
              `current_question_index` INTEGER NOT NULL DEFAULT 0,
              `score` REAL DEFAULT 0,
              `max_score` REAL DEFAULT 0,
              `violation_reason` VARCHAR(255) DEFAULT NULL,
              `started_at` INTEGER NOT NULL,
              `submitted_at` INTEGER NULL DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              UNIQUE (`set_id`, `student_id`),
              FOREIGN KEY (`set_id`) REFERENCES `sql_practice_sets`(`id`) ON DELETE CASCADE
            )",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_attempts_student` ON `sql_practice_attempts` (`student_id`)",
            "CREATE TABLE IF NOT EXISTS `sql_practice_attempt_questions` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `attempt_id` INTEGER NOT NULL,
              `question_id` INTEGER NOT NULL,
              `started_at` INTEGER NULL DEFAULT NULL,
              `deadline_at` INTEGER NULL DEFAULT NULL,
              `submitted_at` INTEGER NULL DEFAULT NULL,
              `timed_out` BOOLEAN NOT NULL DEFAULT 0,
              `answer_text` TEXT DEFAULT '',
              `selected_option` INTEGER NULL DEFAULT NULL,
              `score` REAL NULL DEFAULT NULL,
              `max_score` REAL NOT NULL DEFAULT 0,
              `status` VARCHAR(30) NOT NULL DEFAULT 'not_started',
              `feedback_json` TEXT DEFAULT NULL,
              `last_run_at` INTEGER NULL DEFAULT NULL,
              UNIQUE (`attempt_id`, `question_id`),
              FOREIGN KEY (`attempt_id`) REFERENCES `sql_practice_attempts`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`question_id`) REFERENCES `sql_practice_questions`(`id`) ON DELETE CASCADE
            )",
            "CREATE INDEX IF NOT EXISTS `idx_sql_practice_attempt_questions_attempt` ON `sql_practice_attempt_questions` (`attempt_id`)",
        ];

        try {
            foreach ($statements as $sql) {
                $this->conn->exec($sql);
            }
            self::$tablesEnsured = true;
        } catch (Throwable $e) {
            error_log('SqlPractice ensureTablesExist error: ' . $e->getMessage());
        }
    }

    public function getSetsByTeacher(int $teacherId): array
    {
        $sql = "SELECT s.id, s.title, s.description, s.semester, s.created_by_teacher_id,
                       s.status, s.pdf_original_name, s.pdf_size, s.generation_mode,
                       s.generation_status, s.generation_error, s.published_at,
                       s.created_at, s.updated_at,
                       t.name as teacher_name,
                       (SELECT COUNT(*) FROM sql_practice_questions q WHERE q.set_id = s.id) as question_count,
                       (SELECT COALESCE(SUM(q.points), 0) FROM sql_practice_questions q WHERE q.set_id = s.id) as total_points,
                       (SELECT COUNT(*) FROM sql_practice_attempts a WHERE a.set_id = s.id AND a.status != 'in_progress') as submission_count,
                       (SELECT COUNT(*) FROM sql_practice_pdfs p WHERE p.set_id = s.id) as has_pdf
                FROM sql_practice_sets s
                LEFT JOIN teachers t ON s.created_by_teacher_id = t.id
                WHERE s.created_by_teacher_id = :teacher_id
                ORDER BY s.created_at DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':teacher_id', $teacherId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAllSets(): array
    {
        $sql = "SELECT s.id, s.title, s.description, s.semester, s.created_by_teacher_id,
                       s.status, s.pdf_original_name, s.pdf_size, s.generation_mode,
                       s.generation_status, s.generation_error, s.published_at,
                       s.created_at, s.updated_at,
                       t.name as teacher_name,
                       (SELECT COUNT(*) FROM sql_practice_questions q WHERE q.set_id = s.id) as question_count,
                       (SELECT COALESCE(SUM(q.points), 0) FROM sql_practice_questions q WHERE q.set_id = s.id) as total_points,
                       (SELECT COUNT(*) FROM sql_practice_attempts a WHERE a.set_id = s.id AND a.status != 'in_progress') as submission_count,
                       (SELECT COUNT(*) FROM sql_practice_pdfs p WHERE p.set_id = s.id) as has_pdf
                FROM sql_practice_sets s
                LEFT JOIN teachers t ON s.created_by_teacher_id = t.id
                ORDER BY s.created_at DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Strictly returns ONLY published sets for the student's semester, excluding all private columns.
     */
    public function getPublishedSetsBySemester(int $semester, int $studentId): array
    {
        $sql = "SELECT s.id, s.title, s.description, s.semester, s.status, s.published_at,
                       s.created_at, t.name as teacher_name,
                       (SELECT COUNT(*) FROM sql_practice_questions q WHERE q.set_id = s.id) as question_count,
                       (SELECT COALESCE(SUM(q.points), 0) FROM sql_practice_questions q WHERE q.set_id = s.id) as total_points,
                       (SELECT COALESCE(SUM(q.time_limit_seconds), 0) FROM sql_practice_questions q WHERE q.set_id = s.id) as total_time_seconds,
                       a.id as attempt_id,
                       a.status as attempt_status,
                       a.score as attempt_score,
                       a.max_score as attempt_max_score,
                       a.submitted_at as attempt_submitted_at
                FROM sql_practice_sets s
                LEFT JOIN teachers t ON s.created_by_teacher_id = t.id
                LEFT JOIN sql_practice_attempts a ON a.set_id = s.id AND a.student_id = :student_id
                WHERE s.semester = :semester AND s.status = 'published'
                ORDER BY s.published_at DESC, s.created_at DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':semester', $semester);
        $stmt->bindValue(':student_id', $studentId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findSetById(int $id)
    {
        $sql = "SELECT s.*, t.name as teacher_name,
                       (SELECT COUNT(*) FROM sql_practice_pdfs p WHERE p.set_id = s.id) as has_pdf
                FROM sql_practice_sets s
                LEFT JOIN teachers t ON s.created_by_teacher_id = t.id
                WHERE s.id = :id LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function createSetWithDrafts(array $setData, ?array $pdfData, array $questions): ?int
    {
        $inTx = false;
        try {
            $this->conn->beginTransaction();
            $inTx = true;

            $sql = "INSERT INTO sql_practice_sets
                    (title, description, semester, created_by_teacher_id, status,
                     pdf_original_name, pdf_size, extracted_text, generation_mode,
                     generation_status, generation_error)
                    VALUES
                    (:title, :description, :semester, :teacher_id, 'draft',
                     :pdf_name, :pdf_size, :extracted_text, :gen_mode,
                     'succeeded', NULL)";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindValue(':title', (string) $setData['title']);
            $stmt->bindValue(':description', (string) ($setData['description'] ?? ''));
            $stmt->bindValue(':semester', (int) $setData['semester']);
            $stmt->bindValue(':teacher_id', (int) $setData['created_by_teacher_id']);
            $stmt->bindValue(':pdf_name', $pdfData ? (string) $pdfData['file_name'] : null);
            $stmt->bindValue(':pdf_size', $pdfData ? (int) $pdfData['file_size'] : null);
            $stmt->bindValue(':extracted_text', isset($setData['extracted_text']) ? (string) $setData['extracted_text'] : null);
            $stmt->bindValue(':gen_mode', (string) ($setData['generation_mode'] ?? 'manual'));
            $stmt->execute();

            $setId = (int) $this->conn->lastInsertId();
            if ($setId <= 0) {
                throw new Exception('Failed to retrieve created SQL Practice set ID.');
            }

            if ($pdfData) {
                $pSql = "INSERT INTO sql_practice_pdfs (set_id, file_name, mime_type, file_size, file_data)
                         VALUES (:set_id, :file_name, :mime_type, :file_size, :file_data)";
                $pStmt = $this->conn->prepare($pSql);
                $pStmt->bindValue(':set_id', $setId);
                $pStmt->bindValue(':file_name', (string) $pdfData['file_name']);
                $pStmt->bindValue(':mime_type', 'application/pdf');
                $pStmt->bindValue(':file_size', (int) $pdfData['file_size']);
                $pStmt->bindValue(':file_data', (string) $pdfData['base64_data']);
                $pStmt->execute();
            }

            foreach ($questions as $idx => $q) {
                $this->insertQuestionAndTestCases($setId, $idx, $q, 1);
            }

            $this->conn->commit();
            $inTx = false;
            return $setId;
        } catch (Throwable $e) {
            if ($inTx) {
                try {
                    $this->conn->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('createSetWithDrafts error: ' . $e->getMessage());
            return null;
        }
    }

    public function updateSet(int $id, string $title, string $description, int $semester): bool
    {
        $sql = "UPDATE sql_practice_sets
                SET title = :title,
                    description = :description,
                    semester = :semester,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':title', $title);
        $stmt->bindValue(':description', $description);
        $stmt->bindValue(':semester', $semester);
        $stmt->bindValue(':id', $id);
        return $stmt->execute();
    }

    public function deleteSet(int $id): bool
    {
        // Manually delete child rows in case PRAGMA foreign_keys is off on libSQL
        $qRows = $this->getQuestionsBySet($id, false);
        foreach ($qRows as $q) {
            $d1 = $this->conn->prepare("DELETE FROM sql_practice_test_cases WHERE question_id = :qid");
            $d1->bindValue(':qid', (int) $q['id']);
            $d1->execute();
        }
        $aRows = $this->getAttemptsBySet($id);
        foreach ($aRows as $a) {
            $d2 = $this->conn->prepare("DELETE FROM sql_practice_attempt_questions WHERE attempt_id = :aid");
            $d2->bindValue(':aid', (int) $a['id']);
            $d2->execute();
        }
        $d3 = $this->conn->prepare("DELETE FROM sql_practice_attempts WHERE set_id = :sid");
        $d3->bindValue(':sid', $id);
        $d3->execute();

        $d4 = $this->conn->prepare("DELETE FROM sql_practice_questions WHERE set_id = :sid");
        $d4->bindValue(':sid', $id);
        $d4->execute();

        $d5 = $this->conn->prepare("DELETE FROM sql_practice_pdfs WHERE set_id = :sid");
        $d5->bindValue(':sid', $id);
        $d5->execute();

        $stmt = $this->conn->prepare("DELETE FROM sql_practice_sets WHERE id = :id");
        $stmt->bindValue(':id', $id);
        return $stmt->execute();
    }

    public function getPdf(int $setId)
    {
        $stmt = $this->conn->prepare("SELECT set_id, file_name, mime_type, file_size, file_data FROM sql_practice_pdfs WHERE set_id = :set_id LIMIT 1");
        $stmt->bindValue(':set_id', $setId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function publishSet(int $setId): bool
    {
        $inTx = false;
        try {
            $this->conn->beginTransaction();
            $inTx = true;

            $s1 = $this->conn->prepare("UPDATE sql_practice_questions SET is_draft = 0, updated_at = CURRENT_TIMESTAMP WHERE set_id = :sid");
            $s1->bindValue(':sid', $setId);
            $s1->execute();

            $s2 = $this->conn->prepare("UPDATE sql_practice_sets SET status = 'published', published_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $s2->bindValue(':id', $setId);
            $s2->execute();

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($inTx) {
                try {
                    $this->conn->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            return false;
        }
    }

    public function replaceDraftQuestions(int $setId, array $questions, string $generationMode): bool
    {
        $inTx = false;
        try {
            $this->conn->beginTransaction();
            $inTx = true;

            $existing = $this->getQuestionsBySet($setId, false);
            foreach ($existing as $q) {
                $dt = $this->conn->prepare("DELETE FROM sql_practice_test_cases WHERE question_id = :qid");
                $dt->bindValue(':qid', (int) $q['id']);
                $dt->execute();
            }

            $dq = $this->conn->prepare("DELETE FROM sql_practice_questions WHERE set_id = :sid");
            $dq->bindValue(':sid', $setId);
            $dq->execute();

            foreach ($questions as $idx => $q) {
                $this->insertQuestionAndTestCases($setId, $idx, $q, 1);
            }

            $us = $this->conn->prepare("UPDATE sql_practice_sets SET generation_mode = :mode, generation_status = 'succeeded', generation_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $us->bindValue(':mode', $generationMode);
            $us->bindValue(':id', $setId);
            $us->execute();

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($inTx) {
                try {
                    $this->conn->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('replaceDraftQuestions error: ' . $e->getMessage());
            return false;
        }
    }

    public function insertQuestionAndTestCases(int $setId, int $orderIndex, array $q, int $isDraft = 1): int
    {
        $sql = "INSERT INTO sql_practice_questions
                (set_id, order_index, question_type, topic, difficulty, prompt, source_excerpt,
                 points, time_limit_seconds, grading_criteria, schema_sql, reference_sql,
                 options_json, correct_option, rubric_keywords_json, order_sensitive,
                 strict_column_names, is_draft)
                VALUES
                (:set_id, :order_index, :question_type, :topic, :difficulty, :prompt, :source_excerpt,
                 :points, :time_limit_seconds, :grading_criteria, :schema_sql, :reference_sql,
                 :options_json, :correct_option, :rubric_keywords_json, :order_sensitive,
                 :strict_column_names, :is_draft)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':set_id', $setId);
        $stmt->bindValue(':order_index', $orderIndex);
        $stmt->bindValue(':question_type', (string) ($q['question_type'] ?? 'query'));
        $stmt->bindValue(':topic', (string) ($q['topic'] ?? 'SQL'));
        $stmt->bindValue(':difficulty', (string) ($q['difficulty'] ?? 'Medium'));
        $stmt->bindValue(':prompt', (string) ($q['prompt'] ?? ''));
        $stmt->bindValue(':source_excerpt', isset($q['source_excerpt']) ? (string) $q['source_excerpt'] : null);
        $stmt->bindValue(':points', (float) ($q['points'] ?? 10));
        $stmt->bindValue(':time_limit_seconds', (int) ($q['time_limit_seconds'] ?? 300));
        $stmt->bindValue(':grading_criteria', (string) ($q['grading_criteria'] ?? ''));
        $stmt->bindValue(':schema_sql', isset($q['schema_sql']) ? (string) $q['schema_sql'] : null);
        $stmt->bindValue(':reference_sql', isset($q['reference_sql']) ? (string) $q['reference_sql'] : null);
        $stmt->bindValue(':options_json', isset($q['options_json']) ? (string) $q['options_json'] : null);
        $stmt->bindValue(':correct_option', isset($q['correct_option']) && $q['correct_option'] !== null ? (int) $q['correct_option'] : null);
        $stmt->bindValue(':rubric_keywords_json', isset($q['rubric_keywords_json']) ? (string) $q['rubric_keywords_json'] : null);
        $stmt->bindValue(':order_sensitive', !empty($q['order_sensitive']) ? 1 : 0);
        $stmt->bindValue(':strict_column_names', !empty($q['strict_column_names']) ? 1 : 0);
        $stmt->bindValue(':is_draft', $isDraft);
        $stmt->execute();

        $qid = (int) $this->conn->lastInsertId();

        if (!empty($q['test_cases']) && is_array($q['test_cases'])) {
            foreach ($q['test_cases'] as $tc) {
                $this->insertTestCase($qid, $tc);
            }
        }

        return $qid;
    }

    public function insertTestCase(int $questionId, array $tc): int
    {
        $sql = "INSERT INTO sql_practice_test_cases
                (question_id, name, description, fixture_sql, verify_sql,
                 expected_result_json, weight, is_hidden, order_sensitive, strict_column_names)
                VALUES
                (:question_id, :name, :description, :fixture_sql, :verify_sql,
                 :expected_result_json, :weight, :is_hidden, :order_sensitive, :strict_column_names)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':question_id', $questionId);
        $stmt->bindValue(':name', (string) ($tc['name'] ?? 'Test Case'));
        $stmt->bindValue(':description', (string) ($tc['description'] ?? ''));
        $stmt->bindValue(':fixture_sql', (string) ($tc['fixture_sql'] ?? ''));
        $stmt->bindValue(':verify_sql', isset($tc['verify_sql']) && $tc['verify_sql'] !== '' ? (string) $tc['verify_sql'] : null);
        $stmt->bindValue(':expected_result_json', isset($tc['expected_result_json']) ? (string) $tc['expected_result_json'] : null);
        $stmt->bindValue(':weight', (float) ($tc['weight'] ?? 1));
        $stmt->bindValue(':is_hidden', !empty($tc['is_hidden']) ? 1 : 0);
        $stmt->bindValue(':order_sensitive', !empty($tc['order_sensitive']) ? 1 : 0);
        $stmt->bindValue(':strict_column_names', !empty($tc['strict_column_names']) ? 1 : 0);
        $stmt->execute();
        return (int) $this->conn->lastInsertId();
    }

    public function replaceQuestionAndTestCases(int $questionId, array $q): bool
    {
        $inTx = false;
        try {
            $this->conn->beginTransaction();
            $inTx = true;

            $sql = "UPDATE sql_practice_questions
                    SET question_type = :question_type,
                        topic = :topic,
                        difficulty = :difficulty,
                        prompt = :prompt,
                        source_excerpt = :source_excerpt,
                        points = :points,
                        time_limit_seconds = :time_limit_seconds,
                        grading_criteria = :grading_criteria,
                        schema_sql = :schema_sql,
                        reference_sql = :reference_sql,
                        options_json = :options_json,
                        correct_option = :correct_option,
                        rubric_keywords_json = :rubric_keywords_json,
                        order_sensitive = :order_sensitive,
                        strict_column_names = :strict_column_names,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindValue(':question_type', (string) ($q['question_type'] ?? 'query'));
            $stmt->bindValue(':topic', (string) ($q['topic'] ?? 'SQL'));
            $stmt->bindValue(':difficulty', (string) ($q['difficulty'] ?? 'Medium'));
            $stmt->bindValue(':prompt', (string) ($q['prompt'] ?? ''));
            $stmt->bindValue(':source_excerpt', isset($q['source_excerpt']) ? (string) $q['source_excerpt'] : null);
            $stmt->bindValue(':points', (float) ($q['points'] ?? 10));
            $stmt->bindValue(':time_limit_seconds', (int) ($q['time_limit_seconds'] ?? 300));
            $stmt->bindValue(':grading_criteria', (string) ($q['grading_criteria'] ?? ''));
            $stmt->bindValue(':schema_sql', isset($q['schema_sql']) ? (string) $q['schema_sql'] : null);
            $stmt->bindValue(':reference_sql', isset($q['reference_sql']) ? (string) $q['reference_sql'] : null);
            $stmt->bindValue(':options_json', isset($q['options_json']) ? (string) $q['options_json'] : null);
            $stmt->bindValue(':correct_option', isset($q['correct_option']) && $q['correct_option'] !== null ? (int) $q['correct_option'] : null);
            $stmt->bindValue(':rubric_keywords_json', isset($q['rubric_keywords_json']) ? (string) $q['rubric_keywords_json'] : null);
            $stmt->bindValue(':order_sensitive', !empty($q['order_sensitive']) ? 1 : 0);
            $stmt->bindValue(':strict_column_names', !empty($q['strict_column_names']) ? 1 : 0);
            $stmt->bindValue(':id', $questionId);
            $stmt->execute();

            $dt = $this->conn->prepare("DELETE FROM sql_practice_test_cases WHERE question_id = :qid");
            $dt->bindValue(':qid', $questionId);
            $dt->execute();

            if (!empty($q['test_cases']) && is_array($q['test_cases'])) {
                foreach ($q['test_cases'] as $tc) {
                    $this->insertTestCase($questionId, $tc);
                }
            }

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($inTx) {
                try {
                    $this->conn->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('replaceQuestionAndTestCases error: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteQuestion(int $questionId): bool
    {
        $d1 = $this->conn->prepare("DELETE FROM sql_practice_test_cases WHERE question_id = :qid");
        $d1->bindValue(':qid', $questionId);
        $d1->execute();

        $d2 = $this->conn->prepare("DELETE FROM sql_practice_questions WHERE id = :id");
        $d2->bindValue(':id', $questionId);
        return $d2->execute();
    }

    public function getQuestionsBySet(int $setId, bool $includeTestCases = true): array
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_questions WHERE set_id = :set_id ORDER BY order_index ASC, id ASC");
        $stmt->bindValue(':set_id', $setId);
        $stmt->execute();
        $questions = $stmt->fetchAll();

        if ($includeTestCases) {
            foreach ($questions as &$q) {
                $q['test_cases'] = $this->getTestCasesByQuestion((int) $q['id'], true);
            }
        }
        return $questions;
    }

    public function getQuestionById(int $questionId, bool $includeTestCases = true)
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_questions WHERE id = :id LIMIT 1");
        $stmt->bindValue(':id', $questionId);
        $stmt->execute();
        $q = $stmt->fetch();
        if ($q && $includeTestCases) {
            $q['test_cases'] = $this->getTestCasesByQuestion((int) $q['id'], true);
        }
        return $q;
    }

    public function getTestCasesByQuestion(int $questionId, bool $includeHidden = true): array
    {
        $sql = "SELECT * FROM sql_practice_test_cases WHERE question_id = :qid";
        if (!$includeHidden) {
            $sql .= " AND is_hidden = 0";
        }
        $sql .= " ORDER BY is_hidden ASC, id ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':qid', $questionId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Strip ALL private fields (reference solution, hidden tests, rubric keywords,
     * correct MCQ option, source excerpt) before returning a question to a student.
     */
    public static function sanitizeQuestionForStudent(array $q, array $visibleTestCases): array
    {
        $sampleCases = [];
        foreach ($visibleTestCases as $tc) {
            if (!empty($tc['is_hidden'])) {
                continue;
            }
            $expected = json_decode($tc['expected_result_json'] ?? 'null', true);
            $sampleCases[] = [
                'id' => (int) $tc['id'],
                'name' => $tc['name'],
                'description' => $tc['description'],
                'fixture_sql' => $tc['fixture_sql'],
                'expected_preview' => is_array($expected) ? [
                    'columns' => $expected['columns'] ?? [],
                    'rows' => array_slice($expected['rows'] ?? [], 0, 20),
                    'row_count' => count($expected['rows'] ?? []),
                ] : null,
                'weight' => (float) $tc['weight'],
            ];
        }

        $options = null;
        if (($q['question_type'] ?? '') === 'mcq' && !empty($q['options_json'])) {
            $decoded = json_decode($q['options_json'], true);
            $options = is_array($decoded) ? $decoded : [];
        }

        return [
            'id' => (int) $q['id'],
            'set_id' => (int) $q['set_id'],
            'order_index' => (int) $q['order_index'],
            'question_type' => $q['question_type'],
            'topic' => $q['topic'],
            'difficulty' => $q['difficulty'],
            'prompt' => $q['prompt'],
            'points' => (float) $q['points'],
            'time_limit_seconds' => (int) $q['time_limit_seconds'],
            'grading_criteria' => $q['grading_criteria'],
            'schema_sql' => $q['schema_sql'],
            'options' => $options,
            'order_sensitive' => !empty($q['order_sensitive']),
            'strict_column_names' => !empty($q['strict_column_names']),
            'sample_test_cases' => $sampleCases,
        ];
    }

    // ---- Attempts & Per-Question State ----

    public function getAttemptBySetAndStudent(int $setId, int $studentId)
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_attempts WHERE set_id = :sid AND student_id = :uid LIMIT 1");
        $stmt->bindValue(':sid', $setId);
        $stmt->bindValue(':uid', $studentId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function getAttemptById(int $attemptId)
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_attempts WHERE id = :id LIMIT 1");
        $stmt->bindValue(':id', $attemptId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function getAttemptsBySet(int $setId): array
    {
        $sql = "SELECT a.*, s.name as student_name, s.enrollment_no, s.semester as student_semester
                FROM sql_practice_attempts a
                LEFT JOIN students s ON a.student_id = s.id
                WHERE a.set_id = :set_id
                ORDER BY a.submitted_at DESC, a.started_at DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':set_id', $setId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAttemptsByStudent(int $studentId): array
    {
        $sql = "SELECT a.*, st.title as set_title, st.semester, st.description,
                       (SELECT COUNT(*) FROM sql_practice_questions q WHERE q.set_id = st.id) as question_count
                FROM sql_practice_attempts a
                JOIN sql_practice_sets st ON a.set_id = st.id
                WHERE a.student_id = :student_id
                ORDER BY COALESCE(a.submitted_at, a.started_at) DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':student_id', $studentId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function createAttempt(int $setId, int $studentId, int $semester, array $questions): ?array
    {
        $inTx = false;
        try {
            $now = time();
            $isolationKey = bin2hex(random_bytes(32));
            $maxScore = 0.0;
            foreach ($questions as $q) {
                $maxScore += (float) $q['points'];
            }

            $this->conn->beginTransaction();
            $inTx = true;

            $stmt = $this->conn->prepare(
                "INSERT INTO sql_practice_attempts
                 (set_id, student_id, semester_snapshot, isolation_key, status,
                  current_question_index, score, max_score, started_at)
                 VALUES
                 (:set_id, :student_id, :semester, :isolation_key, 'in_progress',
                  0, 0, :max_score, :started_at)"
            );
            $stmt->bindValue(':set_id', $setId);
            $stmt->bindValue(':student_id', $studentId);
            $stmt->bindValue(':semester', $semester);
            $stmt->bindValue(':isolation_key', $isolationKey);
            $stmt->bindValue(':max_score', $maxScore);
            $stmt->bindValue(':started_at', $now);
            $stmt->execute();

            $attemptId = (int) $this->conn->lastInsertId();

            foreach ($questions as $q) {
                $qs = $this->conn->prepare(
                    "INSERT INTO sql_practice_attempt_questions
                     (attempt_id, question_id, max_score, status, answer_text)
                     VALUES (:attempt_id, :question_id, :max_score, 'not_started', '')"
                );
                $qs->bindValue(':attempt_id', $attemptId);
                $qs->bindValue(':question_id', (int) $q['id']);
                $qs->bindValue(':max_score', (float) $q['points']);
                $qs->execute();
            }

            $this->conn->commit();
            return $this->getAttemptById($attemptId);
        } catch (Throwable $e) {
            if ($inTx) {
                try {
                    $this->conn->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('createAttempt error: ' . $e->getMessage());
            return null;
        }
    }

    public function getAttemptQuestions(int $attemptId): array
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_attempt_questions WHERE attempt_id = :aid ORDER BY id ASC");
        $stmt->bindValue(':aid', $attemptId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAttemptQuestion(int $attemptId, int $questionId)
    {
        $stmt = $this->conn->prepare("SELECT * FROM sql_practice_attempt_questions WHERE attempt_id = :aid AND question_id = :qid LIMIT 1");
        $stmt->bindValue(':aid', $attemptId);
        $stmt->bindValue(':qid', $questionId);
        $stmt->execute();
        return $stmt->fetch();
    }

    /**
     * Start the per-question timer ONLY if it has never been started yet.
     * Refreshing or navigating away and back NEVER resets started_at or deadline_at.
     */
    public function openAttemptQuestion(int $attemptId, int $questionId, int $timeLimitSeconds, int $questionIndex): ?array
    {
        $row = $this->getAttemptQuestion($attemptId, $questionId);
        if (!$row) {
            return null;
        }

        if ($row['started_at'] === null && $row['status'] === 'not_started') {
            $now = time();
            $deadline = $now + max(60, $timeLimitSeconds);
            $stmt = $this->conn->prepare(
                "UPDATE sql_practice_attempt_questions
                 SET started_at = :started_at,
                     deadline_at = :deadline_at,
                     status = 'in_progress'
                 WHERE attempt_id = :aid AND question_id = :qid AND started_at IS NULL"
            );
            $stmt->bindValue(':started_at', $now);
            $stmt->bindValue(':deadline_at', $deadline);
            $stmt->bindValue(':aid', $attemptId);
            $stmt->bindValue(':qid', $questionId);
            $stmt->execute();
        }

        $upd = $this->conn->prepare("UPDATE sql_practice_attempts SET current_question_index = :idx, updated_at = CURRENT_TIMESTAMP WHERE id = :aid");
        $upd->bindValue(':idx', $questionIndex);
        $upd->bindValue(':aid', $attemptId);
        $upd->execute();

        return $this->getAttemptQuestion($attemptId, $questionId);
    }

    public function saveAttemptQuestionAnswer(int $attemptId, int $questionId, string $answerText, ?int $selectedOption): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE sql_practice_attempt_questions
             SET answer_text = :answer_text,
                 selected_option = :selected_option
             WHERE attempt_id = :aid AND question_id = :qid AND status IN ('not_started', 'in_progress')"
        );
        $stmt->bindValue(':answer_text', $answerText);
        $stmt->bindValue(':selected_option', $selectedOption);
        $stmt->bindValue(':aid', $attemptId);
        $stmt->bindValue(':qid', $questionId);
        return $stmt->execute();
    }

    public function touchLastRun(int $attemptId, int $questionId): void
    {
        $stmt = $this->conn->prepare(
            "UPDATE sql_practice_attempt_questions SET last_run_at = :ts WHERE attempt_id = :aid AND question_id = :qid"
        );
        $stmt->bindValue(':ts', time());
        $stmt->bindValue(':aid', $attemptId);
        $stmt->bindValue(':qid', $questionId);
        $stmt->execute();
    }

    public function finalizeAttemptQuestion(
        int $attemptId,
        int $questionId,
        string $status,
        float $score,
        float $maxScore,
        array $feedback,
        bool $timedOut = false,
        ?string $finalAnswerText = null,
        ?int $finalSelectedOption = null
    ): bool {
        $sql = "UPDATE sql_practice_attempt_questions
                SET status = :status,
                    score = :score,
                    max_score = :max_score,
                    feedback_json = :feedback_json,
                    timed_out = :timed_out,
                    submitted_at = :submitted_at";
        if ($finalAnswerText !== null) {
            $sql .= ", answer_text = :answer_text";
        }
        if ($finalSelectedOption !== null) {
            $sql .= ", selected_option = :selected_option";
        }
        $sql .= " WHERE attempt_id = :aid AND question_id = :qid";

        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':score', $score);
        $stmt->bindValue(':max_score', $maxScore);
        $stmt->bindValue(':feedback_json', json_encode($feedback));
        $stmt->bindValue(':timed_out', $timedOut ? 1 : 0);
        $stmt->bindValue(':submitted_at', time());
        if ($finalAnswerText !== null) {
            $stmt->bindValue(':answer_text', $finalAnswerText);
        }
        if ($finalSelectedOption !== null) {
            $stmt->bindValue(':selected_option', $finalSelectedOption);
        }
        $stmt->bindValue(':aid', $attemptId);
        $stmt->bindValue(':qid', $questionId);
        return $stmt->execute();
    }

    public function recomputeAttemptScore(int $attemptId): float
    {
        $stmt = $this->conn->prepare(
            "SELECT COALESCE(SUM(COALESCE(score, 0)), 0) as total_score FROM sql_practice_attempt_questions WHERE attempt_id = :aid"
        );
        $stmt->bindValue(':aid', $attemptId);
        $stmt->execute();
        $total = (float) ($stmt->fetchColumn() ?: 0);

        $upd = $this->conn->prepare("UPDATE sql_practice_attempts SET score = :score, updated_at = CURRENT_TIMESTAMP WHERE id = :aid");
        $upd->bindValue(':score', round($total, 2));
        $upd->bindValue(':aid', $attemptId);
        $upd->execute();

        return round($total, 2);
    }

    public function finalizeAttempt(int $attemptId, string $status, float $score, float $maxScore, ?string $violationReason = null): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE sql_practice_attempts
             SET status = :status,
                 score = :score,
                 max_score = :max_score,
                 violation_reason = :violation_reason,
                 submitted_at = :submitted_at,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :aid"
        );
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':score', round($score, 2));
        $stmt->bindValue(':max_score', round($maxScore, 2));
        $stmt->bindValue(':violation_reason', $violationReason);
        $stmt->bindValue(':submitted_at', time());
        $stmt->bindValue(':aid', $attemptId);
        return $stmt->execute();
    }
}
