-- Meba Dental Clinic — Hostinger MySQL / MariaDB Schema
-- Compatible with MySQL 8.0+ and MariaDB 10.6+ (InnoDB / utf8mb4)
-- Import this file into your Hostinger database via phpMyAdmin.

CREATE TABLE IF NOT EXISTS `clinic_users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(60) NOT NULL DEFAULT 'Practice owner',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_clinic_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `clinic_workspace_state` (
  `workspace_id` VARCHAR(64) NOT NULL,
  `state_json` LONGTEXT NOT NULL,
  `profile_json` LONGTEXT NOT NULL,
  `preferences_json` LONGTEXT NOT NULL,
  `updated_by` VARCHAR(160) NOT NULL,
  `updated_by_role` VARCHAR(60) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `clinic_accounting_state` (
  `workspace_id` VARCHAR(64) NOT NULL,
  `state_json` LONGTEXT NOT NULL,
  `updated_by` VARCHAR(160) NOT NULL,
  `updated_by_role` VARCHAR(60) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `clinic_accounting_audit` (
  `id` VARCHAR(120) NOT NULL,
  `workspace_id` VARCHAR(64) NOT NULL,
  `occurred_on` VARCHAR(20) NOT NULL,
  `action` VARCHAR(120) NOT NULL,
  `record_type` VARCHAR(60) NOT NULL,
  `record_id` VARCHAR(120) NOT NULL DEFAULT '',
  `details` TEXT NOT NULL,
  `actor_name` VARCHAR(120) NOT NULL,
  `actor_role` VARCHAR(60) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clinic_accounting_audit_ws` (`workspace_id`, `occurred_on`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `clinic_files` (
  `id` VARCHAR(120) NOT NULL,
  `workspace_id` VARCHAR(64) NOT NULL,
  `category` VARCHAR(32) NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(120) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
  `storage_name` VARCHAR(160) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clinic_files_ws` (`workspace_id`, `category`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
