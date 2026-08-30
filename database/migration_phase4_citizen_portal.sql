-- ============================================================
-- Barangay Management System — Phase 4 migration
-- Citizen Portal + Online Certificate Workflow
--
-- Safe/additive only:
--  - one new role row (existing `roles` table, no schema change)
--  - one new nullable, uniquely-keyed column on `users` linking a
--    citizen account to exactly one resident record
--  - two new nullable columns on `certificate_requests` to track
--    portal submissions and an optional supporting document
-- No existing columns are altered or dropped; all existing rows
-- keep working unchanged (resident_id/submitted_via/attachment_path
-- default to NULL/'Staff' for every pre-existing user/request).
-- ============================================================

-- 1. Citizen role — lowest privilege level in the system (6), one
--    step below the existing "Staff" (5). Every permission check in
--    includes/permissions.php already requires level <= 5 for every
--    key, so a level-6 account is automatically excluded from all
--    administrative permissions with zero changes to that file.
INSERT INTO `roles` (`role_name`, `description`, `level`)
SELECT 'Citizen', 'Citizen portal account linked to a resident record', 6
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'Citizen');

-- 2. Link a `users` row to the `residents` row it represents.
--    NULL for every staff account (unaffected). UNIQUE so a resident
--    can only ever be linked to one account at a time — prevents a
--    second citizen registration from silently taking over another
--    person's resident record.
ALTER TABLE `users`
  ADD COLUMN `resident_id` INT(11) NULL DEFAULT NULL AFTER `role_id`,
  ADD UNIQUE KEY `uniq_users_resident` (`resident_id`),
  ADD CONSTRAINT `fk_users_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL;

-- 3. Track how a certificate request was submitted and let a citizen
--    attach a supporting document, reusing the existing secure upload
--    pipeline (includes/uploads.php) — no new upload path introduced.
ALTER TABLE `certificate_requests`
  ADD COLUMN `submitted_via` ENUM('Staff','Citizen Portal') NOT NULL DEFAULT 'Staff' AFTER `certificate_type_id`,
  ADD COLUMN `attachment_path` VARCHAR(255) NULL DEFAULT NULL AFTER `purpose`;
