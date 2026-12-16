<?php
/**
 * FOSSCOMM 2026 - Mobile Scanner & Check-in API
 * Endpoint: POST /api/checkin.php
 *
 * Headers:
 *   X-API-KEY: configured API key (or use an authenticated scanner/admin session)
 *
 * JSON Payload / POST Params:
 *   guid:        "AB4827" (scanned ticket code)
 *   location:    "Registration" (only check-in location)
 *   event_day:   "day_1" | "day_2" (optional, auto-detected or provided)
 *   operator:    "Volunteer 1" (optional)
 *   device_info: "Android Pixel 8 Scanner App" (optional)
 */

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mail_service.php';

$config = require __DIR__ . '/../config.php';

// Helper for error responses
function apiResponse(bool $success, string $message, array $extra = [], int $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode(array_merge([
        'success'   => $success,
        'message'   => $message,
        'timestamp' => date('c'),
    ], $extra), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// 1. Authenticate API-key clients or logged-in scanner/admin users.
$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? $_REQUEST['api_key'] ?? '';
if (empty($_SESSION['admin_user']) && $providedKey !== $config['api']['api_key']) {
    apiResponse(false, 'Unauthorized: Invalid or missing API key', [], 401);
}
if (!empty($_SESSION['admin_user']) && !in_array($_SESSION['admin_user']['role'] ?? '', ['admin', 'scanner'], true)) {
    apiResponse(false, 'Unauthorized: Account is not permitted to scan tickets.', [], 403);
}

// 2. Parse Input (JSON body or standard Form POST)
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true) ?: $_POST;

$guid       = trim($input['guid'] ?? '');
$location   = trim($input['location'] ?? 'Registration');
$eventDay   = trim($input['event_day'] ?? '');
$operator   = trim($input['operator'] ?? 'Scanner App');
$deviceInfo = trim($input['device_info'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Mobile Device'));
$allowDuplicate = filter_var($input['allow_duplicate'] ?? false, FILTER_VALIDATE_BOOLEAN);

if (!preg_match('/^[A-Z]{2}[0-9]{4}$/', $guid)) {
    apiResponse(false, 'Invalid ticket code. Expected 2 uppercase letters followed by 4 digits.', [], 400);
}

// Allowed locations check
$allowedLocations = array_keys($config['api']['allowed_locations']);
if (!in_array($location, $allowedLocations, true)) {
    apiResponse(false, "Invalid location: '$location'. Allowed: " . implode(', ', $allowedLocations), [], 400);
}

// Auto-determine day if not provided
if (empty($eventDay)) {
    $currentDayName = date('l'); // e.g. Saturday or Sunday
    if ($currentDayName === 'Saturday') {
        $eventDay = 'day_1';
    } elseif ($currentDayName === 'Sunday') {
        $eventDay = 'day_2';
    } else {
        $eventDay = 'day_1'; // Default fallback to Day 1
    }
}

// Validate event_day is a known day
$validDays = array_keys($config['api']['event_days']);
if (!in_array($eventDay, $validDays, true)) {
    apiResponse(false, "Invalid event day: '$eventDay'. Allowed: " . implode(', ', $validDays), [], 400);
}

// Resolve display label for the day
$eventDayLabel = $config['api']['event_days'][$eventDay] ?? $eventDay;

try {
    $db = Database::getConnection();

    // 3. Find attendee by ticket code
    $stmt = $db->prepare("SELECT * FROM attendees WHERE guid = ?");
    $stmt->bind_param('s', $guid);
    $stmt->execute();
    $res = $stmt->get_result();
    $attendee = $res->fetch_assoc();

    if (!$attendee) {
        apiResponse(false, "Check-in failed: Attendee with ticket code '$guid' not found in system.", [
            'guid' => $guid,
            'status' => 'NOT_FOUND'
        ], 404);
    }

    $attendeeId = (int)$attendee['id'];
    $isFirstTimeRegistration = false;
    $scheduleEmailSent = false;

    // A ticket can only be checked in once at the same station on the same day.
    $duplicateStmt = $db->prepare("
        SELECT id, timestamp
        FROM checkin_logs
        WHERE attendee_id = ? AND location = ? AND event_day = ?
        LIMIT 1
    ");
    $duplicateStmt->bind_param('iss', $attendeeId, $location, $eventDay);
    $duplicateStmt->execute();
    $duplicate = $duplicateStmt->get_result()->fetch_assoc();
    if ($duplicate && !$allowDuplicate) {
        apiResponse(false, "Ticket already checked in at {$location} ({$eventDayLabel}).", [
            'guid' => $guid,
            'status' => 'ALREADY_SCANNED',
            'existing_log_id' => (int)$duplicate['id'],
            'existing_timestamp' => $duplicate['timestamp'],
        ], 409);
    }

    // 4. If scanning at Registration Desk and not yet registered
    if ($location === 'Registration') {
        if ((int)$attendee['registered_checked_in'] === 0) {
            $isFirstTimeRegistration = true;
            $now = date('Y-m-d H:i:s');
            
            $upStmt = $db->prepare("UPDATE attendees SET registered_checked_in = 1, first_checked_in_at = ? WHERE id = ?");
            $upStmt->bind_param('si', $now, $attendeeId);
            $upStmt->execute();

            // Send schedule and welcome email
            if ((int)$attendee['welcome_email_sent'] === 0) {
                $mailRes = MailService::sendWelcomeScheduleEmail($attendee, $location, $eventDayLabel);
                if ($mailRes['success']) {
                    $scheduleEmailSent = true;
                    $wStmt = $db->prepare("UPDATE attendees SET welcome_email_sent = 1, welcome_email_at = ? WHERE id = ?");
                    $wStmt->bind_param('si', $now, $attendeeId);
                    $wStmt->execute();
                }
            }
        }
    }

    // 5. Insert one check-in log for this ticket at this station and event day.
    $logStmt = $db->prepare("
        INSERT INTO checkin_logs (attendee_id, location, event_day, operator_type, operator_name, device_info, timestamp)
        VALUES (?, ?, ?, 'scanner_app', ?, ?, NOW())
    ");
    $logStmt->bind_param('issss', $attendeeId, $location, $eventDay, $operator, $deviceInfo);
    $logStmt->execute();
    $logId = $db->insert_id;

    // Fetch total check-in count for this attendee across all rooms
    $countStmt = $db->prepare("SELECT COUNT(*) as total_scans FROM checkin_logs WHERE attendee_id = ?");
    $countStmt->bind_param('i', $attendeeId);
    $countStmt->execute();
    $totalScans = $countStmt->get_result()->fetch_assoc()['total_scans'] ?? 1;

    apiResponse(true, "Check-in successful at {$location} ({$eventDayLabel})", [
        'attendee' => [
            'id'                     => $attendeeId,
            'guid'                   => $attendee['guid'],
            'full_name_greek'        => $attendee['full_name_greek'],
            'full_name_latin'        => $attendee['full_name_latin'],
            'email'                  => $attendee['email'],
            'ticket_type'            => $attendee['ticket_type'],
            'first_time_checkin'     => $isFirstTimeRegistration,
            'registered_checked_in'  => true,
            'total_scans'            => (int)$totalScans,
            'schedule_email_sent'    => $scheduleEmailSent,
        ],
        'scan_info' => [
            'log_id'      => $logId,
            'location'    => $location,
            'event_day'   => $eventDay,
            'timestamp'   => date('Y-m-d H:i:s'),
        ]
    ]);

} catch (Exception $e) {
    apiResponse(false, 'Database / Server error: ' . $e->getMessage(), [], 500);
}
