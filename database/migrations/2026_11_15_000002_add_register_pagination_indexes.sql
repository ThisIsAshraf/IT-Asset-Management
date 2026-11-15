-- Add composite/sort indexes to keep paginated Asset Register and Audit Trail queries fast at scale

ALTER TABLE `assets`
    ADD INDEX IF NOT EXISTS `idx_assets_created_at` (`created_at`);

ALTER TABLE `audit_logs`
    ADD INDEX IF NOT EXISTS `idx_audit_action_created` (`action`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_audit_created_at` (`created_at`);
