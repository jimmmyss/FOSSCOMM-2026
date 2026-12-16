<?php
/**
 * FOSSCOMM 2026 - Attendees & Logs Query API
 * Endpoint: GET /api/data.php
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/audit.php';
$config = require __DIR__ . '/../config.php';

// Auth check: Must have session or API key
if (empty($_SESSION['admin_user'])) {
    $providedKey = $_SERVER['HTTP_X_API_KEY'] ?? $_REQUEST['api_key'] ?? '';
    if ($providedKey !== $config['api']['api_key']) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

$action = $_GET['action'] ?? 'attendees';

// Scanner accounts are intentionally limited to the check-in endpoint; they
// cannot read attendee records, exports, or operational logs through this API.
if (!empty($_SESSION['admin_user']) && ($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Scanner accounts do not have access to backoffice data.']);
    exit;
}

$db = Database::getConnection();

if ($action === 'attendees') {
    $search = trim($_GET['search'] ?? '');
    $filter = trim($_GET['filter'] ?? 'all'); // 'all', 'checked_in', 'pending'
    $type   = trim($_GET['type'] ?? 'all');   // 'all', 'Attendee', 'Speaker'

    $query = "SELECT * FROM attendees WHERE 1=1";
    $params = [];
    $types = '';

    if (!empty($search)) {
        $query .= " AND (full_name_greek LIKE ? OR full_name_latin LIKE ? OR email LIKE ? OR guid LIKE ?)";
        $wildcard = "%$search%";
        $params[] = $wildcard;
        $params[] = $wildcard;
        $params[] = $wildcard;
        $params[] = $wildcard;
        $types .= 'ssss';
    }

    if ($type === 'Attendee' || $type === 'Speaker') {
        $query .= " AND attendee_type = ?";
        $params[] = $type;
        $types .= 's';
    }

    if ($filter === 'checked_in') {
        $query .= " AND registered_checked_in = 1";
    } elseif ($filter === 'pending') {
        $query .= " AND registered_checked_in = 0";
    }

    $query .= " ORDER BY id DESC LIMIT 500";

    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $attendees = [];
    while ($row = $res->fetch_assoc()) {
        $attendees[] = $row;
    }

    echo json_encode(['success' => true, 'attendees' => $attendees], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'logs') {
    $location = trim($_GET['location'] ?? '');
    $day = trim($_GET['day'] ?? '');
    $search = trim($_GET['search'] ?? '');
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
    $type = trim($_GET['type'] ?? '');

    $query = "
        SELECT l.id, l.location, l.event_day, l.operator_type, l.operator_name, l.device_info, l.timestamp,
               a.full_name_greek, a.full_name_latin, a.email, a.guid, a.attendee_type
        FROM checkin_logs l
        JOIN attendees a ON l.attendee_id = a.id
        WHERE 1=1
    ";
    $params = [];
    $types = '';

    if (!empty($location)) {
        $query .= " AND l.location = ?";
        $params[] = $location;
        $types .= 's';
    }
    if (!empty($day)) {
        $query .= " AND l.event_day = ?";
        $params[] = $day;
        $types .= 's';
    }
    if ($from !== '') {
        $query .= ' AND DATE(l.timestamp) >= ?';
        $params[] = $from;
        $types .= 's';
    }
    if (in_array($type, ['Attendee', 'Speaker'], true)) {
        $query .= ' AND a.attendee_type = ?';
        $params[] = $type;
        $types .= 's';
    }
    if ($search !== '') {
        $query .= ' AND (a.full_name_greek LIKE ? OR a.full_name_latin LIKE ? OR a.email LIKE ? OR a.guid LIKE ? OR l.operator_name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
        $types .= 'sssss';
    }

    $countQuery = 'SELECT COUNT(*) AS total ' . substr($query, strpos($query, 'FROM checkin_logs'));
    $countStmt = $db->prepare($countQuery);
    if (!empty($params)) $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $total = (int)$countStmt->get_result()->fetch_assoc()['total'];

    if (strtolower($_GET['format'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="fosscomm-checkin-logs.csv"');
        $query .= ' ORDER BY l.id DESC';
        $stmt = $db->prepare($query); if (!empty($params)) $stmt->bind_param($types, ...$params); $stmt->execute();
        $out = fopen('php://output', 'w'); fputcsv($out, ['ID','Timestamp','Location','Day','Name','Greeklish','Email','Ticket','Type','Operator','Source','Device']);
        while ($row = $stmt->get_result()->fetch_assoc()) fputcsv($out, $row);
        fclose($out); exit;
    }
    $query .= " ORDER BY l.id DESC LIMIT 500";

    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $logs = [];
    while ($row = $res->fetch_assoc()) {
        $logs[] = $row;
    }

    echo json_encode(['success' => true, 'logs' => $logs, 'total' => $total], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'audit_logs') {
    if (empty($_SESSION['admin_user']) || $_SESSION['admin_user']['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    $auditAction = trim($_GET['audit_action'] ?? '');
    $query = "SELECT id, actor_name, action, status, attendee_id, details, ip_address, created_at
              FROM audit_logs WHERE 1=1";
    $params = [];
    $types = '';
    if ($auditAction !== '') {
        $query .= ' AND action = ?';
        $params[] = $auditAction;
        $types .= 's';
    }
    $query .= ' ORDER BY id DESC LIMIT 500';
    $stmt = $db->prepare($query);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $auditLogs = [];
    while ($row = $res->fetch_assoc()) {
        $row['details'] = json_decode($row['details'] ?? '{}', true) ?: [];
        $auditLogs[] = $row;
    }
    echo json_encode(['success' => true, 'audit_logs' => $auditLogs], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'resend_email') {
    // Only admin can resend emails
    if ($_SESSION['admin_user']['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    $attendeeId = (int)($_POST['attendee_id'] ?? 0);
    $emailType  = $_POST['type'] ?? 'pass';

    $stmt = $db->prepare("SELECT * FROM attendees WHERE id = ?");
    $stmt->bind_param('i', $attendeeId);
    $stmt->execute();
    $attendee = $stmt->get_result()->fetch_assoc();

    if (!$attendee) {
        AuditLogger::record($db, 'resend_email', 'failure', ['email_type' => $emailType, 'reason' => 'attendee_not_found'], (int)$_SESSION['admin_user']['id'], $attendeeId ?: null);
        echo json_encode(['success' => false, 'message' => 'Attendee not found']);
        exit;
    }

    require_once __DIR__ . '/../includes/mail_service.php';

    if ($emailType === 'pass') {
        $res = MailService::sendRegistrationPassEmail($attendee);
        if ($res['success']) {
            $db->query("UPDATE attendees SET initial_email_sent = 1, initial_email_at = NOW() WHERE id = $attendeeId");
        }
    } else {
        $res = MailService::sendWelcomeScheduleEmail($attendee, 'Registration Desk (Manual)', 'day_1');
        if ($res['success']) {
            $db->query("UPDATE attendees SET welcome_email_sent = 1, welcome_email_at = NOW() WHERE id = $attendeeId");
        }
    }

    AuditLogger::record(
        $db,
        'resend_email',
        !empty($res['success']) ? 'success' : 'failure',
        [
            'email_type' => $emailType,
            'email' => $attendee['email'],
            'message_id' => $res['message_id'] ?? null,
            'error' => $res['error'] ?? null,
        ],
        (int)$_SESSION['admin_user']['id'],
        $attendeeId
    );

    AuditLogger::record(
        $db,
        'email_send',
        !empty($res['success']) ? 'success' : 'failure',
        [
            'source' => 'manual_resend',
            'email_type' => $emailType,
            'recipient' => $attendee['email'],
            'guid' => $attendee['guid'],
            'message_id' => $res['message_id'] ?? null,
            'error' => $res['error'] ?? null,
        ],
        (int)$_SESSION['admin_user']['id'],
        $attendeeId
    );

    echo json_encode($res);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
