-- ============================================================================
-- Migration 001 (Option A): Create Master, Fee, Payment & Log Tables
-- Safe for both live (wenextco_codenest.sql) and local (codenest.sql).
-- Leaves admins, site_settings, studio_schedules, team_members unchanged.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` varchar(64) NOT NULL,
  `description` varchar(255) NOT NULL,
  `applied_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 1. Course Types (Master: 1=Technical, 2=Graphic Design, 3=Digital & Office)
CREATE TABLE IF NOT EXISTS `course_types` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` varchar(64) NOT NULL,
  `name` varchar(100) NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_types_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 2. Course Fees / Fee Structure (Mapped to courses.id)
CREATE TABLE IF NOT EXISTS `course_fees` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` int UNSIGNED NOT NULL,
  `plan_type` enum('basic','pro') NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `fee_inr` decimal(10,2) NOT NULL,
  `plan_details` text,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_fees_plan` (`course_id`, `plan_type`),
  CONSTRAINT `fk_course_fees_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 3. Seat Orders (PayU checkout intents — slimmed down, linked to enrollments.id)
CREATE TABLE IF NOT EXISTS `seat_orders` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `txnid` varchar(40) NOT NULL,
  `payu_mihpayid` varchar(64) DEFAULT NULL,
  `payment_link_id` varchar(64) DEFAULT NULL,
  `payment_link_url` varchar(500) DEFAULT NULL,
  `seat_key` char(64) NOT NULL,
  `enrollment_id` int NOT NULL,
  `amount_inr` decimal(10,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'INR',
  `gateway_mode` enum('test','live') NOT NULL DEFAULT 'test',
  `status` enum('created','pending','paid','failed','expired','refunded') NOT NULL DEFAULT 'created',
  `needs_manual_refund` tinyint(1) NOT NULL DEFAULT '0',
  `refund_id` varchar(64) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `expires_at` datetime(3) NOT NULL,
  `paid_at` datetime(3) DEFAULT NULL,
  `refunded_at` datetime(3) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_seat_orders_txnid` (`txnid`),
  KEY `idx_seat_orders_seat_status` (`seat_key`, `status`),
  KEY `idx_seat_orders_expires` (`status`, `expires_at`),
  KEY `idx_seat_orders_mihpayid` (`payu_mihpayid`),
  KEY `idx_seat_orders_enrollment_id` (`enrollment_id`),
  CONSTRAINT `fk_seat_orders_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 4. Unified Payments Table (Single table for Enrollment / Full Fee / Monthly / Remaining / Upgrade / Refund)
CREATE TABLE IF NOT EXISTS `payments` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_no` varchar(40) DEFAULT NULL,
  `enrollment_id` int NOT NULL,
  `seat_order_id` bigint UNSIGNED DEFAULT NULL,
  `payment_type` enum('enrollment','full_fee','monthly_fee','remaining_fee','upgrade','refund') NOT NULL DEFAULT 'enrollment',
  `payment_month` enum('none','full_course','remaining_all','month_1','month_2','month_3','month_4','month_5','month_6') NOT NULL DEFAULT 'none',
  `payment_mode` enum('payu','cash','upi','bank_transfer') NOT NULL DEFAULT 'payu',
  `amount_inr` decimal(10,2) NOT NULL,
  `status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'paid',
  `txnid` varchar(40) DEFAULT NULL,
  `gateway_txn_id` varchar(80) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `recorded_by_admin_id` int DEFAULT NULL,
  `paid_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_receipt` (`receipt_no`),
  KEY `idx_payments_enrollment` (`enrollment_id`, `status`, `payment_month`),
  KEY `idx_payments_paid_at` (`paid_at`),
  KEY `idx_payments_txnid` (`txnid`),
  CONSTRAINT `fk_payments_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payments_seat_order` FOREIGN KEY (`seat_order_id`) REFERENCES `seat_orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payments_admin` FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 5. PayU & Payment Audit Logs (tracks WHO failed and WHY)
CREATE TABLE IF NOT EXISTS `payment_audit_logs` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` bigint UNSIGNED DEFAULT NULL,
  `enrollment_id` int DEFAULT NULL,
  `txnid` varchar(40) NOT NULL,
  `student_email` varchar(190) DEFAULT NULL,
  `student_phone` varchar(20) DEFAULT NULL,
  `event_type` varchar(50) NOT NULL,
  `old_status` varchar(20) DEFAULT NULL,
  `new_status` varchar(20) DEFAULT NULL,
  `gateway_status` varchar(40) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `payload_summary` text,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  KEY `idx_audit_txnid` (`txnid`),
  KEY `idx_audit_order_id` (`order_id`),
  KEY `idx_audit_enrollment` (`enrollment_id`),
  KEY `idx_audit_event` (`event_type`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_order` FOREIGN KEY (`order_id`) REFERENCES `seat_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_audit_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 6. Student Pro Profiles (mentorship & pro tools only; monthly fees live in `payments`)
CREATE TABLE IF NOT EXISTS `student_pro_profiles` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` int NOT NULL,
  `upgrade_status` enum('none','requested','approved','rejected') NOT NULL DEFAULT 'none',
  `upgrade_requested_at` datetime(3) DEFAULT NULL,
  `upgrade_approved_at` datetime(3) DEFAULT NULL,
  `upgrade_fee_collected_inr` decimal(10,2) NOT NULL DEFAULT '0.00',
  `upgrade_notes` varchar(255) DEFAULT NULL,
  `pro_tools_status` enum('pending','active') NOT NULL DEFAULT 'pending',
  `pro_tools_notes` varchar(500) DEFAULT NULL,
  `pro_tool_name` varchar(120) DEFAULT NULL,
  `pro_tool_login_url` varchar(255) DEFAULT NULL,
  `pro_tool_username` varchar(190) DEFAULT NULL,
  `pro_tool_secret` varchar(255) DEFAULT NULL,
  `batch_start_date` date DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `ats_resume_status` enum('not_submitted','in_review','approved') NOT NULL DEFAULT 'not_submitted',
  `mentor_feedback` text,
  `milestones_json` longtext,
  `nudge_dismissed_at` datetime(3) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_pro_enrollment` (`enrollment_id`),
  KEY `idx_student_pro_upgrade` (`upgrade_status`),
  CONSTRAINT `fk_student_pro_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 7. Supporting Portal & Rate Limit Tables
CREATE TABLE IF NOT EXISTS `student_notifications` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` int NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `type` enum('fee_due','fee_overdue','general') NOT NULL DEFAULT 'fee_due',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_enrollment` (`enrollment_id`, `is_read`, `id`),
  CONSTRAINT `fk_notif_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `student_profile_requests` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` int NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `previous_data_json` longtext NOT NULL,
  `requested_data_json` longtext NOT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `reviewed_by` varchar(80) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_prof_req_enrollment` (`enrollment_id`, `status`, `id`),
  CONSTRAINT `fk_prof_req_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `rate_key` varchar(80) NOT NULL,
  `hits` int UNSIGNED NOT NULL DEFAULT '1',
  `window_start` datetime NOT NULL,
  PRIMARY KEY (`rate_key`),
  KEY `idx_rate_limits_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('001', 'Option A: Create course_types, course_fees, payments, seat_orders, and audit logs');
