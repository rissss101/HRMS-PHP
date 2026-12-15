-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 15, 2026 at 02:21 AM
-- Server version: 8.0.40
-- PHP Version: 8.3.11

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hrms`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_reports`
--

CREATE TABLE `activity_reports` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `category` enum('MEETING','TRAINING','OUTSTATION','SUPPORT') NOT NULL,
  `activity_name` varchar(200) DEFAULT NULL,
  `activity_date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `shift_type` varchar(50) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `client_name` varchar(150) DEFAULT NULL,
  `activity_details` text,
  `document_url` varchar(255) DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','EXPIRED') DEFAULT 'PENDING',
  `amended_by_admin_id` int DEFAULT NULL,
  `amended_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `assets`
-- (See below for the actual view)
--
CREATE TABLE `assets` (
`id` int
,`user_id` int
,`model_name` varchar(255)
,`serial_number` varchar(255)
,`remark` text
,`created_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `assets_handover`
--

CREATE TABLE `assets_handover` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `model_name` varchar(255) NOT NULL,
  `serial_number` varchar(255) NOT NULL,
  `remark` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_logs`
--

CREATE TABLE `attendance_logs` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `attendance_date` date NOT NULL,
  `clock_in_time` datetime DEFAULT NULL,
  `clock_out_time` datetime DEFAULT NULL,
  `total_hours` decimal(5,2) DEFAULT '0.00',
  `work_mode` enum('OFFICE','WFH','OUTSTATION') DEFAULT 'OFFICE',
  `status` enum('PRESENT','LATE','HALF_DAY','ON_LEAVE','ACTIVITY','ABSENT','MISSED_PUNCH') DEFAULT 'PRESENT',
  `clock_in_location` varchar(255) DEFAULT NULL,
  `location_name` varchar(255) DEFAULT NULL,
  `clock_in_lat` decimal(10,7) DEFAULT NULL,
  `clock_in_lng` decimal(10,7) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `correction_requested` tinyint(1) DEFAULT '0',
  `proposed_clock_out` datetime DEFAULT NULL,
  `correction_reason` varchar(255) DEFAULT NULL,
  `last_amended_by` int DEFAULT NULL,
  `last_amended_at` timestamp NULL DEFAULT NULL,
  `amendment_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` int NOT NULL,
  `action` varchar(50) NOT NULL,
  `user_id` int DEFAULT NULL,
  `performed_by` varchar(100) NOT NULL DEFAULT 'SYSTEM',
  `details` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bank_change_requests`
--

CREATE TABLE `bank_change_requests` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `bank_name` varchar(100) NOT NULL,
  `account_number` varchar(50) NOT NULL,
  `bank_account_holder_name` varchar(150) NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `reviewed_by` int DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_remarks` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_acknowledged` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `cash_advances`
-- (See below for the actual view)
--
CREATE TABLE `cash_advances` (
`id` int
,`user_id` int
,`claim_type` enum('MILEAGE','PURCHASE','OFFICE_STATIONARY','OFFICE_FOOD','OTHERS','MEAL','ADVANCE','MC_EXPENSE','ACCOMMODATION','MEDICAL')
,`amount` decimal(10,2)
,`remarks` text
,`status` enum('DRAFT','PENDING','PENDING_SV','APPROVED','INCOMPLETE','PENDING_VERIFICATION','AWAITING_PAYOUT','COMPLETED','REJECTED','PENDING_CANCELLATION','EXPIRED')
,`proposed_date` date
,`purchase_date` date
,`receipt_url` varchar(255)
,`escalation_level` int
,`last_escalation_date` date
,`performance_penalty` tinyint(1)
,`transfer_notified` tinyint(1)
,`stage1_approved_at` timestamp
,`created_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `claims`
--

CREATE TABLE `claims` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `claim_type` enum('MILEAGE','PURCHASE','OFFICE_STATIONARY','OFFICE_FOOD','OTHERS','MEAL','ADVANCE','MC_EXPENSE','ACCOMMODATION','MEDICAL') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `receipt_url` varchar(255) DEFAULT NULL,
  `escalation_level` int NOT NULL DEFAULT '0',
  `last_escalation_date` date DEFAULT NULL,
  `performance_penalty` tinyint(1) NOT NULL DEFAULT '0',
  `transfer_notified` tinyint(1) NOT NULL DEFAULT '0',
  `purchase_date` date DEFAULT NULL,
  `proposed_date` date DEFAULT NULL,
  `status` enum('DRAFT','PENDING','PENDING_SV','APPROVED','INCOMPLETE','PENDING_VERIFICATION','AWAITING_PAYOUT','COMPLETED','REJECTED','PENDING_CANCELLATION','EXPIRED') DEFAULT 'PENDING_SV',
  `linked_leave_id` int DEFAULT NULL,
  `last_reminder_sent` datetime DEFAULT NULL,
  `remarks` text,
  `origin` varchar(255) DEFAULT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `trip_type` varchar(20) NOT NULL DEFAULT 'ONE_WAY',
  `total_distance` decimal(10,2) DEFAULT NULL,
  `trip_breakdown` text,
  `stage1_approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `last_amended_by` int DEFAULT NULL,
  `last_amended_at` timestamp NULL DEFAULT NULL,
  `amendment_reason` varchar(255) DEFAULT NULL,
  `payout_transaction_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `claim_items`
--

CREATE TABLE `claim_items` (
  `id` int NOT NULL,
  `claim_id` int NOT NULL,
  `item_category` varchar(50) DEFAULT NULL,
  `item_description` varchar(255) DEFAULT NULL,
  `item_amount` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `claim_tolls`
--

CREATE TABLE `claim_tolls` (
  `id` int NOT NULL,
  `claim_id` int NOT NULL,
  `toll_name` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int NOT NULL,
  `name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `leaves`
-- (See below for the actual view)
--
CREATE TABLE `leaves` (
`id` int
,`user_id` int
,`applicant_name` varchar(150)
,`start_date` date
,`end_date` date
,`leave_type` enum('AL','MC','EL','UL','HL','MEDICAL','UNPAID_LEAVE')
,`status` enum('PENDING','PENDING_VERIFICATION','INCOMPLETE','APPROVED','REJECTED','AUTO_CONVERTED','PENDING_CANCELLATION','EXPIRED','COMPLETED')
,`remarks` text
);

-- --------------------------------------------------------

--
-- Table structure for table `leave_balances`
--

CREATE TABLE `leave_balances` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `leave_type` enum('AL','MC','EL','UL','HL','MEDICAL','UNPAID_LEAVE') NOT NULL,
  `year` year NOT NULL,
  `total_allocated` decimal(4,1) NOT NULL,
  `total_used` decimal(4,1) DEFAULT '0.0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_balances_bak_20261204`
--

CREATE TABLE `leave_balances_bak_20261204` (
  `id` int NOT NULL DEFAULT '0',
  `user_id` int NOT NULL,
  `leave_type` enum('AL','MC','EL','UL','HL','MEDICAL','UNPAID_LEAVE') NOT NULL,
  `year` year NOT NULL,
  `total_allocated` decimal(4,1) NOT NULL,
  `total_used` decimal(4,1) DEFAULT '0.0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_balance_adjustments`
--

CREATE TABLE `leave_balance_adjustments` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `leave_type` varchar(2) NOT NULL,
  `year` year NOT NULL,
  `action` enum('ADD','DEDUCT','CORRECT') NOT NULL,
  `old_allocated` decimal(4,1) NOT NULL,
  `new_allocated` decimal(4,1) NOT NULL,
  `delta` decimal(5,1) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `adjusted_by` varchar(80) NOT NULL,
  `adjusted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_requests`
--

CREATE TABLE `leave_requests` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `leave_type` enum('AL','MC','EL','UL','HL','MEDICAL','UNPAID_LEAVE') NOT NULL DEFAULT 'AL',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `total_days` decimal(4,1) NOT NULL DEFAULT '1.0',
  `status` enum('PENDING','PENDING_VERIFICATION','INCOMPLETE','APPROVED','REJECTED','AUTO_CONVERTED','PENDING_CANCELLATION','EXPIRED','COMPLETED') DEFAULT 'PENDING',
  `remarks` text,
  `mc_slip_url` varchar(255) DEFAULT NULL,
  `is_converted_to_al` tinyint(1) DEFAULT '0',
  `approved_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `last_amended_by` int DEFAULT NULL,
  `last_amended_at` timestamp NULL DEFAULT NULL,
  `amendment_reason` varchar(255) DEFAULT NULL,
  `mc_reminder_sent` tinyint(1) DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `last_sent_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_acknowledged` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payout_transactions`
--

CREATE TABLE `payout_transactions` (
  `id` int NOT NULL,
  `staff_id` int NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `receipt_url` varchar(255) NOT NULL,
  `processed_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_documents`
--

CREATE TABLE `payroll_documents` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `document_type` varchar(50) NOT NULL,
  `period_month` varchar(50) NOT NULL DEFAULT 'Annual',
  `period_year` int NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `payslips`
-- (See below for the actual view)
--
CREATE TABLE `payslips` (
`id` int
,`user_id` int
,`document_type` varchar(50)
,`period_month` varchar(50)
,`period_year` int
,`file_path` varchar(255)
,`uploaded_at` timestamp
,`payslip_date` date
);

-- --------------------------------------------------------

--
-- Table structure for table `public_holidays`
--

CREATE TABLE `public_holidays` (
  `id` int NOT NULL,
  `holiday_date` date NOT NULL,
  `description` varchar(150) NOT NULL,
  `source` varchar(10) NOT NULL DEFAULT 'GOOGLE',
  `note` varchar(255) DEFAULT NULL,
  `is_excluded` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int NOT NULL,
  `name` varchar(50) NOT NULL,
  `role_name` varchar(50) GENERATED ALWAYS AS (`name`) VIRTUAL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `statutory_change_requests`
--

CREATE TABLE `statutory_change_requests` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `kwsp_number` varchar(30) DEFAULT NULL,
  `socso_number` varchar(30) DEFAULT NULL,
  `tax_number` varchar(30) DEFAULT NULL,
  `justification` text NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `reviewed_by` int DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_remarks` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_acknowledged` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `super_admins`
--

CREATE TABLE `super_admins` (
  `id` int NOT NULL,
  `username` varchar(80) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(150) NOT NULL DEFAULT '',
  `admin_role` varchar(50) NOT NULL DEFAULT 'App Admin',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `needs_password_reset` tinyint(1) DEFAULT '0',
  `full_name` varchar(150) NOT NULL,
  `phone_number` varchar(20) NOT NULL,
  `address` text NOT NULL,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_phone` varchar(20) DEFAULT NULL,
  `emergency_contact_relation` varchar(50) DEFAULT NULL,
  `employment_type` enum('Permanent','Contract','Intern') DEFAULT NULL,
  `intern_duration` int DEFAULT NULL COMMENT 'Months: 2,3,4,5,6 — only set when employment_type=Intern',
  `hire_date` date DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `account_number` varchar(50) DEFAULT NULL,
  `bank_account_holder_name` varchar(150) DEFAULT NULL,
  `bank_details` text,
  `kwsp_number` varchar(30) DEFAULT NULL COMMENT 'Employee Provident Fund number (optional)',
  `socso_number` varchar(30) DEFAULT NULL COMMENT 'SOCSO contribution number (optional)',
  `tax_number` varchar(30) DEFAULT NULL COMMENT 'LHDN / Income Tax Number (optional)',
  `manager_id` int DEFAULT NULL COMMENT 'Self-referencing FK: defines who approves this user requests',
  `is_onboarded` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0 = new hire pending onboarding; 1 = onboarding complete',
  `role_id` int DEFAULT NULL,
  `department_id` int DEFAULT NULL,
  `account_status` enum('ENABLED','DISABLED') DEFAULT 'DISABLED',
  `activation_code` varchar(10) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_documents`
--

CREATE TABLE `user_documents` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `document_type` varchar(50) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_reports`
--
ALTER TABLE `activity_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `amended_by_admin_id` (`amended_by_admin_id`);

--
-- Indexes for table `assets_handover`
--
ALTER TABLE `assets_handover`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_assets_user` (`user_id`);

--
-- Indexes for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_user_date` (`user_id`,`attendance_date`),
  ADD KEY `last_amended_by` (`last_amended_by`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_audit_user` (`user_id`);

--
-- Indexes for table `bank_change_requests`
--
ALTER TABLE `bank_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_bcr_user` (`user_id`),
  ADD KEY `idx_bcr_status` (`status`);

--
-- Indexes for table `claims`
--
ALTER TABLE `claims`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `linked_leave_id` (`linked_leave_id`),
  ADD KEY `fk_claims_payout_transaction` (`payout_transaction_id`);

--
-- Indexes for table `claim_items`
--
ALTER TABLE `claim_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `claim_id` (`claim_id`);

--
-- Indexes for table `claim_tolls`
--
ALTER TABLE `claim_tolls`
  ADD PRIMARY KEY (`id`),
  ADD KEY `claim_id` (`claim_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `leave_balances`
--
ALTER TABLE `leave_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_lb_user_type_year` (`user_id`,`leave_type`,`year`);

--
-- Indexes for table `leave_balance_adjustments`
--
ALTER TABLE `leave_balance_adjustments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lba_user_type_year` (`user_id`,`leave_type`,`year`);

--
-- Indexes for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_user` (`user_id`);

--
-- Indexes for table `payout_transactions`
--
ALTER TABLE `payout_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_payout_staff` (`staff_id`);

--
-- Indexes for table `payroll_documents`
--
ALTER TABLE `payroll_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payroll_doc` (`user_id`,`document_type`,`period_month`,`period_year`);

--
-- Indexes for table `public_holidays`
--
ALTER TABLE `public_holidays`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_holiday_date` (`holiday_date`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `statutory_change_requests`
--
ALTER TABLE `statutory_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_scr_user` (`user_id`),
  ADD KEY `idx_scr_status` (`status`);

--
-- Indexes for table `super_admins`
--
ALTER TABLE `super_admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_sa_username` (`username`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role_id` (`role_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `users_manager_fk` (`manager_id`);

--
-- Indexes for table `user_documents`
--
ALTER TABLE `user_documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_user_documents_user` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_reports`
--
ALTER TABLE `activity_reports`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assets_handover`
--
ALTER TABLE `assets_handover`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bank_change_requests`
--
ALTER TABLE `bank_change_requests`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `claims`
--
ALTER TABLE `claims`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `claim_items`
--
ALTER TABLE `claim_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `claim_tolls`
--
ALTER TABLE `claim_tolls`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_balances`
--
ALTER TABLE `leave_balances`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_balance_adjustments`
--
ALTER TABLE `leave_balance_adjustments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_requests`
--
ALTER TABLE `leave_requests`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payout_transactions`
--
ALTER TABLE `payout_transactions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_documents`
--
ALTER TABLE `payroll_documents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `public_holidays`
--
ALTER TABLE `public_holidays`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `statutory_change_requests`
--
ALTER TABLE `statutory_change_requests`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `super_admins`
--
ALTER TABLE `super_admins`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_documents`
--
ALTER TABLE `user_documents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Structure for view `assets`
--
DROP TABLE IF EXISTS `assets`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `assets`  AS SELECT `assets_handover`.`id` AS `id`, `assets_handover`.`user_id` AS `user_id`, `assets_handover`.`model_name` AS `model_name`, `assets_handover`.`serial_number` AS `serial_number`, `assets_handover`.`remark` AS `remark`, `assets_handover`.`created_at` AS `created_at` FROM `assets_handover` ;

-- --------------------------------------------------------

--
-- Structure for view `cash_advances`
--
DROP TABLE IF EXISTS `cash_advances`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `cash_advances`  AS SELECT `claims`.`id` AS `id`, `claims`.`user_id` AS `user_id`, `claims`.`claim_type` AS `claim_type`, `claims`.`amount` AS `amount`, `claims`.`remarks` AS `remarks`, `claims`.`status` AS `status`, `claims`.`proposed_date` AS `proposed_date`, `claims`.`purchase_date` AS `purchase_date`, `claims`.`receipt_url` AS `receipt_url`, `claims`.`escalation_level` AS `escalation_level`, `claims`.`last_escalation_date` AS `last_escalation_date`, `claims`.`performance_penalty` AS `performance_penalty`, `claims`.`transfer_notified` AS `transfer_notified`, `claims`.`stage1_approved_at` AS `stage1_approved_at`, `claims`.`created_at` AS `created_at` FROM `claims` WHERE (`claims`.`claim_type` in ('ADVANCE','CASH_ADV')) ;

-- --------------------------------------------------------

--
-- Structure for view `leaves`
--
DROP TABLE IF EXISTS `leaves`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `leaves`  AS SELECT `lr`.`id` AS `id`, `lr`.`user_id` AS `user_id`, `u`.`full_name` AS `applicant_name`, `lr`.`start_date` AS `start_date`, `lr`.`end_date` AS `end_date`, `lr`.`leave_type` AS `leave_type`, `lr`.`status` AS `status`, `lr`.`remarks` AS `remarks` FROM (`leave_requests` `lr` join `users` `u` on((`lr`.`user_id` = `u`.`id`))) ;

-- --------------------------------------------------------

--
-- Structure for view `payslips`
--
DROP TABLE IF EXISTS `payslips`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `payslips`  AS SELECT `payroll_documents`.`id` AS `id`, `payroll_documents`.`user_id` AS `user_id`, `payroll_documents`.`document_type` AS `document_type`, `payroll_documents`.`period_month` AS `period_month`, `payroll_documents`.`period_year` AS `period_year`, `payroll_documents`.`file_path` AS `file_path`, `payroll_documents`.`uploaded_at` AS `uploaded_at`, coalesce(str_to_date(concat('01-',`payroll_documents`.`period_month`,'-',`payroll_documents`.`period_year`),'%d-%M-%Y'),cast(`payroll_documents`.`uploaded_at` as date)) AS `payslip_date` FROM `payroll_documents` WHERE (upper(`payroll_documents`.`document_type`) = 'PAYSLIP') ;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_reports`
--
ALTER TABLE `activity_reports`
  ADD CONSTRAINT `activity_reports_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `activity_reports_ibfk_2` FOREIGN KEY (`amended_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `assets_handover`
--
ALTER TABLE `assets_handover`
  ADD CONSTRAINT `fk_assets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  ADD CONSTRAINT `attendance_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_logs_ibfk_2` FOREIGN KEY (`last_amended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `bank_change_requests`
--
ALTER TABLE `bank_change_requests`
  ADD CONSTRAINT `fk_bcr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `claims`
--
ALTER TABLE `claims`
  ADD CONSTRAINT `claims_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `claims_ibfk_2` FOREIGN KEY (`linked_leave_id`) REFERENCES `leave_requests` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_claims_payout_transaction` FOREIGN KEY (`payout_transaction_id`) REFERENCES `payout_transactions` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `claim_items`
--
ALTER TABLE `claim_items`
  ADD CONSTRAINT `claim_items_ibfk_1` FOREIGN KEY (`claim_id`) REFERENCES `claims` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `claim_tolls`
--
ALTER TABLE `claim_tolls`
  ADD CONSTRAINT `claim_tolls_ibfk_1` FOREIGN KEY (`claim_id`) REFERENCES `claims` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_balances`
--
ALTER TABLE `leave_balances`
  ADD CONSTRAINT `leave_balances_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD CONSTRAINT `leave_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `leave_requests_ibfk_2` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payout_transactions`
--
ALTER TABLE `payout_transactions`
  ADD CONSTRAINT `fk_payout_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payroll_documents`
--
ALTER TABLE `payroll_documents`
  ADD CONSTRAINT `fk_payroll_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `statutory_change_requests`
--
ALTER TABLE `statutory_change_requests`
  ADD CONSTRAINT `fk_scr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_manager_fk` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `user_documents`
--
ALTER TABLE `user_documents`
  ADD CONSTRAINT `fk_user_documents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
