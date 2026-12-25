-- Additive Migration: Pre-Examination Guidelines, Admin Exam Config & Rich Quiz Types
-- Compatible with SQLite / Turso (libSQL). Does not alter or drop existing data.

-- Quiz metadata & configuration
ALTER TABLE `quizzes` ADD COLUMN `subject` VARCHAR(150) DEFAULT 'General';
ALTER TABLE `quizzes` ADD COLUMN `difficulty` VARCHAR(100) DEFAULT 'Mixed';
ALTER TABLE `quizzes` ADD COLUMN `negative_marking` REAL DEFAULT 0;
ALTER TABLE `quizzes` ADD COLUMN `easy_percentage` INTEGER DEFAULT 50;
ALTER TABLE `quizzes` ADD COLUMN `moderate_percentage` INTEGER DEFAULT 50;
ALTER TABLE `quizzes` ADD COLUMN `randomize_questions` BOOLEAN DEFAULT 0;
ALTER TABLE `quizzes` ADD COLUMN `randomize_options` BOOLEAN DEFAULT 0;
ALTER TABLE `quizzes` ADD COLUMN `require_guidelines` BOOLEAN DEFAULT 1;
ALTER TABLE `quizzes` ADD COLUMN `instructions_json` TEXT DEFAULT NULL;

-- Quiz question metadata, explanations & accepted fill-in-the-blank answers
ALTER TABLE `quiz_questions` ADD COLUMN `topic` VARCHAR(150) DEFAULT 'General';
ALTER TABLE `quiz_questions` ADD COLUMN `difficulty` VARCHAR(30) DEFAULT 'Easy';
ALTER TABLE `quiz_questions` ADD COLUMN `explanation` TEXT DEFAULT '';
ALTER TABLE `quiz_questions` ADD COLUMN `accepted_answers_json` TEXT DEFAULT NULL;

-- Quiz attempt state, auto-save, randomization order & detailed result analytics
ALTER TABLE `quiz_attempts` ADD COLUMN `question_order_json` TEXT DEFAULT NULL;
ALTER TABLE `quiz_attempts` ADD COLUMN `draft_answers_json` TEXT DEFAULT NULL;
ALTER TABLE `quiz_attempts` ADD COLUMN `topic_breakdown_json` TEXT DEFAULT NULL;
ALTER TABLE `quiz_attempts` ADD COLUMN `accuracy` REAL DEFAULT 0;
ALTER TABLE `quiz_attempts` ADD COLUMN `correct_count` INTEGER DEFAULT 0;
ALTER TABLE `quiz_attempts` ADD COLUMN `incorrect_count` INTEGER DEFAULT 0;
ALTER TABLE `quiz_attempts` ADD COLUMN `unanswered_count` INTEGER DEFAULT 0;
ALTER TABLE `quiz_attempts` ADD COLUMN `status` VARCHAR(30) DEFAULT 'submitted';
ALTER TABLE `quiz_attempts` ADD COLUMN `guidelines_accepted_at` TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE `quiz_attempts` ADD COLUMN `deadline_at` INTEGER NULL DEFAULT NULL;
