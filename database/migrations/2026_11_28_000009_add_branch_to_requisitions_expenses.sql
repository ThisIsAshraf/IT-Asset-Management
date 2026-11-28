-- Migration: add_branch_to_requisitions_expenses
-- Created: 2026-11-28 16:30:00
ALTER TABLE `requisitions`
ADD COLUMN IF NOT EXISTS `branch_id` bigint (20) UNSIGNED DEFAULT NULL AFTER `req_number`,
ADD KEY `idx_req_branch` (`branch_id`);

ALTER TABLE `expense_claims`
ADD COLUMN IF NOT EXISTS `branch_id` bigint (20) UNSIGNED DEFAULT NULL AFTER `claim_number`,
ADD KEY `idx_exp_branch` (`branch_id`);