-- Migration: create_quote_proposals
-- Created: 2026-11-29 12:00:00
CREATE TABLE
    IF NOT EXISTS `quote_proposals` (
        `id` bigint (20) unsigned NOT NULL AUTO_INCREMENT,
        `proposal_number` varchar(40) NOT NULL,
        `title` varchar(255) NOT NULL,
        `branch_id` bigint (20) unsigned DEFAULT NULL,
        `local_currency` char(3) NOT NULL DEFAULT 'BDT',
        `target_currency` char(3) NOT NULL DEFAULT 'USD',
        `conversion_rate` decimal(12, 4) NOT NULL DEFAULT 120.0000,
        `requested_by` varchar(150) NOT NULL,
        `department_name` varchar(150) DEFAULT NULL,
        `notes` text DEFAULT NULL,
        `approval_token` varchar(64) NOT NULL,
        `status` enum (
            'draft',
            'sent',
            'approved',
            'converted',
            'rejected'
        ) NOT NULL DEFAULT 'draft',
        `approved_by_name` varchar(150) DEFAULT NULL,
        `approved_at` datetime DEFAULT NULL,
        `approval_ip` varchar(45) DEFAULT NULL,
        `approval_remarks` text DEFAULT NULL,
        `generated_requisition_id` bigint (20) unsigned DEFAULT NULL,
        `created_by` bigint (20) unsigned DEFAULT NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_quote_proposals_num` (`proposal_number`),
        UNIQUE KEY `uk_quote_proposals_token` (`approval_token`)
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE
    IF NOT EXISTS `quote_proposal_items` (
        `id` bigint (20) unsigned NOT NULL AUTO_INCREMENT,
        `proposal_id` bigint (20) unsigned NOT NULL,
        `sort_order` int (11) NOT NULL DEFAULT 1,
        `item_group` varchar(120) NOT NULL DEFAULT 'Hardware',
        `vendor_id` bigint (20) unsigned DEFAULT NULL,
        `vendor_name` varchar(190) NOT NULL,
        `model_name` varchar(255) NOT NULL,
        `product_url` varchar(500) DEFAULT NULL,
        `specs_summary` varchar(255) DEFAULT NULL,
        `quantity` decimal(10, 2) NOT NULL DEFAULT 1.00,
        `unit_price_local` decimal(12, 2) NOT NULL DEFAULT 0.00,
        `unit_price_hq` decimal(12, 2) NOT NULL DEFAULT 0.00,
        `total_local` decimal(12, 2) NOT NULL DEFAULT 0.00,
        `total_hq` decimal(12, 2) NOT NULL DEFAULT 0.00,
        `is_recommended` tinyint (1) NOT NULL DEFAULT 0,
        `is_approved` tinyint (1) NOT NULL DEFAULT 0,
        `generated_wo_id` bigint (20) unsigned DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_qpi_proposal` (`proposal_id`),
        CONSTRAINT `fk_qpi_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `quote_proposals` (`id`) ON DELETE CASCADE
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;