-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 22, 2026 at 01:34 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `barangay_management_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `content` text NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `author_id` int(11) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `status` enum('Draft','Published','Unpublished','Expired') NOT NULL DEFAULT 'Draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assistance_records`
--

CREATE TABLE `assistance_records` (
  `id` int(11) NOT NULL,
  `assistance_number` varchar(30) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `assistance_type_id` int(11) NOT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `item_description` varchar(255) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `date_given` date DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `distributed_by` int(11) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `status` enum('Pending','Approved','Distributed','Rejected') NOT NULL DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assistance_types`
--

CREATE TABLE `assistance_types` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assistance_types`
--

INSERT INTO `assistance_types` (`id`, `name`, `description`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Financial Assistance', 'Cash assistance to residents', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(2, 'Medical Assistance', 'Assistance for medical needs', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(3, 'Food Assistance', 'Food packs and relief goods', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(4, 'Educational Assistance', 'Assistance for schooling needs', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(5, 'Disaster Relief', 'Relief assistance during disasters', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(6, 'Burial Assistance', 'Assistance for burial expenses', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(7, 'Senior Citizen Assistance', 'Assistance specific to senior citizens', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(8, 'PWD Assistance', 'Assistance specific to PWD residents', 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33');

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `module` varchar(100) NOT NULL,
  `action` varchar(60) NOT NULL,
  `record_id` int(11) DEFAULT NULL,
  `old_data` longtext DEFAULT NULL,
  `new_data` longtext DEFAULT NULL,
  `ip_address` varchar(60) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `user_id`, `module`, `action`, `record_id`, `old_data`, `new_data`, `ip_address`, `created_at`) VALUES
(1, 1, 'Auth', 'Login', 1, NULL, NULL, '::1', '2026-08-22 11:32:48');

-- --------------------------------------------------------

--
-- Table structure for table `barangay_officials`
--

CREATE TABLE `barangay_officials` (
  `id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `position` varchar(100) NOT NULL,
  `committee` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `term_start` date NOT NULL,
  `term_end` date DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `blotter_cases`
--

CREATE TABLE `blotter_cases` (
  `id` int(11) NOT NULL,
  `blotter_number` varchar(30) NOT NULL,
  `complainant_id` int(11) NOT NULL,
  `respondent_id` int(11) DEFAULT NULL,
  `incident_type` varchar(150) NOT NULL,
  `incident_location` varchar(255) DEFAULT NULL,
  `incident_date` date NOT NULL,
  `reported_date` date NOT NULL DEFAULT curdate(),
  `description` text DEFAULT NULL,
  `assigned_official_id` int(11) DEFAULT NULL,
  `case_status` enum('Open','Under Investigation','Scheduled for Hearing','Settled','Referred','Closed') NOT NULL DEFAULT 'Open',
  `remarks` text DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `blotter_hearings`
--

CREATE TABLE `blotter_hearings` (
  `id` int(11) NOT NULL,
  `blotter_case_id` int(11) NOT NULL,
  `hearing_date` date NOT NULL,
  `hearing_time` time DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `mediator` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('Scheduled','Completed','Postponed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `businesses`
--

CREATE TABLE `businesses` (
  `id` int(11) NOT NULL,
  `business_name` varchar(200) NOT NULL,
  `owner_resident_id` int(11) NOT NULL,
  `business_type` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `purok_id` int(11) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `permit_number` varchar(60) DEFAULT NULL,
  `registration_date` date DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `status` enum('Active','Expired','Revoked','Pending') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificate_requests`
--

CREATE TABLE `certificate_requests` (
  `id` int(11) NOT NULL,
  `request_number` varchar(30) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `certificate_type_id` int(11) NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `processed_by` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `released_by` int(11) DEFAULT NULL,
  `released_at` datetime DEFAULT NULL,
  `status` enum('Pending','Under Review','Approved','Ready for Pickup','Released','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificate_types`
--

CREATE TABLE `certificate_types` (
  `id` int(11) NOT NULL,
  `certificate_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `certificate_types`
--

INSERT INTO `certificate_types` (`id`, `certificate_name`, `description`, `fee`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Barangay Clearance', 'General clearance for legal/employment purposes', 50.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(2, 'Certificate of Residency', 'Proof of residency in the barangay', 30.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(3, 'Certificate of Indigency', 'For residents classified as indigent', 0.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(4, 'Certificate of Good Moral Character', 'Proof of good moral standing', 30.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(5, 'Business Clearance', 'Clearance for business permit application', 100.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(6, 'Certificate of Low Income', 'For low-income classification', 0.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(7, 'Other', 'Other certificate types', 0.00, 'Active', '2026-08-22 11:24:33', '2026-08-22 11:24:33');

-- --------------------------------------------------------

--
-- Table structure for table `disaster_records`
--

CREATE TABLE `disaster_records` (
  `id` int(11) NOT NULL,
  `disaster_number` varchar(30) NOT NULL,
  `disaster_type` varchar(100) NOT NULL,
  `affected_area` varchar(255) DEFAULT NULL,
  `affected_families` int(11) DEFAULT 0,
  `affected_residents` int(11) DEFAULT 0,
  `disaster_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Ongoing','Contained','Resolved') NOT NULL DEFAULT 'Ongoing',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `evacuation_centers`
--

CREATE TABLE `evacuation_centers` (
  `id` int(11) NOT NULL,
  `facility_id` int(11) DEFAULT NULL,
  `center_name` varchar(150) NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `maximum_capacity` int(11) NOT NULL DEFAULT 0,
  `current_occupants` int(11) NOT NULL DEFAULT 0,
  `status` enum('Open','Closed','Full') NOT NULL DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `evacuation_records`
--

CREATE TABLE `evacuation_records` (
  `id` int(11) NOT NULL,
  `evacuation_center_id` int(11) NOT NULL,
  `household_id` int(11) NOT NULL,
  `disaster_id` int(11) DEFAULT NULL,
  `date_entered` datetime NOT NULL DEFAULT current_timestamp(),
  `date_left` datetime DEFAULT NULL,
  `family_members_count` int(11) NOT NULL DEFAULT 1,
  `status` enum('Active','Left') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `id` int(11) NOT NULL,
  `event_code` varchar(30) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `venue` varchar(200) DEFAULT NULL,
  `event_date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `organizer_id` int(11) DEFAULT NULL,
  `maximum_participants` int(11) DEFAULT NULL,
  `poster_image` varchar(255) DEFAULT NULL,
  `status` enum('Upcoming','Ongoing','Completed','Cancelled','Archived') NOT NULL DEFAULT 'Upcoming',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `facilities`
--

CREATE TABLE `facilities` (
  `id` int(11) NOT NULL,
  `facility_name` varchar(150) NOT NULL,
  `facility_type` varchar(100) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `capacity` int(11) DEFAULT NULL,
  `status` enum('Active','Under Maintenance','Inactive') NOT NULL DEFAULT 'Active',
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `households`
--

CREATE TABLE `households` (
  `id` int(11) NOT NULL,
  `household_number` varchar(30) NOT NULL,
  `purok_id` int(11) NOT NULL,
  `house_number` varchar(50) DEFAULT NULL,
  `street` varchar(150) DEFAULT NULL,
  `household_head_id` int(11) DEFAULT NULL,
  `ownership_status` enum('Owned','Rented','Shared','Caretaker','Other') DEFAULT 'Owned',
  `house_type` enum('Concrete','Semi-Concrete','Wood','Mixed','Other') DEFAULT 'Concrete',
  `status` enum('Active','Archived') NOT NULL DEFAULT 'Active',
  `archived_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `incident_attachments`
--

CREATE TABLE `incident_attachments` (
  `id` int(11) NOT NULL,
  `incident_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_type` varchar(60) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `incident_reports`
--

CREATE TABLE `incident_reports` (
  `id` int(11) NOT NULL,
  `incident_number` varchar(30) NOT NULL,
  `reporter_id` int(11) DEFAULT NULL,
  `incident_type` varchar(150) NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `incident_date` date NOT NULL,
  `incident_time` time DEFAULT NULL,
  `description` text DEFAULT NULL,
  `assigned_user_id` int(11) DEFAULT NULL,
  `status` enum('Reported','Ongoing','Resolved','Closed') NOT NULL DEFAULT 'Reported',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_activity`
--

CREATE TABLE `login_activity` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `attempted_username` varchar(60) DEFAULT NULL,
  `login_time` datetime DEFAULT NULL,
  `logout_time` datetime DEFAULT NULL,
  `ip_address` varchar(60) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `browser` varchar(100) DEFAULT NULL,
  `device` varchar(100) DEFAULT NULL,
  `login_status` enum('Successful Login','Failed Login','Logout') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_activity`
--

INSERT INTO `login_activity` (`id`, `user_id`, `attempted_username`, `login_time`, `logout_time`, `ip_address`, `user_agent`, `browser`, `device`, `login_status`, `created_at`) VALUES
(1, 1, 'admin', '2026-08-22 13:32:48', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', 'Chrome', 'Desktop', 'Successful Login', '2026-08-22 11:32:48');

-- --------------------------------------------------------

--
-- Table structure for table `puroks`
--

CREATE TABLE `puroks` (
  `id` int(11) NOT NULL,
  `purok_number` varchar(20) NOT NULL,
  `purok_name` varchar(100) NOT NULL,
  `purok_leader` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Active','Archived') NOT NULL DEFAULT 'Active',
  `archived_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `puroks`
--

INSERT INTO `puroks` (`id`, `purok_number`, `purok_name`, `purok_leader`, `contact_number`, `description`, `status`, `archived_at`, `created_at`, `updated_at`) VALUES
(1, '1', 'Purok 1 - Rizal', 'Juan Dela Cruz', NULL, NULL, 'Active', NULL, '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(2, '2', 'Purok 2 - Bonifacio', 'Maria Santos', NULL, NULL, 'Active', NULL, '2026-08-22 11:24:33', '2026-08-22 11:24:33'),
(3, '3', 'Purok 3 - Mabini', 'Pedro Reyes', NULL, NULL, 'Active', NULL, '2026-08-22 11:24:33', '2026-08-22 11:24:33');

-- --------------------------------------------------------

--
-- Table structure for table `residents`
--

CREATE TABLE `residents` (
  `id` int(11) NOT NULL,
  `resident_code` varchar(30) NOT NULL,
  `household_id` int(11) DEFAULT NULL,
  `purok_id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `gender` enum('Male','Female') NOT NULL,
  `birth_date` date NOT NULL,
  `civil_status` enum('Single','Married','Widowed','Separated','Divorced') DEFAULT 'Single',
  `nationality` varchar(60) DEFAULT 'Filipino',
  `religion` varchar(60) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `educational_attainment` varchar(100) DEFAULT NULL,
  `mobile_number` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `voter_status` enum('Registered','Not Registered') DEFAULT 'Not Registered',
  `senior_citizen_status` tinyint(1) NOT NULL DEFAULT 0,
  `pwd_status` tinyint(1) NOT NULL DEFAULT 0,
  `solo_parent_status` tinyint(1) NOT NULL DEFAULT 0,
  `four_ps_status` tinyint(1) NOT NULL DEFAULT 0,
  `resident_status` enum('Active','Archived','Deceased','Moved Out') NOT NULL DEFAULT 'Active',
  `date_registered` date NOT NULL DEFAULT curdate(),
  `archived_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `role_name` varchar(60) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `level` tinyint(4) NOT NULL DEFAULT 5 COMMENT 'lower number = higher privilege',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `role_name`, `description`, `level`, `created_at`) VALUES
(1, 'Super Admin', 'Full system access', 1, '2026-08-22 11:24:33'),
(2, 'Barangay Administrator', 'Manages daily operations', 2, '2026-08-22 11:24:33'),
(3, 'Secretary', 'Handles records and certificates', 3, '2026-08-22 11:24:33'),
(4, 'Treasurer', 'Handles financial records', 3, '2026-08-22 11:24:33'),
(5, 'Kagawad', 'Barangay council member', 4, '2026-08-22 11:24:33'),
(6, 'Barangay Tanod', 'Peace and order officer', 4, '2026-08-22 11:24:33'),
(7, 'Staff', 'General staff access', 5, '2026-08-22 11:24:33');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `barangay_name` varchar(150) NOT NULL DEFAULT 'Barangay',
  `barangay_logo` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `municipality_city` varchar(100) DEFAULT NULL,
  `province` varchar(100) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `barangay_captain_name` varchar(150) DEFAULT NULL,
  `system_name` varchar(150) NOT NULL DEFAULT 'Barangay Management Information System',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `barangay_name`, `barangay_logo`, `address`, `municipality_city`, `province`, `contact_number`, `email`, `barangay_captain_name`, `system_name`, `updated_at`) VALUES
(1, 'Barangay Sample', NULL, 'Purok 1, Barangay Sample', 'Sample City', 'Sample Province', '0912-345-6789', 'barangay@sample.gov.ph', 'Hon. Juan Dela Cruz', 'Barangay Management Information System', '2026-08-22 11:24:33');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `username` varchar(60) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role_id` int(11) NOT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive','Pending','Rejected') NOT NULL DEFAULT 'Active',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password`, `role_id`, `profile_image`, `status`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 'System Administrator', 'admin', 'admin@barangay.gov.ph', '$2b$10$AqB.VOTqYicnTH/bpR6JaeXPR7oh15eU.KhbPU6/sfphe5/TZHPbG', 1, NULL, 'Active', '2026-08-22 19:32:48', '2026-08-22 11:24:33', '2026-08-22 11:32:48');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_announce_author` (`author_id`);

--
-- Indexes for table `assistance_records`
--
ALTER TABLE `assistance_records`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `assistance_number` (`assistance_number`),
  ADD KEY `fk_assist_resident` (`resident_id`),
  ADD KEY `fk_assist_type` (`assistance_type_id`),
  ADD KEY `fk_assist_approved` (`approved_by`),
  ADD KEY `fk_assist_distributed` (`distributed_by`);

--
-- Indexes for table `assistance_types`
--
ALTER TABLE `assistance_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_audit_user` (`user_id`),
  ADD KEY `idx_audit_module` (`module`),
  ADD KEY `idx_audit_action` (`action`);

--
-- Indexes for table `barangay_officials`
--
ALTER TABLE `barangay_officials`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_officials_resident` (`resident_id`);

--
-- Indexes for table `blotter_cases`
--
ALTER TABLE `blotter_cases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `blotter_number` (`blotter_number`),
  ADD KEY `fk_blotter_complainant` (`complainant_id`),
  ADD KEY `fk_blotter_respondent` (`respondent_id`),
  ADD KEY `fk_blotter_official` (`assigned_official_id`),
  ADD KEY `idx_blotter_status` (`case_status`);

--
-- Indexes for table `blotter_hearings`
--
ALTER TABLE `blotter_hearings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_hearing_case` (`blotter_case_id`);

--
-- Indexes for table `businesses`
--
ALTER TABLE `businesses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_business_owner` (`owner_resident_id`),
  ADD KEY `fk_business_purok` (`purok_id`),
  ADD UNIQUE KEY `permit_number` (`permit_number`);

--
-- Indexes for table `certificate_requests`
--
ALTER TABLE `certificate_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_number` (`request_number`),
  ADD KEY `fk_certreq_resident` (`resident_id`),
  ADD KEY `fk_certreq_type` (`certificate_type_id`),
  ADD KEY `fk_certreq_processed` (`processed_by`),
  ADD KEY `fk_certreq_approved` (`approved_by`),
  ADD KEY `fk_certreq_released` (`released_by`),
  ADD KEY `idx_certreq_status` (`status`);

--
-- Indexes for table `certificate_types`
--
ALTER TABLE `certificate_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `certificate_name` (`certificate_name`);

--
-- Indexes for table `disaster_records`
--
ALTER TABLE `disaster_records`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `disaster_number` (`disaster_number`);

--
-- Indexes for table `evacuation_centers`
--
ALTER TABLE `evacuation_centers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_evaccenter_facility` (`facility_id`);

--
-- Indexes for table `evacuation_records`
--
ALTER TABLE `evacuation_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_evacrec_center` (`evacuation_center_id`),
  ADD KEY `fk_evacrec_household` (`household_id`),
  ADD KEY `fk_evacrec_disaster` (`disaster_id`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `event_code` (`event_code`),
  ADD KEY `fk_event_organizer` (`organizer_id`);

--
-- Indexes for table `facilities`
--
ALTER TABLE `facilities`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `households`
--
ALTER TABLE `households`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `household_number` (`household_number`),
  ADD KEY `idx_household_purok` (`purok_id`),
  ADD KEY `fk_households_head` (`household_head_id`);

--
-- Indexes for table `incident_attachments`
--
ALTER TABLE `incident_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_attach_incident` (`incident_id`),
  ADD KEY `fk_attach_user` (`uploaded_by`);

--
-- Indexes for table `incident_reports`
--
ALTER TABLE `incident_reports`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `incident_number` (`incident_number`),
  ADD KEY `fk_incident_reporter` (`reporter_id`),
  ADD KEY `fk_incident_assigned` (`assigned_user_id`),
  ADD KEY `idx_incident_type` (`incident_type`),
  ADD KEY `idx_incident_status` (`status`);

--
-- Indexes for table `login_activity`
--
ALTER TABLE `login_activity`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_login_user` (`user_id`);

--
-- Indexes for table `puroks`
--
ALTER TABLE `puroks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `purok_number` (`purok_number`);

--
-- Indexes for table `residents`
--
ALTER TABLE `residents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `resident_code` (`resident_code`),
  ADD KEY `idx_resident_code` (`resident_code`),
  ADD KEY `idx_resident_first_name` (`first_name`),
  ADD KEY `idx_resident_last_name` (`last_name`),
  ADD KEY `idx_resident_purok` (`purok_id`),
  ADD KEY `idx_resident_household` (`household_id`),
  ADD KEY `idx_resident_status` (`resident_status`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `role_name` (`role_name`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `fk_users_role` (`role_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assistance_records`
--
ALTER TABLE `assistance_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assistance_types`
--
ALTER TABLE `assistance_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `barangay_officials`
--
ALTER TABLE `barangay_officials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `blotter_cases`
--
ALTER TABLE `blotter_cases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `blotter_hearings`
--
ALTER TABLE `blotter_hearings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `businesses`
--
ALTER TABLE `businesses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `certificate_requests`
--
ALTER TABLE `certificate_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `certificate_types`
--
ALTER TABLE `certificate_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `disaster_records`
--
ALTER TABLE `disaster_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `evacuation_centers`
--
ALTER TABLE `evacuation_centers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `evacuation_records`
--
ALTER TABLE `evacuation_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `facilities`
--
ALTER TABLE `facilities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `households`
--
ALTER TABLE `households`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `incident_attachments`
--
ALTER TABLE `incident_attachments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `incident_reports`
--
ALTER TABLE `incident_reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_activity`
--
ALTER TABLE `login_activity`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `puroks`
--
ALTER TABLE `puroks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `residents`
--
ALTER TABLE `residents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `fk_announce_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `assistance_records`
--
ALTER TABLE `assistance_records`
  ADD CONSTRAINT `fk_assist_approved` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_assist_distributed` FOREIGN KEY (`distributed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_assist_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`),
  ADD CONSTRAINT `fk_assist_type` FOREIGN KEY (`assistance_type_id`) REFERENCES `assistance_types` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `barangay_officials`
--
ALTER TABLE `barangay_officials`
  ADD CONSTRAINT `fk_officials_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`);

--
-- Constraints for table `blotter_cases`
--
ALTER TABLE `blotter_cases`
  ADD CONSTRAINT `fk_blotter_complainant` FOREIGN KEY (`complainant_id`) REFERENCES `residents` (`id`),
  ADD CONSTRAINT `fk_blotter_official` FOREIGN KEY (`assigned_official_id`) REFERENCES `barangay_officials` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_blotter_respondent` FOREIGN KEY (`respondent_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `blotter_hearings`
--
ALTER TABLE `blotter_hearings`
  ADD CONSTRAINT `fk_hearing_case` FOREIGN KEY (`blotter_case_id`) REFERENCES `blotter_cases` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `businesses`
--
ALTER TABLE `businesses`
  ADD CONSTRAINT `fk_business_owner` FOREIGN KEY (`owner_resident_id`) REFERENCES `residents` (`id`),
  ADD CONSTRAINT `fk_business_purok` FOREIGN KEY (`purok_id`) REFERENCES `puroks` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `certificate_requests`
--
ALTER TABLE `certificate_requests`
  ADD CONSTRAINT `fk_certreq_approved` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_certreq_processed` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_certreq_released` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_certreq_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`),
  ADD CONSTRAINT `fk_certreq_type` FOREIGN KEY (`certificate_type_id`) REFERENCES `certificate_types` (`id`);

--
-- Constraints for table `evacuation_centers`
--
ALTER TABLE `evacuation_centers`
  ADD CONSTRAINT `fk_evaccenter_facility` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `evacuation_records`
--
ALTER TABLE `evacuation_records`
  ADD CONSTRAINT `fk_evacrec_center` FOREIGN KEY (`evacuation_center_id`) REFERENCES `evacuation_centers` (`id`),
  ADD CONSTRAINT `fk_evacrec_disaster` FOREIGN KEY (`disaster_id`) REFERENCES `disaster_records` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_evacrec_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`);

--
-- Constraints for table `events`
--
ALTER TABLE `events`
  ADD CONSTRAINT `fk_event_organizer` FOREIGN KEY (`organizer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `households`
--
ALTER TABLE `households`
  ADD CONSTRAINT `fk_households_head` FOREIGN KEY (`household_head_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_households_purok` FOREIGN KEY (`purok_id`) REFERENCES `puroks` (`id`);

--
-- Constraints for table `incident_attachments`
--
ALTER TABLE `incident_attachments`
  ADD CONSTRAINT `fk_attach_incident` FOREIGN KEY (`incident_id`) REFERENCES `incident_reports` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_attach_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `incident_reports`
--
ALTER TABLE `incident_reports`
  ADD CONSTRAINT `fk_incident_assigned` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_incident_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `login_activity`
--
ALTER TABLE `login_activity`
  ADD CONSTRAINT `fk_login_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `residents`
--
ALTER TABLE `residents`
  ADD CONSTRAINT `fk_residents_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_residents_purok` FOREIGN KEY (`purok_id`) REFERENCES `puroks` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
