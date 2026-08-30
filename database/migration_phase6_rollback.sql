-- ============================================================
-- Barangay Management System — Phase 6 migration ROLLBACK
-- Reverts database_migration_phase6_official_user_link.sql
-- (drops the user_id link between barangay_officials and users).
-- ============================================================

ALTER TABLE `barangay_officials`
  DROP FOREIGN KEY `barangay_officials_user_fk`,
  DROP KEY `barangay_officials_user_id`,
  DROP COLUMN `user_id`;
