<?php
/** Admin-only registration attendance report with Excel-compatible CSV and print-to-PDF. */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['admin_user'])) {
    header('Location: /index.php?action=login');
    exit;
}
if (($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Forbidden: administrator access required.');
}

$config = require __DIR__ . '/config.php';
$days = $config['api']['event_days'] ?? ['day_1' => 'Day 1', 'day_2' => 'Day 2'];
$dayKeys = array_slice(array_keys($days), 0, 2);
$day1 = $dayKeys[0] ?? 'day_1';
$day2 = $dayKeys[1] ?? 'day_2';
$day1Label = $days[$day1] ?? 'Day 1';
$day2Label = $days[$day2] ?? 'Day 2';
$db = Database::getConnection();

$rows = $db->query("
    SELECT a.id, a.full_name_greek, a.full_name_latin, a.email, a.attendee_type, a.ticket_type,
           a.created_at,
           MIN(CASE WHEN l.event_day = '" . $db->real_escape_string($day1) . "' THEN l.timestamp END) AS day1_first,
           MAX(CASE WHEN l.event_day = '" . $db->real_escape_string($day1) . "' THEN l.timestamp END) AS day1_last,
           COUNT(CASE WHEN l.event_day = '" . $db->real_escape_string($day1) . "' THEN 1 END) AS day1_scans,
           MIN(CASE WHEN l.event_day = '" . $db->real_escape_string($day2) . "' THEN l.timestamp END) AS day2_first,
           MAX(CASE WHEN l.event_day = '" . $db->real_escape_string($day2) . "' THEN l.timestamp END) AS day2_last,
           COUNT(CASE WHEN l.event_day = '" . $db->real_escape_string($day2) . "' THEN 1 END) AS day2_scans
    FROM attendees a
    LEFT JOIN checkin_logs l ON l.attendee_id = a.id
    GROUP BY a.id, a.full_name_greek, a.full_name_latin, a.email, a.attendee_type, a.ticket_type, a.created_at
    ORDER BY a.full_name_latin, a.email
")->fetch_all(MYSQLI_ASSOC);

$counts = ['day1' => 0, 'day2' => 0, 'both' => 0, 'one' => 0, 'none' => 0];
foreach ($rows as &$row) {
    $row['day1_scans'] = (int)$row['day1_scans'];
    $row['day2_scans'] = (int)$row['day2_scans'];
    $hasDay1 = $row['day1_scans'] > 0;
    $hasDay2 = $row['day2_scans'] > 0;
    $counts['day1'] += (int)$hasDay1;
    $counts['day2'] += (int)$hasDay2;
    if ($hasDay1 && $hasDay2) {
        $counts['both']++;
        $row['attendance'] = 'Both days';
    } elseif ($hasDay1 || $hasDay2) {
        $counts['one']++;
        $row['attendance'] = $hasDay1 ? $day1Label : $day2Label;
    } else {
        $counts['none']++;
        $row['attendance'] = 'Not attended';
    }
}
unset($row);

if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'fosscomm-registration-attendance-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8 BOM.
    fputcsv($out, ['Full name (Latin)', 'Full name (Greek)', 'Email', 'Attendee type', 'Ticket type', 'Registered at', $day1Label . ' first check-in', $day1Label . ' last check-in', $day1Label . ' scans', $day2Label . ' first check-in', $day2Label . ' last check-in', $day2Label . ' scans', 'Attendance summary']);
    foreach ($rows as $row) {
        fputcsv($out, [$row['full_name_latin'], $row['full_name_greek'], $row['email'], $row['attendee_type'], $row['ticket_type'], $row['created_at'], $row['day1_first'], $row['day1_last'], $row['day1_scans'], $row['day2_first'], $row['day2_last'], $row['day2_scans'], $row['attendance']]);
    }
    fclose($out);
    exit;
}

function reportEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registration Attendance Report — FOSSCOMM 2026</title>
    <style>
        :root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f3f6fb}*{box-sizing:border-box}body{margin:0}.wrap{max-width:1440px;margin:0 auto;padding:28px 20px 48px}header,.card{background:#fff;border:1px solid #e1e7f0;border-radius:16px;padding:22px;margin-bottom:18px;box-shadow:0 5px 20px #13294b0a}header{display:flex;align-items:center;justify-content:space-between;gap:16px}h1{margin:0;font-size:24px}h2{font-size:17px;margin:0 0 16px}.sub{color:#68758a;margin:7px 0 0}.actions{display:flex;gap:10px;flex-wrap:wrap}a.button,button{border:0;border-radius:9px;padding:11px 15px;font:600 14px inherit;text-decoration:none;cursor:pointer}.primary{background:#0033ff;color:#fff}.secondary{background:#edf1f7;color:#26354c}.metrics{display:grid;grid-template-columns:repeat(5,minmax(120px,1fr));gap:12px}.metric{padding:16px;border:1px solid #e4e9f1;border-radius:12px}.metric strong{display:block;font-size:25px;margin-bottom:4px}.metric span{font-size:12px;color:#66748a}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;font-size:12px;white-space:nowrap}th,td{padding:10px 9px;border-bottom:1px solid #e7ebf2;text-align:left}th{background:#f5f7fb;color:#536179;position:sticky;top:0}td.email{white-space:normal;min-width:190px}.muted{color:#8792a3}.badge{display:inline-block;border-radius:20px;padding:4px 8px;background:#edf1f7;font-size:11px}.badge.both{background:#dcfce9;color:#087443}.badge.one{background:#e7edff;color:#2547c8}.badge.none{color:#64748b}@media(max-width:800px){.metrics{grid-template-columns:repeat(2,1fr)}header{align-items:flex-start;flex-direction:column}.wrap{padding:14px 10px}}@media print{body{background:#fff;font-size:10px}.wrap{max-width:none;padding:0}header,.card{box-shadow:none;border:0;padding:8px;margin:0 0 10px}.actions{display:none}.table-wrap{overflow:visible}table{font-size:8px;white-space:normal}th,td{padding:5px 4px;position:static}thead{display:table-header-group}tr{break-inside:avoid}.metrics{grid-template-columns:repeat(5,1fr)}h1{font-size:18px}}
    </style>
</head>
<body>
<main class="wrap">
    <header>
        <div><h1>Registration &amp; Attendance Report</h1><p class="sub">FOSSCOMM 2026 · Generated <?= reportEscape(date('Y-m-d H:i')) ?> · Check-in times use the database server time.</p></div>
        <div class="actions"><a class="button secondary" href="/index.php">Back to admin</a><a class="button primary" href="?export=csv">Download Excel CSV</a><button class="secondary" type="button" onclick="window.print()">Print / Save as PDF</button></div>
    </header>
    <section class="card"><h2>Attendance overview</h2><div class="metrics">
        <div class="metric"><strong><?= count($rows) ?></strong><span>Total registrations</span></div>
        <div class="metric"><strong><?= $counts['day1'] ?></strong><span><?= reportEscape($day1Label) ?> attended</span></div>
        <div class="metric"><strong><?= $counts['day2'] ?></strong><span><?= reportEscape($day2Label) ?> attended</span></div>
        <div class="metric"><strong><?= $counts['both'] ?></strong><span>Attended both days</span></div>
        <div class="metric"><strong><?= $counts['one'] ?></strong><span>Attended one day · <?= $counts['none'] ?> attended neither</span></div>
    </div></section>
    <section class="card"><h2>Registrations and check-in dates / times</h2><div class="table-wrap"><table>
        <thead><tr><th>Name (Latin)</th><th>Name (Greek)</th><th>Email</th><th>Type</th><th>Registered</th><th><?= reportEscape($day1Label) ?> first / last</th><th>Scans</th><th><?= reportEscape($day2Label) ?> first / last</th><th>Scans</th><th>Attendance</th></tr></thead>
        <tbody><?php foreach ($rows as $row): ?><tr>
            <td><?= reportEscape($row['full_name_latin']) ?></td><td><?= reportEscape($row['full_name_greek']) ?></td><td class="email"><?= reportEscape($row['email']) ?></td><td><?= reportEscape($row['attendee_type']) ?></td><td><?= reportEscape($row['created_at']) ?></td>
            <td><?= $row['day1_first'] ? reportEscape($row['day1_first']) . '<br><span class="muted">' . reportEscape($row['day1_last']) . '</span>' : '<span class="muted">—</span>' ?></td><td><?= $row['day1_scans'] ?></td>
            <td><?= $row['day2_first'] ? reportEscape($row['day2_first']) . '<br><span class="muted">' . reportEscape($row['day2_last']) . '</span>' : '<span class="muted">—</span>' ?></td><td><?= $row['day2_scans'] ?></td>
            <td><span class="badge <?= $row['attendance'] === 'Both days' ? 'both' : ($row['attendance'] === 'Not attended' ? 'none' : 'one') ?>"><?= reportEscape($row['attendance']) ?></span></td>
        </tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="10" class="muted">No registrations found.</td></tr><?php endif; ?></tbody>
    </table></div></section>
</main>
</body>
</html>