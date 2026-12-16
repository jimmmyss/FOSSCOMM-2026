<?php
/**
 * FOSSCOMM 2026 - Seed system_settings with default email triggers
 * Run once: php migrate_settings.php
 */

require_once __DIR__ . '/includes/db.php';
$config = require __DIR__ . '/config.php';

$db = Database::getConnection();

$defaults = [
    'email_trigger_on_registration_pass'   => 'pass_email',
    'email_trigger_on_first_checkin_day1'  => 'welcome_schedule_email',
    'email_trigger_on_first_checkin_day2'  => 'welcome_schedule_email',
    'email_trigger_on_resend_pass'         => 'pass_email',
    'email_trigger_on_resend_welcome'      => 'welcome_schedule_email',
];

$inserted = 0;
foreach ($defaults as $key => $value) {
    // Check if already exists
    $stmt = $db->prepare("SELECT setting_key FROM system_settings WHERE setting_key = ?");
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc();

    if (!$exists) {
        $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
        $inserted++;
        echo "Inserted: $key = $value\n";
    } else {
        echo "Already exists: $key = {$exists['setting_key']}\n";
    }
}

echo "\nDone. $inserted new setting(s) inserted.\n";
echo "Total settings: " . $db->query("SELECT COUNT(*) as c FROM system_settings")->fetch_assoc()['c'] . "\n";