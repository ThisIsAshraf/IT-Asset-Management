-- Baseline idempotent migration for NSG IT Asset Management
-- Matches exact production schema for system_settings, allocation_forms, and assets.previous_asset_tag

CREATE TABLE IF NOT EXISTS `system_settings` (
    `key` varchar(100) NOT NULL,
    `value` text DEFAULT NULL,
    `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `allocation_forms` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `token` varchar(64) NOT NULL,
    `employee_id` bigint(20) UNSIGNED NOT NULL,
    `form_type` enum('single','multi') NOT NULL DEFAULT 'single',
    `issue_date` date NOT NULL,
    `payload_json` longtext NOT NULL,
    `status` enum('draft','sent','signed') NOT NULL DEFAULT 'draft',
    `sent_to_email` varchar(180) DEFAULT NULL,
    `sent_at` datetime DEFAULT NULL,
    `signed_by_name` varchar(160) DEFAULT NULL,
    `signed_at` datetime DEFAULT NULL,
    `signed_ip` varchar(45) DEFAULT NULL,
    `signature_hash` varchar(64) DEFAULT NULL,
    `created_by` bigint(20) UNSIGNED NOT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `token` (`token`),
    KEY `idx_alloc_emp` (`employee_id`),
    KEY `idx_alloc_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `assets`
    ADD COLUMN IF NOT EXISTS `previous_asset_tag` varchar(60) DEFAULT NULL AFTER `asset_tag`;