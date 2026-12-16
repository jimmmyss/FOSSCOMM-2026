<?php
/**
 * FOSSCOMM 2026 - Bulk Import & Direct Registration Endpoint
 * Endpoint: POST /api/import.php
 *
 * Supported line formats:
 *   1. FullName;email;type      (e.g. "Γιώργος Παπαδόπουλος;george@example.com;Speaker")
 *   2. FullName;email           (defaults to "Attendee")
 *   (Also accepts comma as delimiter)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/greeklish.php';
require_once __DIR__ . '/../includes/mail_service.php';
require_once __DIR__ . '/../includes/audit.php';

$config = require __DIR__ . '/../config.php';

// Session auth required (must be admin role to import attendees)
if (empty($_SESSION['admin_user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Please login first']);
    exit;
}

if ($_SESSION['admin_user']['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden: Only admin role can import attendees']);
    exit;
}


$bulkData = trim($_POST['bulk_data'] ?? '');
$defaultType = trim($_POST['default_type'] ?? 'Attendee'); // 'Attendee' or 'Speaker'
if (!in_array($defaultType, ['Attendee', 'Speaker'], true)) {
    $defaultType = 'Attendee';
}
$sendEmailImmediately = !empty($_POST['send_email']);

if (empty($bulkData)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No attendee data provided. Format: FullName;email or FullName;email;type']);
    exit;
}

function generateTicketCode(mysqli $db): string {
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $digits = '0123456789';
    $checkStmt = $db->prepare('SELECT 1 FROM attendees WHERE guid = ? LIMIT 1');

    do {
        $code = $letters[random_int(0, strlen($letters) - 1)]
            . $letters[random_int(0, strlen($letters) - 1)];
        for ($i = 0; $i < 4; $i++) {
            $code .= $digits[random_int(0, strlen($digits) - 1)];
        }

        $checkStmt->bind_param('s', $code);
        $checkStmt->execute();
        $exists = $checkStmt->get_result()->num_rows > 0;
    } while ($exists);

    $checkStmt->close();
    return $code;
}

try {
    $db = Database::getConnection();

    // A mail-enabled bulk import is synchronous; allow a batch such as 50
    // recipients to finish instead of being interrupted by PHP's request timer.
    if ($sendEmailImmediately) {
        @set_time_limit(0);
    }

    $lines = preg_split("/\r\n|\n|\r/", $bulkData);
    $importedCount = 0;
    $updatedCount  = 0;
    $failedCount   = 0;
    $emailsSent    = 0;
    $emailsFailed  = 0;
    $errors        = [];
    $emailResults  = [];

    $checkStmt = $db->prepare("SELECT id, guid, full_name_greek, full_name_latin, email, attendee_type, ticket_type, initial_email_sent FROM attendees WHERE email = ?");
    $insertStmt = $db->prepare("
        INSERT INTO attendees (guid, full_name_greek, full_name_latin, email, attendee_type, ticket_type, initial_email_sent, initial_email_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $updateStmt = $db->prepare("
        UPDATE attendees SET full_name_greek = ?, full_name_latin = ?, attendee_type = ?, ticket_type = ? WHERE id = ?
    ");
    $markEmailStmt = $db->prepare("UPDATE attendees SET initial_email_sent = 1, initial_email_at = NOW() WHERE id = ?");

    foreach ($lines as $lineIndex => $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) {
            continue;
        }

        // Support semicolon or tab or comma delimiter
        $parts = preg_split('/[;\t]/', $line);
        if (count($parts) < 2) {
            $parts = explode(',', $line);
        }

        if (count($parts) < 2) {
            $failedCount++;
            $errors[] = "Line " . ($lineIndex + 1) . ": Invalid format. Must be 'FullName;email' or 'FullName;email;type'";
            continue;
        }

        $fullNameGreek = trim($parts[0]);
        $email = trim(filter_var($parts[1], FILTER_SANITIZE_EMAIL));

        // Determine Attendee / Speaker type
        $typeCandidate = isset($parts[2]) ? trim($parts[2]) : '';
        if (strcasecmp($typeCandidate, 'speaker') === 0 || strcasecmp($typeCandidate, 'ομιλητής') === 0) {
            $attendeeType = 'Speaker';
            $ticketType = 'Speaker All-Access Pass';
        } elseif (strcasecmp($typeCandidate, 'attendee') === 0 || strcasecmp($typeCandidate, 'σύνεδρος') === 0) {
            $attendeeType = 'Attendee';
            $ticketType = 'General Admission';
        } else {
            $attendeeType = $defaultType;
            $ticketType = ($attendeeType === 'Speaker') ? 'Speaker All-Access Pass' : 'General Admission';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $failedCount++;
            $errors[] = "Line " . ($lineIndex + 1) . ": Invalid email address '$email'";
            continue;
        }

        // Convert Greek to Greeklish / Latin
        $fullNameLatin = Greeklish::convert($fullNameGreek);

        // Check if attendee already exists
        $checkStmt->bind_param('s', $email);
        $checkStmt->execute();
        $existing = $checkStmt->get_result()->fetch_assoc();

        $guid = '';
        $attendeeId = null;

        if ($existing) {
            $attendeeId = (int)$existing['id'];
            $guid = preg_match('/^[A-Z]{2}[0-9]{4}$/', $existing['guid'])
                ? $existing['guid']
                : generateTicketCode($db);
            if ($guid !== $existing['guid']) {
                $guidUpdateStmt = $db->prepare('UPDATE attendees SET guid = ? WHERE id = ?');
                $guidUpdateStmt->bind_param('si', $guid, $attendeeId);
                $guidUpdateStmt->execute();
                $guidUpdateStmt->close();
            }
            $updateStmt->bind_param('ssssi', $fullNameGreek, $fullNameLatin, $attendeeType, $ticketType, $attendeeId);
            $updateStmt->execute();
            $updatedCount++;
        } else {
            $guid = generateTicketCode($db);
            $initialEmailSent = 0;
            $initialEmailAt = null;

            $insertStmt->bind_param('ssssssis', $guid, $fullNameGreek, $fullNameLatin, $email, $attendeeType, $ticketType, $initialEmailSent, $initialEmailAt);
            $insertStmt->execute();
            $attendeeId = $db->insert_id;
            $importedCount++;
        }

        // Send Email if requested
        if ($sendEmailImmediately) {
            $attendeeRecord = [
                'id'              => $attendeeId,
                'guid'            => $guid,
                'full_name_greek' => $fullNameGreek,
                'full_name_latin' => $fullNameLatin,
                'email'           => $email,
                'attendee_type'   => $attendeeType,
                'ticket_type'     => $ticketType,
            ];

            $mailRes = MailService::sendRegistrationPassEmail($attendeeRecord);
            if ($mailRes['success']) {
                $markEmailStmt->bind_param('i', $attendeeId);
                $markEmailStmt->execute();
                $emailsSent++;
                $emailResults[] = [
                    'line' => $lineIndex + 1, 'email' => $email, 'name' => $fullNameGreek,
                    'status' => 'accepted', 'message_id' => $mailRes['message_id'] ?? null,
                ];
                AuditLogger::record($db, 'email_send', 'success', [
                    'source' => 'bulk_import', 'email_type' => 'registration_pass',
                    'recipient' => $email, 'guid' => $guid, 'message_id' => $mailRes['message_id'] ?? null,
                ], (int)$_SESSION['admin_user']['id'], $attendeeId);
            } else {
                $emailsFailed++;
                $mailError = $mailRes['error'] ?? 'Unknown mail error';
                $errors[] = "Failed sending ticket email to $email: " . $mailError;
                $emailResults[] = [
                    'line' => $lineIndex + 1, 'email' => $email, 'name' => $fullNameGreek,
                    'status' => 'failed', 'error' => $mailError,
                ];
                AuditLogger::record($db, 'email_send', 'failure', [
                    'source' => 'bulk_import', 'email_type' => 'registration_pass',
                    'recipient' => $email, 'guid' => $guid, 'error' => $mailError,
                ], (int)$_SESSION['admin_user']['id'], $attendeeId);
            }
        }
    }

    AuditLogger::record($db, 'import', 'success', [
        'imported_count' => $importedCount,
        'updated_count'  => $updatedCount,
        'failed_count'   => $failedCount,
        'emails_sent'    => $emailsSent,
        'emails_failed'  => $emailsFailed,
        'send_email'     => $sendEmailImmediately,
    ], (int)$_SESSION['admin_user']['id']);

    echo json_encode([
        'success'        => true,
        'message'        => "Import completed! Imported: $importedCount, Updated: $updatedCount, Failed: $failedCount, Emails accepted by SMTP: $emailsSent, Email failures: $emailsFailed",
        'imported_count' => $importedCount,
        'updated_count'  => $updatedCount,
        'failed_count'   => $failedCount,
        'emails_sent'    => $emailsSent,
        'emails_failed'  => $emailsFailed,
        'errors'         => $errors,
        'email_results'  => $emailResults,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if (isset($db) && $db instanceof mysqli) {
        AuditLogger::record($db, 'import', 'failure', ['reason' => 'server_error'], (int)$_SESSION['admin_user']['id']);
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
