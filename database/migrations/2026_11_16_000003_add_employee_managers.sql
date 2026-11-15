ALTER TABLE `employees`
    ADD COLUMN `is_manager` TINYINT(1) NOT NULL DEFAULT 0 AFTER `job_title`,
    ADD COLUMN `manager_id` BIGINT(20) UNSIGNED DEFAULT NULL AFTER `is_manager`,
    ADD INDEX `idx_emp_manager` (`manager_id`),
    ADD INDEX `idx_emp_is_manager` (`is_manager`),
    ADD CONSTRAINT `fk_employees_manager`
        FOREIGN KEY (`manager_id`) REFERENCES `employees` (`id`)
        ON DELETE SET NULL;
