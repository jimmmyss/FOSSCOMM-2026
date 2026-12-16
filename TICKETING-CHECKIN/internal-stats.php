<?php
/** Admin-only registration statistics grouped by attendee email domain. */
require_once __DIR__ . '/includes/db.php';
$config = require __DIR__ . '/config.php';

if (empty($_SESSION['admin_user'])) {
    header('Location: /index.php?action=login');
    exit;
}

if (($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden: administrator access is required.';
    exit;
}

date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Athens');
$domains = [];
$totalRegistrations = 0;
$totalDomains = 0;
$totalCheckedIn = 0;
$error = null;

try {
    $db = Database::getConnection();
    $result = $db->query("SELECT
        CASE
            WHEN LOCATE('@', TRIM(email)) > 1
              AND LOCATE('@', TRIM(email)) < CHAR_LENGTH(TRIM(email))
              AND LOCATE('@', TRIM(email)) = CHAR_LENGTH(TRIM(email)) - LOCATE('@', REVERSE(TRIM(email))) + 1
            THEN LOWER(TRIM(SUBSTRING_INDEX(TRIM(email), '@', -1)))
            ELSE '(invalid or missing domain)'
        END AS email_domain,
        COUNT(*) AS registrations,
        SUM(CASE WHEN registered_checked_in = 1 THEN 1 ELSE 0 END) AS checked_in,
        SUM(CASE WHEN initial_email_sent = 1 THEN 1 ELSE 0 END) AS pass_email_sent
        FROM attendees
        GROUP BY email_domain
        ORDER BY registrations DESC, email_domain ASC");

    while ($row = $result->fetch_assoc()) {
        $row['registrations'] = (int)$row['registrations'];
        $row['checked_in'] = (int)$row['checked_in'];
        $row['pass_email_sent'] = (int)$row['pass_email_sent'];
        $domains[] = $row;
        $totalRegistrations += $row['registrations'];
        $totalCheckedIn += $row['checked_in'];
    }
    $totalDomains = count($domains);
} catch (Throwable $e) {
    error_log('Internal registration stats unavailable: ' . $e->getMessage());
    $error = 'Registration statistics are temporarily unavailable.';
}

function internalStatsEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registration Stats by Email Domain · FOSSCOMM 2026</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: { extend: { colors: { brand: { blue: '#0033FF', darkblue: '#001fa3' } } } }
        };
    </script>
    <script>
        try {
            if ((localStorage.getItem('fc_theme') || 'dark') === 'dark') document.documentElement.classList.add('dark');
        } catch (error) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>body{font-family:Inter,sans-serif}.font-display{font-family:'Space Grotesk',sans-serif}</style>
</head>
<body class="min-h-screen bg-[#FAFAF7] text-slate-900 transition-colors dark:bg-[#0b1220] dark:text-white">
    <header class="sticky top-0 z-10 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-[#0f172a]/90">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="/index.php" class="flex items-center gap-3 no-underline">
                <img src="/assets/img/fosscomm-logo.svg" alt="FOSSCOMM" class="h-10 w-10 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-700">
                <span class="font-display font-bold">FOSSCOMM <span class="hidden text-slate-500 sm:inline">· Registration Stats</span></span>
            </a>
            <div class="flex items-center gap-2">
                <button type="button" onclick="toggleTheme()" class="rounded-xl border border-slate-200 p-2 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="Toggle theme"><i data-lucide="sun-moon" class="h-4 w-4"></i></button>
                <a href="/index.php" class="inline-flex items-center gap-2 rounded-xl bg-brand-blue px-3 py-2 text-sm font-semibold text-white hover:bg-brand-darkblue"><i data-lucide="arrow-left" class="h-4 w-4"></i><span class="hidden sm:inline">Back to dashboard</span></a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        <div>
            <p class="mb-2 text-xs font-bold uppercase tracking-[.16em] text-brand-blue">Admin report</p>
            <h1 class="font-display text-3xl font-bold tracking-tight sm:text-4xl">Registrations by email domain</h1>
            <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Counts are grouped by the email domain provided at registration. Individual email addresses are not shown.</p>
        </div>

        <?php if ($error !== null): ?>
            <div role="alert" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"><?= internalStatsEscape($error) ?></div>
        <?php else: ?>
            <section class="grid gap-4 sm:grid-cols-3" aria-label="Registration summary">
                <?php foreach ([['Total registrations', $totalRegistrations, 'users'], ['Email domains', $totalDomains, 'at-sign'], ['Checked in', $totalCheckedIn, 'badge-check']] as [$label, $value, $icon]): ?>
                    <article class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-[#131d31]">
                        <span class="rounded-xl bg-blue-50 p-3 text-brand-blue dark:bg-blue-950/50"><i data-lucide="<?= internalStatsEscape($icon) ?>" class="h-5 w-5"></i></span>
                        <div><p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= internalStatsEscape($label) ?></p><p class="font-display text-3xl font-bold tabular-nums"><?= number_format($value) ?></p></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <?php if ($domains): ?>
                <?php $chartDomains = array_slice($domains, 0, 12); ?>
                <section class="grid gap-4 lg:grid-cols-2" aria-label="Registration charts">
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-[#131d31]">
                        <div class="mb-4"><h2 class="font-display text-lg font-bold">Registrations by domain</h2><p class="text-xs text-slate-500 dark:text-slate-400">Top <?= count($chartDomains) ?> domains, ranked by registration count</p></div>
                        <div class="h-[340px]"><canvas id="domainRegistrationsChart" role="img" aria-label="Bar chart of registrations by email domain"></canvas></div>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-[#131d31]">
                        <div class="mb-4"><h2 class="font-display text-lg font-bold">Registration share</h2><p class="text-xs text-slate-500 dark:text-slate-400">Top domains compared with all remaining domains</p></div>
                        <div class="mx-auto h-[340px] max-w-[420px]"><canvas id="domainShareChart" role="img" aria-label="Doughnut chart of registration share by email domain"></canvas></div>
                    </article>
                </section>
            <?php endif; ?>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-[#131d31]">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div><h2 class="font-display text-lg font-bold">Domain breakdown</h2><p class="text-xs text-slate-500 dark:text-slate-400">Sorted by registration count</p></div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"><?= number_format($totalRegistrations) ?> registrations</span>
                </div>
                <?php if (!$domains): ?>
                    <p class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">No registrations yet.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[620px] text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 dark:bg-slate-900/60 dark:text-slate-400"><tr><th scope="col" class="px-5 py-3">Email domain</th><th scope="col" class="px-5 py-3 text-right">Registrations</th><th scope="col" class="px-5 py-3 text-right">Share</th><th scope="col" class="px-5 py-3 text-right">Checked in</th><th scope="col" class="px-5 py-3 text-right">Pass email sent</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <?php foreach ($domains as $domain): ?>
                                    <?php $share = $totalRegistrations > 0 ? ($domain['registrations'] / $totalRegistrations) * 100 : 0; ?>
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                        <th scope="row" class="px-5 py-3.5 font-mono font-semibold text-slate-800 dark:text-slate-100"><?= internalStatsEscape((string)$domain['email_domain']) ?></th>
                                        <td class="px-5 py-3.5 text-right font-semibold tabular-nums"><?= number_format($domain['registrations']) ?></td>
                                        <td class="px-5 py-3.5 text-right tabular-nums"><span><?= number_format($share, 1) ?>%</span><div class="ml-auto mt-1 h-1.5 w-24 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-brand-blue" style="width: <?= number_format($share, 2, '.', '') ?>%"></div></div></td>
                                        <td class="px-5 py-3.5 text-right tabular-nums"><?= number_format($domain['checked_in']) ?></td>
                                        <td class="px-5 py-3.5 text-right tabular-nums"><?= number_format($domain['pass_email_sent']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="border-t border-slate-200 bg-slate-50 font-bold dark:border-slate-800 dark:bg-slate-900/60"><tr><th scope="row" class="px-5 py-3">Total</th><td class="px-5 py-3 text-right tabular-nums"><?= number_format($totalRegistrations) ?></td><td class="px-5 py-3 text-right">100%</td><td class="px-5 py-3 text-right tabular-nums"><?= number_format($totalCheckedIn) ?></td><td class="px-5 py-3 text-right tabular-nums"><?= number_format(array_sum(array_column($domains, 'pass_email_sent'))) ?></td></tr></tfoot>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <p class="text-right text-xs text-slate-500 dark:text-slate-400">Updated <?= date('Y-m-d H:i T') ?></p>
        <?php endif; ?>
    </main>
    <script>
        function toggleTheme() {
            const dark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('fc_theme', dark ? 'dark' : 'light');
        }
        lucide.createIcons();
    </script>
    <?php if ($error === null && $domains): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
            const chartDomains = <?= json_encode(array_map(static function (array $domain): array {
                return ['email_domain' => $domain['email_domain'], 'registrations' => $domain['registrations']];
            }, $chartDomains), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const otherDomainsCount = <?= (int)array_sum(array_column(array_slice($domains, count($chartDomains)), 'registrations')) ?>;
            const chartLabels = chartDomains.map(item => item.email_domain);
            const chartValues = chartDomains.map(item => Number(item.registrations));
            const remainingRegistrations = otherDomainsCount;
            if (remainingRegistrations > 0) {
                chartLabels.push('All other domains');
                chartValues.push(remainingRegistrations);
            }
            const palette = ['#0033ff', '#00a86b', '#ff6900', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#d97706', '#4f46e5', '#0f766e', '#be123c', '#475569', '#94a3b8'];
            const darkMode = document.documentElement.classList.contains('dark');
            Chart.defaults.color = darkMode ? '#cbd5e1' : '#475569';
            Chart.defaults.font.family = 'Inter, sans-serif';

            new Chart(document.getElementById('domainRegistrationsChart'), {
                type: 'bar',
                data: {
                    labels: chartLabels,
                    datasets: [{
                        label: 'Registrations',
                        data: chartValues,
                        backgroundColor: chartLabels.map((_, index) => palette[index % palette.length]),
                        borderRadius: 6,
                        maxBarThickness: 28
                    }]
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: darkMode ? '#334155' : '#e2e8f0' } },
                        y: { grid: { display: false } }
                    }
                }
            });

            new Chart(document.getElementById('domainShareChart'), {
                type: 'doughnut',
                data: {
                    labels: chartLabels,
                    datasets: [{
                        data: chartValues,
                        backgroundColor: chartLabels.map((_, index) => palette[index % palette.length]),
                        borderColor: darkMode ? '#131d31' : '#ffffff',
                        borderWidth: 3,
                        hoverOffset: 6
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    responsive: true,
                    cutout: '62%',
                    plugins: {
                        legend: { position: 'bottom', labels: { padding: 14, usePointStyle: true, pointStyle: 'circle' } },
                        tooltip: { callbacks: { label(context) {
                            const total = context.dataset.data.reduce((sum, value) => sum + value, 0);
                            const share = total ? (context.parsed / total * 100).toFixed(1) : '0.0';
                            return ` ${context.label}: ${context.parsed.toLocaleString()} (${share}%)`;
                        } } }
                    }
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>