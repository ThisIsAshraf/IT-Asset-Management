-- Migration: add_target_currency_to_requisitions_expenses
-- Created: 2026-11-28 18:10:00
ALTER TABLE `requisitions`
ADD COLUMN IF NOT EXISTS `target_currency` char(3) NOT NULL DEFAULT 'USD' AFTER `local_currency`;

ALTER TABLE `expense_claims`
ADD COLUMN IF NOT EXISTS `target_currency` char(3) NOT NULL DEFAULT 'USD' AFTER `local_currency`;