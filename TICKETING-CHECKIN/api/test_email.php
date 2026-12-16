<?php
/**
 * FOSSCOMM 2026 - Send Test Email Endpoint
 * Endpoint: POST /api/test_email.php
 *
 * Auth: logged-in admin (session)
 * Body (JSON or POST):
 *   template_key: 'pass_email' | 'welcome_schedule_email'
 *   test_email:   recipient address
 *   test_name:    name to use in the test email (default: 'Test User')
 *
 * Sends the selected template to the test address using a simulated attendee record.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mail_service.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/greeklish.php';

$config = require __DIR__ . '/../config.php';

// Admin auth required (same pattern as api/templates.php)
if (empty($_SESSION['admin_user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Please login first']);
    exit;
}

if ($_SESSION['admin_user']['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden: Only admin role can send test emails']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

$templateKey = trim($input['template_key'] ?? 'pass_email');
$testEmail   = trim($input['test_email'] ?? '');
$testName    = trim($input['test_name'] ?? 'Test User');

if ($testEmail === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Test email address is required']);
    exit;
}

if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid email address']);
    exit;
}

if (!in_array($templateKey, ['pass_email', 'welcome_schedule_email'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid template key']);
    exit;
}

try {
    $db = Database::getConnection();

    // Simulated attendee record for the test email
    $testAttendee = [
        'id'              => 0,
        'guid'            => 'TEST12',
        'full_name_greek' => $testName,
        'full_name_latin' => Greeklish::convert($testName),
        'email'           => $testEmail,
        'attendee_type'   => 'Attendee',
        'ticket_type'     => 'General Admission',
    ];

    if ($templateKey === 'welcome_schedule_email') {
        $mailRes = MailService::sendWelcomeScheduleEmail($testAttendee, 'Registration', 'Saturday');
    } else {
        $mailRes = MailService::sendRegistrationPassEmail($testAttendee);
    }

    AuditLogger::record($db, 'test_email', $mailRes['success'] ? 'success' : 'failure', [
        'template'  => $templateKey,
        'recipient' => $testEmail,
        'name'      => $testName,
        'message_id'=> $mailRes['message_id'] ?? null,
        'error'     => $mailRes['error'] ?? null,
    ], (int)$_SESSION['admin_user']['id']);

    echo json_encode([
        'success' => $mailRes['success'],
        'message' => $mailRes['success']
            ? 'Test email sent to ' . htmlspecialchars($testEmail, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401)
            : 'Failed to send test email: ' . ($mailRes['error'] ?? 'Unknown error'),
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if (isset($db) && $db instanceof mysqli) {
        AuditLogger::record($db, 'test_email', 'failure', [
            'template'  => $templateKey,
            'recipient' => $testEmail,
            'reason'    => 'server_error',
        ], (int)($_SESSION['admin_user']['id'] ?? 0));
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Test email endpoint error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (isset($db) && $db instanceof mysqli) {
        try {
            AuditLogger::record($db, 'test_email', 'failure', [
                'template' => $templateKey ?? null,
                'recipient' => $testEmail ?? null,
                'reason' => 'server_error',
            ], (int)($_SESSION['admin_user']['id'] ?? 0));
        } catch (Throwable $auditError) {
            error_log('Test email audit logging failed: ' . $auditError->getMessage());
        }
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error while preparing or sending test email. Check the PHP error log.']);
}