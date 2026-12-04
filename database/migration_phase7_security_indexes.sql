-- ============================================================
-- Barangay Management System — Phase 7 migration (audit remediation)
-- Additive, non-destructive: adds indexes only. No columns, rows or
-- constraints are changed or removed, so it is safe on a live database.
--
-- Why: login brute-force protection and registration throttling are now
-- enforced server-side by counting recent rows in `login_activity` and
-- `audit_logs` (see includes/auth.php: loginLocked(), registrationThrottled()).
-- These indexes keep those per-request lookups fast as the tables grow.
--
-- Rollback (if ever needed):
--   ALTER TABLE `login_activity` DROP INDEX `idx_login_user_time`, DROP INDEX `idx_login_ip_time`;
--   ALTER TABLE `audit_logs` DROP INDEX `idx_audit_ip_time`;
-- ============================================================

ALTER TABLE `login_activity`
  ADD INDEX `idx_login_user_time` (`attempted_username`, `login_status`, `created_at`),
  ADD INDEX `idx_login_ip_time` (`ip_address`, `login_status`, `created_at`);

ALTER TABLE `audit_logs`
  ADD INDEX `idx_audit_ip_time` (`module`, `action`, `ip_address`, `created_at`);
