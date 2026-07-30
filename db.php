<?php
// config/db.php - Database Configuration & System Constants

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable output buffering to prevent "headers already sent" issues
if (ob_get_level() == 0) {
    ob_start();
}

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'student_achievement_db');

// Application Meta
define('APP_NAME', 'AMS Portal');
define('APP_VERSION', '1.0.0');
define('BASE_PATH', dirname(__DIR__));
define('UPLOAD_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'certificates' . DIRECTORY_SEPARATOR);
define('UPLOAD_URL', 'uploads/certificates/');

// Ensure Upload Directories Exist
$required_dirs = [
    UPLOAD_DIR,
    BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faculty_docs',
    BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faculty_achievements',
];

foreach ($required_dirs as $dir) {
    if (!file_exists($dir)) {
        @mkdir($dir, 0777, true);
    }
}

/**
 * Get Database Connection (PDO)
 * Automatically attempts database auto-creation and fallback schema auto-population if missing
 */
function getDB() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    try {
        // Connect to MySQL server first
        $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Create Database if it doesn't exist
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `" . DB_NAME . "`");

        // Check if `users` table exists, if not, automatically populate from database.sql
        $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
        if ($stmt->rowCount() == 0) {
            $sqlFile = BASE_PATH . DIRECTORY_SEPARATOR . 'database.sql';
            if (file_exists($sqlFile)) {
                $sqlContent = file_get_contents($sqlFile);
                $pdo->exec($sqlContent);
            }
        } else {
            // Check for additional custom columns: zprn, class_name, division, points
            try {
                // Ensure all new/migrated tables exist on existing installations
                $pdo->exec("CREATE TABLE IF NOT EXISTS `events` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

                $pdo->exec("CREATE TABLE IF NOT EXISTS `event_registrations` (
                  `id` INT AUTO_INCREMENT PRIMARY KEY,
                  `event_id` INT NOT NULL,
                  `student_id` INT NOT NULL,
                  `registered_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                  UNIQUE KEY `unique_registration` (`event_id`, `student_id`),
                  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
                  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

                $pdo->exec("CREATE TABLE IF NOT EXISTS `event_saves` (
                  `id` INT AUTO_INCREMENT PRIMARY KEY,
                  `event_id` INT NOT NULL,
                  `user_id` INT NOT NULL,
                  `saved_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                  UNIQUE KEY `unique_save` (`event_id`, `user_id`),
                  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
                  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

                $pdo->exec("ALTER TABLE `student_profiles` ADD COLUMN IF NOT EXISTS `zprn` VARCHAR(50) NULL AFTER `user_id`");
                $pdo->exec("ALTER TABLE `student_profiles` ADD COLUMN IF NOT EXISTS `class_name` VARCHAR(50) NULL AFTER `batch_year`");
                $pdo->exec("ALTER TABLE `student_profiles` ADD COLUMN IF NOT EXISTS `division` VARCHAR(20) NULL AFTER `class_name`");
                $pdo->exec("ALTER TABLE `faculty_profiles` ADD COLUMN IF NOT EXISTS `zprn` VARCHAR(50) NULL AFTER `user_id`");
                // Points system: store awarded points per approved achievement
                $pdo->exec("ALTER TABLE `achievements` ADD COLUMN IF NOT EXISTS `points_awarded` INT DEFAULT 0 AFTER `remarks`");
                // Profile pictures
                $pdo->exec("ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `profile_picture` VARCHAR(255) NULL AFTER `status`");
            } catch (Exception $ex) {
                // Ignore alter errors if columns exist
            }

            // Backfill points_awarded for any approved achievements missing points
            try {
                $bf = $pdo->query("SELECT id, category, event_level FROM achievements WHERE status='Approved' AND (points_awarded IS NULL OR points_awarded = 0)");
                $missing = $bf->fetchAll();
                if (!empty($missing)) {
                    $upd = $pdo->prepare("UPDATE achievements SET points_awarded = ? WHERE id = ?");
                    foreach ($missing as $m) {
                        $pts = calculateAchievementPoints($m['category'], $m['event_level']);
                        $upd->execute([$pts, $m['id']]);
                    }
                }
            } catch (Exception $ex) {
                // Silent
            }
        }

        return $pdo;
    } catch (PDOException $e) {
        // Log error and terminate cleanly with helpful advice
        die("<div style='font-family:sans-serif; padding:2rem; max-width:600px; margin:3rem auto; background:#fff0f0; border:1px solid #f5c6cb; border-radius:8px; color:#721c24;'>
            <h2 style='margin-top:0;'>Database Connection Error</h2>
            <p><strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "</p>
            <p>Please ensure MySQL is running in <strong>XAMPP Control Panel</strong>.</p>
        </div>");
    }
}

/**
 * Category-wise Base Points (10–100 scale)
 * Points reflect the academic & co-curricular significance of each category.
 */
function getCategoryPoints(): array {
    return [
        'Research/Publication'  => 100,  // Highest – peer-reviewed contribution
        'Technical'             => 85,   // Competitions, hackathons, coding events
        'Academic'              => 80,   // Academic excellence, quiz, olympiad
        'Sports'                => 70,   // Representing institution in sports
        'Cultural'              => 60,   // Arts, music, drama, cultural fests
        'Community Service'     => 50,   // Social impact & NSS/NCC activities
        'Other'                 => 10,   // Miscellaneous
    ];
}

/**
 * Event Level Multiplier (bonus on top of category base)
 * International > National > District/State > College
 */
function getEventLevelMultiplier(string $level): float {
    return match($level) {
        'International'    => 1.0,   // Full points
        'National'         => 0.80,
        'District/State'   => 0.60,
        'College'          => 0.40,
        default            => 0.40,
    };
}

/**
 * Calculate final points for an achievement
 * Final = Base × Level Multiplier  (minimum 10)
 */
function calculateAchievementPoints(string $category, string $level): int {
    $base = getCategoryPoints()[$category] ?? 10;
    $multiplier = getEventLevelMultiplier($level);
    return max(10, (int)round($base * $multiplier));
}
