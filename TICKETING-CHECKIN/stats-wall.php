<?php
/** Public, aggregate-only event statistics display. */
require_once __DIR__ . '/includes/db.php';

$stats = [
    'attendees' => 0,
    'checked_in' => 0,
    'scans' => 0,
    'today' => 0,
    'new_today' => 0,
    'new_week' => 0,
    'registration_days' => [],
    'registration_hours' => [],
    'checkin_hours' => [],
    'days' => [],
];
$available = false;

try {
    $db = Database::getConnection();
    $config = require __DIR__ . '/config.php';
    date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Athens');
    $summary = $db->query("SELECT
        (SELECT COUNT(*) FROM attendees) AS attendees,
        (SELECT COUNT(*) FROM attendees WHERE registered_checked_in = 1) AS checked_in,
        (SELECT COUNT(*) FROM attendees WHERE DATE(created_at) = CURRENT_DATE()) AS new_today,
        (SELECT COUNT(*) FROM attendees WHERE created_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 DAY)) AS new_week,
        (SELECT COUNT(*) FROM checkin_logs) AS scans,
        (SELECT COUNT(*) FROM checkin_logs WHERE DATE(timestamp) = CURRENT_DATE()) AS today")->fetch_assoc();
    $stats['attendees'] = (int)$summary['attendees'];
    $stats['checked_in'] = (int)$summary['checked_in'];
    $stats['new_today'] = (int)$summary['new_today'];
    $stats['new_week'] = (int)$summary['new_week'];
    $stats['scans'] = (int)$summary['scans'];
    $stats['today'] = (int)$summary['today'];

    $result = $db->query('SELECT event_day, COUNT(*) AS total FROM checkin_logs GROUP BY event_day ORDER BY event_day');
    while ($row = $result->fetch_assoc()) {
        $stats['days'][] = ['label' => (string)$row['event_day'], 'total' => (int)$row['total']];
    }
    $result = $db->query("SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS registration_hour, COUNT(*) AS total
        FROM attendees WHERE created_at >= DATE_SUB(NOW(), INTERVAL 23 HOUR)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d %H') ORDER BY registration_hour");
    while ($row = $result->fetch_assoc()) {
        $stats['registration_hours'][] = ['label' => date('H:i', strtotime($row['registration_hour'])), 'total' => (int)$row['total']];
    }
    $result = $db->query("SELECT DATE_FORMAT(timestamp, '%Y-%m-%d %H:00:00') AS checkin_hour, COUNT(*) AS total
        FROM checkin_logs WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 23 HOUR)
        GROUP BY DATE_FORMAT(timestamp, '%Y-%m-%d %H') ORDER BY checkin_hour");
    while ($row = $result->fetch_assoc()) {
        $stats['checkin_hours'][] = ['label' => date('H:i', strtotime($row['checkin_hour'])), 'total' => (int)$row['total']];
    }
    $available = true;
} catch (Throwable $e) {
    error_log('Public stats wall unavailable: ' . $e->getMessage());
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
function wallEscape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function wallBars(array $items): string {
    if (!$items) return '<p class="empty">No check-ins yet</p>';
    $max = max(array_column($items, 'total')) ?: 1;
    $html = '';
    foreach ($items as $item) {
        $width = max(2, (int)round($item['total'] / $max * 100));
        $html .= '<div class="bar-row"><div class="bar-label">' . wallEscape($item['label']) . '</div><div class="bar-track"><div class="bar" style="width:' . $width . '%"></div></div><div class="bar-value">' . number_format($item['total']) . '</div></div>';
    }
    return $html;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <title>FOSSCOMM 2026 — Live Stats</title>
    <style>
        :root{color-scheme:light;--blue:#0033FF;--ink:#111827;--muted:#64748b;--paper:#FAFAF7;--green:#00a86b;--orange:#ff6900;--line:#e5e7eb}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:var(--paper);color:var(--ink);font:16px/1.45 Inter,Geist,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;padding:clamp(20px,4vw,56px)}
        .topbar{display:flex;align-items:center;justify-content:space-between;gap:20px;max-width:1440px;margin:0 auto 38px}.brand{display:flex;align-items:center;gap:14px}.brand img{width:58px;height:58px;object-fit:contain;background:white;border:1px solid var(--line);border-radius:14px;padding:6px}.brand h1{font:800 clamp(25px,3.5vw,43px)/1.05 "Space Grotesk",Inter,sans-serif;letter-spacing:-.045em;margin:0}.brand p{margin:6px 0 0;color:var(--muted)}.live{white-space:nowrap;color:var(--green);font-size:12px;font-weight:800;letter-spacing:.1em}.live:before{content:"";display:inline-block;width:9px;height:9px;background:var(--green);border-radius:50%;margin-right:9px;box-shadow:0 0 0 4px #00a86b1c}
        main{max-width:1440px;margin:auto}.eyebrow{font:700 12px "JetBrains Mono",monospace;letter-spacing:.1em;text-transform:uppercase;color:var(--blue);margin:0 0 12px}.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}.card,.panel{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 8px 24px #0f172a0a}.card{padding:clamp(20px,2.5vw,32px);position:relative;overflow:hidden}.card:after{content:"";position:absolute;width:5px;inset:0 auto 0 0;background:var(--blue)}.card:nth-child(2):after{background:var(--green)}.card:nth-child(3):after{background:var(--orange)}.card:nth-child(4):after{background:#7c3aed}.metric{font:800 clamp(42px,5.4vw,70px)/1 "Space Grotesk",Inter,sans-serif;letter-spacing:-.06em;color:var(--blue);font-variant-numeric:tabular-nums}.card:nth-child(2) .metric{color:var(--green)}.card:nth-child(3) .metric{color:var(--orange)}.card:nth-child(4) .metric{color:#7c3aed}.caption{color:var(--muted);margin-top:12px;text-transform:uppercase;letter-spacing:.08em;font-size:11px;font-weight:800}
        .panels{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}.panel{padding:clamp(22px,3vw,32px);min-height:250px}.panel h2{font:700 21px "Space Grotesk",Inter,sans-serif;margin:0 0 24px}.bar-row{display:grid;grid-template-columns:minmax(90px,.7fr) 2fr 54px;align-items:center;gap:14px;margin:17px 0}.bar-label{color:#475569;overflow-wrap:anywhere;font-size:14px}.bar-track{height:11px;background:#eef2ff;border-radius:20px;overflow:hidden}.bar{height:100%;border-radius:20px;background:linear-gradient(90deg,var(--blue),#5277ff)}.bar-value{text-align:right;font:700 13px "JetBrains Mono",monospace}.empty,.foot{color:var(--muted)}.foot{text-align:center;margin:28px 0 0;font-size:13px}.warning{padding:10px 14px;border:1px solid #f59e0b55;color:#92400e;background:#fffbeb;border-radius:12px}.site-link{color:var(--blue);text-decoration:none;font-weight:700}
        @media(max-width:850px){.cards{grid-template-columns:repeat(2,1fr)}.panels{grid-template-columns:1fr}}@media(max-width:500px){body{padding:18px}.cards{gap:10px}.card{padding:18px}.bar-row{grid-template-columns:80px 1fr 42px;gap:8px}.brand img{width:44px;height:44px}.live{font-size:10px}}
    </style>
</head>
<body>
<header class="topbar"><a class="brand site-link" href="https://2026.fosscomm.gr" aria-label="FOSSCOMM 2026 website"><img src="/assets/img/fosscomm-logo.svg" alt=""><div><h1>FOSSCOMM 2026</h1><p>A community-powered open source conference</p></div></a><div class="live">LIVE · UPDATES EVERY MINUTE</div></header>
<main>
    <?php if (!$available): ?><p class="warning">Live statistics are temporarily unavailable.</p><?php endif; ?>
    <p class="eyebrow">Community at a glance · Athens, Greece</p>
    <section class="cards" aria-label="Event totals">
        <article class="card"><div class="metric"><?= number_format($stats['attendees']) ?></div><div class="caption">Community registrations</div></article>
        <article class="card"><div class="metric"><?= number_format($stats['new_today']) ?></div><div class="caption">New registrations today</div></article>
        <article class="card"><div class="metric"><?= number_format($stats['checked_in']) ?></div><div class="caption">People checked in</div></article>
        <article class="card"><div class="metric"><?= number_format($stats['today']) ?></div><div class="caption">Check-ins today</div></article>
    </section>
    <section class="panels" aria-label="Check-in breakdowns">
        <article class="panel"><h2>New registrations · per hour (last 24 hours)</h2><?= wallBars($stats['registration_hours']) ?></article>
        <article class="panel"><h2>Check-ins · per hour (last 24 hours)</h2><?= wallBars($stats['checkin_hours']) ?></article>
        <article class="panel"><h2>Check-ins by event day</h2><?= wallBars($stats['days']) ?></article>
    </section>
    <p class="foot"> <a class="site-link" href="https://2026.fosscomm.gr">2026.fosscomm.gr</a></p>
</main>
</body>
</html>