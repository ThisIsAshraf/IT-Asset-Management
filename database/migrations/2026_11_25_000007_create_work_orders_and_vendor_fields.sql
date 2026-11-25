-- Migration: create_work_orders_and_vendor_fields
-- Created: 2026-11-25 21:00:00
CREATE TABLE
    IF NOT EXISTS `work_orders` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `wo_number` varchar(60) NOT NULL,
        `wo_date` date NOT NULL,
        `wo_mode` enum ('priced', 'unpriced') NOT NULL DEFAULT 'priced',
        `status` enum (
            'draft',
            'issued',
            'delivered',
            'completed',
            'cancelled'
        ) NOT NULL DEFAULT 'issued',
        `vendor_id` bigint (20) UNSIGNED DEFAULT NULL,
        `recipient_name` varchar(150) DEFAULT NULL,
        `recipient_title` varchar(150) DEFAULT NULL,
        `vendor_company` varchar(190) NOT NULL,
        `vendor_address` text DEFAULT NULL,
        `vendor_email` varchar(190) DEFAULT NULL,
        `vendor_phone` varchar(60) DEFAULT NULL,
        `reference_proposal` varchar(150) DEFAULT NULL,
        `proposal_date` varchar(60) DEFAULT NULL,
        `subject` varchar(255) NOT NULL,
        `salutation` varchar(150) DEFAULT NULL,
        `intro_text` text DEFAULT NULL,
        `secondary_note` text DEFAULT NULL,
        `item_col_label` varchar(80) NOT NULL DEFAULT 'Descriptions Of Items',
        `currency` char(3) NOT NULL DEFAULT 'BDT',
        `total_amount` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `amount_in_words` varchar(255) DEFAULT NULL,
        `terms_text` text DEFAULT NULL,
        `signatory_name` varchar(150) DEFAULT NULL,
        `signatory_title` varchar(150) DEFAULT NULL,
        `signatory_phone` varchar(60) DEFAULT NULL,
        `signatory_email` varchar(190) DEFAULT NULL,
        `purchase_id` bigint (20) UNSIGNED DEFAULT NULL,
        `last_emailed_to` varchar(255) DEFAULT NULL,
        `last_emailed_at` datetime DEFAULT NULL,
        `created_by` bigint (20) UNSIGNED NOT NULL,
        `created_at` datetime NOT NULL DEFAULT current_timestamp(),
        `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_work_orders_number` (`wo_number`),
        KEY `idx_wo_date` (`wo_date`),
        KEY `idx_wo_vendor` (`vendor_id`)
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE `work_orders`
ADD COLUMN IF NOT EXISTS `last_emailed_to` varchar(255) DEFAULT NULL AFTER `purchase_id`,
ADD COLUMN IF NOT EXISTS `last_emailed_at` datetime DEFAULT NULL AFTER `last_emailed_to`;

CREATE TABLE
    IF NOT EXISTS `work_order_items` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `work_order_id` bigint (20) UNSIGNED NOT NULL,
        `sort_order` int (11) NOT NULL DEFAULT 1,
        `description` text NOT NULL,
        `quantity` decimal(12, 2) NOT NULL DEFAULT 1.00,
        `unit_label` varchar(40) NOT NULL DEFAULT 'Unit',
        `unit_price` decimal(14, 2) DEFAULT NULL,
        `line_total` decimal(14, 2) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_wo_items_wo` (`work_order_id`),
        CONSTRAINT `fk_wo_items_wo` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE CASCADE
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE `vendors`
ADD COLUMN IF NOT EXISTS `vendor_type` enum ('supplier', 'service', 'both') NOT NULL DEFAULT 'both' AFTER `name`,
ADD COLUMN IF NOT EXISTS `payment_terms` varchar(120) DEFAULT NULL AFTER `address`,
ADD COLUMN IF NOT EXISTS `tax_id` varchar(80) DEFAULT NULL AFTER `payment_terms`,
ADD COLUMN IF NOT EXISTS `website` varchar(190) DEFAULT NULL AFTER `tax_id`,
ADD COLUMN IF NOT EXISTS `notes` text DEFAULT NULL AFTER `website`,
ADD COLUMN IF NOT EXISTS `is_active` tinyint (1) NOT NULL DEFAULT 1 AFTER `notes`;