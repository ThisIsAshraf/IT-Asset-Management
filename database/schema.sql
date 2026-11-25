-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 25, 2026 at 04:22 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12
SET
  SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";

START TRANSACTION;

SET
  time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;

/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;

/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;

/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `nsg_asset_management`
--
-- --------------------------------------------------------
--
-- Table structure for table `allocation_forms`
--
CREATE TABLE
  `allocation_forms` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `token` varchar(64) NOT NULL,
    `employee_id` bigint (20) UNSIGNED NOT NULL,
    `form_type` enum ('single', 'multi') NOT NULL DEFAULT 'single',
    `issue_date` date NOT NULL,
    `payload_json` longtext NOT NULL,
    `status` enum ('draft', 'sent', 'signed') NOT NULL DEFAULT 'draft',
    `sent_to_email` varchar(180) DEFAULT NULL,
    `sent_at` datetime DEFAULT NULL,
    `signed_by_name` varchar(160) DEFAULT NULL,
    `signed_at` datetime DEFAULT NULL,
    `signed_ip` varchar(45) DEFAULT NULL,
    `signature_hash` varchar(64) DEFAULT NULL,
    `created_by` bigint (20) UNSIGNED NOT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------
--
-- Table structure for table `api_keys`
--
CREATE TABLE
  `api_keys` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(120) NOT NULL,
    `key_prefix` varchar(24) NOT NULL,
    `key_hash` char(64) NOT NULL,
    `role_id` bigint (20) UNSIGNED NOT NULL,
    `scopes` text NOT NULL,
    `rate_limit_per_min` int (10) UNSIGNED NOT NULL DEFAULT 120,
    `allowed_ips` varchar(500) DEFAULT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `expires_at` datetime DEFAULT NULL,
    `last_used_at` datetime DEFAULT NULL,
    `last_used_ip` varchar(45) DEFAULT NULL,
    `request_count` bigint (20) UNSIGNED NOT NULL DEFAULT 0,
    `created_by` bigint (20) UNSIGNED DEFAULT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------
--
-- Table structure for table `api_request_logs`
--
CREATE TABLE
  `api_request_logs` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `api_key_id` bigint (20) UNSIGNED DEFAULT NULL,
    `method` varchar(10) NOT NULL,
    `endpoint` varchar(255) NOT NULL,
    `status_code` smallint (5) UNSIGNED NOT NULL,
    `ip_address` varchar(45) DEFAULT NULL,
    `user_agent` varchar(255) DEFAULT NULL,
    `duration_ms` int (10) UNSIGNED NOT NULL DEFAULT 0,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------
--
-- Table structure for table `assets`
--
CREATE TABLE
  `assets` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_tag` varchar(40) NOT NULL,
    `previous_asset_tag` varchar(60) DEFAULT NULL,
    `name` varchar(180) NOT NULL,
    `branch_id` bigint (20) UNSIGNED NOT NULL,
    `category_id` bigint (20) UNSIGNED NOT NULL,
    `purchase_id` bigint (20) UNSIGNED DEFAULT NULL,
    `unit_cost` decimal(12, 2) DEFAULT NULL,
    `currency` char(3) NOT NULL DEFAULT 'USD',
    `useful_life_months` smallint (5) UNSIGNED DEFAULT NULL,
    `manufacturer` varchar(120) DEFAULT NULL,
    `model` varchar(120) DEFAULT NULL,
    `serial_number` varchar(160) DEFAULT NULL,
    `status` enum (
      'available',
      'assigned',
      'maintenance',
      'retired',
      'missing'
    ) NOT NULL DEFAULT 'available',
    `condition_status` enum ('new', 'good', 'fair', 'damaged') NOT NULL DEFAULT 'good',
    `notes` text DEFAULT NULL,
    `created_by` bigint (20) UNSIGNED DEFAULT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    `retired_at` datetime DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_assignments`
--
CREATE TABLE
  `asset_assignments` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `employee_id` bigint (20) UNSIGNED NOT NULL,
    `assigned_by` bigint (20) UNSIGNED NOT NULL,
    `assigned_at` date NOT NULL,
    `condition_out` enum ('new', 'good', 'fair', 'damaged') NOT NULL DEFAULT 'good',
    `notes` text DEFAULT NULL,
    `returned_at` datetime DEFAULT NULL,
    `condition_in` enum ('new', 'good', 'fair', 'damaged') DEFAULT NULL,
    `return_notes` text DEFAULT NULL,
    `received_by` bigint (20) UNSIGNED DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_categories`
--
CREATE TABLE
  `asset_categories` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `code` tinyint (3) UNSIGNED NOT NULL,
    `name` varchar(100) NOT NULL,
    `description` text DEFAULT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_counters`
--
CREATE TABLE
  `asset_counters` (
    `branch_id` bigint (20) UNSIGNED NOT NULL,
    `category_id` bigint (20) UNSIGNED NOT NULL,
    `last_number` int (10) UNSIGNED NOT NULL DEFAULT 0
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_disposals`
--
CREATE TABLE
  `asset_disposals` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `disposal_date` date NOT NULL,
    `disposal_method` enum (
      'scrapped',
      'sold',
      'recycled',
      'donated',
      'lost_stolen'
    ) NOT NULL,
    `salvage_value` decimal(12, 2) DEFAULT 0.00,
    `currency` char(3) NOT NULL DEFAULT 'USD',
    `reason` text NOT NULL,
    `authorized_by` bigint (20) UNSIGNED NOT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_spec_values`
--
CREATE TABLE
  `asset_spec_values` (
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `spec_def_id` bigint (20) UNSIGNED NOT NULL,
    `field_value` text NOT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `asset_transfers`
--
CREATE TABLE
  `asset_transfers` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `from_branch_id` bigint (20) UNSIGNED NOT NULL,
    `to_branch_id` bigint (20) UNSIGNED NOT NULL,
    `from_employee_id` bigint (20) UNSIGNED DEFAULT NULL,
    `to_employee_id` bigint (20) UNSIGNED DEFAULT NULL,
    `transferred_by` bigint (20) UNSIGNED NOT NULL,
    `transfer_date` datetime NOT NULL DEFAULT current_timestamp(),
    `reason` text DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `attachments`
--
CREATE TABLE
  `attachments` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `entity_type` enum ('asset', 'purchase', 'maintenance') NOT NULL,
    `entity_id` bigint (20) UNSIGNED NOT NULL,
    `file_role` enum ('photo', 'invoice', 'document') NOT NULL DEFAULT 'document',
    `original_name` varchar(255) NOT NULL,
    `stored_name` varchar(255) NOT NULL,
    `mime_type` varchar(120) NOT NULL,
    `file_size` bigint (20) UNSIGNED NOT NULL,
    `uploaded_by` bigint (20) UNSIGNED NOT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `audit_logs`
--
CREATE TABLE
  `audit_logs` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `user_id` bigint (20) UNSIGNED DEFAULT NULL,
    `action` varchar(80) NOT NULL,
    `entity` varchar(80) NOT NULL,
    `entity_id` bigint (20) UNSIGNED DEFAULT NULL,
    `metadata` longtext CHARACTER
    SET
      utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid (`metadata`)),
      `ip_address` varchar(45) DEFAULT NULL,
      `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

--
-- Dumping data for table `audit_logs`
--
INSERT INTO
  `audit_logs` (
    `id`,
    `user_id`,
    `action`,
    `entity`,
    `entity_id`,
    `metadata`,
    `ip_address`,
    `created_at`
  )
VALUES
  (
    1,
    NULL,
    'database_reset',
    'system',
    1,
    '{\"mode\":\"clear_except_users_and_settings\"}',
    NULL,
    '2026-11-25 15:20:11'
  );

-- --------------------------------------------------------
--
-- Table structure for table `branches`
--
CREATE TABLE
  `branches` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `code` varchar(8) NOT NULL,
    `name` varchar(150) NOT NULL,
    `country` varchar(100) NOT NULL,
    `city` varchar(100) NOT NULL,
    `address` text DEFAULT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `category_spec_definitions`
--
CREATE TABLE
  `category_spec_definitions` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `category_id` bigint (20) UNSIGNED NOT NULL,
    `field_name` varchar(60) NOT NULL,
    `field_label` varchar(100) NOT NULL,
    `field_type` enum ('text', 'number', 'select') NOT NULL DEFAULT 'text',
    `field_options` longtext CHARACTER
    SET
      utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid (`field_options`)),
      `is_required` tinyint (1) NOT NULL DEFAULT 0,
      `sort_order` smallint (5) UNSIGNED NOT NULL DEFAULT 0
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `departments`
--
CREATE TABLE
  `departments` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(120) NOT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `employees`
--
CREATE TABLE
  `employees` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `employee_code` varchar(80) NOT NULL,
    `name` varchar(150) NOT NULL,
    `email` varchar(190) DEFAULT NULL,
    `phone` varchar(60) DEFAULT NULL,
    `department_id` bigint (20) UNSIGNED DEFAULT NULL,
    `branch_id` bigint (20) UNSIGNED DEFAULT NULL,
    `work_mode` enum ('onsite', 'wfh', 'hybrid') NOT NULL DEFAULT 'wfh',
    `job_title` varchar(120) DEFAULT NULL,
    `is_manager` tinyint (1) NOT NULL DEFAULT 0,
    `manager_id` bigint (20) UNSIGNED DEFAULT NULL,
    `status` enum ('active', 'inactive', 'terminated') NOT NULL DEFAULT 'active',
    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `inventory_sessions`
--
CREATE TABLE
  `inventory_sessions` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(180) NOT NULL,
    `branch_id` bigint (20) UNSIGNED NOT NULL,
    `started_by` bigint (20) UNSIGNED NOT NULL,
    `status` enum ('in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'in_progress',
    `started_at` datetime NOT NULL DEFAULT current_timestamp(),
    `completed_at` datetime DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `inventory_verifications`
--
CREATE TABLE
  `inventory_verifications` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `session_id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `result` enum (
      'verified',
      'missing',
      'damaged',
      'location_mismatch',
      'assignment_mismatch'
    ) NOT NULL,
    `condition_found` enum ('new', 'good', 'fair', 'damaged') NOT NULL DEFAULT 'good',
    `notes` text DEFAULT NULL,
    `verified_by` bigint (20) UNSIGNED NOT NULL,
    `verified_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `maintenance_records`
--
CREATE TABLE
  `maintenance_records` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `issue` varchar(255) NOT NULL,
    `description` text DEFAULT NULL,
    `status` enum ('open', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'open',
    `cost` decimal(12, 2) DEFAULT NULL,
    `currency` char(3) NOT NULL DEFAULT 'USD',
    `vendor_id` bigint (20) UNSIGNED DEFAULT NULL,
    `opened_at` date NOT NULL,
    `closed_at` date DEFAULT NULL,
    `created_by` bigint (20) UNSIGNED NOT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `notifications`
--
CREATE TABLE
  `notifications` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `user_id` bigint (20) UNSIGNED DEFAULT NULL,
    `title` varchar(180) NOT NULL,
    `message` text NOT NULL,
    `is_read` tinyint (1) NOT NULL DEFAULT 0,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `permissions`
--
CREATE TABLE
  `permissions` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `permission_key` varchar(100) NOT NULL,
    `label` varchar(150) NOT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `purchases`
--
CREATE TABLE
  `purchases` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `po_number` varchar(100) DEFAULT NULL,
    `vendor_id` bigint (20) UNSIGNED DEFAULT NULL,
    `purchase_date` date NOT NULL,
    `total_amount` decimal(12, 2) DEFAULT NULL,
    `currency` char(3) NOT NULL DEFAULT 'USD',
    `notes` text DEFAULT NULL,
    `created_by` bigint (20) UNSIGNED DEFAULT NULL,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `roles`
--
CREATE TABLE
  `roles` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(60) NOT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--
INSERT INTO
  `roles` (`id`, `name`)
VALUES
  (2, 'IT Administrator'),
  (1, 'Super Admin');

-- --------------------------------------------------------
--
-- Table structure for table `role_permissions`
--
CREATE TABLE
  `role_permissions` (
    `role_id` bigint (20) UNSIGNED NOT NULL,
    `permission_id` bigint (20) UNSIGNED NOT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `schema_migrations`
--
CREATE TABLE
  `schema_migrations` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `migration` varchar(255) NOT NULL,
    `batch` int (10) UNSIGNED NOT NULL DEFAULT 1,
    `applied_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

--
-- Dumping data for table `schema_migrations`
--
INSERT INTO
  `schema_migrations` (`id`, `migration`, `batch`, `applied_at`)
VALUES
  (
    1,
    '2026_01_01_000001_baseline_schema_extensions.sql',
    1,
    '2026-11-16 08:56:11'
  ),
  (
    2,
    '2026_11_15_000002_add_register_pagination_indexes.sql',
    1,
    '2026-11-16 08:56:12'
  ),
  (
    3,
    '2026_11_16_000003_add_employee_managers.sql',
    1,
    '2026-11-17 00:06:28'
  ),
  (
    4,
    '2026_11_17_000004_add_employee_work_mode.sql',
    2,
    '2026-11-17 09:34:23'
  ),
  (
    5,
    '2026_11_17_000005_add_asset_useful_life.sql',
    2,
    '2026-11-17 09:34:23'
  ),
  (
    6,
    '2026_11_19_000006_create_api_keys_and_logs.sql',
    3,
    '2026-11-19 14:47:41'
  ),
  (
    7,
    '2026_11_25_000007_create_work_orders_and_vendor_fields.sql',
    4,
    '2026-11-25 15:14:05'
  );

-- --------------------------------------------------------
--
-- Table structure for table `settings`
--
CREATE TABLE
  `settings` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `setting_key` varchar(120) NOT NULL,
    `setting_value` text DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--
INSERT INTO
  `settings` (`id`, `setting_key`, `setting_value`)
VALUES
  (1, 'company_name', 'Noor Staffing Group'),
  (
    2,
    'asset_id_format',
    'NSG-{BRANCH}-{CATEGORY}{SEQUENCE}'
  ),
  (3, 'currency_default', 'USD');

-- --------------------------------------------------------
--
-- Table structure for table `system_settings`
--
CREATE TABLE
  `system_settings` (
    `key` varchar(100) NOT NULL,
    `value` text DEFAULT NULL,
    `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--
INSERT INTO
  `system_settings` (`key`, `value`, `updated_at`)
VALUES
  (
    'allocation_default_issuer',
    'Ashraful Shihab',
    '2026-11-13 18:06:14'
  ),
  (
    'allocation_email_body',
    'Hello {{employee_name}},\r\n\r\nPlease review and digitally sign your IT Equipment Allocation Form for the following assigned hardware:\r\n\r\n{{asset_summary}}\r\n\r\nClick the secure link below to review the terms and submit your electronic signature:\r\n{{sign_url}}\r\n\r\nA PDF copy of the allocation form is also attached to this email for your records.\r\n\r\nBest regards,\r\n{{company_name}} IT Asset Desk',
    '2026-11-13 16:38:42'
  ),
  (
    'allocation_email_subject',
    'IT Equipment Handover Form - {{employee_name}}',
    '2026-11-13 18:06:14'
  ),
  (
    'allocation_footer_note',
    '',
    '2026-11-12 18:33:38'
  ),
  (
    'allocation_form_declaration',
    'I hereby agree that I have received the above-mentioned equipment in sound condition, without any defect except that mentioned above. I also acknowledge that I have read and understood the Asset Guideline of the company, and agree to all the terms mentioned there. The equipment assigned to me will be my sole responsibility, and in case of any breach of the Guideline, I will be solely responsible to pay any compensation decided by the company as per the guideline. Any servicing, repair, maintenance, upgrade of hardware, replacement attempted by me will be considered as direct breach of the guideline. I will be bound to return the device at the time of my separation, or anytime the company asks it back.',
    '2026-11-12 18:29:22'
  ),
  (
    'allocation_heading_color',
    '#365f91',
    '2026-11-13 16:38:42'
  ),
  (
    'allocation_label_bg',
    '#e7e6e6',
    '2026-11-13 16:38:42'
  ),
  (
    'allocation_logo_height',
    '56',
    '2026-11-12 18:33:38'
  ),
  (
    'allocation_logo_width',
    '190',
    '2026-11-12 18:33:38'
  ),
  (
    'allocation_show_logo',
    '1',
    '2026-11-17 08:22:25'
  ),
  ('app_date_format', 'Y-m-d', '2026-11-14 09:29:03'),
  (
    'app_logo',
    'uploads/logo_1795425460_e7848539.png',
    '2026-11-23 09:17:40'
  ),
  ('app_logo_height', '38', '2026-11-17 08:22:25'),
  ('app_logo_width', '170', '2026-11-17 08:22:25'),
  (
    'app_name',
    'NSG IT Assets Management',
    '2026-11-11 17:01:00'
  ),
  ('app_show_logo', '1', '2026-11-17 08:22:25'),
  (
    'app_time_format',
    'h:i:s A',
    '2026-11-14 09:29:03'
  ),
  (
    'app_timezone',
    'Asia/Dhaka',
    '2026-11-14 09:30:00'
  ),
  (
    'backup_include_uploads',
    '1',
    '2026-11-15 17:06:48'
  ),
  (
    'backup_last_auto_ts',
    '1794852389',
    '2026-11-16 18:06:29'
  ),
  (
    'backup_last_status',
    'Manual backup completed: nsg_backup_20261124_151006.tar.gz (36.6 KB, 30 tables, 603 rows) at 2026-11-24 03:10:06 PM',
    '2026-11-24 09:10:06'
  ),
  (
    'backup_retention_days',
    '30',
    '2026-11-15 17:06:48'
  ),
  ('backup_schedule_dom', '1', '2026-11-15 17:06:48'),
  ('backup_schedule_dow', '0', '2026-11-15 17:06:48'),
  (
    'backup_schedule_freq',
    'daily',
    '2026-11-15 17:06:48'
  ),
  (
    'backup_schedule_hour',
    '2',
    '2026-11-15 17:06:48'
  ),
  ('base_currency', 'BDT', '2026-11-17 08:22:56'),
  (
    'clearance_accent_color',
    '#1e293b',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_cert_title',
    'IT ASSET CLEARANCE & HANDOVER CERTIFICATE',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_company_header',
    'NOOR STAFFING GROUP',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_footer_note',
    'This certificate confirms full hardware clearance upon separation or role transition.',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_left_sig_label',
    'IT Administrator Signature',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_logo_height',
    '56',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_right_sig_label',
    'Employee Signature',
    '2026-11-14 07:59:32'
  ),
  ('clearance_show_logo', '1', '2026-11-14 07:59:32'),
  (
    'clearance_statement',
    'This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.',
    '2026-11-14 07:59:32'
  ),
  (
    'clearance_table_header_bg',
    '#f1f5f9',
    '2026-11-14 07:59:32'
  ),
  (
    'currency_rates',
    '{\"BDT\":1,\"USD\":0.008032}',
    '2026-11-17 08:22:56'
  ),
  (
    'default_label_style',
    'hybrid',
    '2026-11-14 10:13:36'
  ),
  (
    'gatepass_accent_color',
    '#1e293b',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_company_header',
    'NOOR STAFFING GROUP',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_footer_note',
    'Present this signed gate pass to building security upon equipment exit or entry.',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_logo_height',
    '52',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_ref_prefix',
    'TRF',
    '2026-11-24 09:39:22'
  ),
  ('gatepass_show_logo', '1', '2026-11-24 09:39:22'),
  ('gatepass_show_qr', '1', '2026-11-24 09:39:22'),
  (
    'gatepass_sig1_label',
    'Authorized By (IT)',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_sig2_label',
    'Dispatched / Security',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_sig3_label',
    'Received By & Date',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_statement',
    'This gate pass authorizes the physical movement and chain-of-custody transfer of the corporate IT hardware listed below between company locations or custodians.',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_table_header_bg',
    '#f1f5f9',
    '2026-11-24 09:39:22'
  ),
  (
    'gatepass_title',
    'IT ASSET MOVEMENT & GATE PASS SLIP',
    '2026-11-24 09:39:22'
  ),
  (
    'label_footer_text',
    'Property of Noor Staffing Group',
    '2026-11-14 10:13:36'
  ),
  (
    'login_footer',
    'Authorized Personnel Only. All activities are monitored and audited.',
    '2026-11-11 16:58:59'
  ),
  (
    'login_headline',
    'Enterprise Asset Intelligence',
    '2026-11-11 16:58:59'
  ),
  (
    'login_subtitle',
    'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.',
    '2026-11-11 16:58:59'
  ),
  ('org_id_prefix', 'NSG', '2026-11-18 14:57:44'),
  (
    'report_accent_color',
    '#0d6efd',
    '2026-11-17 08:22:25'
  ),
  ('report_footer_note', '', '2026-11-17 08:22:25'),
  ('report_header_title', '', '2026-11-17 08:22:25'),
  ('report_logo_height', '46', '2026-11-17 08:22:25'),
  ('report_show_logo', '1', '2026-11-17 08:22:25'),
  (
    'report_sub_available',
    'AVAILABLE STOCK POOL (UNASSIGNED)',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_custody',
    'ASSIGNED HARDWARE & EMPLOYEE CUSTODY',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_decommission',
    'DECOMMISSIONED & RETIRED ASSETS',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_employees',
    'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_maintenance',
    'MAINTENANCE, REPAIR & MISSING WATCHLIST',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_register',
    'COMPLETE ASSET REGISTER',
    '2026-11-17 08:22:25'
  ),
  (
    'report_sub_valuation',
    'FINANCIAL VALUATION & DEPRECIATION SCHEDULE',
    '2026-11-17 08:22:25'
  ),
  (
    'report_subtitle_prefix',
    '',
    '2026-11-17 08:22:25'
  ),
  (
    'report_table_header_bg',
    '#f1f3f5',
    '2026-11-17 08:22:25'
  ),
  (
    'sidebar_active',
    '#0284c7',
    '2026-11-11 15:36:17'
  ),
  ('sidebar_bg', '#831b30', '2026-11-14 09:46:09'),
  ('sidebar_text', '#e2e8f0', '2026-11-11 15:36:17'),
  ('smtp_encryption', 'tls', '2026-11-11 15:36:17'),
  (
    'smtp_from_email',
    'alam.office.my@gmail.com',
    '2026-11-11 15:52:13'
  ),
  (
    'smtp_from_name',
    'NSG Asset Desk',
    '2026-11-11 15:36:17'
  ),
  (
    'smtp_host',
    'smtp.gmail.com',
    '2026-11-11 15:36:17'
  ),
  (
    'smtp_password',
    'cbkk hghv ybom dooq',
    '2026-11-11 15:52:13'
  ),
  ('smtp_port', '587', '2026-11-11 15:36:17'),
  (
    'smtp_username',
    'alam.office.my@gmail.com',
    '2026-11-11 15:52:13'
  ),
  ('sso_google_client_id', '', '2026-11-14 11:36:11'),
  (
    'sso_google_client_secret',
    '',
    '2026-11-14 11:36:11'
  ),
  ('sso_google_enabled', '1', '2026-11-14 11:57:27'),
  (
    'sso_microsoft_enabled',
    '1',
    '2026-11-14 11:57:27'
  ),
  ('sso_ms_client_id', '', '2026-11-14 11:36:11'),
  ('sso_ms_client_secret', '', '2026-11-14 11:36:11'),
  (
    'sso_ms_tenant_id',
    'common',
    '2026-11-14 11:36:11'
  ),
  (
    'wo_accent_color',
    '#111827',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_default_sig_email',
    'ashihab@noorstaffing.com',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_default_sig_name',
    'Ashraful Alam Shihab',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_default_sig_phone',
    '+8801982401992',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_default_sig_title',
    'Senior Desktop Support Specialist',
    '2026-11-24 16:56:01'
  ),
  ('wo_footer_note', '', '2026-11-24 16:56:01'),
  ('wo_logo_align', 'center', '2026-11-24 16:56:01'),
  ('wo_logo_height', '68', '2026-11-24 16:56:01'),
  (
    'wo_preset_priced_intro',
    'With reference to your quotation, we are pleased to issue this Work Order for the supply and delivery of the following IT hardware equipment to Noor Staffing Group as detailed below:',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_preset_priced_terms',
    'Product Specification: All supplied equipment must be brand new, genuine, and match the exact specifications listed above.\nDelivery Lead-time: Delivery of all items must be completed within ten (10) working days from the date of this Work Order at Noor Staffing Group premises.\nWarranty: Standard manufacturer/supplier warranty applies from the date of delivery.\nPayment Terms: Payment will be made via A/C Payee Cheque / Bank Transfer upon successful delivery, inspection, and submission of the original invoice/challan.\nTaxes: The agreed total price is inclusive of all applicable VAT and Taxes.',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_preset_service_intro',
    'With reference to your financial proposal, we are pleased to issue this Work Order for the installation and configuration services at our premises as detailed below:',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_preset_service_terms',
    'Equipment Provision: All routers, switches, cables, connectors, and mounting accessories will be provided by Noor Staffing Group unless specified otherwise.\nScope: The approved pricing covers installation labour, cable labelling, and setup services only.\nImplementation: Vendor will commence implementation immediately upon receipt of this Work Order.\nDelivery Lead-time: Completion of installation within four (04) working days from the date of this Work Order.\nTaxes: The agreed installation price is inclusive of all applicable VAT and Taxes.',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_preset_unpriced_intro',
    'Further to our discussion regarding the procurement of IT hardware and accessories for Noor Staffing Group, we are pleased to issue this Work Order for the supply of the items detailed below. Kindly confirm your best final corporate pricing for the listed products prior to delivery.',
    '2026-11-24 16:56:01'
  ),
  (
    'wo_preset_unpriced_terms',
    'Pricing & Quotation: Final unit and total prices are to be confirmed by the vendor prior to delivery and billing.\nProduct Condition & Warranty: All supplied items must be brand-new, genuine, and covered under official manufacturer/brand warranty.\nDelivery Lead-time: Complete delivery to Noor Staffing Group\'s premises within two (02) working days from final price confirmation.\nTaxes & VAT: Final quoted pricing must clearly state all applicable VAT and Taxes.\nPayment Terms: Payment will be processed upon complete delivery, inspection, and submission of the final invoice/challan.',
    '2026-11-24 16:56:01'
  ),
  ('wo_show_logo', '1', '2026-11-24 16:56:01'),
  (
    'wo_table_header_bg',
    '#ffffff',
    '2026-11-24 16:56:01'
  );

-- --------------------------------------------------------
--
-- Table structure for table `users`
--
CREATE TABLE
  `users` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(150) NOT NULL,
    `email` varchar(190) NOT NULL,
    `password_hash` varchar(255) NOT NULL,
    `role_id` bigint (20) UNSIGNED NOT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

--
-- Dumping data for table `users`
--
INSERT INTO
  `users` (
    `id`,
    `name`,
    `email`,
    `password_hash`,
    `role_id`,
    `is_active`,
    `created_at`,
    `updated_at`
  )
VALUES
  (
    1,
    'Super Admin',
    'admin@noorstaffing.com',
    '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q',
    1,
    1,
    '2026-11-14 13:38:40',
    '2026-11-14 13:38:40'
  ),
  (
    2,
    'Dhaka IT Lead',
    'it.dhk@noorstaffing.com',
    '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q',
    2,
    1,
    '2026-11-14 13:38:40',
    '2026-11-14 13:38:40'
  ),
  (
    3,
    'NYC Support Specialist',
    'it.nyc@noorstaffing.com',
    '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q',
    2,
    1,
    '2026-11-14 13:38:40',
    '2026-11-14 13:38:40'
  );

-- --------------------------------------------------------
--
-- Table structure for table `vendors`
--
CREATE TABLE
  `vendors` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `name` varchar(150) NOT NULL,
    `vendor_type` enum ('supplier', 'service', 'both') NOT NULL DEFAULT 'both',
    `contact_name` varchar(150) DEFAULT NULL,
    `email` varchar(190) DEFAULT NULL,
    `phone` varchar(60) DEFAULT NULL,
    `address` text DEFAULT NULL,
    `payment_terms` varchar(120) DEFAULT NULL,
    `tax_id` varchar(80) DEFAULT NULL,
    `website` varchar(190) DEFAULT NULL,
    `notes` text DEFAULT NULL,
    `is_active` tinyint (1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `warranties`
--
CREATE TABLE
  `warranties` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `asset_id` bigint (20) UNSIGNED NOT NULL,
    `provider` varchar(150) DEFAULT NULL,
    `policy_number` varchar(120) DEFAULT NULL,
    `start_date` date DEFAULT NULL,
    `expiry_date` date NOT NULL,
    `notes` text DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

-- --------------------------------------------------------
--
-- Table structure for table `work_orders`
--
CREATE TABLE
  `work_orders` (
    `id` bigint (20) UNSIGNED NOT NULL,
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
    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------
--
-- Table structure for table `work_order_items`
--
CREATE TABLE
  `work_order_items` (
    `id` bigint (20) UNSIGNED NOT NULL,
    `work_order_id` bigint (20) UNSIGNED NOT NULL,
    `sort_order` int (11) NOT NULL DEFAULT 1,
    `description` text NOT NULL,
    `quantity` decimal(12, 2) NOT NULL DEFAULT 1.00,
    `unit_label` varchar(40) NOT NULL DEFAULT 'Unit',
    `unit_price` decimal(14, 2) DEFAULT NULL,
    `line_total` decimal(14, 2) DEFAULT NULL
  ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--
--
-- Indexes for table `allocation_forms`
--
ALTER TABLE `allocation_forms` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `token` (`token`),
ADD KEY `idx_alloc_emp` (`employee_id`),
ADD KEY `idx_alloc_status` (`status`);

--
-- Indexes for table `api_keys`
--
ALTER TABLE `api_keys` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `uk_api_keys_hash` (`key_hash`),
ADD KEY `idx_api_keys_role` (`role_id`),
ADD KEY `idx_api_keys_active` (`is_active`);

--
-- Indexes for table `api_request_logs`
--
ALTER TABLE `api_request_logs` ADD PRIMARY KEY (`id`),
ADD KEY `idx_api_logs_key_time` (`api_key_id`, `created_at`),
ADD KEY `idx_api_logs_created` (`created_at`);

--
-- Indexes for table `assets`
--
ALTER TABLE `assets` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `asset_tag` (`asset_tag`),
ADD KEY `category_id` (`category_id`),
ADD KEY `purchase_id` (`purchase_id`),
ADD KEY `created_by` (`created_by`),
ADD KEY `idx_asset_serial` (`serial_number`),
ADD KEY `idx_asset_status` (`status`),
ADD KEY `idx_asset_lookup` (`branch_id`, `category_id`, `status`),
ADD KEY `idx_assets_previous_tag` (`previous_asset_tag`),
ADD KEY `idx_assets_created_at` (`created_at`);

--
-- Indexes for table `asset_assignments`
--
ALTER TABLE `asset_assignments` ADD PRIMARY KEY (`id`),
ADD KEY `assigned_by` (`assigned_by`),
ADD KEY `received_by` (`received_by`),
ADD KEY `idx_assignment_active` (`asset_id`, `returned_at`),
ADD KEY `idx_emp_assignments` (`employee_id`, `returned_at`);

--
-- Indexes for table `asset_categories`
--
ALTER TABLE `asset_categories` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `code` (`code`),
ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `asset_counters`
--
ALTER TABLE `asset_counters` ADD PRIMARY KEY (`branch_id`, `category_id`),
ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `asset_disposals`
--
ALTER TABLE `asset_disposals` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `asset_id` (`asset_id`),
ADD KEY `authorized_by` (`authorized_by`);

--
-- Indexes for table `asset_spec_values`
--
ALTER TABLE `asset_spec_values` ADD PRIMARY KEY (`asset_id`, `spec_def_id`),
ADD KEY `spec_def_id` (`spec_def_id`);

--
-- Indexes for table `asset_transfers`
--
ALTER TABLE `asset_transfers` ADD PRIMARY KEY (`id`),
ADD KEY `asset_id` (`asset_id`),
ADD KEY `from_branch_id` (`from_branch_id`),
ADD KEY `to_branch_id` (`to_branch_id`),
ADD KEY `from_employee_id` (`from_employee_id`),
ADD KEY `to_employee_id` (`to_employee_id`),
ADD KEY `transferred_by` (`transferred_by`);

--
-- Indexes for table `attachments`
--
ALTER TABLE `attachments` ADD PRIMARY KEY (`id`),
ADD KEY `uploaded_by` (`uploaded_by`),
ADD KEY `idx_attachment_entity` (`entity_type`, `entity_id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs` ADD PRIMARY KEY (`id`),
ADD KEY `user_id` (`user_id`),
ADD KEY `idx_audit_entity` (`entity`, `entity_id`),
ADD KEY `idx_audit_action_created` (`action`, `created_at`),
ADD KEY `idx_audit_created_at` (`created_at`);

--
-- Indexes for table `branches`
--
ALTER TABLE `branches` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `uq_cat_field` (`category_id`, `field_name`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `employee_code` (`employee_code`),
ADD KEY `department_id` (`department_id`),
ADD KEY `branch_id` (`branch_id`),
ADD KEY `idx_emp_search` (`employee_code`, `name`, `email`),
ADD KEY `idx_emp_manager` (`manager_id`),
ADD KEY `idx_emp_is_manager` (`is_manager`);

--
-- Indexes for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions` ADD PRIMARY KEY (`id`),
ADD KEY `branch_id` (`branch_id`),
ADD KEY `started_by` (`started_by`);

--
-- Indexes for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `uq_session_asset` (`session_id`, `asset_id`),
ADD KEY `asset_id` (`asset_id`),
ADD KEY `verified_by` (`verified_by`);

--
-- Indexes for table `maintenance_records`
--
ALTER TABLE `maintenance_records` ADD PRIMARY KEY (`id`),
ADD KEY `asset_id` (`asset_id`),
ADD KEY `vendor_id` (`vendor_id`),
ADD KEY `created_by` (`created_by`),
ADD KEY `idx_maint_status` (`status`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications` ADD PRIMARY KEY (`id`),
ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `permission_key` (`permission_key`);

--
-- Indexes for table `purchases`
--
ALTER TABLE `purchases` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `po_number` (`po_number`),
ADD KEY `vendor_id` (`vendor_id`),
ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions` ADD PRIMARY KEY (`role_id`, `permission_id`),
ADD KEY `permission_id` (`permission_id`);

--
-- Indexes for table `schema_migrations`
--
ALTER TABLE `schema_migrations` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `uq_migration_name` (`migration`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings` ADD PRIMARY KEY (`key`);

--
-- Indexes for table `users`
--
ALTER TABLE `users` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `email` (`email`),
ADD KEY `role_id` (`role_id`);

--
-- Indexes for table `vendors`
--
ALTER TABLE `vendors` ADD PRIMARY KEY (`id`);

--
-- Indexes for table `warranties`
--
ALTER TABLE `warranties` ADD PRIMARY KEY (`id`),
ADD KEY `asset_id` (`asset_id`),
ADD KEY `idx_warranty_expiry` (`expiry_date`);

--
-- Indexes for table `work_orders`
--
ALTER TABLE `work_orders` ADD PRIMARY KEY (`id`),
ADD UNIQUE KEY `wo_number` (`wo_number`),
ADD KEY `idx_wo_date` (`wo_date`),
ADD KEY `idx_wo_vendor` (`vendor_id`);

--
-- Indexes for table `work_order_items`
--
ALTER TABLE `work_order_items` ADD PRIMARY KEY (`id`),
ADD KEY `idx_wo_items_wo` (`work_order_id`);

--
-- AUTO_INCREMENT for dumped tables
--
--
-- AUTO_INCREMENT for table `allocation_forms`
--
ALTER TABLE `allocation_forms` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_keys`
--
ALTER TABLE `api_keys` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_request_logs`
--
ALTER TABLE `api_request_logs` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assets`
--
ALTER TABLE `assets` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_assignments`
--
ALTER TABLE `asset_assignments` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_categories`
--
ALTER TABLE `asset_categories` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_disposals`
--
ALTER TABLE `asset_disposals` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_transfers`
--
ALTER TABLE `asset_transfers` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attachments`
--
ALTER TABLE `attachments` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
AUTO_INCREMENT = 2;

--
-- AUTO_INCREMENT for table `branches`
--
ALTER TABLE `branches` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `maintenance_records`
--
ALTER TABLE `maintenance_records` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchases`
--
ALTER TABLE `purchases` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
AUTO_INCREMENT = 3;

--
-- AUTO_INCREMENT for table `schema_migrations`
--
ALTER TABLE `schema_migrations` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
AUTO_INCREMENT = 8;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
AUTO_INCREMENT = 4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT,
AUTO_INCREMENT = 4;

--
-- AUTO_INCREMENT for table `vendors`
--
ALTER TABLE `vendors` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `warranties`
--
ALTER TABLE `warranties` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_orders`
--
ALTER TABLE `work_orders` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_order_items`
--
ALTER TABLE `work_order_items` MODIFY `id` bigint (20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--
--
-- Constraints for table `assets`
--
ALTER TABLE `assets` ADD CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
ADD CONSTRAINT `assets_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`),
ADD CONSTRAINT `assets_ibfk_3` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `assets_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_assignments`
--
ALTER TABLE `asset_assignments` ADD CONSTRAINT `asset_assignments_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
ADD CONSTRAINT `asset_assignments_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
ADD CONSTRAINT `asset_assignments_ibfk_3` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`),
ADD CONSTRAINT `asset_assignments_ibfk_4` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_counters`
--
ALTER TABLE `asset_counters` ADD CONSTRAINT `asset_counters_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
ADD CONSTRAINT `asset_counters_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`);

--
-- Constraints for table `asset_disposals`
--
ALTER TABLE `asset_disposals` ADD CONSTRAINT `asset_disposals_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
ADD CONSTRAINT `asset_disposals_ibfk_2` FOREIGN KEY (`authorized_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `asset_spec_values`
--
ALTER TABLE `asset_spec_values` ADD CONSTRAINT `asset_spec_values_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
ADD CONSTRAINT `asset_spec_values_ibfk_2` FOREIGN KEY (`spec_def_id`) REFERENCES `category_spec_definitions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `asset_transfers`
--
ALTER TABLE `asset_transfers` ADD CONSTRAINT `asset_transfers_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
ADD CONSTRAINT `asset_transfers_ibfk_2` FOREIGN KEY (`from_branch_id`) REFERENCES `branches` (`id`),
ADD CONSTRAINT `asset_transfers_ibfk_3` FOREIGN KEY (`to_branch_id`) REFERENCES `branches` (`id`),
ADD CONSTRAINT `asset_transfers_ibfk_4` FOREIGN KEY (`from_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `asset_transfers_ibfk_5` FOREIGN KEY (`to_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `asset_transfers_ibfk_6` FOREIGN KEY (`transferred_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `attachments`
--
ALTER TABLE `attachments` ADD CONSTRAINT `attachments_ibfk_1` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs` ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions` ADD CONSTRAINT `category_spec_definitions_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `employees`
--
ALTER TABLE `employees` ADD CONSTRAINT `employees_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `employees_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `fk_employees_manager` FOREIGN KEY (`manager_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions` ADD CONSTRAINT `inventory_sessions_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
ADD CONSTRAINT `inventory_sessions_ibfk_2` FOREIGN KEY (`started_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications` ADD CONSTRAINT `inventory_verifications_ibfk_1` FOREIGN KEY (`session_id`) REFERENCES `inventory_sessions` (`id`) ON DELETE CASCADE,
ADD CONSTRAINT `inventory_verifications_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
ADD CONSTRAINT `inventory_verifications_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `maintenance_records`
--
ALTER TABLE `maintenance_records` ADD CONSTRAINT `maintenance_records_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
ADD CONSTRAINT `maintenance_records_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `maintenance_records_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications` ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `purchases`
--
ALTER TABLE `purchases` ADD CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
ADD CONSTRAINT `purchases_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `role_permissions`
--
ALTER TABLE `role_permissions` ADD CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
ADD CONSTRAINT `role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users` ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);

--
-- Constraints for table `warranties`
--
ALTER TABLE `warranties` ADD CONSTRAINT `warranties_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_order_items`
--
ALTER TABLE `work_order_items` ADD CONSTRAINT `fk_wo_items_wo` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE CASCADE;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;

/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;

/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;