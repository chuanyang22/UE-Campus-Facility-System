-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 05, 2026 at 03:25 PM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.3.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `campus_facility_db`
--
CREATE DATABASE IF NOT EXISTS `campus_facility_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `campus_facility_db`;

-- --------------------------------------------------------

--
-- Table structure for table `booking`
--

DROP TABLE IF EXISTS `booking`;
CREATE TABLE `booking` (
  `BookingID` varchar(10) NOT NULL,
  `UserID` varchar(10) NOT NULL,
  `FacilityID` varchar(10) NOT NULL,
  `BookingDate` date NOT NULL,
  `StartTime` time NOT NULL,
  `EndTime` time NOT NULL,
  `Purpose` varchar(200) NOT NULL,
  `BookingStatus` enum('Confirmed','Checked-In','Cancelled','No-Show','Completed') DEFAULT 'Confirmed',
  `PartySize` int(11) DEFAULT 1,
  `CheckInTime` datetime DEFAULT NULL,
  `CheckOutTime` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `booking`
--

INSERT INTO `booking` (`BookingID`, `UserID`, `FacilityID`, `BookingDate`, `StartTime`, `EndTime`, `Purpose`, `BookingStatus`) VALUES
('BK-3001', 'S001001', 'FAC-01', '2026-11-05', '10:00:00', '12:00:00', 'Mini Project Group Discussion', 'Completed'),
('BK-3002', 'S001002', 'FAC-03', '2026-11-05', '14:00:00', '16:00:00', 'Weekly Badminton Practice', 'Confirmed'),
('BK-3003', 'S001002', 'FAC-02', '2026-11-05', '16:00:00', '18:00:00', 'Evening Study Group', 'Confirmed');

-- --------------------------------------------------------

--
-- Table structure for table `equipment`
--

DROP TABLE IF EXISTS `equipment`;
CREATE TABLE `equipment` (
  `EquipmentID` varchar(10) NOT NULL,
  `BookingID` varchar(10) NOT NULL,
  `ItemName` varchar(120) NOT NULL,
  `Category` varchar(60) NOT NULL,
  `BorrowedQty` int(11) NOT NULL DEFAULT 1,
  `BorrowStatus` enum('Borrowed','Returned','Damaged','Lost') DEFAULT 'Borrowed',
  `ConditionOnReturn` varchar(100) DEFAULT 'Good'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `equipment`
--

INSERT INTO `equipment` (`EquipmentID`, `BookingID`, `ItemName`, `Category`, `BorrowedQty`, `BorrowStatus`, `ConditionOnReturn`) VALUES
('EQ-4001', 'BK-3001', 'Type-C to HDMI Converter', 'AV Accessories', 1, 'Returned', 'Good'),
('EQ-4002', 'BK-3001', 'Whiteboard Marker Set (4 colors)', 'Stationery', 1, 'Returned', 'Good'),
('EQ-4003', 'BK-3002', 'Badminton Racket', 'Sports Gear', 2, 'Borrowed', 'Pending Return');

-- --------------------------------------------------------

--
-- Table structure for table `facility`
--

DROP TABLE IF EXISTS `facility`;
CREATE TABLE `facility` (
  `FacilityID` varchar(10) NOT NULL,
  `FacilityName` varchar(100) NOT NULL,
  `Category` enum('Sports','Academic') NOT NULL,
  `LocationBlock` varchar(50) NOT NULL,
  `Capacity` int(11) NOT NULL,
  `AvailabilityStatus` enum('Available','Under Maintenance','Closed') DEFAULT 'Available',
  `HasAircond` tinyint(1) NOT NULL DEFAULT 1,
  `OperatingHours` varchar(50) NOT NULL DEFAULT '08:00 - 21:00',
  `FloorZone` varchar(100) DEFAULT NULL,
  `Description` text DEFAULT NULL,
  `RulesGuidelines` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `facility`
--

INSERT INTO `facility` (`FacilityID`, `FacilityName`, `Category`, `LocationBlock`, `Capacity`, `AvailabilityStatus`, `HasAircond`) VALUES
('FAC-01', 'Discussion Room 3', 'Academic', 'Library', 6, 'Available', 1),
('FAC-02', 'Badminton Court 2', 'Sports', 'Sports Complex', 6, 'Available', 1),
('FAC-03', 'Badminton Court 1', 'Sports', 'Sports Complex', 6, 'Available', 1),
('FAC-04', 'Discussion Room 1', 'Academic', 'Library', 4, 'Available', 1),
('FAC-05', 'Futsal Pitch 1', 'Sports', 'Outdoor Sports Zone', 10, 'Available', 1),
('FAC-07', 'Computer Lab 1', 'Academic', 'Block D, Level 3', 30, 'Available', 1),
('FAC-08', 'Discussion Room 2', 'Academic', 'Library', 6, 'Available', 1),
('FAC-09', 'Computer Lab 2', 'Academic', 'Block D, Level 3', 30, 'Available', 1),
('FAC-10', 'Futsal Pitch 2', 'Sports', 'Outdoor Sports Zone', 10, 'Available', 1),
('FAC-11', 'Tennis Court 1', 'Sports', 'Outdoor Sports Zone', 4, 'Available', 1),
('FAC-12', 'Tennis Court 2', 'Sports', 'Outdoor Sports Zone', 4, 'Available', 1),
('FAC-13', 'Pickleball Court 1', 'Sports', 'Sports Complex', 4, 'Available', 1),
('FAC-14', 'Pickleball Court 2', 'Sports', 'Sports Complex', 4, 'Available', 1),
('FAC-15', 'Basketball Court 1', 'Sports', 'Outdoor Sports Zone', 10, 'Available', 1),
('FAC-16', 'Basketball Court 2', 'Sports', 'Outdoor Sports Zone', 10, 'Available', 1),
('FAC-17', 'Campus Gym', 'Sports', 'Sports Complex', 30, 'Available', 1);

-- --------------------------------------------------------

--
-- Table structure for table `feedback`
--

DROP TABLE IF EXISTS `feedback`;
CREATE TABLE `feedback` (
  `FeedbackID` varchar(10) NOT NULL,
  `BookingID` varchar(10) NOT NULL,
  `CleanlinessRating` decimal(2,1) NOT NULL CHECK (`CleanlinessRating` between 1.0 and 5.0),
  `ConditionRating` decimal(2,1) NOT NULL CHECK (`ConditionRating` between 1.0 and 5.0),
  `OverallScore` decimal(2,1) NOT NULL,
  `UserComments` text DEFAULT NULL,
  `AdminRemarks` varchar(300) DEFAULT NULL,
  `RepliedByUserID` varchar(10) DEFAULT NULL,
  `SubmissionDate` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `feedback`
--

INSERT INTO `feedback` (`FeedbackID`, `BookingID`, `CleanlinessRating`, `ConditionRating`, `OverallScore`, `UserComments`, `AdminRemarks`, `SubmissionDate`) VALUES
('FB-6001', 'BK-3001', 5, 4, 4.5, 'Room was very clean and quiet. Projector HDMI port flickered occasionally.', 'Reported to maintenance under ticket MT-5002. Thank you!', '2026-11-05 16:40:24');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance`
--

DROP TABLE IF EXISTS `maintenance`;
CREATE TABLE `maintenance` (
  `MaintenanceID` varchar(10) NOT NULL,
  `FacilityID` varchar(10) NOT NULL,
  `ReportedByUserID` varchar(10) NOT NULL,
  `IssueTitle` varchar(100) NOT NULL,
  `IssueDescription` text NOT NULL,
  `DefectCategory` varchar(100) DEFAULT 'General',
  `UrgencyLevel` enum('Low','Medium','High','Critical') NOT NULL,
  `AssignedTechnician` varchar(100) DEFAULT 'Encik Hafiz Rahman',
  `ScheduledDate` date NOT NULL,
  `ResolutionDate` date DEFAULT NULL,
  `MaintenanceStatus` enum('Pending','In-Progress','Completed','Archived') DEFAULT 'Pending',
  `LockdownStatus` varchar(50) DEFAULT 'None',
  `TechnicianResolutionNotes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `maintenance`
--

INSERT INTO `maintenance` (`MaintenanceID`, `FacilityID`, `ReportedByUserID`, `IssueTitle`, `IssueDescription`, `UrgencyLevel`, `ScheduledDate`, `ResolutionDate`, `MaintenanceStatus`) VALUES
('MT-5001', 'FAC-04', 'A0012', 'Damaged Net Post', 'Badminton net post fastener is loose and sagging in the middle.', 'High', '2026-11-05', NULL, 'In-Progress'),
('MT-5002', 'FAC-01', 'S001001', 'HDMI Display Flickering', 'The wall projector HDMI cable cuts out intermittently.', 'Medium', '2026-11-05', '2026-11-05', 'Completed');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
CREATE TABLE `user` (
  `UserID` varchar(10) NOT NULL,
  `FullName` varchar(100) NOT NULL,
  `CampusEmail` varchar(100) NOT NULL,
  `PhoneNo` varchar(15) NOT NULL,
  `UserRole` enum('Student','Admin','Technician') NOT NULL,
  `AccountStatus` enum('Active','Suspended','Inactive') DEFAULT 'Active',
  `BookingBanUntil` datetime DEFAULT NULL,
  `StrikeResetAt` datetime DEFAULT NULL,
  `AvatarPath` varchar(255) DEFAULT NULL,
  `DateOfBirth` date DEFAULT NULL,
  `Gender` varchar(20) DEFAULT NULL,
  `PasswordHash` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`UserID`, `FullName`, `CampusEmail`, `PhoneNo`, `UserRole`, `AccountStatus`, `PasswordHash`) VALUES
('S240112', 'Shivendra (Student)', 's-s240112@student.campus.edu', '012-3456789', 'Student', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee'),
('A0012', 'Facility Administrator', 'fa-a0012@admin.campus.edu', '019-9988770', 'Admin', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee'),
('S001001', 'Alex Tan', 'at-s001001@student.campus.edu', '012-3456789', 'Student', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee'),
('S001002', 'Sarah Lee', 'sl-s001002@student.campus.edu', '013-8899776', 'Student', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee'),
('T0001', 'Encik Hafiz Rahman', 'ehr-t0001@tech.campus.edu', '012-7788990', 'Technician', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee'),
('S240113', 'Tie Sing Wee', 'tsw-s240113@student.campus.edu', '012-8877665', 'Student', 'Active', '$2y$10$u.NV4QjZL9f6rYpx.xaVqu9.XRif5o8yxa93iZtXlk.W5fEGOGpee');

--
-- Table structure for table `equipment_catalog`
--

DROP TABLE IF EXISTS `equipment_catalog`;
CREATE TABLE `equipment_catalog` (
  `CatalogID` int(11) NOT NULL AUTO_INCREMENT,
  `ItemName` varchar(120) NOT NULL,
  `Category` varchar(60) NOT NULL,
  `TotalStock` int(11) NOT NULL DEFAULT 10,
  `UnitLabel` varchar(30) NOT NULL DEFAULT 'units',
  `SuitableFor` varchar(30) NOT NULL DEFAULT 'All',
  `Description` text DEFAULT NULL,
  PRIMARY KEY (`CatalogID`),
  UNIQUE KEY `ItemName` (`ItemName`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

INSERT INTO `equipment_catalog` (`ItemName`, `Category`, `TotalStock`, `UnitLabel`, `SuitableFor`, `Description`) VALUES
('Badminton Racket', 'Sports Gear', 24, 'rackets', 'Sports', 'Tournament-grade graphite badminton racket with protective cover.'),
('Badminton Shuttlecock Tube (6 pcs)', 'Sports Gear', 20, 'tubes', 'Sports', 'Nylon durable training shuttlecocks suitable for indoor sports halls.'),
('Futsal Training Ball (Size 4)', 'Sports Gear', 8, 'balls', 'Sports', 'Low-bounce synthetic leather futsal ball for outdoor/indoor court games.'),
('Volleyball Official (Size 5)', 'Sports Gear', 6, 'balls', 'Sports', 'Soft-touch cushioned volleyball suitable for multi-purpose hall play.'),
('Type-C to HDMI Converter', 'AV Accessories', 15, 'units', 'Academic', 'Plug-and-play USB-C to 4K HDMI adapter for Mac, Windows, and iPad presentation.'),
('Wireless Presentation Clicker', 'AV Accessories', 10, 'units', 'Academic', '2.4GHz wireless slide presenter with red laser pointer and USB receiver dongle.'),
('HDMI 2.0 Ultra-HD Cable (3m)', 'AV Accessories', 14, 'cables', 'Academic', 'High-speed braided HDMI cable for connecting laptops to wall projector plates.'),
('Wireless Lapel Microphone Set', 'AV Accessories', 4, 'sets', 'Academic', 'Rechargeable wireless lavalier mic with receiver for lecture rooms and presentations.'),
('Whiteboard Marker Set (4 colors)', 'Stationery', 25, 'sets', 'Academic', 'Low-odor dry erase markers in Black, Blue, Red and Green with bullet tips.'),
('Magnetic Whiteboard Duster', 'Stationery', 18, 'pieces', 'Academic', 'Ergonomic felt magnetic whiteboard eraser with marker holder slot.'),
('Flipchart Paper Pad & Stand', 'Stationery', 6, 'sets', 'Academic', '50-sheet plain easel paper pad on portable tripod stand for group brainstorming.');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` varchar(10) NOT NULL,
  `TokenHash` varchar(64) NOT NULL,
  `ExpiresAt` datetime NOT NULL,
  `CreatedAt` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_pw_reset_user` (`UserID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_otps`
--

DROP TABLE IF EXISTS `login_otps`;
CREATE TABLE `login_otps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` varchar(10) NOT NULL,
  `OtpHash` varchar(64) NOT NULL,
  `Attempts` int(11) NOT NULL DEFAULT 0,
  `ExpiresAt` datetime NOT NULL,
  `CreatedAt` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_login_otp_user` (`UserID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `booking`
--
ALTER TABLE `booking`
  ADD PRIMARY KEY (`BookingID`),
  ADD KEY `fk_booking_user` (`UserID`),
  ADD KEY `fk_booking_facility` (`FacilityID`);

--
-- Indexes for table `equipment`
--
ALTER TABLE `equipment`
  ADD PRIMARY KEY (`EquipmentID`),
  ADD KEY `fk_equipment_booking` (`BookingID`);

--
-- Indexes for table `facility`
--
ALTER TABLE `facility`
  ADD PRIMARY KEY (`FacilityID`);

--
-- Indexes for table `feedback`
--
ALTER TABLE `feedback`
  ADD PRIMARY KEY (`FeedbackID`),
  ADD UNIQUE KEY `BookingID` (`BookingID`);

--
-- Indexes for table `maintenance`
--
ALTER TABLE `maintenance`
  ADD PRIMARY KEY (`MaintenanceID`),
  ADD KEY `fk_maintenance_facility` (`FacilityID`),
  ADD KEY `fk_maintenance_reporter` (`ReportedByUserID`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`UserID`),
  ADD UNIQUE KEY `CampusEmail` (`CampusEmail`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `booking`
--
ALTER TABLE `booking`
  ADD CONSTRAINT `fk_booking_facility` FOREIGN KEY (`FacilityID`) REFERENCES `facility` (`FacilityID`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_booking_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `equipment`
--
ALTER TABLE `equipment`
  ADD CONSTRAINT `fk_equipment_booking` FOREIGN KEY (`BookingID`) REFERENCES `booking` (`BookingID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `feedback`
--
ALTER TABLE `feedback`
  ADD CONSTRAINT `fk_feedback_booking` FOREIGN KEY (`BookingID`) REFERENCES `booking` (`BookingID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `maintenance`
--
ALTER TABLE `maintenance`
  ADD CONSTRAINT `fk_maintenance_facility` FOREIGN KEY (`FacilityID`) REFERENCES `facility` (`FacilityID`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_maintenance_reporter` FOREIGN KEY (`ReportedByUserID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_pw_reset_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `login_otps`
--
ALTER TABLE `login_otps`
  ADD CONSTRAINT `fk_login_otp_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
