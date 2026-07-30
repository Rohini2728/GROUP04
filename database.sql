-- Student Achievement Management System (SAMS) Database Schema
-- Compatible with MySQL / MariaDB (XAMPP phpMyAdmin)

CREATE DATABASE IF NOT EXISTS `student_achievement_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `student_achievement_db`;

-- 1. Departments Table
CREATE TABLE IF NOT EXISTS `departments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `dept_code` VARCHAR(20) NOT NULL UNIQUE,
  `dept_name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Users Table
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'faculty', 'student') NOT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `department_id` INT NULL,
  `phone` VARCHAR(20) NULL,
  `profile_pic` VARCHAR(255) DEFAULT 'default_avatar.png',
  `reset_token` VARCHAR(100) NULL,
  `reset_token_expiry` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Faculty Profiles Table
CREATE TABLE IF NOT EXISTS `faculty_profiles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL UNIQUE,
  `zprn` VARCHAR(50) NULL,
  `employee_id` VARCHAR(50) NOT NULL UNIQUE,
  `designation` VARCHAR(100) DEFAULT 'Assistant Professor',
  `qualification` VARCHAR(150) NULL,
  `specialization` VARCHAR(150) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Student Profiles Table
CREATE TABLE IF NOT EXISTS `student_profiles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL UNIQUE,
  `zprn` VARCHAR(50) NULL,
  `roll_number` VARCHAR(50) NOT NULL UNIQUE,
  `batch_year` VARCHAR(10) NOT NULL, -- e.g., 2022-2026
  `class_name` VARCHAR(50) NULL,
  `division` VARCHAR(20) NULL,
  `semester` INT NOT NULL DEFAULT 1,
  `cgpa` DECIMAL(3,2) DEFAULT 0.00,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Achievements Table
CREATE TABLE IF NOT EXISTS `achievements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT NOT NULL, -- references users.id (student)
  `department_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category` ENUM('Academic', 'Technical', 'Sports', 'Cultural', 'Research/Publication', 'Community Service', 'Other') NOT NULL,
  `event_name` VARCHAR(255) NOT NULL,
  `organizer` VARCHAR(255) NOT NULL,
  `event_level` ENUM('College', 'District/State', 'National', 'International') NOT NULL,
  `achievement_date` DATE NOT NULL,
  `description` TEXT NULL,
  `certificate_file` VARCHAR(255) NOT NULL,
  `status` ENUM('Pending', 'Verified', 'Approved', 'Rejected') DEFAULT 'Pending',
  `verified_by` INT NULL, -- references users.id (faculty)
  `verified_at` DATETIME NULL,
  `approved_by` INT NULL, -- references users.id (admin)
  `approved_at` DATETIME NULL,
  `remarks` TEXT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`verified_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Notifications Table
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Activity Logs Table
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `action` VARCHAR(255) NOT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- SEED DATA

-- Insert Departments
INSERT INTO `departments` (`id`, `dept_code`, `dept_name`, `description`, `status`) VALUES
(1, 'CSE', 'Computer Science & Engineering', 'Department of Computer Science and Engineering', 'active'),
(2, 'IT', 'Information Technology', 'Department of Information Technology', 'active'),
(3, 'ECE', 'Electronics & Communication Engg', 'Department of Electronics & Communication', 'active'),
(4, 'MECH', 'Mechanical Engineering', 'Department of Mechanical Engineering', 'active'),
(5, 'CIVIL', 'Civil Engineering', 'Department of Civil Engineering', 'active');

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `status`, `department_id`, `phone`) VALUES
(1, 'System Administrator', 'admin@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'admin', 'active', 1, '+1 555-0101'),
(2, 'Dr. Alan Turing', 'faculty@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'faculty', 'active', 1, '+1 555-0102'),
(3, 'Prof. Sarah Connor', 'faculty.ece@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'faculty', 'active', 3, '+1 555-0103'),
(4, 'Alex Johnson', 'student@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'student', 'active', 1, '+1 555-0104'),
(5, 'Emily Watson', 'emily.student@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'student', 'active', 2, '+1 555-0105'),
(6, 'Michael Brown', 'michael.student@sams.com', '$2y$10$54.RnpnKxIqgQ8F7u4D/e.Q2A6s.qM/wB3v7oE7k5G0N3k1L2b3c4', 'student', 'active', 3, '+1 555-0106');

-- Insert Profiles
INSERT INTO `faculty_profiles` (`user_id`, `zprn`, `employee_id`, `designation`, `qualification`, `specialization`) VALUES
(2, 'ZPRN-F-101', 'EMP-1001', 'Professor & HOD', 'Ph.D. in Computer Science', 'Artificial Intelligence & Algorithms'),
(3, 'ZPRN-F-102', 'EMP-1002', 'Associate Professor', 'Ph.D. in VLSI Design', 'Embedded Systems & IoT');

INSERT INTO `student_profiles` (`user_id`, `zprn`, `roll_number`, `batch_year`, `class_name`, `division`, `semester`, `cgpa`) VALUES
(4, 'ZPRN-S-201', '2022CSE042', '2022-2026', 'BE', 'A', 6, 8.95),
(5, 'ZPRN-S-202', '2022IT018', '2022-2026', 'BE', 'B', 6, 9.12),
(6, 'ZPRN-S-203', '2023ECE009', '2023-2027', 'TE', 'A', 4, 8.40);

-- Insert Sample Achievements
INSERT INTO `achievements` (`id`, `student_id`, `department_id`, `title`, `category`, `event_name`, `organizer`, `event_level`, `achievement_date`, `description`, `certificate_file`, `status`, `verified_by`, `verified_at`, `approved_by`, `approved_at`, `remarks`) VALUES
(1, 4, 1, 'First Place - Smart India Hackathon 2025', 'Technical', 'Smart India Hackathon', 'Ministry of Education', 'National', '2025-11-15', 'Developed an AI-driven disaster management and allocation system using real-time spatial mapping.', 'sample_cert_1.pdf', 'Approved', 2, '2025-11-18 10:30:00', 1, '2025-11-19 14:00:00', 'Outstanding innovation and execution! Recommended for institutional honor roll.'),
(2, 4, 1, 'Best Research Paper Award', 'Research/Publication', 'IEEE International Conference on AI & Cloud Computing', 'IEEE Computer Society', 'International', '2026-02-10', 'Presented research paper on Efficient Edge Neural Networks for Real-Time IoT Devices.', 'sample_cert_2.pdf', 'Verified', 2, '2026-02-14 11:20:00', NULL, NULL, 'Verified by Faculty HOD. Pending final administrative approval.'),
(3, 5, 2, 'Gold Medalist - Inter-University Badminton Tournament', 'Sports', 'National University Sports Meet', 'Inter-University Board', 'National', '2026-01-20', 'Secured 1st position in Women Singles Badminton championship.', 'sample_cert_3.pdf', 'Approved', 2, '2026-01-22 09:15:00', 1, '2026-01-23 16:45:00', 'Excellent sportsmanship and achievement.'),
(4, 6, 3, 'Winner - National Robotics Championship', 'Technical', 'RoboWars 2026', 'IIT Bombay', 'National', '2026-03-05', 'Built an autonomous line-following and obstacle-avoiding bot.', 'sample_cert_4.pdf', 'Pending', NULL, NULL, NULL, NULL, 'Awaiting department verification.');

-- Insert Notifications
INSERT INTO `notifications` (`user_id`, `title`, `message`, `link`, `is_read`) VALUES
(4, 'Achievement Approved!', 'Your achievement "First Place - Smart India Hackathon 2025" has been approved by Admin.', 'achievements/view.php?id=1', 0),
(4, 'Achievement Verified', 'Your achievement "Best Research Paper Award" has been verified by Dr. Alan Turing.', 'achievements/view.php?id=2', 0),
(2, 'New Achievement Submission', 'Alex Johnson submitted a new achievement for verification.', 'achievements/view.php?id=4', 0),
(1, 'Pending Approval Required', '1 achievement is waiting for final admin approval.', 'achievements/index.php?status=Verified', 0);

-- 8. Events Table (For both Faculty/Admin to create, Student to view/register)
CREATE TABLE IF NOT EXISTS `events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `event_date` DATE NOT NULL,
  `end_date` DATE NULL,
  `venue` VARCHAR(255) NULL,
  `department_id` INT NULL,
  `created_by` INT NOT NULL,
  `category` ENUM('Academic','Technical','Sports','Cultural','Workshop','Seminar','Other') DEFAULT 'Other',
  `event_level` ENUM('College','District/State','National','International') DEFAULT 'College',
  `max_participants` INT NULL,
  `registration_deadline` DATE NULL,
  `status` ENUM('Upcoming','Ongoing','Completed','Cancelled') DEFAULT 'Upcoming',
  `points_reward` INT DEFAULT 0,
  `banner_image` VARCHAR(255) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Event Registrations (For students to register)
CREATE TABLE IF NOT EXISTS `event_registrations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `registered_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_registration` (`event_id`, `student_id`),
  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Student Documents (For Document Management Module)
CREATE TABLE IF NOT EXISTS `student_documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(100) NOT NULL,
  `file_size` INT NOT NULL,
  `category` ENUM('Certificate','Resume','ID Card','Report','Presentation','Other') DEFAULT 'Other',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Faculty Documents Table
CREATE TABLE IF NOT EXISTS `faculty_documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `faculty_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(50) NULL,
  `file_size` INT NULL,
  `category` ENUM('Certificate','Publication','Report','Presentation','Other') DEFAULT 'Other',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Faculty Achievements Table (faculty's own personal achievements)
CREATE TABLE IF NOT EXISTS `faculty_achievements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `faculty_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category` ENUM('Research/Publication','Conference','Award','Training','Certification','Workshop','Other') NOT NULL,
  `event_name` VARCHAR(255) NOT NULL,
  `organizer` VARCHAR(255) NOT NULL,
  `event_level` ENUM('College','District/State','National','International') NOT NULL,
  `achievement_date` DATE NOT NULL,
  `description` TEXT NULL,
  `document_file` VARCHAR(255) NULL,
  `status` ENUM('Active','Archived') DEFAULT 'Active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Grievances
CREATE TABLE IF NOT EXISTS `grievances` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT NOT NULL,
  `event_id` INT NULL,
  `faculty_id` INT NOT NULL,
  `subject` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `status` ENUM('Pending', 'In Progress', 'Resolved', 'Dismissed') DEFAULT 'Pending',
  `remarks` TEXT NULL,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Event Feedbacks
CREATE TABLE IF NOT EXISTS `event_feedbacks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `arrangement_feedback` TEXT NULL,
  `facilities_feedback` TEXT NULL,
  `overall_rating` INT DEFAULT 5,
  `general_comments` TEXT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_event_student_feedback` (`event_id`, `student_id`),
  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Event Saves
CREATE TABLE IF NOT EXISTS `event_saves` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `saved_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_save` (`event_id`, `user_id`),
  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
