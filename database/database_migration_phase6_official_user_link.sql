-- ============================================================
-- Barangay Management System — Phase 6 migration
-- Links barangay_officials rows to a users account, so that
-- assigning/editing a user's "Official" link in Users
-- (modules/users/index.php) automatically creates/updates the
-- matching entry on the Barangay Officials page, instead of
-- requiring a separate manual entry there.
-- Run against an existing database created from
-- database_barangay_management_system.sql (+ prior migrations).
-- ============================================================

ALTER TABLE `barangay_officials`
  ADD COLUMN `user_id` int(11) DEFAULT NULL AFTER `resident_id`,
  ADD KEY `barangay_officials_user_id` (`user_id`),
  ADD CONSTRAINT `barangay_officials_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
