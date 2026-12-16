<?php
/**
 * Email Service using PHPMailer with Transactional Email Best Practices
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/qr_service.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class MailService {

    /**
     * Build and configure PHPMailer with RFC / Transactional email best practices
     */
    private static function getMailer(): PHPMailer {
        $config = require __DIR__ . '/../config.php';
        $smtp = $config['smtp'];

        $mail = new PHPMailer(true);

        // SMTP Protocol Settings
        $mail->isSMTP();
        $mail->Host       = $smtp['host'];
        $mail->SMTPAuth   = $smtp['auth'];
        $mail->Username   = $smtp['username'];
        $mail->Password   = $smtp['password'];
        $mail->SMTPSecure = ($smtp['secure'] === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$smtp['port'];
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';

        // Performance & Connection Optimization
        $mail->Timeout    = 10;
        $mail->SMTPKeepAlive = false;

        // Transactional Headers & Anti-Spam Best Practices
        $senderDomain = parse_url($config['app']['base_url'], PHP_URL_HOST) ?: 'fosscomm.gr';
        $uniqueMsgId  = sprintf("<%s.%s@%s>", bin2hex(random_bytes(8)), time(), $senderDomain);
        $mail->MessageID = $uniqueMsgId;

        // Sender Envelope (Return-Path)
        $mail->Sender = $smtp['from_email'];
        $mail->setFrom($smtp['from_email'], $smtp['from_name']);

        if (!empty($smtp['reply_to'])) {
            $mail->addReplyTo($smtp['reply_to'], $smtp['from_name']);
        }

        // These are individual transactional attendee messages, not a mailing list.
        // Avoid bulk/list-unsubscribe headers that can suggest Promotions/Updates.
        $mail->addCustomHeader('X-Auto-Response-Suppress', 'All');

        return $mail;
    }

    /** Send a standalone email containing only the conference Wi-Fi instructions. */
    public static function sendWifiEmail(array $attendee): array {
        $config = require __DIR__ . '/../config.php';
        $email = trim((string)($attendee['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Invalid recipient email address'];
        }

        $name = htmlspecialchars((string)($attendee['full_name_latin'] ?? 'there'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail = null;

        try {
            $mail = self::getMailer();
            $mail->addAddress($email, (string)($attendee['full_name_latin'] ?? ''));
            $mail->Subject = 'FOSSCOMM /26 — Conference Wi-Fi Details';
            $mail->isHTML(true);
            $mail->Body = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
                . '<meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no,address=no,email=no,date=no">'
                . '<title>Conference Wi-Fi Details</title></head>'
                . '<body style="margin:0;padding:24px;background:#FAFAF7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#111827">'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;background:#FAFAF7"><tr><td align="center" style="padding:12px">'
                . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:560px;background:#fff;border:1px solid #E5E7EB;border-radius:18px"><tr><td style="padding:30px 26px">'
                . '<h1 style="margin:0 0 8px;font-size:23px;color:#111827">Conference Wi-Fi details</h1>'
                . '<p style="margin:0 0 18px;font-size:14px;color:#374151">Hello, here is how to connect:</p>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;background-color:#EFF6FF;border:1px solid #BFDBFE;border-radius:14px"><tr><td align="left" style="padding:22px 20px">'
                . '<p style="margin:0 0 7px;font-size:11px;font-weight:800;color:#0033FF;letter-spacing:1px;text-transform:uppercase">📶 CONFERENCE WI-FI</p>'
                . '<h2 style="margin:0 0 12px;font-size:19px;line-height:1.4;color:#111827">Stay connected!</h2>'
                . '<p style="margin:0 0 15px;font-size:13px;line-height:1.7;color:#1E40AF">Free Wi-Fi is available throughout the university campus. Follow these three simple steps:</p>'
                . '<p style="margin:0 0 5px;font-size:13px;font-weight:800;color:#1E3A8A">1. Connect to the Wi-Fi network</p>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:13px"><tr><td style="padding:10px 12px;background:#fff;border:1px solid #BFDBFE;border-radius:7px">'
                . '<p style="margin:0;font-size:11px;color:#64748B">NETWORK NAME (SSID)</p><p style="margin:3px 0 0;font-size:17px;font-weight:800;color:#0033FF">uniwa_hotspot</p></td></tr></table>'
                . '<p style="margin:0 0 5px;font-size:13px;font-weight:800;color:#1E3A8A">2. Open your browser</p>'
                . '<p style="margin:0 0 13px;font-size:13px;line-height:1.7;color:#1E40AF">Visit any website. You will automatically be redirected to the university\'s Wi-Fi authentication page.</p>'
                . '<p style="margin:0 0 7px;font-size:13px;font-weight:800;color:#1E3A8A">3. Log in using these credentials</p>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
                . '<td width="50%" valign="top" style="padding:10px 8px;background:#fff;border:1px solid #BFDBFE;border-radius:7px"><p style="margin:0;font-size:10px;color:#64748B">USERNAME</p><p style="margin:4px 0 0;font-size:16px;font-weight:800;color:#1E3A8A">uniwa</p></td>'
                . '<td width="8"></td>'
                . '<td width="50%" valign="top" style="padding:10px 8px;background:#fff;border:1px solid #BFDBFE;border-radius:7px"><p style="margin:0;font-size:10px;color:#64748B">PASSWORD</p><p style="margin:4px 0 0;font-size:16px;font-weight:800;color:#1E3A8A">uniwa000!</p></td>'
                . '</tr></table>'
                . '<p style="margin:13px 0 0;font-size:11px;line-height:1.7;color:#64748B">Enter these credentials on the browser login page, not when selecting the Wi-Fi network.</p>'
                . '</td></tr></table></td></tr></table></td></tr></table></body></html>';
            $mail->AltBody = "CONFERENCE WI-FI\n\n"
                . "Free Wi-Fi is available throughout the university campus. Follow these steps:\n\n"
                . "1. Connect to the Wi-Fi network\nNetwork name (SSID): uniwa_hotspot\n\n"
                . "2. Open your browser\nVisit any website. You will automatically be redirected to the university's Wi-Fi authentication page.\n\n"
                . "3. Log in using these credentials\nUsername: uniwa\nPassword: uniwa000!\n\n"
                . "Enter these credentials on the browser login page, not when selecting the Wi-Fi network.";
            $mail->send();
            return ['success' => true, 'message_id' => $mail->getLastMessageID()];
        } catch (Exception $e) {
            error_log('PHPMailer error (Wi-Fi Email): ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        } finally {
            if ($mail instanceof PHPMailer) {
                $mail->smtpClose();
            }
        }
    }

    /**
     * Fetch template from database with fallback
     */
    public static function getTemplate(string $key): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM email_templates WHERE template_key = ?");
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: [];
    }

    /**
     * Preview an email template with sample or custom attendee data
     */
    public static function previewTemplate(string $key, array $customAttendee = []): array {
        $config = require __DIR__ . '/../config.php';
        $tpl = self::getTemplate($key);

        if (!$tpl) {
            return ['success' => false, 'message' => 'Template not found'];
        }

        $attendee = array_merge([
            'full_name_greek' => 'Γιώργος Παπαδόπουλος',
            'full_name_latin' => 'Giorgos Papadopoulos',
            'email'           => 'george.papadopoulos@example.com',
            'guid'            => 'AB4827',
            'attendee_type'   => 'Speaker',
            'ticket_type'     => 'Speaker All-Access Pass',
        ], $customAttendee);

        $baseUrl = rtrim($config['app']['base_url'], '/');
        $appleWalletUrl  = $baseUrl . '/wallet/apple/pass.php?guid=' . urlencode($attendee['guid']);
        $googleWalletUrl = $baseUrl . '/wallet/google/pass.php?guid=' . urlencode($attendee['guid']);

        // Generate Sample QR Data URI
        $qrDataUri = QrService::generateDataUri($attendee['guid'], 220);

        // Replace cid:banner_img with web-accessible banner for browser preview
        $bannerWebUrl = $baseUrl . '/assets/img/fosscomm-banner.png';

        $replacements = [
            'cid:banner_img'        => $bannerWebUrl,
            'cid:qrcode_img'        => $qrDataUri,
            '{{NAME_LATIN}}'        => htmlspecialchars($attendee['full_name_latin']),
            '{{NAME_GREEK}}'        => htmlspecialchars($attendee['full_name_greek']),
            '{{GUID}}'              => htmlspecialchars($attendee['guid']),
            '{{ATTENDEE_TYPE}}'     => htmlspecialchars($attendee['attendee_type']),
            '{{TICKET_TYPE}}'       => htmlspecialchars($attendee['ticket_type']),
            '{{APPLE_WALLET_URL}}'  => $appleWalletUrl,
            '{{GOOGLE_WALLET_URL}}' => $googleWalletUrl,
            '{{OFFICIAL_SITE}}'     => $config['app']['official_site'],
            '{{LOCATION}}'          => 'Registration Desk',
            '{{EVENT_DAY}}'         => 'Saturday',
            '{{SCHEDULE_URL}}'      => htmlspecialchars($config['schedule']['url']),
            '{{VENUE_MAP_URL}}'     => htmlspecialchars($config['schedule']['venue_map_url']),
            '{{WIFI_SSID}}'         => htmlspecialchars($config['schedule']['wifi_ssid']),
            '{{WIFI_PASS}}'         => htmlspecialchars($config['schedule']['wifi_pass']),
            '{{TELEGRAM_GROUP}}'    => htmlspecialchars($config['schedule']['telegram_group']),
        ];

        $renderedSubject = str_replace(array_keys($replacements), array_values($replacements), $tpl['subject']);
        $renderedHtml    = str_replace(array_keys($replacements), array_values($replacements), $tpl['body_html']);

        return [
            'success'       => true,
            'template_key'  => $key,
            'template_name' => $tpl['template_name'],
            'subject'       => $renderedSubject,
            'body_html'     => $renderedHtml,
            'sample_data'   => $attendee,
        ];
    }

    /**
     * Send Initial Registration Pass Email in English with QR code, Banner, and Wallet Links
     */
    public static function sendRegistrationPassEmail(array $attendee): array {
        $config = require __DIR__ . '/../config.php';

        try {
            $tpl = self::getTemplate('pass_email');
            $subject = !empty($tpl['subject']) ? $tpl['subject'] : 'Your FOSSCOMM 2026 Ticket & Check-in Pass';
            $htmlBody = !empty($tpl['body_html']) ? $tpl['body_html'] : '';

            $mail = self::getMailer();
            $mail->addAddress($attendee['email'], $attendee['full_name_latin']);
            $mail->Subject = $subject;

            // 1. Attach fosscomm-banner.png inline as CID 'banner_img'
            $bannerPath = $config['branding']['banner_path'] ?? (__DIR__ . '/../assets/img/fosscomm-banner.png');
            if (file_exists($bannerPath)) {
                $mail->addEmbeddedImage($bannerPath, 'banner_img', 'fosscomm-banner.png', 'base64', 'image/png');
            }

            // 2. Attach QR Code inline as CID 'qrcode_img'
            $qrData = $attendee['guid'];
            $qrBinary = QrService::generatePng($qrData, 300);
            $mail->addStringEmbeddedImage($qrBinary, 'qrcode_img', 'fosscomm2026-qr.png', 'base64', 'image/png');

            $baseUrl = rtrim($config['app']['base_url'], '/');
            $appleWalletUrl  = $baseUrl . '/wallet/apple/pass.php?guid=' . urlencode($attendee['guid']);
            $googleWalletUrl = $baseUrl . '/wallet/google/pass.php?guid=' . urlencode($attendee['guid']);

            $replacements = [
                '{{NAME_LATIN}}'        => htmlspecialchars($attendee['full_name_latin']),
                '{{NAME_GREEK}}'        => htmlspecialchars($attendee['full_name_greek']),
                '{{GUID}}'              => htmlspecialchars($attendee['guid']),
                '{{ATTENDEE_TYPE}}'     => htmlspecialchars($attendee['attendee_type'] ?? 'Attendee'),
                '{{TICKET_TYPE}}'       => htmlspecialchars($attendee['ticket_type'] ?? 'General Admission'),
                '{{APPLE_WALLET_URL}}'  => $appleWalletUrl,
                '{{GOOGLE_WALLET_URL}}' => $googleWalletUrl,
                '{{OFFICIAL_SITE}}'     => $config['app']['official_site'],
            ];

            $rendered = str_replace(array_keys($replacements), array_values($replacements), $htmlBody);

            $mail->isHTML(true);
            $mail->Body = $rendered;
            $mail->AltBody = "Hello {$attendee['full_name_latin']}!\n\n"
                           . "Role: " . ($attendee['attendee_type'] ?? 'Attendee') . "\n"
                           . "Your ticket code for FOSSCOMM 2026 is: {$attendee['guid']}\n\n"
                           . "Please present your QR code at the Registration Desk upon arrival for contactless check-in.\n\n"
                           . "Add to Apple Wallet: $appleWalletUrl\n"
                           . "Add to Google Wallet: $googleWalletUrl\n\n"
                           . "Official Website: " . $config['app']['official_site'] . "\n\n"
                           . "Best regards,\nThe FOSSCOMM 2026 Organizing Team";

            $mail->send();
            return ['success' => true, 'message_id' => $mail->getLastMessageID()];
        } catch (Exception $e) {
            error_log("PHPMailer error (Pass Email): " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send Welcome / Schedule Email after first Check-in at Registration Desk
     * Reads trigger config from system_settings DB table with config.php defaults.
     * Template is loaded from DB (email_templates.welcome_schedule_email).
     */
    public static function sendWelcomeScheduleEmail(array $attendee, string $location, string $eventDay): array {
        $config = require __DIR__ . '/../config.php';

        // Determine which template key to use based on configurable trigger + event day
        $triggerKey = ($eventDay === 'day_1') ? 'on_first_checkin_day1' : 'on_first_checkin_day2';
        $templateKey = $config['email_triggers'][$triggerKey] ?? 'welcome_schedule_email';

        // Allow DB-stored system_settings to override the template key
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
            $settingKey = 'email_trigger_' . $triggerKey;
            $stmt->bind_param('s', $settingKey);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row && !empty($row['setting_value'])) {
                $templateKey = $row['setting_value'];
            }
        } catch (Exception $e) {
            // If settings table not ready yet, fall back to config defaults
            error_log("Welcome email: could not read email trigger setting: " . $e->getMessage());
        }

        try {
            $tpl = self::getTemplate($templateKey);
            $subject = !empty($tpl['subject']) ? $tpl['subject'] : 'Welcome to FOSSCOMM 2026! Schedule & Conference Info';
            $htmlBody = !empty($tpl['body_html']) ? $tpl['body_html'] : '';

            $mail = self::getMailer();
            $mail->addAddress($attendee['email'], $attendee['full_name_latin']);
            $mail->Subject = $subject;

            // Attach banner
            $bannerPath = $config['branding']['banner_path'] ?? (__DIR__ . '/../assets/img/fosscomm-banner.png');
            if (file_exists($bannerPath)) {
                $mail->addEmbeddedImage($bannerPath, 'banner_img', 'fosscomm-banner.png', 'base64', 'image/png');
            }

            $officialSite = $config['app']['official_site'] ?? 'https://2026.fosscomm.gr';
            $venueConf = $config['venue'] ?? [];

            $replacements = [
                '{{NAME_LATIN}}'     => htmlspecialchars($attendee['full_name_latin']),
                '{{NAME_GREEK}}'     => htmlspecialchars($attendee['full_name_greek']),
                '{{ATTENDEE_TYPE}}'  => htmlspecialchars($attendee['attendee_type'] ?? 'Attendee'),
                '{{LOCATION}}'       => htmlspecialchars($location),
                '{{EVENT_DAY}}'      => htmlspecialchars($eventDay),
                '{{SCHEDULE_URL}}'   => htmlspecialchars($config['schedule']['url'] ?? ($officialSite . '/#schedule')),
                '{{VENUE_MAP_URL}}'  => htmlspecialchars($config['schedule']['venue_map_url'] ?? ($officialSite . '/#venue')),
                '{{OFFICIAL_SITE}}'  => htmlspecialchars($officialSite),
                '{{VENUE_NAME}}'     => htmlspecialchars($venueConf['name'] ?? 'University of West Attica (UniWA)'),
                '{{VENUE_ADDRESS}}'  => htmlspecialchars($venueConf['address'] ?? 'Thivon 250, Egaleo 122 44, Athens, Greece'),
                '{{WIFI_SSID}}'      => htmlspecialchars($config['schedule']['wifi_ssid'] ?? 'FOSSCOMM-2026'),
                '{{WIFI_PASS}}'      => htmlspecialchars($config['schedule']['wifi_pass'] ?? ''),
                '{{TELEGRAM_GROUP}}' => htmlspecialchars($config['schedule']['telegram_group'] ?? 'https://t.me/fosscomm'),
            ];

            $rendered = str_replace(array_keys($replacements), array_values($replacements), $htmlBody);

            $mail->isHTML(true);
            $mail->Body = $rendered;
            $mail->AltBody = "Welcome to FOSSCOMM 2026, {$attendee['full_name_latin']}!\n\n"
                           . "Your check-in has been completed at {$location} ({$eventDay}).\n\n"
                           . "Conference Venue: " . $venueConf['name'] ?? 'University of West Attica (UniWA)' . "\n"
                           . "Venue Address: " . $venueConf['address'] ?? 'Thivon 250, Egaleo 122 44, Athens, Greece' . "\n"
                           . "Conference Wi-Fi Network: " . ($config['schedule']['wifi_ssid'] ?? '') . "\n"
                           . "Password: " . ($config['schedule']['wifi_pass'] ?? '') . "\n\n"
                           . "Full Schedule & Live Tracks: " . ($config['schedule']['url'] ?? ($officialSite . '/#schedule')) . "\n"
                           . "Venue Map: " . ($config['schedule']['venue_map_url'] ?? ($officialSite . '/#venue')) . "\n"
                           . "Official Website: " . $officialSite . "\n"
                           . "Join Telegram Community: " . ($config['schedule']['telegram_group'] ?? 'https://t.me/fosscomm') . "\n\n"
                           . "Enjoy the conference!\nThe FOSSCOMM 2026 Organizing Team";

            $mail->send();
            return ['success' => true, 'message_id' => $mail->getLastMessageID()];
        } catch (Exception $e) {
            error_log("PHPMailer error (Schedule Email): " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
