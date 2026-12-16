<?php
/**
 * FOSSCOMM 2026 - Google Forms / Sheets attendee import
 * Endpoint: POST /api/forms_import.php
 *
 * Auth (any one of):
 *   Header  X-API-KEY: <forms_import_key>
 *   JSON    { "api_key": "..." }
 *   Query   ?api_key=...
 *
 * Payload (JSON or form fields). Only name and email are used.
 * Always stored as Attendee. Greek names are converted to Greeklish.
 *
 * Single:
 *   { "name": "Γιώργος Παπαδόπουλος", "email": "george@example.com", "send_email": true }
 *
 * First + last name:
 *   { "first_name": "Γιώργος", "last_name": "Παπαδόπουλος", "email": "george@example.com" }
 *
 * Batch:
 *   { "attendees": [ { "name": "...", "email": "..." } ], "send_email": false }
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/greeklish.php';
require_once __DIR__ . '/../includes/mail_service.php';
require_once __DIR__ . '/../includes/audit.php';

$config = require __DIR__ . '/../config.php';

function formsImportResponse(bool $success, string $message, array $extra = [], int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode(array_merge([
        'success'   => $success,
        'message'   => $message,
        'timestamp' => date('c'),
    ], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    formsImportResponse(false, 'Method not allowed. Use POST.', [], 405);
}

$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$input = is_array($jsonInput) ? $jsonInput : $_POST;

$expectedKey = (string)($config['api']['forms_import_key'] ?? '');
$providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? $input['api_key'] ?? $_REQUEST['api_key'] ?? '');

if ($expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    formsImportResponse(false, 'Unauthorized: invalid or missing API key', [], 401);
}

$sendEmail = filter_var($input['send_email'] ?? false, FILTER_VALIDATE_BOOLEAN);

$records = [];
if (!empty($input['attendees']) && is_array($input['attendees'])) {
    $records = $input['attendees'];
} else {
    $records = [$input];
}

function formsImportNormalizeName(array $row): string
{
    $name = trim((string)($row['name'] ?? $row['full_name'] ?? $row['fullName'] ?? ''));
    if ($name !== '') {
        return preg_replace('/\s+/u', ' ', $name);
    }

    $first = trim((string)($row['first_name'] ?? $row['firstName'] ?? ''));
    $last  = trim((string)($row['last_name'] ?? $row['lastName'] ?? ''));
    return preg_replace('/\s+/u', ' ', trim($first . ' ' . $last));
}

function formsImportNormalizeEmail(array $row): string
{
    $email = trim((string)($row['email'] ?? $row['e-mail'] ?? $row['Email'] ?? ''));
    // Normalize case/outer whitespace only. Do not sanitize malformed input into
    // a different address that could accidentally belong to someone else.
    return strtolower($email);
}

function generateTicketCode(mysqli $db): string
{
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

$attendeeType = 'Attendee';
$ticketType = 'General Admission';

try {
    $db = Database::getConnection();

    if ($sendEmail) {
        @set_time_limit(0);
    }

    $importedCount = 0;
    $updatedCount  = 0;
    $failedCount   = 0;
    $emailsSent    = 0;
    $emailsFailed  = 0;
    $errors        = [];
    $results       = [];

    $checkStmt = $db->prepare('SELECT id, guid, attendee_type, ticket_type, initial_email_sent FROM attendees WHERE email = ?');
    $insertStmt = $db->prepare('
        INSERT INTO attendees (guid, full_name_greek, full_name_latin, email, attendee_type, ticket_type, initial_email_sent, initial_email_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 0, NULL, NOW())
    ');
    $updateStmt = $db->prepare('
        UPDATE attendees SET full_name_greek = ?, full_name_latin = ? WHERE id = ?
    ');
    $markEmailStmt = $db->prepare('UPDATE attendees SET initial_email_sent = 1, initial_email_at = NOW() WHERE id = ?');

    foreach ($records as $index => $row) {
        if (!is_array($row)) {
            $failedCount++;
            $errors[] = 'Row ' . ($index + 1) . ': invalid record';
            continue;
        }

        $fullNameGreek = formsImportNormalizeName($row);
        $email = formsImportNormalizeEmail($row);

        if ($fullNameGreek === '' || $email === '') {
            $failedCount++;
            $errors[] = 'Row ' . ($index + 1) . ': name and email are required';
            continue;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $failedCount++;
            $errors[] = "Row " . ($index + 1) . ": invalid email '$email'";
            continue;
        }

        $fullNameLatin = Greeklish::convert($fullNameGreek);

        $checkStmt->bind_param('s', $email);
        $checkStmt->execute();
        $existing = $checkStmt->get_result()->fetch_assoc();

        $action = 'imported';
        $guid = '';
        $attendeeId = null;
        $savedType = $attendeeType;
        $savedTicket = $ticketType;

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

            // Keep existing role (do not demote a Speaker to Attendee)
            $savedType = $existing['attendee_type'] ?: $attendeeType;
            $savedTicket = $existing['ticket_type'] ?: $ticketType;

            $updateStmt->bind_param('ssi', $fullNameGreek, $fullNameLatin, $attendeeId);
            $updateStmt->execute();
            $updatedCount++;
            $action = 'updated';
        } else {
            $guid = generateTicketCode($db);
            $insertStmt->bind_param('ssssss', $guid, $fullNameGreek, $fullNameLatin, $email, $attendeeType, $ticketType);
            $insertStmt->execute();
            $attendeeId = (int)$db->insert_id;
            $importedCount++;
        }

        $emailStatus = 'skipped';
        if ($sendEmail) {
            $attendeeRecord = [
                'id'              => $attendeeId,
                'guid'            => $guid,
                'full_name_greek' => $fullNameGreek,
                'full_name_latin' => $fullNameLatin,
                'email'           => $email,
                'attendee_type'   => $savedType,
                'ticket_type'     => $savedTicket,
            ];

            $mailRes = MailService::sendRegistrationPassEmail($attendeeRecord);
            if ($mailRes['success']) {
                $markEmailStmt->bind_param('i', $attendeeId);
                $markEmailStmt->execute();
                $emailsSent++;
                $emailStatus = 'sent';
                AuditLogger::record($db, 'email_send', 'success', [
                    'source' => 'forms_import',
                    'email_type' => 'registration_pass',
                    'recipient' => $email,
                    'guid' => $guid,
                    'message_id' => $mailRes['message_id'] ?? null,
                ], null, $attendeeId);
            } else {
                $emailsFailed++;
                $emailStatus = 'failed';
                $mailError = $mailRes['error'] ?? 'Unknown mail error';
                $errors[] = "Failed sending ticket email to $email: " . $mailError;
                AuditLogger::record($db, 'email_send', 'failure', [
                    'source' => 'forms_import',
                    'email_type' => 'registration_pass',
                    'recipient' => $email,
                    'guid' => $guid,
                    'error' => $mailError,
                ], null, $attendeeId);
            }
        }

        $results[] = [
            'row'            => $index + 1,
            'action'         => $action,
            'email'          => $email,
            'name'           => $fullNameGreek,
            'name_greeklish' => $fullNameLatin,
            'attendee_type'  => $savedType,
            'guid'           => $guid,
            'email_status'   => $emailStatus,
        ];
    }

    AuditLogger::record($db, 'forms_import', $failedCount && !$importedCount && !$updatedCount ? 'failure' : 'success', [
        'imported_count' => $importedCount,
        'updated_count'  => $updatedCount,
        'failed_count'   => $failedCount,
        'emails_sent'    => $emailsSent,
        'emails_failed'  => $emailsFailed,
        'send_email'     => $sendEmail,
        'source'         => 'google_forms',
    ]);

    $ok = ($importedCount + $updatedCount) > 0;
    formsImportResponse($ok, $ok
        ? "Import completed. Imported: $importedCount, Updated: $updatedCount, Failed: $failedCount"
        : 'No attendees imported.', [
        'imported_count' => $importedCount,
        'updated_count'  => $updatedCount,
        'failed_count'   => $failedCount,
        'emails_sent'    => $emailsSent,
        'emails_failed'  => $emailsFailed,
        'errors'         => $errors,
        'results'        => $results,
    ], $ok ? 200 : 400);

} catch (Exception $e) {
    if (isset($db) && $db instanceof mysqli) {
        AuditLogger::record($db, 'forms_import', 'failure', ['reason' => 'server_error']);
    }
    formsImportResponse(false, 'Server error: ' . $e->getMessage(), [], 500);
}
