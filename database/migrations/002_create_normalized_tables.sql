-- ============================================================================
-- Migration 002 (Option A): Clean Column Conversion & Live Data Mapping
-- Converts:
--   courses.category   -> INT UNSIGNED FK -> course_types(id)   (1, 2, 3...)
--   enrollments.course -> INT UNSIGNED FK -> courses(id)        (5, 6, 7, 9...)
--   enrollments.fee_id -> BIGINT UNSIGNED FK -> course_fees(id) (NULL = enquiry)
-- Drops redundant columns: fee_basic, fee_pro, plan_basic, plan_pro, plan_tier, plan_code
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- 1. Seed `course_types` (1=Technical, 2=Graphic Design, 3=Digital & Office)
INSERT IGNORE INTO `course_types` (`id`, `slug`, `name`, `sort_order`, `is_active`) VALUES
(1, 'technical',     'Technical & Development',      1, 1),
(2, 'graphics',      'Graphic Design & Branding',    2, 1),
(3, 'non-technical', 'Digital & Office Proficiency', 3, 1);

-- 2. Seed `course_fees` from `courses` (only if legacy fee_basic/fee_pro columns still exist)
DROP PROCEDURE IF EXISTS `_mig_opt_a`;
DELIMITER //

CREATE PROCEDURE `_mig_opt_a`()
BEGIN
  DECLARE v_has_fee_basic INT DEFAULT 0;
  DECLARE v_courses_cat_type VARCHAR(64) DEFAULT '';
  DECLARE v_enroll_course_type VARCHAR(64) DEFAULT '';
  DECLARE v_has_plan_tier INT DEFAULT 0;
  DECLARE v_has_plan_code INT DEFAULT 0;

  -- A. Seed course_fees if fee_basic exists on courses
  SELECT COUNT(*) INTO v_has_fee_basic
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'fee_basic';

  IF v_has_fee_basic > 0 THEN
    INSERT IGNORE INTO `course_fees` (`course_id`, `plan_type`, `display_name`, `fee_inr`, `plan_details`, `is_active`)
    SELECT `id`, 'basic', 'Foundation & Small Projects', CAST(`fee_basic` AS DECIMAL(10,2)), `plan_basic`, 1
    FROM `courses`;

    INSERT IGNORE INTO `course_fees` (`course_id`, `plan_type`, `display_name`, `fee_inr`, `plan_details`, `is_active`)
    SELECT `id`, 'pro', 'Pro Production + LinkedIn & Resume', CAST(`fee_pro` AS DECIMAL(10,2)), `plan_pro`, 1
    FROM `courses`;
  END IF;

  -- B. Convert courses.category (enum text -> INT UNSIGNED FK to course_types.id)
  SELECT DATA_TYPE INTO v_courses_cat_type
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'category';

  IF v_courses_cat_type <> 'int' THEN
    ALTER TABLE `courses` ADD COLUMN `_cat_id` int UNSIGNED DEFAULT NULL AFTER `slug`;
    UPDATE `courses` c
    INNER JOIN `course_types` ct ON ct.slug = CAST(c.category AS CHAR)
    SET c._cat_id = ct.id;

    ALTER TABLE `courses` DROP COLUMN `category`;
    ALTER TABLE `courses` CHANGE COLUMN `_cat_id` `category` int UNSIGNED NOT NULL;
    ALTER TABLE `courses` ADD INDEX `idx_courses_category` (`category`);
    ALTER TABLE `courses` ADD CONSTRAINT `fk_courses_category` FOREIGN KEY (`category`) REFERENCES `course_types` (`id`) ON DELETE RESTRICT;
  END IF;

  -- Add lifecycle columns on courses if missing, and drop legacy fee/plan blobs
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'is_active') THEN
    ALTER TABLE `courses` ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT '1' AFTER `featured`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'sort_order') THEN
    ALTER TABLE `courses` ADD COLUMN `sort_order` int NOT NULL DEFAULT '0' AFTER `is_active`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'deleted_at') THEN
    ALTER TABLE `courses` ADD COLUMN `deleted_at` datetime(3) DEFAULT NULL AFTER `updated_at`;
  END IF;

  IF v_has_fee_basic > 0 THEN
    ALTER TABLE `courses`
      DROP COLUMN `fee_basic`,
      DROP COLUMN `fee_pro`,
      DROP COLUMN `plan_basic`,
      DROP COLUMN `plan_pro`;
  END IF;

  -- C. Convert enrollments.course (varchar -> INT UNSIGNED FK to courses.id) & add fee_id
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'fee_id') THEN
    ALTER TABLE `enrollments` ADD COLUMN `fee_id` bigint UNSIGNED DEFAULT NULL AFTER `course`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'web_stack') THEN
    ALTER TABLE `enrollments` ADD COLUMN `web_stack` varchar(80) DEFAULT NULL AFTER `fee_id`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'profile_photo') THEN
    ALTER TABLE `enrollments` ADD COLUMN `profile_photo` varchar(255) DEFAULT NULL AFTER `resume_path`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'booking_type') THEN
    ALTER TABLE `enrollments` ADD COLUMN `booking_type` enum('enquiry','seat_lock','direct') NOT NULL DEFAULT 'enquiry' AFTER `enrollment_code`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'seat_lock_amount') THEN
    ALTER TABLE `enrollments` ADD COLUMN `seat_lock_amount` decimal(10,2) NOT NULL DEFAULT '0.00' AFTER `booking_type`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'total_fee_inr') THEN
    ALTER TABLE `enrollments` ADD COLUMN `total_fee_inr` decimal(10,2) NOT NULL DEFAULT '0.00' AFTER `seat_lock_amount`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'batch_start_date') THEN
    ALTER TABLE `enrollments` ADD COLUMN `batch_start_date` date DEFAULT NULL AFTER `total_fee_inr`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'status') THEN
    ALTER TABLE `enrollments` ADD COLUMN `status` enum('enquiry','pending_payment','seat_locked','active','completed','dropped') NOT NULL DEFAULT 'enquiry' AFTER `batch_start_date`;
  ELSE
    ALTER TABLE `enrollments` MODIFY COLUMN `status` enum('enquiry','pending_payment','seat_locked','active','completed','dropped') NOT NULL DEFAULT 'enquiry';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'updated_at') THEN
    ALTER TABLE `enrollments` ADD COLUMN `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) AFTER `created_at`;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'deleted_at') THEN
    ALTER TABLE `enrollments` ADD COLUMN `deleted_at` datetime(3) DEFAULT NULL AFTER `updated_at`;
  END IF;

  SELECT DATA_TYPE INTO v_enroll_course_type
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'course';

  IF v_enroll_course_type <> 'int' THEN
    -- Preserve web_stack before converting course string to course ID
    UPDATE `enrollments`
    SET `web_stack` = CASE
      WHEN `course` LIKE '%(MERN Stack)%' THEN 'MERN Stack'
      WHEN `course` LIKE '%(PHP & MySQL)%' THEN 'PHP & MySQL'
      ELSE `web_stack`
    END
    WHERE `web_stack` IS NULL AND (`course` LIKE '%(MERN Stack)%' OR `course` LIKE '%(PHP & MySQL)%');

    ALTER TABLE `enrollments` ADD COLUMN `_course_id` int UNSIGNED DEFAULT NULL AFTER `college`;

    UPDATE `enrollments` e
    INNER JOIN `courses` c
      ON LOWER(TRIM(e.course)) = LOWER(TRIM(c.title))
      OR (e.course LIKE 'Full Stack Web & Software Development%' AND c.slug = 'full-stack-web-development')
    SET e._course_id = c.id;

    -- Map fee_id from plan_tier / plan_code before dropping those redundant columns
    SELECT COUNT(*) INTO v_has_plan_tier FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'plan_tier';
    SELECT COUNT(*) INTO v_has_plan_code FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'plan_code';

    IF v_has_plan_tier > 0 THEN
      UPDATE `enrollments` e
      INNER JOIN `course_fees` cf
        ON cf.course_id = e._course_id
        AND cf.plan_type = (
          CASE
            WHEN COALESCE(e.plan_tier, '') LIKE '%5,000%' OR COALESCE(e.plan_tier, '') LIKE '%5000%' OR LOWER(COALESCE(e.plan_tier, '')) LIKE '%pro%' THEN 'pro'
            WHEN COALESCE(e.plan_tier, '') LIKE '%3,000%' OR COALESCE(e.plan_tier, '') LIKE '%3000%' OR LOWER(COALESCE(e.plan_tier, '')) LIKE '%foundation%' OR LOWER(COALESCE(e.plan_tier, '')) LIKE '%basic%' THEN 'basic'
            ELSE NULL
          END
        )
      SET
        e.fee_id = cf.id,
        e.total_fee_inr = CASE WHEN e.total_fee_inr = 0.00 THEN cf.fee_inr ELSE e.total_fee_inr END;
    END IF;

    -- Replace text `course` column with integer `course` FK column
    ALTER TABLE `enrollments` DROP COLUMN `course`;
    ALTER TABLE `enrollments` CHANGE COLUMN `_course_id` `course` int UNSIGNED NOT NULL;

    IF v_has_plan_tier > 0 THEN
      ALTER TABLE `enrollments` DROP COLUMN `plan_tier`;
    END IF;
    IF v_has_plan_code > 0 THEN
      ALTER TABLE `enrollments` DROP COLUMN `plan_code`;
    END IF;

    ALTER TABLE `enrollments`
      ADD INDEX `idx_enrollments_course` (`course`),
      ADD INDEX `idx_enrollments_fee` (`fee_id`),
      ADD INDEX `idx_enrollments_email` (`email`),
      ADD INDEX `idx_enrollments_phone` (`phone`),
      ADD INDEX `idx_enrollments_status_created` (`status`, `created_at`),
      ADD CONSTRAINT `fk_enrollments_course` FOREIGN KEY (`course`) REFERENCES `courses` (`id`) ON DELETE RESTRICT,
      ADD CONSTRAINT `fk_enrollments_fee` FOREIGN KEY (`fee_id`) REFERENCES `course_fees` (`id`) ON DELETE RESTRICT;
  END IF;

  -- D. Slim `seat_orders` if it already existed with duplicate student/course columns
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seat_orders' AND INDEX_NAME = 'idx_seat_orders_email') THEN
    ALTER TABLE `seat_orders` DROP INDEX `idx_seat_orders_email`;
  END IF;
END //

CREATE PROCEDURE `_mig_drop_col_if_exists`(IN p_table VARCHAR(64), IN p_col VARCHAR(64))
BEGIN
  IF EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` DROP COLUMN `', p_col, '`');
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END //

DELIMITER ;
CALL `_mig_opt_a`();
CALL `_mig_drop_col_if_exists`('seat_orders', 'course');
CALL `_mig_drop_col_if_exists`('seat_orders', 'fee_id');
CALL `_mig_drop_col_if_exists`('seat_orders', 'full_name');
CALL `_mig_drop_col_if_exists`('seat_orders', 'phone');
CALL `_mig_drop_col_if_exists`('seat_orders', 'email');
CALL `_mig_drop_col_if_exists`('seat_orders', 'Qualification');
CALL `_mig_drop_col_if_exists`('seat_orders', 'college');
CALL `_mig_drop_col_if_exists`('seat_orders', 'web_stack');
CALL `_mig_drop_col_if_exists`('seat_orders', 'plan_tier');
CALL `_mig_drop_col_if_exists`('seat_orders', 'plan_code');
CALL `_mig_drop_col_if_exists`('seat_orders', 'resume_path');
CALL `_mig_drop_col_if_exists`('seat_orders', 'current_status');
CALL `_mig_drop_col_if_exists`('seat_orders', 'Current_location');
CALL `_mig_drop_col_if_exists`('seat_orders', 'Completion_year');
CALL `_mig_drop_col_if_exists`('seat_orders', 'consent');
DROP PROCEDURE IF EXISTS `_mig_opt_a`;
DROP PROCEDURE IF EXISTS `_mig_drop_col_if_exists`;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('002', 'Option A: Convert courses.category and enrollments.course to PKs, map fee_id, drop redundant text columns');
