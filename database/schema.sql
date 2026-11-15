-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 15, 2026 at 11:11 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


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

CREATE TABLE `allocation_forms` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `token` varchar(64) NOT NULL,
  `employee_id` bigint(20) UNSIGNED NOT NULL,
  `form_type` enum('single','multi') NOT NULL DEFAULT 'single',
  `issue_date` date NOT NULL,
  `payload_json` longtext NOT NULL,
  `status` enum('draft','sent','signed') NOT NULL DEFAULT 'draft',
  `sent_to_email` varchar(180) DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `signed_by_name` varchar(160) DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `signed_ip` varchar(45) DEFAULT NULL,
  `signature_hash` varchar(64) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `allocation_forms`
--

INSERT INTO `allocation_forms` (`id`, `token`, `employee_id`, `form_type`, `issue_date`, `payload_json`, `status`, `sent_to_email`, `sent_at`, `signed_by_name`, `signed_at`, `signed_ip`, `signature_hash`, `created_by`, `created_at`) VALUES
(1, '1dd60b2f3473dbdbf091d449e5465559624af8d29ab8ad53', 1, 'single', '2026-01-16', '{\"form_type\":\"single\",\"employee_name\":\"Zubair Hossain\",\"employee_id_label\":\"zubair.hossain@noorstaffing.com\",\"employee_email\":\"zubair.hossain@noorstaffing.com\",\"employee_code\":\"NSG-EMP-101\",\"issue_date\":\"2026-01-16\",\"category\":\"Laptop\",\"equipment_id\":\"NSG-DHK-100001\",\"brand\":\"Dell\",\"model\":\"Latitude 5450\",\"serial_number\":\"5CD2410XYZ\",\"processor\":\"Intel Core Ultra 7 155H\",\"ram\":\"16GB\",\"storage\":\"512GB\",\"display\":\"\",\"os\":\"Windows 11 Pro\",\"mac_wifi\":\"A4:83:E7:19:4B:20\",\"mac_lan\":\"\",\"lan_port\":\"Y\",\"wifi\":\"Y\",\"usb_ports\":\"\",\"acc_power\":\"1\",\"acc_bag\":\"N\",\"acc_other\":\"HDMI Cable\",\"defects\":\"\",\"assigned_by_name\":\"Super Admin\",\"items\":[{\"asset_id\":1,\"category\":\"Laptop\",\"brand_model\":\"Dell Latitude 5450\",\"serial_number\":\"5CD2410XYZ\",\"equipment_id\":\"NSG-DHK-100001\"}]}', 'signed', 'zubair.hossain@noorstaffing.com', '2026-01-16 12:00:00', 'Zubair Hossain', '2026-01-16 14:30:00', '127.0.0.1', 'F5B2D25BE82EE611334C613A78BEE92D973CF0FF70BDF43B5873BDDA81923BF0', 1, '2026-11-14 13:38:40'),
(2, '529b1a4464be551224ed79732e2fc89213cd1427ba10494c', 4, 'multi', '2026-02-11', '{\"form_type\":\"multi\",\"employee_name\":\"Michael Reynolds\",\"employee_id_label\":\"m.reynolds@noorstaffing.com\",\"employee_email\":\"m.reynolds@noorstaffing.com\",\"employee_code\":\"NSG-EMP-201\",\"issue_date\":\"2026-02-11\",\"category\":\"Laptop\",\"equipment_id\":\"NSG-NYC-100001\",\"brand\":\"Dell\",\"model\":\"XPS 15\",\"serial_number\":\"XPS9530-8849\",\"processor\":\"Intel Core i9-13900H\",\"ram\":\"32GB\",\"storage\":\"1TB\",\"display\":\"\",\"os\":\"Windows 11 Pro\",\"mac_wifi\":\"8C:8D:28:44:91:0F\",\"mac_lan\":\"\",\"lan_port\":\"Y\",\"wifi\":\"Y\",\"usb_ports\":\"\",\"acc_power\":\"1\",\"acc_bag\":\"N\",\"acc_other\":\"Backpack, USB-C Charger, HDMI Cable\",\"defects\":\"\",\"assigned_by_name\":\"Super Admin\",\"items\":[{\"asset_id\":4,\"category\":\"Laptop\",\"brand_model\":\"Dell XPS 15\",\"serial_number\":\"XPS9530-8849\",\"equipment_id\":\"NSG-NYC-100001\"},{\"asset_id\":5,\"category\":\"Monitor\",\"brand_model\":\"LG 34WP65C\",\"serial_number\":\"34LG9902341\",\"equipment_id\":\"NSG-NYC-300001\"}]}', 'draft', 'm.reynolds@noorstaffing.com', NULL, NULL, NULL, NULL, NULL, 1, '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `assets`
--

CREATE TABLE `assets` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_tag` varchar(40) NOT NULL,
  `previous_asset_tag` varchar(60) DEFAULT NULL,
  `name` varchar(180) NOT NULL,
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `category_id` bigint(20) UNSIGNED NOT NULL,
  `purchase_id` bigint(20) UNSIGNED DEFAULT NULL,
  `unit_cost` decimal(12,2) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'USD',
  `manufacturer` varchar(120) DEFAULT NULL,
  `model` varchar(120) DEFAULT NULL,
  `serial_number` varchar(160) DEFAULT NULL,
  `status` enum('available','assigned','maintenance','retired','missing') NOT NULL DEFAULT 'available',
  `condition_status` enum('new','good','fair','damaged') NOT NULL DEFAULT 'good',
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `retired_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `assets`
--

INSERT INTO `assets` (`id`, `asset_tag`, `previous_asset_tag`, `name`, `branch_id`, `category_id`, `purchase_id`, `unit_cost`, `currency`, `manufacturer`, `model`, `serial_number`, `status`, `condition_status`, `notes`, `created_by`, `created_at`, `updated_at`, `retired_at`) VALUES
(1, 'NSG-DHK-100001', 'NSGBD-LAP-0011', 'Dell Latitude 5450', 1, 1, 1, 1250.00, 'USD', 'Dell', 'Latitude 5450', '5CD2410XYZ', 'assigned', 'good', 'Primary engineer laptop', NULL, '2026-01-15 10:00:00', '2026-11-14 15:04:42', NULL),
(2, 'NSG-DHK-100002', 'NSGBD-LAP-0012', 'Dell Latitude 5450', 1, 1, 1, 1250.00, 'USD', 'Dell', 'Latitude 5450', '5CD2411ABC', 'available', 'good', 'HR manager work machine', NULL, '2026-01-15 10:00:00', '2026-11-14 14:58:24', NULL),
(3, 'NSG-DHK-300001', 'NSGBD-MON-0008', 'Dell UltraSharp 27 4K (U2723QE)', 1, 3, 1, 580.00, 'USD', 'Dell', 'U2723QE', 'CN039201948', 'available', 'new', 'Floor inventory backup pool', NULL, '2026-01-15 10:00:00', '2026-11-14 13:38:40', NULL),
(4, 'NSG-NYC-100001', NULL, 'Dell XPS 15 9530', 2, 1, 2, 2400.00, 'USD', 'Dell', 'XPS 15', 'XPS9530-8849', 'available', 'good', 'Executive workstation', NULL, '2026-02-10 10:00:00', '2026-11-14 13:59:15', NULL),
(5, 'NSG-NYC-300001', NULL, 'LG 34-inch UltraWide Curved', 2, 3, 2, 450.00, 'USD', 'LG', '34WP65C', '34LG9902341', 'available', 'good', 'Paired with XPS 15', NULL, '2026-02-10 10:00:00', '2026-11-14 13:59:15', NULL),
(6, 'NSG-MNL-100001', NULL, 'MacBook Air 15-inch M3', 3, 1, 3, 1499.00, 'USD', 'Apple', 'MacBook Air M3', 'C02G9901M3X', 'available', 'good', 'Technical recruiting deployment', NULL, '2026-03-01 10:00:00', '2026-11-14 13:39:13', NULL),
(7, 'NSG-DHK-500001', NULL, 'Cisco Catalyst 1000 24-Port Gigabit', 1, 5, 1, 890.00, 'USD', 'Cisco', 'C1000-24T-4G-L', 'FOC2440938A', 'available', 'good', 'Server room rack 1 top switch', NULL, '2026-01-15 10:00:00', '2026-11-14 13:38:40', NULL),
(8, 'NSG-DHK-100003', 'NSGBD-LAP-0004', 'Lenovo ThinkPad E14 Gen 4', 1, 1, 1, 850.00, 'USD', 'Lenovo', 'ThinkPad E14', 'PF39401920', 'retired', 'damaged', 'Fan bearing broken, sent for repair', NULL, '2026-01-15 10:00:00', '2026-11-14 14:23:14', '2026-11-14 14:23:14');

-- --------------------------------------------------------

--
-- Table structure for table `asset_assignments`
--

CREATE TABLE `asset_assignments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `employee_id` bigint(20) UNSIGNED NOT NULL,
  `assigned_by` bigint(20) UNSIGNED NOT NULL,
  `assigned_at` date NOT NULL,
  `condition_out` enum('new','good','fair','damaged') NOT NULL DEFAULT 'good',
  `notes` text DEFAULT NULL,
  `returned_at` datetime DEFAULT NULL,
  `condition_in` enum('new','good','fair','damaged') DEFAULT NULL,
  `return_notes` text DEFAULT NULL,
  `received_by` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_assignments`
--

INSERT INTO `asset_assignments` (`id`, `asset_id`, `employee_id`, `assigned_by`, `assigned_at`, `condition_out`, `notes`, `returned_at`, `condition_in`, `return_notes`, `received_by`) VALUES
(1, 1, 1, 1, '2026-01-16', 'good', 'Initial employee equipment onboarding', '2026-11-14 09:04:25', 'good', NULL, 1),
(2, 2, 2, 1, '2026-01-16', 'good', 'Initial employee equipment onboarding', '2026-11-14 14:58:24', 'good', 'Employee clearance: 1111111111111111111', 1),
(3, 4, 4, 1, '2026-02-11', 'good', 'Initial employee equipment onboarding', '2026-11-14 13:59:15', 'good', 'Employee clearance: rffff', 1),
(4, 5, 4, 1, '2026-02-11', 'good', 'Initial employee equipment onboarding', '2026-11-14 13:59:15', 'good', 'Employee clearance: rffff', 1),
(5, 6, 6, 1, '2026-03-02', 'good', 'Initial employee equipment onboarding', '2026-11-14 13:39:13', 'good', 'Employee clearance: Recv', 1),
(6, 1, 5, 1, '2026-11-14', 'good', NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `asset_categories`
--

CREATE TABLE `asset_categories` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `code` tinyint(3) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_categories`
--

INSERT INTO `asset_categories` (`id`, `code`, `name`, `description`, `is_active`, `created_at`) VALUES
(1, 1, 'Laptop', 'Portable workstations & ultrabooks', 1, '2026-11-14 13:38:40'),
(2, 2, 'Desktop / Workstation', 'Tower PCs & CAD stations', 1, '2026-11-14 13:38:40'),
(3, 3, 'Monitor', 'Display screens & ultra-wide panels', 1, '2026-11-14 13:38:40'),
(4, 4, 'Mobile / Tablet', 'Smartphones and testing tablets', 1, '2026-11-14 13:38:40'),
(5, 5, 'Network & Infrastructure', 'Routers, Switches, Firewalls, & APs', 1, '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `asset_counters`
--

CREATE TABLE `asset_counters` (
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `category_id` bigint(20) UNSIGNED NOT NULL,
  `last_number` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_counters`
--

INSERT INTO `asset_counters` (`branch_id`, `category_id`, `last_number`) VALUES
(1, 1, 3),
(1, 3, 1),
(1, 5, 1),
(2, 1, 1),
(2, 3, 1),
(3, 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `asset_disposals`
--

CREATE TABLE `asset_disposals` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `disposal_date` date NOT NULL,
  `disposal_method` enum('scrapped','sold','recycled','donated','lost_stolen') NOT NULL,
  `salvage_value` decimal(12,2) DEFAULT 0.00,
  `currency` char(3) NOT NULL DEFAULT 'USD',
  `reason` text NOT NULL,
  `authorized_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_disposals`
--

INSERT INTO `asset_disposals` (`id`, `asset_id`, `disposal_date`, `disposal_method`, `salvage_value`, `currency`, `reason`, `authorized_by`, `created_at`) VALUES
(1, 8, '2026-11-14', 'scrapped', 0.00, 'USD', 'ggggg', 1, '2026-11-14 14:23:14');

-- --------------------------------------------------------

--
-- Table structure for table `asset_spec_values`
--

CREATE TABLE `asset_spec_values` (
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `spec_def_id` bigint(20) UNSIGNED NOT NULL,
  `field_value` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_spec_values`
--

INSERT INTO `asset_spec_values` (`asset_id`, `spec_def_id`, `field_value`) VALUES
(1, 1, '16GB'),
(1, 2, '512GB'),
(1, 3, 'Intel Core Ultra 7 155H'),
(1, 4, 'Windows 11 Pro'),
(1, 5, 'A4:83:E7:19:4B:20'),
(2, 1, '16GB'),
(2, 2, '512GB'),
(2, 3, 'Intel Core Ultra 5 125H'),
(2, 4, 'Windows 11 Pro'),
(3, 6, '27-inch'),
(3, 7, 'IPS'),
(4, 1, '32GB'),
(4, 2, '1TB'),
(4, 3, 'Intel Core i9-13900H'),
(4, 4, 'Windows 11 Pro'),
(4, 5, '8C:8D:28:44:91:0F'),
(5, 6, '34-inch'),
(5, 7, 'VA'),
(6, 1, '16GB'),
(6, 2, '512GB'),
(6, 3, 'Apple M3 8-core'),
(6, 4, 'macOS Sequoia'),
(7, 8, '24');

-- --------------------------------------------------------

--
-- Table structure for table `asset_transfers`
--

CREATE TABLE `asset_transfers` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `from_branch_id` bigint(20) UNSIGNED NOT NULL,
  `to_branch_id` bigint(20) UNSIGNED NOT NULL,
  `from_employee_id` bigint(20) UNSIGNED DEFAULT NULL,
  `to_employee_id` bigint(20) UNSIGNED DEFAULT NULL,
  `transferred_by` bigint(20) UNSIGNED NOT NULL,
  `transfer_date` datetime NOT NULL DEFAULT current_timestamp(),
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attachments`
--

CREATE TABLE `attachments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `entity_type` enum('asset','purchase','maintenance') NOT NULL,
  `entity_id` bigint(20) UNSIGNED NOT NULL,
  `file_role` enum('photo','invoice','document') NOT NULL DEFAULT 'document',
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(255) NOT NULL,
  `mime_type` varchar(120) NOT NULL,
  `file_size` bigint(20) UNSIGNED NOT NULL,
  `uploaded_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entity` varchar(80) NOT NULL,
  `entity_id` bigint(20) UNSIGNED DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `user_id`, `action`, `entity`, `entity_id`, `metadata`, `ip_address`, `created_at`) VALUES
(1, NULL, 'system_initialized', 'system', 1, '{\"message\":\"Initial baseline schema configured\"}', NULL, '2026-11-14 13:38:40'),
(2, NULL, 'create', 'purchase', 1, '{\"po_number\":\"PO-2026-DHK-001\",\"vendor\":\"Star Tech\"}', NULL, '2026-11-14 13:38:40'),
(3, NULL, 'create', 'asset', 1, '{\"asset_tag\":\"NSG-DHK-100001\",\"name\":\"Dell Latitude 5450\"}', NULL, '2026-11-14 13:38:40'),
(4, NULL, 'assign', 'asset', 1, '{\"employee_id\":1,\"condition\":\"good\"}', NULL, '2026-11-14 13:38:40'),
(5, 1, 'clearance_return', 'asset', 6, '{\"employee_id\":6}', '::1', '2026-11-14 13:39:13'),
(6, 1, 'employee_clearance_completed', 'employee', 6, '{\"returned_count\":1}', '::1', '2026-11-14 13:39:13'),
(7, 1, 'clearance_return', 'asset', 4, '{\"employee_id\":4}', '::1', '2026-11-14 13:59:15'),
(8, 1, 'clearance_return', 'asset', 5, '{\"employee_id\":4}', '::1', '2026-11-14 13:59:15'),
(9, 1, 'employee_clearance_completed', 'employee', 4, '{\"returned_count\":2}', '::1', '2026-11-14 13:59:15'),
(10, 1, 'update', 'employee', 6, '{\"employee_code\":\"NSG-EMP-301\",\"name\":\"Maria Santos11\",\"status\":\"inactive\"}', '::1', '2026-11-14 14:00:18'),
(11, 1, 'update', 'employee', 6, '{\"employee_code\":\"NSG-EMP-301\",\"name\":\"Maria Santos\",\"status\":\"inactive\"}', '::1', '2026-11-14 14:00:26'),
(12, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 14:22:51'),
(13, 1, 'dispose_asset', 'asset', 8, '{\"method\":\"scrapped\",\"salvage\":0}', '::1', '2026-11-14 14:23:14'),
(14, 1, 'clearance_return', 'asset', 2, '{\"employee_id\":2}', '::1', '2026-11-14 14:58:24'),
(15, 1, 'employee_clearance_completed', 'employee', 2, '{\"returned_count\":1}', '::1', '2026-11-14 14:58:24'),
(16, 1, 'return', 'asset', 1, '[]', '::1', '2026-11-14 15:04:25'),
(17, 1, 'assign', 'asset', 1, '{\"employee_id\":5}', '::1', '2026-11-14 15:04:42'),
(18, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"datetime\"}', '::1', '2026-11-14 09:29:10'),
(19, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"datetime\"}', '::1', '2026-11-14 09:30:00'),
(20, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"branding\"}', '::1', '2026-11-14 09:46:09'),
(21, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 11:36:06'),
(22, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 11:38:22'),
(23, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 11:47:46'),
(24, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 11:51:39'),
(25, 1, 'login', 'user', 1, '{\"email\":\"admin@noorstaffing.com\"}', '::1', '2026-11-14 11:53:05'),
(26, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"sso\"}', '::1', '2026-11-14 11:53:37'),
(27, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"sso\"}', '::1', '2026-11-14 11:53:52'),
(28, 1, 'update_settings', 'system', 1, '{\"updated_by\":1,\"section\":\"sso\"}', '::1', '2026-11-14 11:57:27');

-- --------------------------------------------------------

--
-- Table structure for table `branches`
--

CREATE TABLE `branches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `code` varchar(8) NOT NULL,
  `name` varchar(150) NOT NULL,
  `country` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL,
  `address` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `branches`
--

INSERT INTO `branches` (`id`, `code`, `name`, `country`, `city`, `address`, `is_active`, `created_at`) VALUES
(1, 'DHK', 'Dhaka Operations Hub', 'Bangladesh', 'Dhaka', 'Gulshan-2, Dhaka 1212', 1, '2026-11-14 13:38:40'),
(2, 'NYC', 'New York Headquarters', 'United States', 'New York', '1350 Avenue of the Americas, NY 10019', 1, '2026-11-14 13:38:40'),
(3, 'MNL', 'Manila Branch Office', 'Philippines', 'Manila', 'BGC, Taguig, Metro Manila', 1, '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `category_spec_definitions`
--

CREATE TABLE `category_spec_definitions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `category_id` bigint(20) UNSIGNED NOT NULL,
  `field_name` varchar(60) NOT NULL,
  `field_label` varchar(100) NOT NULL,
  `field_type` enum('text','number','select') NOT NULL DEFAULT 'text',
  `field_options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`field_options`)),
  `is_required` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` smallint(5) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `category_spec_definitions`
--

INSERT INTO `category_spec_definitions` (`id`, `category_id`, `field_name`, `field_label`, `field_type`, `field_options`, `is_required`, `sort_order`) VALUES
(1, 1, 'ram', 'RAM Capacity', 'select', '[\"8GB\",\"16GB\",\"24GB\",\"32GB\",\"64GB\"]', 0, 0),
(2, 1, 'storage', 'Storage SSD', 'select', '[\"256GB\",\"512GB\",\"1TB\",\"2TB\"]', 0, 0),
(3, 1, 'processor', 'CPU Model', 'text', NULL, 0, 0),
(4, 1, 'operating_system', 'Operating System', 'text', NULL, 0, 0),
(5, 1, 'mac_address', 'MAC Address (Wi-Fi)', 'text', NULL, 0, 0),
(6, 3, 'screen_size', 'Display Size', 'select', '[\"22-inch\",\"24-inch\",\"27-inch\",\"32-inch\",\"34-inch\"]', 0, 0),
(7, 3, 'panel_type', 'Panel Type', 'select', '[\"IPS\",\"VA\",\"OLED\"]', 0, 0),
(8, 5, 'port_count', 'Port Density', 'number', NULL, 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `is_active`, `created_at`) VALUES
(1, 'Information Technology', 1, '2026-11-14 13:38:40'),
(2, 'Human Resources & Talent', 1, '2026-11-14 13:38:40'),
(3, 'Finance & Accounting', 1, '2026-11-14 13:38:40'),
(4, 'Executive Management', 1, '2026-11-14 13:38:40'),
(5, 'Client Recruiting Operations', 1, '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `employee_code` varchar(80) NOT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(60) DEFAULT NULL,
  `department_id` bigint(20) UNSIGNED DEFAULT NULL,
  `branch_id` bigint(20) UNSIGNED DEFAULT NULL,
  `job_title` varchar(120) DEFAULT NULL,
  `status` enum('active','inactive','terminated') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `employees`
--

INSERT INTO `employees` (`id`, `employee_code`, `name`, `email`, `phone`, `department_id`, `branch_id`, `job_title`, `status`, `created_at`, `updated_at`) VALUES
(1, 'NSG-EMP-101', 'Zubair Hossain', 'zubair.hossain@noorstaffing.com', '+880 1711-000101', 1, 1, 'Senior Systems Engineer', 'active', '2026-11-14 13:38:40', '2026-11-14 13:38:40'),
(2, 'NSG-EMP-102', 'Afsana Begum', 'afsana.begum@noorstaffing.com', '+880 1819-000102', 2, 1, 'Talent Acquisition Manager', 'inactive', '2026-11-14 13:38:40', '2026-11-14 14:58:24'),
(3, 'NSG-EMP-103', 'Tanvir Ahmed', 'tanvir.ahmed@noorstaffing.com', '+880 1912-000103', 3, 1, 'Senior Financial Analyst', 'active', '2026-11-14 13:38:40', '2026-11-14 13:38:40'),
(4, 'NSG-EMP-201', 'Michael Reynolds', 'm.reynolds@noorstaffing.com', '+1 212-555-0201', 4, 2, 'Managing Director', 'inactive', '2026-11-14 13:38:40', '2026-11-14 13:59:15'),
(5, 'NSG-EMP-202', 'Sarah Jenkins', 's.jenkins@noorstaffing.com', '+1 212-555-0202', 5, 2, 'Lead Staffing Consultant', 'active', '2026-11-14 13:38:40', '2026-11-14 13:38:40'),
(6, 'NSG-EMP-301', 'Maria Santos', 'm.santos@noorstaffing.com', '+63 2-8123-4567', 5, 3, 'Technical Recruiter', 'inactive', '2026-11-14 13:38:40', '2026-11-14 14:00:26');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_sessions`
--

CREATE TABLE `inventory_sessions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(180) NOT NULL,
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `started_by` bigint(20) UNSIGNED NOT NULL,
  `status` enum('in_progress','completed','cancelled') NOT NULL DEFAULT 'in_progress',
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory_sessions`
--

INSERT INTO `inventory_sessions` (`id`, `name`, `branch_id`, `started_by`, `status`, `started_at`, `completed_at`) VALUES
(1, 'Eid 2026 Punjabi', 1, 1, 'in_progress', '2026-11-14 15:03:24', NULL),
(2, 'Eid 2026 Punjabi', 1, 1, 'in_progress', '2026-11-14 15:03:44', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `inventory_verifications`
--

CREATE TABLE `inventory_verifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `session_id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `result` enum('verified','missing','damaged','location_mismatch','assignment_mismatch') NOT NULL,
  `condition_found` enum('new','good','fair','damaged') NOT NULL DEFAULT 'good',
  `notes` text DEFAULT NULL,
  `verified_by` bigint(20) UNSIGNED NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory_verifications`
--

INSERT INTO `inventory_verifications` (`id`, `session_id`, `asset_id`, `result`, `condition_found`, `notes`, `verified_by`, `verified_at`) VALUES
(1, 1, 1, 'verified', 'good', NULL, 1, '2026-11-14 15:03:26'),
(2, 1, 2, 'verified', 'good', NULL, 1, '2026-11-14 15:03:28'),
(3, 1, 8, 'verified', 'good', NULL, 1, '2026-11-14 15:03:29'),
(4, 1, 3, 'verified', 'good', NULL, 1, '2026-11-14 15:03:30'),
(5, 1, 7, 'verified', 'good', NULL, 1, '2026-11-14 15:03:30'),
(6, 2, 1, 'verified', 'good', NULL, 1, '2026-11-14 15:03:47'),
(7, 2, 2, 'verified', 'good', NULL, 1, '2026-11-14 15:03:48'),
(8, 2, 8, 'verified', 'good', NULL, 1, '2026-11-14 15:03:48'),
(9, 2, 3, 'verified', 'good', NULL, 1, '2026-11-14 15:03:49'),
(10, 2, 7, 'verified', 'good', NULL, 1, '2026-11-14 15:03:50');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_records`
--

CREATE TABLE `maintenance_records` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `issue` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('open','in_progress','completed','cancelled') NOT NULL DEFAULT 'open',
  `cost` decimal(12,2) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'USD',
  `vendor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `opened_at` date NOT NULL,
  `closed_at` date DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `maintenance_records`
--

INSERT INTO `maintenance_records` (`id`, `asset_id`, `issue`, `description`, `status`, `cost`, `currency`, `vendor_id`, `opened_at`, `closed_at`, `created_by`) VALUES
(1, 8, 'Cooling Fan Noise & Thermal Throttling', 'CPU fan making grinding sound under heavy load', 'open', 65.00, 'USD', 3, '2026-10-15', NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `title` varchar(180) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `permission_key` varchar(100) NOT NULL,
  `label` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `purchases`
--

CREATE TABLE `purchases` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `po_number` varchar(100) DEFAULT NULL,
  `vendor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `purchase_date` date NOT NULL,
  `total_amount` decimal(12,2) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'USD',
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `purchases`
--

INSERT INTO `purchases` (`id`, `po_number`, `vendor_id`, `purchase_date`, `total_amount`, `currency`, `notes`, `created_by`, `created_at`) VALUES
(1, 'PO-2026-DHK-001', 3, '2026-01-15', 8500.00, 'USD', 'Q1 Hardware deployment for Dhaka Office recruiting team', 1, '2026-11-14 13:38:40'),
(2, 'PO-2026-NYC-042', 1, '2026-02-10', 14200.00, 'USD', 'Executive Dell Latitude upgrades for New York HQ', 1, '2026-11-14 13:38:40'),
(3, 'PO-2026-MNL-018', 2, '2026-03-01', 5400.00, 'USD', 'MacBook Air deployment for Manila technical recruiters', 1, '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`) VALUES
(2, 'IT Administrator'),
(1, 'Super Admin');

-- --------------------------------------------------------

--
-- Table structure for table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `permission_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`) VALUES
(1, 'company_name', 'Noor Staffing Group'),
(2, 'asset_id_format', 'NSG-{BRANCH}-{CATEGORY}{SEQUENCE}'),
(3, 'currency_default', 'USD');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `key` varchar(100) NOT NULL,
  `value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`key`, `value`, `updated_at`) VALUES
('allocation_default_issuer', 'Ashraful Shihab', '2026-11-13 18:06:14'),
('allocation_email_body', 'Hello {{employee_name}},\r\n\r\nPlease review and digitally sign your IT Equipment Allocation Form for the following assigned hardware:\r\n\r\n{{asset_summary}}\r\n\r\nClick the secure link below to review the terms and submit your electronic signature:\r\n{{sign_url}}\r\n\r\nA PDF copy of the allocation form is also attached to this email for your records.\r\n\r\nBest regards,\r\n{{company_name}} IT Asset Desk', '2026-11-13 16:38:42'),
('allocation_email_subject', 'IT Equipment Handover Form - {{employee_name}}', '2026-11-13 18:06:14'),
('allocation_footer_note', '', '2026-11-12 18:33:38'),
('allocation_form_declaration', 'I hereby agree that I have received the above-mentioned equipment in sound condition, without any defect except that mentioned above. I also acknowledge that I have read and understood the Asset Guideline of the company, and agree to all the terms mentioned there. The equipment assigned to me will be my sole responsibility, and in case of any breach of the Guideline, I will be solely responsible to pay any compensation decided by the company as per the guideline. Any servicing, repair, maintenance, upgrade of hardware, replacement attempted by me will be considered as direct breach of the guideline. I will be bound to return the device at the time of my separation, or anytime the company asks it back.', '2026-11-12 18:29:22'),
('allocation_heading_color', '#365f91', '2026-11-13 16:38:42'),
('allocation_label_bg', '#e7e6e6', '2026-11-13 16:38:42'),
('allocation_logo_height', '56', '2026-11-12 18:33:38'),
('allocation_logo_width', '190', '2026-11-12 18:33:38'),
('app_date_format', 'Y-m-d', '2026-11-14 09:29:03'),
('app_logo', 'uploads/logo_1794587922_5408ee19.png', '2026-11-13 16:38:42'),
('app_name', 'NSG IT Assets Management', '2026-11-11 17:01:00'),
('app_time_format', 'h:i:s A', '2026-11-14 09:29:03'),
('app_timezone', 'Asia/Dhaka', '2026-11-14 09:30:00'),
('base_currency', 'USD', '2026-11-12 17:45:08'),
('clearance_accent_color', '#1e293b', '2026-11-14 07:59:32'),
('clearance_cert_title', 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE', '2026-11-14 07:59:32'),
('clearance_company_header', 'NOOR STAFFING GROUP', '2026-11-14 07:59:32'),
('clearance_footer_note', 'This certificate confirms full hardware clearance upon separation or role transition.', '2026-11-14 07:59:32'),
('clearance_left_sig_label', 'IT Administrator Signature', '2026-11-14 07:59:32'),
('clearance_logo_height', '56', '2026-11-14 07:59:32'),
('clearance_right_sig_label', 'Employee Signature', '2026-11-14 07:59:32'),
('clearance_show_logo', '1', '2026-11-14 07:59:32'),
('clearance_statement', 'This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.', '2026-11-14 07:59:32'),
('clearance_table_header_bg', '#f1f5f9', '2026-11-14 07:59:32'),
('currency_rates', '{\"USD\":1,\"BDT\":123,\"INR\":86.5}', '2026-11-12 06:55:00'),
('default_label_style', 'hybrid', '2026-11-14 10:13:36'),
('label_footer_text', 'Property of Noor Staffing Group', '2026-11-14 10:13:36'),
('login_footer', 'Authorized Personnel Only. All activities are monitored and audited.', '2026-11-11 16:58:59'),
('login_headline', 'Enterprise Asset Intelligence', '2026-11-11 16:58:59'),
('login_subtitle', 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.', '2026-11-11 16:58:59'),
('sidebar_active', '#0284c7', '2026-11-11 15:36:17'),
('sidebar_bg', '#831b30', '2026-11-14 09:46:09'),
('sidebar_text', '#e2e8f0', '2026-11-11 15:36:17'),
('smtp_encryption', 'tls', '2026-11-11 15:36:17'),
('smtp_from_email', 'alam.office.my@gmail.com', '2026-11-11 15:52:13'),
('smtp_from_name', 'NSG Asset Desk', '2026-11-11 15:36:17'),
('smtp_host', 'smtp.gmail.com', '2026-11-11 15:36:17'),
('smtp_password', 'cbkk hghv ybom dooq', '2026-11-11 15:52:13'),
('smtp_port', '587', '2026-11-11 15:36:17'),
('smtp_username', 'alam.office.my@gmail.com', '2026-11-11 15:52:13'),
('sso_google_client_id', '', '2026-11-14 11:36:11'),
('sso_google_client_secret', '', '2026-11-14 11:36:11'),
('sso_google_enabled', '1', '2026-11-14 11:57:27'),
('sso_microsoft_enabled', '1', '2026-11-14 11:57:27'),
('sso_ms_client_id', '', '2026-11-14 11:36:11'),
('sso_ms_client_secret', '', '2026-11-14 11:36:11'),
('sso_ms_tenant_id', 'common', '2026-11-14 11:36:11');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role_id`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Super Admin', 'admin@noorstaffing.com', '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q', 1, 1, '2026-11-14 13:38:40', '2026-11-14 13:38:40'),
(2, 'Dhaka IT Lead', 'it.dhk@noorstaffing.com', '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q', 2, 1, '2026-11-14 13:38:40', '2026-11-14 13:38:40'),
(3, 'NYC Support Specialist', 'it.nyc@noorstaffing.com', '$2y$10$.DYVuZ8ONQzU.AxxuoR2F.YWevwpFQ1fEnQT5YteEiZOSrBnJha8q', 2, 1, '2026-11-14 13:38:40', '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `vendors`
--

CREATE TABLE `vendors` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `contact_name` varchar(150) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(60) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vendors`
--

INSERT INTO `vendors` (`id`, `name`, `contact_name`, `email`, `phone`, `address`, `created_at`) VALUES
(1, 'Dell Technologies Direct', 'Marcus Vance', 'enterprise.sales@dell.com', '+1 800-456-3355', 'Round Rock, TX, USA', '2026-11-14 13:38:40'),
(2, 'Apple Enterprise B2B', 'Clara Hughes', 'business@apple.com', '+1 800-854-3680', 'Cupertino, CA, USA', '2026-11-14 13:38:40'),
(3, 'Star Tech & Engineering Ltd', 'Rafiqul Islam', 'corporate@startech.com.bd', '+880 9678-002003', 'BCS Computer City, IDB Bhaban, Dhaka', '2026-11-14 13:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `warranties`
--

CREATE TABLE `warranties` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `asset_id` bigint(20) UNSIGNED NOT NULL,
  `provider` varchar(150) DEFAULT NULL,
  `policy_number` varchar(120) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `expiry_date` date NOT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `warranties`
--

INSERT INTO `warranties` (`id`, `asset_id`, `provider`, `policy_number`, `start_date`, `expiry_date`, `notes`) VALUES
(1, 1, 'Dell ProSupport Plus', 'DEL-PSP-88310', '2026-01-15', '2029-01-15', '3-year next business day on-site response'),
(2, 2, 'Dell ProSupport Plus', 'DEL-PSP-88311', '2026-01-15', '2026-11-25', 'Expiring within 30 days trigger testing'),
(3, 4, 'Dell ProSupport Plus', 'DEL-PSP-99402', '2026-02-10', '2029-02-10', 'Accidental damage protection included'),
(4, 6, 'AppleCare+ for Enterprise', 'APP-ENT-77210', '2026-03-01', '2029-03-01', 'Global Apple Store repair coverage');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `allocation_forms`
--
ALTER TABLE `allocation_forms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `idx_alloc_emp` (`employee_id`),
  ADD KEY `idx_alloc_status` (`status`);

--
-- Indexes for table `assets`
--
ALTER TABLE `assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `asset_tag` (`asset_tag`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `purchase_id` (`purchase_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_asset_serial` (`serial_number`),
  ADD KEY `idx_asset_status` (`status`),
  ADD KEY `idx_asset_lookup` (`branch_id`,`category_id`,`status`),
  ADD KEY `idx_assets_previous_tag` (`previous_asset_tag`);

--
-- Indexes for table `asset_assignments`
--
ALTER TABLE `asset_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `assigned_by` (`assigned_by`),
  ADD KEY `received_by` (`received_by`),
  ADD KEY `idx_assignment_active` (`asset_id`,`returned_at`),
  ADD KEY `idx_emp_assignments` (`employee_id`,`returned_at`);

--
-- Indexes for table `asset_categories`
--
ALTER TABLE `asset_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `asset_counters`
--
ALTER TABLE `asset_counters`
  ADD PRIMARY KEY (`branch_id`,`category_id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `asset_disposals`
--
ALTER TABLE `asset_disposals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `asset_id` (`asset_id`),
  ADD KEY `authorized_by` (`authorized_by`);

--
-- Indexes for table `asset_spec_values`
--
ALTER TABLE `asset_spec_values`
  ADD PRIMARY KEY (`asset_id`,`spec_def_id`),
  ADD KEY `spec_def_id` (`spec_def_id`);

--
-- Indexes for table `asset_transfers`
--
ALTER TABLE `asset_transfers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `from_branch_id` (`from_branch_id`),
  ADD KEY `to_branch_id` (`to_branch_id`),
  ADD KEY `from_employee_id` (`from_employee_id`),
  ADD KEY `to_employee_id` (`to_employee_id`),
  ADD KEY `transferred_by` (`transferred_by`);

--
-- Indexes for table `attachments`
--
ALTER TABLE `attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `uploaded_by` (`uploaded_by`),
  ADD KEY `idx_attachment_entity` (`entity_type`,`entity_id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_audit_entity` (`entity`,`entity_id`);

--
-- Indexes for table `branches`
--
ALTER TABLE `branches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cat_field` (`category_id`,`field_name`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `employee_code` (`employee_code`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `idx_emp_search` (`employee_code`,`name`,`email`);

--
-- Indexes for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `started_by` (`started_by`);

--
-- Indexes for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_session_asset` (`session_id`,`asset_id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `verified_by` (`verified_by`);

--
-- Indexes for table `maintenance_records`
--
ALTER TABLE `maintenance_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `vendor_id` (`vendor_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_maint_status` (`status`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `permission_key` (`permission_key`);

--
-- Indexes for table `purchases`
--
ALTER TABLE `purchases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `po_number` (`po_number`),
  ADD KEY `vendor_id` (`vendor_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role_id`,`permission_id`),
  ADD KEY `permission_id` (`permission_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`key`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role_id` (`role_id`);

--
-- Indexes for table `vendors`
--
ALTER TABLE `vendors`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `warranties`
--
ALTER TABLE `warranties`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `idx_warranty_expiry` (`expiry_date`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `allocation_forms`
--
ALTER TABLE `allocation_forms`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `assets`
--
ALTER TABLE `assets`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `asset_assignments`
--
ALTER TABLE `asset_assignments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `asset_categories`
--
ALTER TABLE `asset_categories`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `asset_disposals`
--
ALTER TABLE `asset_disposals`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `asset_transfers`
--
ALTER TABLE `asset_transfers`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attachments`
--
ALTER TABLE `attachments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `branches`
--
ALTER TABLE `branches`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `maintenance_records`
--
ALTER TABLE `maintenance_records`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchases`
--
ALTER TABLE `purchases`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `vendors`
--
ALTER TABLE `vendors`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `warranties`
--
ALTER TABLE `warranties`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `assets`
--
ALTER TABLE `assets`
  ADD CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `assets_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`),
  ADD CONSTRAINT `assets_ibfk_3` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `assets_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_assignments`
--
ALTER TABLE `asset_assignments`
  ADD CONSTRAINT `asset_assignments_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  ADD CONSTRAINT `asset_assignments_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
  ADD CONSTRAINT `asset_assignments_ibfk_3` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `asset_assignments_ibfk_4` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_counters`
--
ALTER TABLE `asset_counters`
  ADD CONSTRAINT `asset_counters_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `asset_counters_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`);

--
-- Constraints for table `asset_disposals`
--
ALTER TABLE `asset_disposals`
  ADD CONSTRAINT `asset_disposals_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  ADD CONSTRAINT `asset_disposals_ibfk_2` FOREIGN KEY (`authorized_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `asset_spec_values`
--
ALTER TABLE `asset_spec_values`
  ADD CONSTRAINT `asset_spec_values_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `asset_spec_values_ibfk_2` FOREIGN KEY (`spec_def_id`) REFERENCES `category_spec_definitions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `asset_transfers`
--
ALTER TABLE `asset_transfers`
  ADD CONSTRAINT `asset_transfers_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  ADD CONSTRAINT `asset_transfers_ibfk_2` FOREIGN KEY (`from_branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `asset_transfers_ibfk_3` FOREIGN KEY (`to_branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `asset_transfers_ibfk_4` FOREIGN KEY (`from_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `asset_transfers_ibfk_5` FOREIGN KEY (`to_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `asset_transfers_ibfk_6` FOREIGN KEY (`transferred_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `attachments`
--
ALTER TABLE `attachments`
  ADD CONSTRAINT `attachments_ibfk_1` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `category_spec_definitions`
--
ALTER TABLE `category_spec_definitions`
  ADD CONSTRAINT `category_spec_definitions_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `employees`
--
ALTER TABLE `employees`
  ADD CONSTRAINT `employees_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `employees_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `inventory_sessions`
--
ALTER TABLE `inventory_sessions`
  ADD CONSTRAINT `inventory_sessions_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `inventory_sessions_ibfk_2` FOREIGN KEY (`started_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `inventory_verifications`
--
ALTER TABLE `inventory_verifications`
  ADD CONSTRAINT `inventory_verifications_ibfk_1` FOREIGN KEY (`session_id`) REFERENCES `inventory_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inventory_verifications_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  ADD CONSTRAINT `inventory_verifications_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `maintenance_records`
--
ALTER TABLE `maintenance_records`
  ADD CONSTRAINT `maintenance_records_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `maintenance_records_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `maintenance_records_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `purchases`
--
ALTER TABLE `purchases`
  ADD CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `purchases_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);

--
-- Constraints for table `warranties`
--
ALTER TABLE `warranties`
  ADD CONSTRAINT `warranties_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
