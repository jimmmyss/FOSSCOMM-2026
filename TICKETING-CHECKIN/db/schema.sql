-- FOSSCOMM 2026 Backoffice Registration & Check-In Database Schema

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(64) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `role` ENUM('admin', 'scanner') NOT NULL DEFAULT 'scanner',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendees` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `guid` VARCHAR(6) NOT NULL UNIQUE,
    `full_name_greek` VARCHAR(191) NOT NULL,
    `full_name_latin` VARCHAR(191) NOT NULL,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `attendee_type` ENUM('Attendee', 'Speaker') NOT NULL DEFAULT 'Attendee',
    `ticket_type` VARCHAR(64) DEFAULT 'General Admission',
    `initial_email_sent` TINYINT(1) DEFAULT 0,
    `initial_email_at` DATETIME NULL,
    `welcome_email_sent` TINYINT(1) DEFAULT 0,
    `welcome_email_at` DATETIME NULL,
    `registered_checked_in` TINYINT(1) DEFAULT 0,
    `first_checked_in_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_guid` (`guid`),
    INDEX `idx_email` (`email`),
    INDEX `idx_attendee_type` (`attendee_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `checkin_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `attendee_id` INT NOT NULL,
    `location` VARCHAR(64) NOT NULL,
    `event_day` VARCHAR(32) NOT NULL,
    `operator_type` ENUM('admin', 'scanner', 'scanner_app', 'manual_panel') DEFAULT 'scanner_app',
    `operator_name` VARCHAR(100) DEFAULT 'System',
    `device_info` VARCHAR(255) NULL,
    `timestamp` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_attendee` (`attendee_id`),
    INDEX `idx_location` (`location`),
    INDEX `idx_event_day` (`event_day`),
    CONSTRAINT `fk_checkin_attendee` FOREIGN KEY (`attendee_id`) REFERENCES `attendees` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `admin_id` INT NULL,
    `actor_name` VARCHAR(120) NULL,
    `action` VARCHAR(64) NOT NULL,
    `status` ENUM('success', 'failure') NOT NULL,
    `attendee_id` INT NULL,
    `details` MEDIUMTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(512) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_action` (`action`),
    INDEX `idx_audit_status` (`status`),
    INDEX `idx_audit_created_at` (`created_at`),
    INDEX `idx_audit_admin` (`admin_id`),
    INDEX `idx_audit_attendee` (`attendee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_templates` (
    `template_key` VARCHAR(64) PRIMARY KEY,
    `template_name` VARCHAR(128) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body_html` MEDIUMTEXT NOT NULL,
    `description` VARCHAR(255) NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(64) PRIMARY KEY,
    `setting_value` TEXT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- No users are seeded. Create the first administrator with a unique password
-- hash using the instructions in docs/DATABASE.md.

-- Seed default editable email templates
INSERT INTO `email_templates` (`template_key`, `template_name`, `subject`, `body_html`, `description`)
VALUES 
(
    'pass_email',
    'Registration Pass & QR Email',
    'Το εισιτήριό σου για το FOSSCOMM 2026 / Your FOSSCOMM 2026 Pass',
    '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>FOSSCOMM 2026 Pass</title>
</head>
<body style="margin: 0; padding: 0; background-color: #FAFAF7; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; color: #111827;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #FAFAF7; padding: 30px 10px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 18px; border: 1px solid #E5E7EB; overflow: hidden; box-shadow: 0 10px 25px -5px rgba(0, 51, 255, 0.08);">
                    <!-- Header Banner -->
                    <tr>
                        <td style="padding: 0; margin: 0; line-height: 0; background-color: #0033FF; text-align: center;">
                            <img src="cid:banner_img" alt="FOSSCOMM 2026" width="600" style="display: block; width: 100%; max-width: 600px; height: auto; border: 0;" />
                        </td>
                    </tr>
                    <!-- Body Content -->
                    <tr>
                        <td style="padding: 35px 30px; text-align: center;">
                            <div style="display: inline-block; padding: 4px 12px; background: #EEF2FF; color: #0033FF; border-radius: 9999px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 12px;">
                                {{ATTENDEE_TYPE}} PASS
                            </div>
                            <h2 style="margin: 0 0 8px; font-size: 24px; font-weight: 800; color: #111827;">
                                Γεια σου, {{NAME_GREEK}}!
                            </h2>
                            <p style="margin: 0 0 24px; font-size: 14px; color: #6B7280;">
                                Name in Latin / Greeklish: <strong style="color: #111827;">{{NAME_LATIN}}</strong>
                            </p>

                            <!-- Pass Card Container -->
                            <div style="background-color: #F8FAFC; border: 2px dashed #CBD5E1; border-radius: 16px; padding: 25px; display: inline-block; max-width: 440px; margin: 0 auto; box-sizing: border-box;">
                                <div style="font-size: 11px; font-weight: 700; color: #0033FF; letter-spacing: 0.1em; text-transform: uppercase; margin-bottom: 12px;">
                                    Attendee Check-in QR
                                </div>
                                <div style="background: #ffffff; padding: 15px; border-radius: 12px; display: inline-block; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.06);">
                                    <img src="cid:qrcode_img" alt="Check-in QR" width="220" height="220" style="display: block; margin: 0 auto; border: 0;" />
                                </div>
                                <div style="margin-top: 14px; font-family: monospace; font-size: 12px; color: #4B5563; word-break: break-all; background: #ffffff; padding: 6px 12px; border-radius: 6px; border: 1px solid #E2E8F0;">
                                    Ticket code: {{GUID}}
                                </div>
                                <div style="margin-top: 10px; font-size: 13px; color: #4B5563;">
                                    Role: <strong style="color: #0033FF;">{{ATTENDEE_TYPE}}</strong> &bull; Ticket: <strong>{{TICKET_TYPE}}</strong>
                                </div>
                            </div>

                            <p style="margin: 25px 0 20px; font-size: 15px; line-height: 1.5; color: #374151;">
                                Επιδείξτε αυτό το QR code στη γραμματεία (<strong>Registration Desk</strong>) και στις αίθουσες για άμεσο check-in!
                            </p>

                            <!-- Wallet buttons -->
                            <div style="margin: 25px 0 10px; text-align: center;">
                                <p style="margin: 0 0 12px; font-size: 12px; font-weight: 700; color: #6B7280; text-transform: uppercase; letter-spacing: 0.05em;">
                                    Πρόσθεσε το πάσο σου στο κινητό:
                                </p>
                                <a href="{{APPLE_WALLET_URL}}" target="_blank" style="display: inline-block; margin: 5px; text-decoration: none;">
                                    <div style="background: #000000; color: #ffffff; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center;">
                                         Add to Apple Wallet
                                    </div>
                                </a>
                                <a href="{{GOOGLE_WALLET_URL}}" target="_blank" style="display: inline-block; margin: 5px; text-decoration: none;">
                                    <div style="background: #ffffff; color: #1f2937; border: 1px solid #D1D5DB; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center;">
                                        <span style="color:#4285F4;font-weight:bold;">G</span><span style="color:#EA4335;font-weight:bold;">o</span><span style="color:#FBBC05;font-weight:bold;">o</span><span style="color:#4285F4;font-weight:bold;">g</span><span style="color:#34A853;font-weight:bold;">l</span><span style="color:#EA4335;font-weight:bold;">e</span>&nbsp;Wallet Pass
                                    </div>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #F8FAFC; border-top: 1px solid #E5E7EB; padding: 20px 30px; text-align: center; font-size: 13px; color: #9CA3AF;">
                            <p style="margin: 0 0 4px;">FOSSCOMM 2026 - Πανελλήνιο Συνέδριο Κοινοτήτων Ελεύθερου Λογισμικού</p>
                            <a href="https://2026.fosscomm.gr" target="_blank" style="color: #0033FF; text-decoration: none; font-weight: 600;">2026.fosscomm.gr</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>',
    'Email sent upon import or ticket dispatch with QR code and mobile wallet buttons'
),
(
    'welcome_schedule_email',
    'Check-in Welcome & Schedule Email',
    'Καλωσήρθες στο FOSSCOMM 2026! Πρόγραμμα & Χρήσιμες Πληροφορίες',
    '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Welcome to FOSSCOMM 2026</title>
</head>
<body style="margin: 0; padding: 0; background-color: #FAFAF7; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; color: #111827;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #FAFAF7; padding: 30px 10px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 18px; border: 1px solid #E5E7EB; overflow: hidden; box-shadow: 0 10px 25px -5px rgba(0, 51, 255, 0.08);">
                    <!-- Header Banner -->
                    <tr>
                        <td style="padding: 0; margin: 0; line-height: 0; background-color: #0033FF; text-align: center;">
                            <img src="cid:banner_img" alt="FOSSCOMM 2026" width="600" style="display: block; width: 100%; max-width: 600px; height: auto; border: 0;" />
                        </td>
                    </tr>
                    <!-- Body Content -->
                    <tr>
                        <td style="padding: 35px 30px;">
                            <div style="display: inline-block; padding: 4px 12px; background: #DCFCE7; color: #15803D; border-radius: 9999px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 12px;">
                                Check-in Verified ({{EVENT_DAY}} &bull; {{LOCATION}})
                            </div>
                            <h2 style="margin: 0 0 14px; font-size: 24px; font-weight: 800; color: #111827;">
                                Καλωσήρθες στο FOSSCOMM 2026, {{NAME_GREEK}}! 🎉
                            </h2>
                            <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.6; color: #4B5563;">
                                Το check-in σου ολοκληρώθηκε επιτυχώς! Παρακάτω θα βρεις όλα τα σημαντικά στοιχεία για την επίσκεψή σου στο συνέδριο:
                            </p>

                            <!-- Wi-Fi Box -->
                            <div style="background-color: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 12px; padding: 18px; margin-bottom: 25px;">
                                <div style="font-weight: 700; color: #0033FF; font-size: 13px; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.05em;">
                                    📶 Wi-Fi Συνεδρίου
                                </div>
                                <div style="font-size: 14px; color: #1E3A8A;">
                                    Network: <strong>{{WIFI_SSID}}</strong><br>
                                    Password: <code style="background: #ffffff; padding: 2px 6px; border-radius: 4px; font-size: 13px; font-weight: 700;">{{WIFI_PASS}}</code>
                                </div>
                            </div>

                            <!-- Quick Action Buttons -->
                            <div style="text-align: center; margin: 30px 0;">
                                <a href="{{SCHEDULE_URL}}" target="_blank" style="display: inline-block; background-color: #0033FF; color: #ffffff; text-decoration: none; padding: 14px 28px; border-radius: 10px; font-weight: 700; font-size: 15px; box-shadow: 0 4px 14px rgba(0,51,255,0.35);">
                                    📅 Δες το Πρόγραμμα Ομιλιών
                                </a>
                                <div style="margin-top: 15px;">
                                    <a href="{{VENUE_MAP_URL}}" target="_blank" style="display: inline-block; margin: 0 8px; color: #0033FF; font-weight: 600; font-size: 14px; text-decoration: none;">
                                        📍 Χάρτης Αιθουσών
                                    </a>
                                    &bull;
                                    <a href="{{TELEGRAM_GROUP}}" target="_blank" style="display: inline-block; margin: 0 8px; color: #0284C7; font-weight: 600; font-size: 14px; text-decoration: none;">
                                        💬 Κοινότητα Telegram
                                    </a>
                                </div>
                            </div>

                                <!-- Venue & Site Info -->
                                <div style="border-top: 1px solid #F3F4F6; padding-top: 20px; font-size: 14px; color: #4B5563; line-height: 1.6;">
                                    <h4 style="margin: 0 0 10px; font-size: 15px; color: #111827;">Στοιχεία Συνεδρίου</h4>
                                    <ul style="margin: 0; padding-left: 20px; line-height: 1.8;">
                                        <li><strong>Τοποθεσία:</strong> {{VENUE_NAME}} — {{VENUE_ADDRESS}}</li>
                                        <li><strong>Ιστοσελίδα:</strong> <a href="{{OFFICIAL_SITE}}" target="_blank" style="color: #0033FF; text-decoration: none; font-weight: 600;">{{OFFICIAL_SITE}}</a></li>
                                        <li><strong>Πρόγραμμα:</strong> <a href="{{SCHEDULE_URL}}" target="_blank" style="color: #0033FF; text-decoration: none; font-weight: 600;">Πρόγραμμα Ομιλιών</a></li>
                                        <li><strong>Χάρτης:</strong> <a href="{{VENUE_MAP_URL}}" target="_blank" style="color: #0033FF; text-decoration: none; font-weight: 600;">Χάρτος Αιθουσών</a></li>
                                        <li><strong>Telegram:</strong> <a href="{{TELEGRAM_GROUP}}" target="_blank" style="color: #0284C7; text-decoration: none; font-weight: 600;">Κοινότητα FOSSCOMM</a></li>
                                        <li><strong>Wi-Fi:</strong> <strong>{{WIFI_SSID}}</strong> / κωδικός: <code style="background:#fff;padding:2px 6px;border-radius:4px;font-weight:700;">{{WIFI_PASS}}</code></li>
                                    </ul>
                                </div>
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #F8FAFC; border-top: 1px solid #E5E7EB; padding: 20px 30px; text-align: center; font-size: 13px; color: #9CA3AF;">
                            Καλή παρακολούθηση & καλή διασκέδαση στο FOSSCOMM 2026!<br>
                            <a href="https://2026.fosscomm.gr" target="_blank" style="color: #0033FF; text-decoration: none; font-weight: 600;">2026.fosscomm.gr</a> &bull;
                            <a href="mailto:info@fosscomm.gr?subject=unsubscribe" style="color: #9CA3AF; text-decoration: none;">Unsubscribe</a><br>
                            Athens, Greece &bull; contact: <a href="mailto:info@fosscomm.gr" style="color: #0033FF; text-decoration: none;">info@fosscomm.gr</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>',
    'Email sent automatically on first check-in at Registration Desk with schedule and Wi-Fi info'
)
ON DUPLICATE KEY UPDATE `template_name` = VALUES(`template_name`), `description` = VALUES(`description`);

-- Seed default email trigger settings
INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('email_trigger_on_registration_pass', 'pass_email'),
('email_trigger_on_first_checkin_day1', 'welcome_schedule_email'),
('email_trigger_on_first_checkin_day2', 'welcome_schedule_email'),
('email_trigger_on_resend_pass', 'pass_email'),
('email_trigger_on_resend_welcome', 'welcome_schedule_email')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);
