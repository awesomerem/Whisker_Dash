-- Whisker Dash — database structure (MySQL 5.7+ / MariaDB 10.3+). NO data.
-- Import with phpMyAdmin: select your EMPTY database (utf8mb4_unicode_ci) -> Import -> choose this file.
-- All timestamps are stored in UTC.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `tenants` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'active',
  `coin_balance` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `equipped_skin_id` INT(11) UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `display_name` VARCHAR(24) NOT NULL,
  `role` VARCHAR(16) NOT NULL DEFAULT 'tenant_admin',
  `status` VARCHAR(12) NOT NULL DEFAULT 'active',
  `email_verified_at` DATETIME NULL,
  `verify_token` VARCHAR(64) NULL,
  `age_confirmed_at` DATETIME NULL,
  `leaderboard_optout` TINYINT(1) NOT NULL DEFAULT 0,
  `chat_muted_until` DATETIME NULL,
  `chat_banned` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `last_login_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `display_name` (`display_name`),
  KEY `tenant_id` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscriptions` (
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `plan_key` VARCHAR(12) NOT NULL DEFAULT 'free',
  `is_trial` TINYINT(1) NOT NULL DEFAULT 0,
  `started_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `banked_seconds` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `queued_hours` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `access_batches` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(20) NOT NULL,
  `quantity` INT(11) UNSIGNED NOT NULL,
  `created_by` INT(11) UNSIGNED NOT NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `access_cards` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT(11) UNSIGNED NOT NULL,
  `type` VARCHAR(20) NOT NULL,
  `code_hash` VARCHAR(64) NOT NULL,
  `code_hint` VARCHAR(4) NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'unused',
  `expires_at` DATETIME NULL,
  `redeemed_by_tenant` INT(11) UNSIGNED NULL,
  `redeemed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code_hash` (`code_hash`),
  KEY `batch_id` (`batch_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_attempts` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) UNSIGNED NOT NULL,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `number` VARCHAR(24) NOT NULL,
  `description` VARCHAR(120) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(10) NOT NULL DEFAULT 'paid',
  `issued_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `number` (`number`),
  KEY `tenant_id` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `invoice_id` INT(11) UNSIGNED NOT NULL,
  `method` VARCHAR(24) NOT NULL,
  `reference` VARCHAR(60) NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(10) NOT NULL DEFAULT 'succeeded',
  `paid_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`),
  KEY `invoice_id` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `skins` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(30) NOT NULL,
  `name` VARCHAR(40) NOT NULL,
  `price_coins` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `body` VARCHAR(9) NOT NULL,
  `dark` VARCHAR(9) NOT NULL,
  `cream` VARCHAR(9) NOT NULL,
  `accessory` VARCHAR(12) NOT NULL DEFAULT 'none',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_skins` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `skin_id` INT(11) UNSIGNED NOT NULL,
  `price_paid` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `purchased_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_skins` (`tenant_id`, `skin_id`),
  KEY `tenant_id` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coin_ledger` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `type` VARCHAR(12) NOT NULL,
  `amount` INT(11) NOT NULL,
  `balance_after` INT(11) NOT NULL,
  `ref` VARCHAR(80) NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `runs` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `user_id` INT(11) UNSIGNED NOT NULL,
  `token` VARCHAR(32) NOT NULL,
  `seed` INT(11) UNSIGNED NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'started',
  `validation_status` VARCHAR(10) NOT NULL DEFAULT 'pending',
  `validation_note` VARCHAR(255) NULL,
  `plan_at_time` VARCHAR(12) NOT NULL,
  `league` VARCHAR(6) NOT NULL,
  `ranked` TINYINT(1) NOT NULL DEFAULT 0,
  `skin_id` INT(11) UNSIGNED NULL,
  `score` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `duration_ms` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `max_speed` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `obstacles_spawned` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  `death_cause` VARCHAR(12) NULL,
  `input_log` TEXT NULL,
  `client_info` VARCHAR(120) NULL,
  `started_at` DATETIME NOT NULL,
  `ended_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`),
  KEY `league` (`league`),
  KEY `validation_status` (`validation_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usage_daily` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `day` VARCHAR(10) NOT NULL,
  `runs_started` INT(11) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usage_daily` (`tenant_id`, `day`),
  KEY `tenant_id` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) UNSIGNED NOT NULL,
  `user_id` INT(11) UNSIGNED NULL,
  `display_name` VARCHAR(24) NOT NULL,
  `badge` VARCHAR(8) NULL,
  `body` VARCHAR(255) NOT NULL,
  `hidden` TINYINT(1) NOT NULL DEFAULT 0,
  `hidden_by` INT(11) UNSIGNED NULL,
  `hidden_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_reports` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id` INT(11) UNSIGNED NOT NULL,
  `reporter_id` INT(11) UNSIGNED NOT NULL,
  `reason` VARCHAR(120) NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `message_id` (`message_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `moderation_log` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT(11) UNSIGNED NOT NULL,
  `action` VARCHAR(32) NOT NULL,
  `target_type` VARCHAR(16) NULL,
  `target_id` INT(11) UNSIGNED NULL,
  `detail` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CodeIgniter's own bookkeeping table, pre-filled so that "php spark migrate" later does not try to re-create the tables above.
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `version` VARCHAR(255) NOT NULL,
  `class` VARCHAR(255) NOT NULL,
  `group` VARCHAR(255) NOT NULL,
  `namespace` VARCHAR(255) NOT NULL,
  `time` INT(11) NOT NULL,
  `batch` INT(11) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`version`, `class`, `group`, `namespace`, `time`, `batch`)
SELECT '2026-12-02-000001', 'App\\Database\\Migrations\\CreateWhiskerDash', 'default', 'App', UNIX_TIMESTAMP(), 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `version` = '2026-12-02-000001');

-- Read-only leaderboard view: the one deliberate cross-tenant read of run data.
-- Opted-out, suspended, flagged and rejected runs never appear.
DROP VIEW IF EXISTS `v_board_best`;
CREATE VIEW `v_board_best` AS
SELECT r.tenant_id AS tenant_id, u.display_name AS display_name, r.league AS league,
       MAX(r.score) AS best_score, MAX(r.duration_ms) AS best_duration_ms, MAX(r.ended_at) AS last_played
FROM runs r JOIN users u ON u.id = r.user_id
WHERE r.ranked = 1 AND r.validation_status = 'valid' AND u.leaderboard_optout = 0 AND u.status = 'active'
GROUP BY r.tenant_id, u.display_name, r.league;

SET FOREIGN_KEY_CHECKS = 1;
