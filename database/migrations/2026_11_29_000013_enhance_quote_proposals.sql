-- Migration: enhance_quote_proposals
-- Created: 2026-11-29 14:00:00
ALTER TABLE `quote_proposals`
ADD COLUMN `approval_locked` tinyint (1) NOT NULL DEFAULT 0 AFTER `status`,
ADD COLUMN `approval_history_json` longtext DEFAULT NULL AFTER `approval_remarks`;

ALTER TABLE `quote_proposal_items`
ADD COLUMN `spec_details_json` text DEFAULT NULL AFTER `specs_summary`;