<?php
/**
 * FOSSCOMM 2026 - Real-Time Stats API
 * Endpoint: GET /api/stats.php
 */

require_once __DIR__ . '/../includes/db.php';

$config = require __DIR__ . '/../config.php';

// Allow session authentication or API key authentication
$sessionAuth = isset($_SESSION['admin_user']);
$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? $_REQUEST['api_key'] ?? '';
$keyAuth     = ($providedKey === $config['api']['api_key']);

if (!$sessionAuth && !$keyAuth) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// A logged-in scanner is limited to camera check-in and must not retrieve
// dashboard statistics. Trusted API-key integrations retain their access.
if ($sessionAuth && ($_SESSION['admin_user']['role'] ?? '') !== 'admin' && !$keyAuth) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Scanner accounts do not have access to statistics.']);
    exit;
}

$format = strtolower(trim($_GET['format'] ?? 'json'));
header($format === 'csv' ? 'Content-Type: text/csv; charset=utf-8' : 'Content-Type: application/json; charset=utf-8');

function statsQuery(mysqli $db, string $query, string $types, array $params): mysqli_result {
    $stmt = $db->prepare($query);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result();
}

try {
    $db = Database::getConnection();

    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
    $location = trim($_GET['location'] ?? '');
    $eventDay = trim($_GET['event_day'] ?? '');
    $attendeeType = trim($_GET['attendee_type'] ?? '');

    if (!isset($config['api']['allowed_locations'][$location])) {
        $location = '';
    }
    if (!in_array($eventDay, array_keys($config['api']['event_days']), true)) {
        $eventDay = '';
    }
    if (!in_array($attendeeType, ['Attendee', 'Speaker'], true)) {
        $attendeeType = '';
    }

    $scanWhere = ['1=1'];
    $scanParams = [];
    $scanTypes = '';
    if ($from !== '') {
        $scanWhere[] = 'DATE(l.timestamp) >= ?';
        $scanParams[] = $from;
        $scanTypes .= 's';
    }
    if ($to !== '') {
        $scanWhere[] = 'DATE(l.timestamp) <= ?';
        $scanParams[] = $to;
        $scanTypes .= 's';
    }
    if ($location !== '') {
        $scanWhere[] = 'l.location = ?';
        $scanParams[] = $location;
        $scanTypes .= 's';
    }
    if ($eventDay !== '') {
        $scanWhere[] = 'l.event_day = ?';
        $scanParams[] = $eventDay;
        $scanTypes .= 's';
    }
    if ($attendeeType !== '') {
        $scanWhere[] = 'a.attendee_type = ?';
        $scanParams[] = $attendeeType;
        $scanTypes .= 's';
    }
    $scanWhereSql = implode(' AND ', $scanWhere);

    $attendeeWhere = ['1=1'];
    $attendeeParams = [];
    $attendeeTypes = '';
    if ($attendeeType !== '') {
        $attendeeWhere[] = 'attendee_type = ?';
        $attendeeParams[] = $attendeeType;
        $attendeeTypes .= 's';
    }
    $attendeeWhereSql = implode(' AND ', $attendeeWhere);

    if ($format === 'csv') {
        $csvResult = statsQuery($db, "
            SELECT l.timestamp, a.full_name_greek, a.email, a.guid, a.attendee_type,
                   l.location, l.event_day, l.operator_name, l.operator_type
            FROM checkin_logs l
            JOIN attendees a ON l.attendee_id = a.id
            WHERE $scanWhereSql
            ORDER BY l.timestamp DESC
        ", $scanTypes, $scanParams);

        header('Content-Disposition: attachment; filename="fosscomm-checkins.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Timestamp', 'Name', 'Email', 'Ticket Code', 'Type', 'Location', 'Day', 'Operator', 'Operator Type']);
        while ($row = $csvResult->fetch_assoc()) {
            fputcsv($output, $row);
        }
        fclose($output);
        exit;
    }

    $totRes = statsQuery($db, "SELECT COUNT(*) AS total FROM attendees WHERE $attendeeWhereSql", $attendeeTypes, $attendeeParams)->fetch_assoc();
    $totalAttendees = (int)$totRes['total'];

    $regRes = statsQuery($db, "SELECT COUNT(*) AS checked_in FROM attendees WHERE registered_checked_in = 1 AND $attendeeWhereSql", $attendeeTypes, $attendeeParams)->fetch_assoc();
    $totalCheckedIn = (int)$regRes['checked_in'];

    $scanTotal = statsQuery($db, "SELECT COUNT(*) AS total_scans, COUNT(DISTINCT l.attendee_id) AS unique_attendees FROM checkin_logs l JOIN attendees a ON l.attendee_id = a.id WHERE $scanWhereSql", $scanTypes, $scanParams)->fetch_assoc();
    $todayTotal = statsQuery($db, "SELECT COUNT(*) AS total FROM checkin_logs WHERE DATE(timestamp) = CURDATE()", '', [])->fetch_assoc();
    $repeatRate = (int)$scanTotal['total_scans'] > 0
        ? round(max(0, ((int)$scanTotal['total_scans'] - (int)$scanTotal['unique_attendees']) / (int)$scanTotal['total_scans']) * 100, 1)
        : 0;

    $locQuery = statsQuery($db, "
        SELECT location, COUNT(*) as scan_count, COUNT(DISTINCT attendee_id) as unique_attendees
        FROM checkin_logs l JOIN attendees a ON l.attendee_id = a.id
        WHERE $scanWhereSql
        GROUP BY l.location
        ORDER BY scan_count DESC
    ", $scanTypes, $scanParams);
    $byLocation = [];
    while ($row = $locQuery->fetch_assoc()) {
        $byLocation[] = [
            'location'         => $row['location'],
            'scan_count'       => (int)$row['scan_count'],
            'unique_attendees' => (int)$row['unique_attendees']
        ];
    }

    $dayQuery = statsQuery($db, "
        SELECT event_day, COUNT(*) as scan_count, COUNT(DISTINCT attendee_id) as unique_attendees
        FROM checkin_logs l JOIN attendees a ON l.attendee_id = a.id
        WHERE $scanWhereSql
        GROUP BY l.event_day
        ORDER BY scan_count DESC
    ", $scanTypes, $scanParams);
    $byDay = [];
    while ($row = $dayQuery->fetch_assoc()) {
        $byDay[] = [
            'event_day'        => $row['event_day'],
            'scan_count'       => (int)$row['scan_count'],
            'unique_attendees' => (int)$row['unique_attendees']
        ];
    }

    $typeQuery = statsQuery($db, "
        SELECT a.attendee_type, COUNT(*) AS scan_count, COUNT(DISTINCT l.attendee_id) AS unique_attendees
        FROM checkin_logs l JOIN attendees a ON l.attendee_id = a.id
        WHERE $scanWhereSql
        GROUP BY a.attendee_type
        ORDER BY scan_count DESC
    ", $scanTypes, $scanParams);
    $byType = [];
    while ($row = $typeQuery->fetch_assoc()) {
        $byType[] = [
            'attendee_type' => $row['attendee_type'],
            'scan_count' => (int)$row['scan_count'],
            'unique_attendees' => (int)$row['unique_attendees'],
        ];
    }

    $recentQuery = statsQuery($db, "
        SELECT l.id, l.location, l.event_day, l.operator_name, l.timestamp,
               a.full_name_greek, a.full_name_latin, a.email, a.guid, a.attendee_type
        FROM checkin_logs l
        JOIN attendees a ON l.attendee_id = a.id
        WHERE $scanWhereSql
        ORDER BY l.id DESC
        LIMIT 15
    ", $scanTypes, $scanParams);
    $recentScans = [];
    while ($row = $recentQuery->fetch_assoc()) {
        $recentScans[] = $row;
    }

    echo json_encode([
        'success'           => true,
        'total_attendees'   => $totalAttendees,
        'total_checked_in'  => $totalCheckedIn,
        'checkin_percentage'=> $totalAttendees > 0 ? round(($totalCheckedIn / $totalAttendees) * 100, 1) : 0,
        'total_scans'       => (int)$scanTotal['total_scans'],
        'unique_scanned'    => (int)$scanTotal['unique_attendees'],
        'scans_today'       => (int)$todayTotal['total'],
        'repeat_scan_rate'  => $repeatRate,
        'filters'           => ['from' => $from, 'to' => $to, 'location' => $location, 'event_day' => $eventDay, 'attendee_type' => $attendeeType],
        'by_location'       => $byLocation,
        'by_day'            => $byDay,
        'by_type'           => $byType,
        'recent_scans'      => $recentScans,
        'server_time'       => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
