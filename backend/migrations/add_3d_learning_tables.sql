-- Additive Migration: 3D Learning Independent Module
-- Safe for existing ClassFlow tables; introduces isolated tables under learning3d_* namespace.

CREATE TABLE IF NOT EXISTS `learning3d_lessons` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `subject` VARCHAR(120) NOT NULL DEFAULT 'STEM',
  `object_name` VARCHAR(255) NOT NULL,
  `object_category` VARCHAR(80) NOT NULL DEFAULT 'general',
  `status` VARCHAR(25) NOT NULL DEFAULT 'draft',
  `semester` INTEGER NULL DEFAULT NULL,
  `assignment_mode` VARCHAR(30) NOT NULL DEFAULT 'semester',
  `created_by_teacher_id` INTEGER NOT NULL,
  `recognition_confidence` REAL NOT NULL DEFAULT 0,
  `recognition_provider` VARCHAR(80) NOT NULL DEFAULT 'multimodal_pipeline',
  `recognition_status` VARCHAR(35) NOT NULL DEFAULT 'confirmed',
  `teacher_hint` TEXT DEFAULT '',
  `candidates_json` TEXT DEFAULT NULL,
  `reconstruction_mode` VARCHAR(60) NOT NULL DEFAULT 'procedural_blueprint',
  `is_approximation` BOOLEAN NOT NULL DEFAULT 1,
  `approximation_note` TEXT DEFAULT '',
  `summary_explanation` TEXT DEFAULT '',
  `working_principle` TEXT DEFAULT '',
  `learning_objectives_json` TEXT DEFAULT '[]',
  `example_application` TEXT DEFAULT '',
  `scene_spec_json` LONGTEXT NOT NULL,
  `generation_status` VARCHAR(30) NOT NULL DEFAULT 'succeeded',
  `generation_log_json` TEXT DEFAULT '[]',
  `generation_error` TEXT DEFAULT NULL,
  `published_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS `idx_l3d_lessons_teacher` ON `learning3d_lessons` (`created_by_teacher_id`, `status`);
CREATE INDEX IF NOT EXISTS `idx_l3d_lessons_semester` ON `learning3d_lessons` (`semester`, `status`);

CREATE TABLE IF NOT EXISTS `learning3d_assets` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `lesson_id` INTEGER NOT NULL,
  `asset_kind` VARCHAR(30) NOT NULL DEFAULT 'source_photo',
  `view_label` VARCHAR(60) DEFAULT 'primary',
  `original_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INTEGER NOT NULL,
  `file_data` LONGTEXT NOT NULL,
  `width` INTEGER NULL DEFAULT NULL,
  `height` INTEGER NULL DEFAULT NULL,
  `dominant_colors_json` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_l3d_assets_lesson` ON `learning3d_assets` (`lesson_id`, `asset_kind`);

CREATE TABLE IF NOT EXISTS `learning3d_assignments` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `lesson_id` INTEGER NOT NULL,
  `semester` INTEGER NULL DEFAULT NULL,
  `student_id` INTEGER NULL DEFAULT NULL,
  `assigned_by_teacher_id` INTEGER NOT NULL,
  `due_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_l3d_assign_lesson` ON `learning3d_assignments` (`lesson_id`);
CREATE INDEX IF NOT EXISTS `idx_l3d_assign_sem` ON `learning3d_assignments` (`semester`);
CREATE INDEX IF NOT EXISTS `idx_l3d_assign_student` ON `learning3d_assignments` (`student_id`);

CREATE TABLE IF NOT EXISTS `learning3d_progress` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `lesson_id` INTEGER NOT NULL,
  `student_id` INTEGER NOT NULL,
  `explore_count` INTEGER NOT NULL DEFAULT 0,
  `hotspots_viewed_json` TEXT DEFAULT '[]',
  `simulation_plays` INTEGER NOT NULL DEFAULT 0,
  `parameter_changes` INTEGER NOT NULL DEFAULT 0,
  `last_mode` VARCHAR(20) DEFAULT 'explore',
  `status` VARCHAR(25) NOT NULL DEFAULT 'not_started',
  `time_spent_seconds` INTEGER NOT NULL DEFAULT 0,
  `last_interaction_at` TIMESTAMP NULL DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (`lesson_id`, `student_id`),
  FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_l3d_progress_student` ON `learning3d_progress` (`student_id`, `lesson_id`);
