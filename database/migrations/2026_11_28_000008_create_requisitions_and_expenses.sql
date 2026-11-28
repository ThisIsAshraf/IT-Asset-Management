-- Migration: create_requisitions_and_expenses
-- Created: 2026-11-28 15:45:00
CREATE TABLE
    IF NOT EXISTS `requisitions` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `req_number` varchar(60) NOT NULL,
        `requestor_name` varchar(150) NOT NULL,
        `manager_name` varchar(150) DEFAULT NULL,
        `department_name` varchar(150) DEFAULT NULL,
        `business_purpose` varchar(255) DEFAULT NULL,
        `period_from` date DEFAULT NULL,
        `period_to` date DEFAULT NULL,
        `submitted_date` date NOT NULL,
        `conversion_rate` decimal(12, 4) NOT NULL DEFAULT 122.9000,
        `subtotal_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `subtotal_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `cash_advance_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `cash_advance_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `status` enum (
            'draft',
            'submitted',
            'approved',
            'paid',
            'rejected'
        ) NOT NULL DEFAULT 'submitted',
        `notes` text DEFAULT NULL,
        `created_by` bigint (20) UNSIGNED NOT NULL,
        `created_at` datetime NOT NULL DEFAULT current_timestamp(),
        `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_req_number` (`req_number`),
        KEY `idx_req_submitted` (`submitted_date`)
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE
    IF NOT EXISTS `requisition_items` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `requisition_id` bigint (20) UNSIGNED NOT NULL,
        `sort_order` int (11) NOT NULL DEFAULT 1,
        `description` varchar(255) NOT NULL,
        `vendor_name` varchar(190) DEFAULT NULL,
        `quantity` decimal(12, 2) NOT NULL DEFAULT 1.00,
        `unit_price` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `currency` char(3) NOT NULL DEFAULT 'BDT',
        `total_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        PRIMARY KEY (`id`),
        KEY `idx_req_items_req` (`requisition_id`),
        CONSTRAINT `fk_req_items_req` FOREIGN KEY (`requisition_id`) REFERENCES `requisitions` (`id`) ON DELETE CASCADE
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE
    IF NOT EXISTS `expense_claims` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `claim_number` varchar(60) NOT NULL,
        `employee_name` varchar(150) NOT NULL,
        `manager_name` varchar(150) DEFAULT NULL,
        `department_name` varchar(150) DEFAULT NULL,
        `business_purpose` varchar(255) DEFAULT NULL,
        `period_from` date DEFAULT NULL,
        `period_to` date DEFAULT NULL,
        `submitted_date` date NOT NULL,
        `conversion_rate` decimal(12, 4) NOT NULL DEFAULT 122.9000,
        `subtotal_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `subtotal_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `cash_advance_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `cash_advance_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_due_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_due_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `status` enum (
            'draft',
            'submitted',
            'approved',
            'reimbursed',
            'rejected'
        ) NOT NULL DEFAULT 'submitted',
        `notes` text DEFAULT NULL,
        `created_by` bigint (20) UNSIGNED NOT NULL,
        `created_at` datetime NOT NULL DEFAULT current_timestamp(),
        `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_claim_number` (`claim_number`),
        KEY `idx_claim_submitted` (`submitted_date`)
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE
    IF NOT EXISTS `expense_items` (
        `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `expense_claim_id` bigint (20) UNSIGNED NOT NULL,
        `sort_order` int (11) NOT NULL DEFAULT 1,
        `expense_date` date NOT NULL,
        `description` varchar(255) NOT NULL,
        `category` varchar(80) NOT NULL DEFAULT 'Transportation',
        `quantity` decimal(12, 2) NOT NULL DEFAULT 1.00,
        `unit_price` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `currency` char(3) NOT NULL DEFAULT 'BDT',
        `total_bdt` decimal(14, 2) NOT NULL DEFAULT 0.00,
        `total_usd` decimal(14, 2) NOT NULL DEFAULT 0.00,
        PRIMARY KEY (`id`),
        KEY `idx_exp_items_claim` (`expense_claim_id`),
        CONSTRAINT `fk_exp_items_claim` FOREIGN KEY (`expense_claim_id`) REFERENCES `expense_claims` (`id`) ON DELETE CASCADE
    ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;