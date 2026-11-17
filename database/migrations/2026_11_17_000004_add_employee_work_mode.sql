ALTER TABLE `employees`
  ADD COLUMN IF NOT EXISTS `work_mode` ENUM('onsite', 'wfh', 'hybrid') NOT NULL DEFAULT 'onsite' AFTER `branch_id`;