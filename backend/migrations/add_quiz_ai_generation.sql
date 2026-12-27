-- Additive Migration: Create Quiz with AI (Drafts, Private Source Documents & Metadata)
-- Safe for SQLite / Turso (libSQL). Does not alter or remove existing quizzes, questions, or attempts.

ALTER TABLE `quizzes` ADD COLUMN `status` VARCHAR(25) DEFAULT 'published';
ALTER TABLE `quizzes` ADD COLUMN `is_ai_generated` BOOLEAN DEFAULT 0;
ALTER TABLE `quizzes` ADD COLUMN `ai_generation_mode` VARCHAR(50) DEFAULT NULL;
ALTER TABLE `quizzes` ADD COLUMN `ai_source_metadata_json` TEXT DEFAULT NULL;

ALTER TABLE `quiz_questions` ADD COLUMN `source_reference` VARCHAR(180) DEFAULT '';
ALTER TABLE `quiz_questions` ADD COLUMN `marking_criteria` TEXT DEFAULT '';

CREATE TABLE IF NOT EXISTS `quiz_ai_documents` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `quiz_id` INTEGER NOT NULL UNIQUE,
  `teacher_id` INTEGER NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_size` INTEGER NOT NULL,
  `file_data` LONGTEXT NOT NULL,
  `extracted_text` LONGTEXT NOT NULL,
  `page_count` INTEGER NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`quiz_id`) REFERENCES `quizzes`(`id`) ON DELETE CASCADE
);
