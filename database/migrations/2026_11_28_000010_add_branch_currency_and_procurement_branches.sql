-- Migration: add_branch_currency_and_procurement_branches
-- Created: 2026-11-28 17:15:00
ALTER TABLE `branches`
ADD COLUMN IF NOT EXISTS `currency_code` char(3) NOT NULL DEFAULT 'USD' AFTER `city`;

UPDATE `branches`
SET
    `currency_code` = 'BDT'
WHERE
    UPPER(`code`) IN ('DHK', 'DAC', 'BD')
    OR LOWER(`country`) LIKE '%bangladesh%';

UPDATE `branches`
SET
    `currency_code` = 'PHP'
WHERE
    UPPER(`code`) IN ('MNL', 'PH', 'CEB')
    OR LOWER(`country`) LIKE '%philippines%';

UPDATE `branches`
SET
    `currency_code` = 'INR'
WHERE
    UPPER(`code`) IN ('DEL', 'BOM', 'BLR', 'IND')
    OR LOWER(`country`) LIKE '%india%';

ALTER TABLE `requisitions`
ADD COLUMN IF NOT EXISTS `local_currency` char(3) NOT NULL DEFAULT 'BDT' AFTER `branch_id`;

ALTER TABLE `expense_claims`
ADD COLUMN IF NOT EXISTS `local_currency` char(3) NOT NULL DEFAULT 'BDT' AFTER `branch_id`;

ALTER TABLE `work_orders`
ADD COLUMN IF NOT EXISTS `branch_id` bigint (20) UNSIGNED DEFAULT NULL AFTER `wo_number`,
ADD KEY `idx_wo_branch` (`branch_id`);

ALTER TABLE `purchases`
ADD COLUMN IF NOT EXISTS `branch_id` bigint (20) UNSIGNED DEFAULT NULL AFTER `po_number`,
ADD KEY `idx_purchases_branch` (`branch_id`);

ALTER TABLE `vendors`
ADD COLUMN IF NOT EXISTS `branch_id` bigint (20) UNSIGNED DEFAULT NULL AFTER `name`,
ADD KEY `idx_vendors_branch` (`branch_id`);