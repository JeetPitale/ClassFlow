-- Additive Migration: SQL Practice Module
-- Dialect: SQLite / Turso (libSQL), matching add_coding_practice_tables.sql
-- Does not alter or remove any existing tables.

CREATE TABLE IF NOT EXISTS `sql_practice_sets` (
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
);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_sets_semester_status`
  ON `sql_practice_sets` (`semester`, `status`);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_sets_teacher`
  ON `sql_practice_sets` (`created_by_teacher_id`);

-- Private PDF storage (never exposed under public /uploads/)
CREATE TABLE IF NOT EXISTS `sql_practice_pdfs` (
  `set_id` INTEGER PRIMARY KEY,
  `file_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL DEFAULT 'application/pdf',
  `file_size` INTEGER NOT NULL,
  `file_data` LONGTEXT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`set_id`) REFERENCES `sql_practice_sets`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `sql_practice_questions` (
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
);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_questions_set`
  ON `sql_practice_questions` (`set_id`, `order_index`);

CREATE TABLE IF NOT EXISTS `sql_practice_test_cases` (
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
);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_test_cases_question`
  ON `sql_practice_test_cases` (`question_id`);

CREATE TABLE IF NOT EXISTS `sql_practice_attempts` (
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
);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_attempts_student`
  ON `sql_practice_attempts` (`student_id`);

CREATE TABLE IF NOT EXISTS `sql_practice_attempt_questions` (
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
);

CREATE INDEX IF NOT EXISTS `idx_sql_practice_attempt_questions_attempt`
  ON `sql_practice_attempt_questions` (`attempt_id`);
