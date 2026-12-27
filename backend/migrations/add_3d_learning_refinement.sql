-- Additive Refinement Migration: 3D Learning Asset Versioning, Sketchfab OAuth & Attribution
-- Strictly additive; preserves all existing lessons, assignments, progress, and other ClassFlow modules.

ALTER TABLE `learning3d_lessons` ADD COLUMN `manufacturer` VARCHAR(120) DEFAULT '';
ALTER TABLE `learning3d_lessons` ADD COLUMN `model_number` VARCHAR(120) DEFAULT '';
ALTER TABLE `learning3d_lessons` ADD COLUMN `board_version` VARCHAR(60) DEFAULT '';
ALTER TABLE `learning3d_lessons` ADD COLUMN `variant_key` VARCHAR(80) DEFAULT '';
ALTER TABLE `learning3d_lessons` ADD COLUMN `active_asset_version` INTEGER NOT NULL DEFAULT 1;
ALTER TABLE `learning3d_lessons` ADD COLUMN `active_model_asset_id` INTEGER NULL DEFAULT NULL;
ALTER TABLE `learning3d_lessons` ADD COLUMN `audit_status` VARCHAR(40) DEFAULT 'ok';
ALTER TABLE `learning3d_lessons` ADD COLUMN `audit_notes` TEXT DEFAULT '';
ALTER TABLE `learning3d_lessons` ADD COLUMN `attribution_json` TEXT DEFAULT NULL;
ALTER TABLE `learning3d_lessons` ADD COLUMN `candidate_assets_json` TEXT DEFAULT NULL;

ALTER TABLE `learning3d_assets` ADD COLUMN `asset_version` INTEGER NOT NULL DEFAULT 1;
ALTER TABLE `learning3d_assets` ADD COLUMN `is_active` BOOLEAN NOT NULL DEFAULT 1;
ALTER TABLE `learning3d_assets` ADD COLUMN `replaced_asset_id` INTEGER NULL DEFAULT NULL;
ALTER TABLE `learning3d_assets` ADD COLUMN `source_provider` VARCHAR(50) DEFAULT 'upload';
ALTER TABLE `learning3d_assets` ADD COLUMN `source_uid` VARCHAR(80) DEFAULT NULL;
ALTER TABLE `learning3d_assets` ADD COLUMN `attribution_json` TEXT DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `learning3d_oauth_tokens` (
  `teacher_id` INTEGER PRIMARY KEY,
  `provider` VARCHAR(40) NOT NULL DEFAULT 'sketchfab',
  `access_token` TEXT NOT NULL,
  `refresh_token` TEXT DEFAULT NULL,
  `expires_at` INTEGER NULL DEFAULT NULL,
  `account_username` VARCHAR(120) DEFAULT '',
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
