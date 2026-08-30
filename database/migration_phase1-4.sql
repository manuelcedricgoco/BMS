-- ============================================================
-- Barangay Management System — Phase 1-4 remediation migration
-- Run this against an EXISTING database created from
-- database_barangay_management_system.sql. Safe to run once;
-- re-running will error harmlessly on already-applied changes
-- (drop/re-add manually if you need idempotency for CI).
-- ============================================================

-- Phase 1 / #2: account approval workflow needs Pending + Rejected states.
ALTER TABLE `users`
  MODIFY `status` ENUM('Active','Inactive','Pending','Rejected') NOT NULL DEFAULT 'Active';

-- Phase 1 / #3: unique email at the DB layer (app-level check alone is
-- race-condition prone). MySQL allows multiple NULLs under a UNIQUE index,
-- so this does not affect users without an email on file.
ALTER TABLE `users`
  ADD UNIQUE KEY `email` (`email`);

-- Phase 3 / #14: purok numbers should be unique like every other
-- human-facing identifier in the system.
ALTER TABLE `puroks`
  ADD UNIQUE KEY `purok_number` (`purok_number`);

-- Phase 3 / #14: business permit numbers, when present, identify a real
-- government-issued permit and must not collide.
ALTER TABLE `businesses`
  ADD UNIQUE KEY `permit_number` (`permit_number`);
