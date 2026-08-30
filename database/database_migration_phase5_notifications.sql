-- ============================================================
-- Barangay Management System — Phase 5 migration
-- Adds the notifications table backing the header notification
-- bell (see includes/notifications.php). Run against an existing
-- database created from database_barangay_management_system.sql
-- (+ database_migration_phase1-4.sql).
-- ============================================================

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  -- NULL user_id = broadcast notification, visible to every user who
  -- holds `min_level` or better (lower level = higher privilege, matching
  -- includes/permissions.php). Set user_id for a notification meant for
  -- one specific account (e.g. "your certificate request was approved").
  `user_id` int(11) DEFAULT NULL,
  `min_level` tinyint(4) NOT NULL DEFAULT 5,
  `module` varchar(50) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` varchar(255) DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `icon` varchar(40) NOT NULL DEFAULT 'fa-bell',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_notif_user` (`user_id`),
  KEY `idx_notif_created` (`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-user read state for broadcast notifications (user_id IS NULL rows
-- above). A broadcast is "read" for a user once a row exists here.
CREATE TABLE `notification_reads` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`, `user_id`),
  CONSTRAINT `fk_notifread_notif` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifread_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
