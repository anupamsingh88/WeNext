-- ============================================================================
-- Migration 003 (Option A): Additional Cleanup & Index Hardening
-- Ensures team_members index and clean seat_orders linkage if run on local DB.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

DROP PROCEDURE IF EXISTS `_mig_003`;
DELIMITER //
CREATE PROCEDURE `_mig_003`()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'team_members' AND INDEX_NAME = 'idx_team_active_sort'
  ) THEN
    ALTER TABLE `team_members` ADD INDEX `idx_team_active_sort` (`is_active`, `sort_order`, `id`);
  END IF;
END //
DELIMITER ;
CALL `_mig_003`();
DROP PROCEDURE IF EXISTS `_mig_003`;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('003', 'Option A: Final index hardening');
