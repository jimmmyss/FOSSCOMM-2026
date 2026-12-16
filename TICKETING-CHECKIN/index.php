<?php
/**
 * FOSSCOMM 2026 - Registration & Check-in Backoffice System
 */

require_once __DIR__ . '/includes/db.php';
$config = require __DIR__ . '/config.php';

$isLoggedIn = !empty($_SESSION['admin_user']);
$currentUser = $_SESSION['admin_user'] ?? null;
$userRole = $currentUser['role'] ?? null; // 'admin' or 'scanner'
$turnstileEnabled = !empty($config['turnstile']['enabled']);
$turnstileSiteKey = $config['turnstile']['site_key'] ?? '';
?>
<!DOCTYPE html>
<html lang="el" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FOSSCOMM 2026 - Backoffice Check-In System</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        brand: {
                            blue: '#0033FF',
                            darkblue: '#001fa3',
                            lightbg: '#FAFAF7',
                            accent: '#00d084',
                            orange: '#ff6900'
                        }
                    },
                    fontFamily: {
                        display: ['Space Grotesk', 'sans-serif'],
                        sans: ['Inter', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'],
                    }
                }
            }
        }
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500;700&family=Space+Grotesk:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- FOSSCOMM Favicons & App Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/img/favicon-192x192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png">
    
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <!-- HTML5-QRCode Scanner for in-browser camera scanning -->
    <script src="https://unpkg.com/html5-qrcode"></script>

    <?php if ($turnstileEnabled): ?>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <script>
            // Turnstile config - will be loaded automatically
            window.turnstileOnLoad = function() {
                // Turnstile is ready
            };
        </script>
    <?php endif; ?>

    <style>
        body { font-family: 'Inter', sans-serif; transition: background-color 0.2s ease, color 0.2s ease; }
        .font-display { font-family: 'Space Grotesk', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        .glow-blue { box-shadow: 0 0 35px -5px rgba(0, 51, 255, 0.35); }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: rgba(148, 163, 184, 0.3); border-radius: 3px; }
    </style>

    <script>
        // Init theme immediately to prevent flashing
        const savedTheme = localStorage.getItem('fc_theme') || 'dark';
        if (savedTheme === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

</head>
<body class="h-full flex flex-col antialiased bg-[#FAFAF7] text-slate-800 dark:bg-[#0b0f19] dark:text-slate-100 selection:bg-brand-blue selection:text-white">

    <?php if (!$isLoggedIn): ?>
    <!-- ============================================================= -->
    <!-- GATEWAY: FULL SYSTEM BEHIND AUTHENTICATION MODAL / SCREEN     -->
    <!-- ============================================================= -->
    <div class="min-h-screen flex items-center justify-center p-4 bg-[#FAFAF7] dark:bg-[#0b0f19]">
        <div class="w-full max-w-md bg-white dark:bg-[#131d31] border border-slate-200 dark:border-slate-800 rounded-3xl p-8 shadow-2xl relative overflow-hidden">
            <!-- Theme Toggle in login card -->
            <button onclick="toggleTheme()" class="absolute top-5 right-5 p-2 rounded-xl text-slate-500 hover:text-slate-900 dark:hover:text-white bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 transition" title="Toggle Light / Dark mode">
                <i data-lucide="sun" class="w-4 h-4 hidden dark:block"></i>
                <i data-lucide="moon" class="w-4 h-4 block dark:hidden"></i>
            </button>

            <!-- Brand Header -->
            <div class="text-center mb-6">
                <div class="w-20 h-20 rounded-2xl bg-white dark:bg-slate-900 mx-auto flex items-center justify-center p-2 border border-slate-200 dark:border-slate-800 shadow-md mb-3">
                    <img src="/assets/img/fosscomm-logo.svg" alt="FOSSCOMM 2026 Logo" class="w-full h-full object-contain">
                </div>
                <h1 class="text-2xl font-display font-black text-slate-900 dark:text-white tracking-tight">FOSSCOMM 2026</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 uppercase tracking-widest font-semibold">Event Check-In System</p>
                <div class="mt-2 inline-flex items-center space-x-1 px-3 py-1 rounded-full text-xs bg-blue-50 dark:bg-blue-950/40 text-brand-blue dark:text-blue-400 border border-blue-200 dark:border-blue-900">
                    <i data-lucide="lock" class="w-3.5 h-3.5"></i>
                    <span>Secure Access Required</span>
                </div>
            </div>

            <!-- Login Form -->
            <form onsubmit="handleLogin(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1.5">Username</label>
                    <input type="text" id="loginUsername" required placeholder="admin or scanner" class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-4 py-3 text-sm text-slate-900 dark:text-white placeholder-slate-400 focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none transition" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1.5">Password</label>
                    <input type="password" id="loginPassword" required placeholder="••••••••" class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-4 py-3 text-sm text-slate-900 dark:text-white placeholder-slate-400 focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none transition" />
                </div>

                <?php if ($turnstileEnabled): ?>
                    <div class="py-2 flex justify-center">
                        <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars($turnstileSiteKey) ?>"></div>
                    </div>
                <?php endif; ?>

                <div id="loginErrorMsg" class="hidden text-xs text-red-500 bg-red-50 dark:bg-red-950/40 p-3 rounded-xl border border-red-200 dark:border-red-900"></div>

                <button type="submit" id="loginSubmitBtn" class="w-full py-3 bg-brand-blue hover:bg-brand-darkblue text-white font-bold text-sm rounded-xl shadow-lg shadow-blue-500/25 transition">
                    Sign In
                </button>
            </form>

            <!-- Role explanation badge -->
            <div class="mt-6 pt-5 border-t border-slate-100 dark:border-slate-800 text-center">
                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                    <strong>Admin:</strong> Full system access, templates, import, stats.<br>
                    <strong>Scanner:</strong> Volunteer camera scanner & station check-in.
                </div>
            </div>
        </div>
    </div>

    <?php else: ?>
    <!-- ============================================================= -->
    <!-- AUTHENTICATED SYSTEM VIEW                                     -->
    <!-- ============================================================= -->

    <!-- Top Navigation Bar -->
    <header class="bg-white/90 dark:bg-[#0f172a]/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800/80 sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <a href="https://2026.fosscomm.gr" target="_blank" class="flex items-center space-x-3 group">
                    <div class="w-10 h-10 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-1 flex items-center justify-center shadow-sm group-hover:scale-105 transition-transform">
                        <img src="/assets/img/fosscomm-logo.svg" alt="FOSSCOMM 2026" class="w-full h-full object-contain">
                    </div>
                    <div>
                        <div class="flex items-center space-x-2">
                            <span class="font-display font-bold text-lg text-slate-900 dark:text-white tracking-tight">FOSSCOMM</span>
                            <span class="px-2 py-0.5 text-[10px] uppercase font-bold tracking-widest <?= $userRole === 'admin' ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border border-purple-500/20' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20' ?> rounded-full">
                                <?= htmlspecialchars(strtoupper($userRole)) ?>
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:block">Event Check-In System</p>
                    </div>
                </a>
                <a href="/index.php?action=login" class="inline-flex items-center space-x-2 px-4 py-2 rounded-xl bg-brand-blue text-white hover:bg-brand-darkblue transition shadow-sm" title="Login">
                    <i data-lucide="log-in" class="w-3.5 h-3.5"></i>
                    <span>Login</span>
                </a>
            </div>

            <!-- Controls: Theme toggle & User Logout -->
            <div class="flex items-center space-x-2 sm:space-x-3">
                <!-- Theme switcher -->
                <button onclick="toggleTheme()" class="p-2 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-700 transition" title="Toggle Light / Dark mode">
                    <i data-lucide="sun" class="w-4 h-4 hidden dark:block"></i>
                    <i data-lucide="moon" class="w-4 h-4 block dark:hidden"></i>
                </button>

                <!-- Live sync badge -->
                <span class="hidden md:inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse mr-1.5"></span>
                    Live
                </span>

                <!-- User profile & Logout -->
                <div class="flex items-center space-x-2 border-l border-slate-200 dark:border-slate-800 pl-2 sm:pl-3">
                    <div class="text-xs text-right hidden lg:block">
                        <div class="font-semibold text-slate-900 dark:text-white truncate max-w-[120px]"><?= htmlspecialchars($currentUser['full_name']) ?></div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">@<?= htmlspecialchars($currentUser['username']) ?></div>
                    </div>
                    <button onclick="logoutUser()" class="inline-flex items-center space-x-1 px-3 py-1.5 text-xs font-semibold bg-red-50 hover:bg-red-100 dark:bg-red-950/40 dark:hover:bg-red-900/40 text-red-600 dark:text-red-400 rounded-xl border border-red-200 dark:border-red-900/60 transition shadow-sm" title="Log out of backoffice">
                        <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                        <span class="hidden xs:inline sm:inline">Logout</span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-3 sm:px-6 lg:px-8 py-3 sm:py-6 space-y-4 sm:space-y-6">

        <!-- Role-based Responsive Navigation Tabs with Short Labels -->
        <nav class="flex space-x-1.5 sm:space-x-2 border-b border-slate-200 dark:border-slate-800 pb-2.5 overflow-x-auto no-scrollbar text-xs sm:text-sm">
            <a href="/scanner/" class="flex-shrink-0 inline-flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="scan" class="w-4 h-4"></i>
                <span>Mobile Scanner</span>
            </a>
            <?php if ($userRole === 'admin'): ?>
            <button onclick="switchTab('stats')" id="tab-btn-stats" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
                <span>Live Stats</span>
            </button>
            <button onclick="switchTab('attendees')" id="tab-btn-attendees" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="users" class="w-4 h-4"></i>
                <span>Directory</span>
            </button>
            <?php if ($userRole === 'admin'): ?>
            <button onclick="switchTab('import')" id="tab-btn-import" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                <span>Import</span>
            </button>
            <button onclick="switchTab('templates')" id="tab-btn-templates" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="mail" class="w-4 h-4"></i>
                <span>Templates</span>
            </button>
            <button onclick="switchTab('users')" id="tab-btn-users" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="shield-check" class="w-4 h-4"></i>
                <span>Users</span>
            </button>
            <a href="/internal-stats.php" class="flex-shrink-0 inline-flex items-center space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="chart-no-axes-combined" class="w-4 h-4"></i>
                <span>Registration Stats</span>
            </a>
            <a href="/admin-registration-report.php" class="flex-shrink-0 inline-flex items-center space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                <span>Attendance Report</span>
            </a>
            <a href="/stats-wall.php" class="flex-shrink-0 inline-flex items-center space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="presentation" class="w-4 h-4"></i>
                <span>Stats Wall</span>
            </a>
            <?php endif; ?>
            <button onclick="switchTab('logs')" id="tab-btn-logs" class="tab-btn flex-shrink-0 flex items-center space-x-1.5 sm:space-x-2 px-3 sm:px-4 py-2 rounded-xl font-medium text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                <i data-lucide="list-ordered" class="w-4 h-4"></i>
                <span>Logs</span>
            </button>
            <?php endif; ?>
        </nav>

        <!-- ========================================== -->
        <!-- TAB 1: CHECK-IN SCANNER & STATION          -->
        <!-- ========================================== -->
        <section id="tab-scanner" class="tab-pane space-y-6 hidden">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Camera / Scanner column -->
                <div class="lg:col-span-7 bg-white dark:bg-[#131d31] p-4 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">In-Browser Camera Scanner</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Scan QR codes on phone screens or printed badges</p>
                        </div>
                        <!-- Current scanning location selector -->
                        <div class="flex items-center justify-between sm:justify-start space-x-2">
                            <label class="text-xs font-semibold text-slate-600 dark:text-slate-400">Station:</label>
                            <select id="scannerLocationSelect" class="min-w-0 flex-1 sm:flex-none bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-xs text-slate-900 dark:text-white rounded-lg px-2.5 py-1.5 focus:border-brand-blue outline-none">
                                <option value="Registration" selected>Registration Desk</option>
                            </select>
                        </div>
                    </div>

                    <!-- Scanner Controls -->
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="scannerDaySelect" class="flex-1 sm:flex-none bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-xs text-slate-900 dark:text-white rounded-lg px-2.5 py-1.5 outline-none">
                            <option value="day_1" selected>Day 1 — Saturday 31 Oct</option>
                            <option value="day_2">Day 2 — Sunday 1 Nov</option>
                        </select>
                        <button id="startScanBtn" onclick="startCameraScanner()" class="flex-1 sm:flex-none px-3.5 py-1.5 bg-brand-blue hover:bg-brand-darkblue text-white rounded-lg text-xs font-semibold inline-flex justify-center items-center space-x-1.5 shadow transition">
                            <i data-lucide="camera" class="w-3.5 h-3.5"></i>
                            <span>Start Camera</span>
                        </button>
                        <button id="stopScanBtn" onclick="stopCameraScanner()" class="hidden flex-1 sm:flex-none px-3.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-semibold inline-flex justify-center items-center space-x-1.5 shadow transition">
                            <i data-lucide="camera-off" class="w-3.5 h-3.5"></i>
                            <span>Stop Camera</span>
                        </button>
                    </div>

                    <!-- Video Viewport -->
                    <div class="relative bg-slate-100 dark:bg-slate-950 rounded-xl border border-slate-200 dark:border-slate-800 overflow-hidden min-h-[220px] sm:min-h-[300px] flex items-center justify-center">
                        <div id="reader" class="w-full"></div>
                        <div id="cameraPlaceholder" class="text-center p-8 text-slate-400">
                            <i data-lucide="qr-code" class="w-16 h-16 mx-auto mb-2 opacity-40"></i>
                            <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Camera is currently idle</p>
                            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Click "Start Camera" above to scan a ticket QR code</p>
                        </div>
                    </div>
                </div>

                <!-- Manual ticket code input & Quick Scan Feedback Column -->
                <div class="lg:col-span-5 space-y-6">
                    <?php if ($userRole === 'admin'): ?>
                    <!-- Manual input card (admin only) -->
                    <div class="bg-white dark:bg-[#131d31] p-4 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-base flex items-center space-x-2">
                            <i data-lucide="keyboard" class="w-4 h-4 text-brand-blue"></i>
                            <span>Manual Check-in (ticket code or email)</span>
                        </h3>
                        <form onsubmit="handleManualCheckin(event)" class="space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Attendee ticket code or email</label>
                                <input type="text" id="manualGuidInput" required placeholder="Ticket code (e.g. AB4827) or email" class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 font-mono focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none transition" />
                            </div>
                            <button type="submit" class="w-full py-2.5 bg-gradient-to-r from-brand-blue to-blue-600 hover:from-blue-600 hover:to-brand-blue text-white font-semibold text-xs rounded-xl shadow transition">
                                Perform Check-In
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <!-- Scan Result Card -->
                    <div id="scanResultCard" class="bg-white dark:bg-[#131d31] p-4 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4 hidden">
                        <div class="flex items-center space-x-2">
                            <div id="scanStatusIcon" class="w-7 h-7 rounded-lg bg-emerald-500/20 text-emerald-500 flex items-center justify-center">
                                <i data-lucide="check" class="w-4 h-4"></i>
                            </div>
                            <h4 id="scanResultTitle" class="font-bold text-slate-900 dark:text-white text-sm">Attendee Verified</h4>
                        </div>
                        <div class="space-y-2 text-xs bg-slate-50 dark:bg-slate-900/80 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Greek Name:</span>
                                <span id="scanResGreek" class="font-semibold text-slate-900 dark:text-white"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Greeklish:</span>
                                <span id="scanResLatin" class="font-semibold text-slate-700 dark:text-slate-300"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Role / Type:</span>
                                <span id="scanResType" class="font-bold text-brand-blue"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Email:</span>
                                <span id="scanResEmail" class="font-mono text-slate-700 dark:text-slate-300"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Location & Day:</span>
                                <span id="scanResLocDay" class="font-semibold text-blue-600 dark:text-blue-400"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Registration Check-in:</span>
                                <span id="scanResFirst" class="font-semibold text-emerald-600 dark:text-emerald-400"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Schedule Email:</span>
                                <span id="scanResScheduleMail" class="font-semibold text-indigo-600 dark:text-indigo-400"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Repeat Scan Confirmation -->
                    <div id="repeatScanModal" class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="repeatScanTitle">
                        <div class="w-full max-w-sm bg-white dark:bg-[#131d31] rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl p-6">
                            <div class="flex items-start gap-3">
                                <div class="w-10 h-10 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                                    <i data-lucide="scan-line" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <h4 id="repeatScanTitle" class="font-display font-bold text-slate-900 dark:text-white">Ticket already scanned</h4>
                                    <p class="mt-1 text-sm leading-5 text-slate-500 dark:text-slate-400">This ticket was just scanned. Are you sure you want to scan it again?</p>
                                </div>
                            </div>
                            <div class="mt-6 flex justify-end gap-2">
                                <button type="button" onclick="resolveRepeatScan(false)" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition">No, cancel</button>
                                <button type="button" onclick="resolveRepeatScan(true)" class="px-4 py-2 rounded-xl bg-brand-blue hover:bg-blue-600 text-white text-sm font-semibold transition">Yes, scan again</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- TAB 2: REAL-TIME STATS                     -->
        <!-- ========================================== -->
        <section id="tab-stats" class="tab-pane hidden space-y-6">
            <div class="bg-white dark:bg-[#131d31] p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex flex-wrap items-end gap-3">
                    <label class="text-xs font-medium text-slate-500 dark:text-slate-400">From
                        <input id="stats-from" type="date" onchange="fetchStats()" class="mt-1 block bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200" />
                    </label>
                    <label class="text-xs font-medium text-slate-500 dark:text-slate-400">To
                        <input id="stats-to" type="date" onchange="fetchStats()" class="mt-1 block bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200" />
                    </label>
                    <label class="text-xs font-medium text-slate-500 dark:text-slate-400">Location
                        <select id="stats-location" onchange="fetchStats()" class="mt-1 block bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200">
                            <option value="">All locations</option><option>Registration</option>
                        </select>
                    </label>
                    <label class="text-xs font-medium text-slate-500 dark:text-slate-400">Event day
                        <select id="stats-day" onchange="fetchStats()" class="mt-1 block bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200">
                            <option value="">All days</option><option>day_1">Day 1</option><option>day_2">Day 2</option>
                        </select>
                    </label>
                    <label class="text-xs font-medium text-slate-500 dark:text-slate-400">Attendee type
                        <select id="stats-type" onchange="fetchStats()" class="mt-1 block bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200">
                            <option value="">All types</option><option>Attendee</option><option>Speaker</option>
                        </select>
                    </label>
                    <button onclick="exportStatsCsv()" class="px-3 py-2 bg-brand-blue hover:bg-blue-600 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5">
                        <i data-lucide="download" class="w-3.5 h-3.5"></i> Export CSV
                    </button>
                </div>
            </div>
            <!-- Key Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm relative overflow-hidden">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Registered Total</span>
                        <div class="w-8 h-8 rounded-lg bg-blue-500/10 text-brand-blue flex items-center justify-center">
                            <i data-lucide="users" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <span id="metric-total-attendees" class="text-3xl font-display font-bold text-slate-900 dark:text-white">0</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400 ml-1">people</span>
                    </div>
                    <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">Attendees & Speakers in system</div>
                </div>

                <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm relative overflow-hidden">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Checked-In (Registration)</span>
                        <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-500 flex items-center justify-center">
                            <i data-lucide="user-check" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <div class="mt-3 flex items-baseline space-x-2">
                        <span id="metric-checked-in" class="text-3xl font-display font-bold text-emerald-600 dark:text-emerald-400">0</span>
                        <span id="metric-checkin-pct" class="text-xs font-semibold px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-600 dark:text-emerald-300">0%</span>
                    </div>
                    <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">Badges picked up at venue</div>
                </div>

                <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm relative overflow-hidden">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Active Tracks</span>
                        <div class="w-8 h-8 rounded-lg bg-purple-500/10 text-purple-500 flex items-center justify-center">
                            <i data-lucide="map-pin" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <span class="text-3xl font-display font-bold text-slate-900 dark:text-white">5</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400 ml-1">rooms / desks</span>
                    </div>
                    <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">Registration only</div>
                </div>

                <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm relative overflow-hidden">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Scans (All Hops)</span>
                        <div class="w-8 h-8 rounded-lg bg-orange-500/10 text-orange-500 flex items-center justify-center">
                            <i data-lucide="activity" class="w-4 h-4"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <span id="metric-total-scans" class="text-3xl font-display font-bold text-orange-500">0</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400 ml-1">scans</span>
                    </div>
                    <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">Room-to-room transitions</div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-blue-50 dark:bg-blue-950/30 p-4 rounded-2xl border border-blue-100 dark:border-blue-900/60"><div class="text-xs font-semibold text-blue-700 dark:text-blue-300 uppercase tracking-wider">Unique venue visitors</div><div id="metric-unique-scanned" class="mt-2 text-2xl font-display font-bold text-blue-800 dark:text-blue-200">0</div><div class="text-[11px] text-blue-600/80 dark:text-blue-400">Across the active filters</div></div>
                <div class="bg-emerald-50 dark:bg-emerald-950/30 p-4 rounded-2xl border border-emerald-100 dark:border-emerald-900/60"><div class="text-xs font-semibold text-emerald-700 dark:text-emerald-300 uppercase tracking-wider">Scans today</div><div id="metric-scans-today" class="mt-2 text-2xl font-display font-bold text-emerald-800 dark:text-emerald-200">0</div><div class="text-[11px] text-emerald-600/80 dark:text-emerald-400">All stations, today</div></div>
                <div class="bg-orange-50 dark:bg-orange-950/30 p-4 rounded-2xl border border-orange-100 dark:border-orange-900/60"><div class="text-xs font-semibold text-orange-700 dark:text-orange-300 uppercase tracking-wider">Repeat scan rate</div><div id="metric-repeat-rate" class="mt-2 text-2xl font-display font-bold text-orange-800 dark:text-orange-200">0%</div><div class="text-[11px] text-orange-600/80 dark:text-orange-400">Additional room/station entries</div></div>
            </div>

            <!-- Location & Day Breakdown -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-base flex items-center space-x-2">
                            <i data-lucide="compass" class="w-4 h-4 text-brand-blue"></i>
                            <span>Check-Ins per Room / Location</span>
                        </h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400">Live counts</span>
                    </div>
                    <div id="location-stats-container" class="space-y-3">
                        <div class="text-center py-6 text-sm text-slate-400">Loading location metrics...</div>
                    </div>
                </div>

                <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-base flex items-center space-x-2">
                            <i data-lucide="calendar" class="w-4 h-4 text-emerald-500"></i>
                            <span>Event Days Breakdown</span>
                        </h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400">Saturday vs Sunday</span>
                    </div>
                    <div id="day-stats-container" class="space-y-3">
                        <div class="text-center py-6 text-sm text-slate-400">Loading day metrics...</div>
                    </div>
                </div>

                <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-base flex items-center space-x-2">
                            <i data-lucide="users-round" class="w-4 h-4 text-orange-500"></i>
                            <span>Attendee Types</span>
                        </h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400">Filtered scans</span>
                    </div>
                    <div id="type-stats-container" class="space-y-3">
                        <div class="text-center py-6 text-sm text-slate-400">Loading type metrics...</div>
                    </div>
                </div>
            </div>

            <!-- Live Scan Ticker -->
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="font-display font-bold text-slate-900 dark:text-white text-base flex items-center space-x-2">
                        <i data-lucide="radio" class="w-4 h-4 text-red-500 animate-pulse"></i>
                        <span>Live Scans Activity Stream</span>
                    </h3>
                    <button onclick="fetchStats()" class="text-xs text-blue-500 hover:text-blue-600 inline-flex items-center space-x-1">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span>Refresh Now</span>
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-500 dark:text-slate-400 uppercase bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="p-3">Time</th>
                                <th class="p-3">Attendee</th>
                                <th class="p-3">Greeklish / Email</th>
                                <th class="p-3">Location</th>
                                <th class="p-3">Day</th>
                                <th class="p-3">Operator</th>
                            </tr>
                        </thead>
                        <tbody id="recent-scans-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium text-slate-700 dark:text-slate-300">
                            <tr><td colspan="6" class="p-4 text-center text-slate-400">Waiting for check-in scans...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Administrative Activity</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Login, import, and resend actions</p>
                    </div>
                    <select id="auditActionFilter" onchange="loadAuditLogs()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                        <option value="">All actions</option><option value="login">Login</option><option value="import">Import</option><option value="email_send">Email delivery attempt</option><option value="resend_email">Resend email</option><option value="user_create">User created</option><option value="user_role_change">Role changed</option><option value="user_password_reset">Password reset</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-500 dark:text-slate-400 uppercase bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800">
                            <tr><th class="p-3">Time</th><th class="p-3">Action</th><th class="p-3">Status</th><th class="p-3">Actor</th><th class="p-3">Details</th><th class="p-3">IP</th></tr>
                        </thead>
                        <tbody id="audit-logs-table-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium text-slate-700 dark:text-slate-300">
                            <tr><td colspan="6" class="p-6 text-center text-slate-400">Loading administrative activity...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php if ($userRole === 'admin'): ?>
        <section id="tab-users" class="tab-pane hidden space-y-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form onsubmit="createUser(event)" class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div><h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Add team member</h3><p class="text-xs text-slate-500 dark:text-slate-400">Give a volunteer scanner or an administrator access.</p></div>
                    <input id="newUserFullName" required maxlength="120" placeholder="Full name" class="w-full rounded-xl px-3 py-2 text-sm bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700">
                    <input id="newUsername" required pattern="[A-Za-z0-9_.-]{3,64}" placeholder="Username" class="w-full rounded-xl px-3 py-2 text-sm bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700">
                    <input id="newUserPassword" required minlength="10" type="password" placeholder="Temporary password (10+ characters)" class="w-full rounded-xl px-3 py-2 text-sm bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700">
                    <select id="newUserRole" class="w-full rounded-xl px-3 py-2 text-sm bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700"><option value="scanner">Scanner — check-in access</option><option value="admin">Administrator — full access</option></select>
                    <button class="w-full py-2.5 rounded-xl bg-brand-blue text-white text-sm font-bold">Create user</button><p id="userFeedback" class="text-xs hidden"></p>
                </form>
                <div class="lg:col-span-2 bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <div class="flex justify-between items-center mb-4"><div><h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Access roster</h3><p class="text-xs text-slate-500 dark:text-slate-400">Reset passwords and assign roles from one place.</p></div><button onclick="loadUsers()" class="text-xs text-brand-blue font-semibold">Refresh</button></div>
                    <div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead class="text-slate-500 uppercase border-b border-slate-200 dark:border-slate-800"><tr><th class="p-3">User</th><th class="p-3">Role</th><th class="p-3">Created</th><th class="p-3 text-right">Actions</th></tr></thead><tbody id="users-table-tbody" class="divide-y divide-slate-100 dark:divide-slate-800"><tr><td colspan="4" class="p-5 text-center text-slate-400">Loading users…</td></tr></tbody></table></div>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- TAB 3: ATTENDEES & SPEAKERS                -->
        <!-- ========================================== -->
        <section id="tab-attendees" class="tab-pane hidden space-y-4">
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-100 dark:border-slate-800 pb-4">
                    <div>
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Attendee & Speaker Directory</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">View roles, status, resend ticket QR emails, and preview Wallet passes</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-2.5"></i>
                            <input type="text" id="attendeeSearchInput" oninput="debounceAttendeeSearch()" placeholder="Search name, email, ticket code..." class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl pl-9 pr-3.5 py-1.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 outline-none focus:border-brand-blue" />
                        </div>
                        <select id="attendeeTypeSelect" onchange="loadAttendees()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                            <option value="all">All Roles</option>
                            <option value="Attendee">Attendees Only</option>
                            <option value="Speaker">Speakers Only</option>
                        </select>
                        <select id="attendeeFilterSelect" onchange="loadAttendees()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                            <option value="all">All Statuses</option>
                            <option value="checked_in">Checked In (Registration Desk)</option>
                            <option value="pending">Not Checked In</option>
                        </select>
                        <button onclick="loadAttendees()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-semibold inline-flex items-center space-x-1 border border-slate-200 dark:border-slate-700">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                            <span>Reload</span>
                        </button>
                    </div>
                </div>

                <!-- Attendees Table -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-500 dark:text-slate-400 uppercase bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="p-3">Attendee Name</th>
                                <th class="p-3">Greeklish Name</th>
                                <th class="p-3">Role</th>
                                <th class="p-3">Email</th>
                                <th class="p-3">Status</th>
                                <th class="p-3">Pass Email</th>
                                <th class="p-3">Ticket code / Passes</th>
                                <th class="p-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="attendees-table-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium text-slate-700 dark:text-slate-300">
                            <tr><td colspan="8" class="p-6 text-center text-slate-400">Loading directory...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php if ($userRole === 'admin'): ?>
        <!-- ========================================== -->
        <!-- TAB 4: BULK IMPORT (SPEAKERS / ATTENDEES)  -->
        <!-- ========================================== -->
        <section id="tab-import" class="tab-pane hidden space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Import Form -->
                <div class="lg:col-span-8 bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Bulk Import Attendees & Speakers</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Paste lines in format: <code class="text-brand-blue font-mono font-bold">FullName;email;type</code> (type is <span class="text-purple-600 dark:text-purple-400 font-semibold">Speaker</span> or <span class="text-emerald-600 dark:text-emerald-400 font-semibold">Attendee</span>, defaults to Attendee if omitted).
                        </p>
                    </div>

                    <form onsubmit="handleBulkImport(event)" class="space-y-4">
                        <div class="flex items-center space-x-3">
                            <label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Default Role (if unspecified in line):</label>
                            <select id="importDefaultTypeSelect" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-xs text-slate-900 dark:text-white rounded-lg px-2.5 py-1.5 outline-none">
                                <option value="Attendee" selected>Attendee (General Admission)</option>
                                <option value="Speaker">Speaker (Speaker All-Access)</option>
                            </select>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">CSV / Text Lines</label>
                                <button type="button" onclick="loadSampleImport()" class="text-[11px] text-brand-blue hover:underline">
                                    Fill Example Data (Speakers + Attendees)
                                </button>
                            </div>
                            <textarea id="bulkDataTextarea" rows="10" required placeholder="Γιώργος Παπαδόπουλος;george@example.com;Speaker&#10;Μαρία Κωνσταντίνου;maria@example.com;Attendee&#10;Nikolaos Alexiou;nikos@example.org" class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl p-3 text-xs text-slate-900 dark:text-white font-mono placeholder-slate-400 focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none transition"></textarea>
                        </div>

                        <div class="space-y-3 pt-1">
                            <label class="flex items-center space-x-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer select-none">
                                <input type="checkbox" id="sendEmailCheckbox" class="w-4 h-4 rounded text-brand-blue bg-slate-50 dark:bg-slate-900 border-slate-300 dark:border-slate-700">
                                <span>Automatically generate and email unique QR codes with fosscomm-banner.png & Wallet links immediately</span>
                            </label>
                        </div>

                        <button type="submit" id="submitImportBtn" class="px-5 py-2.5 bg-brand-blue hover:bg-brand-darkblue text-white text-xs font-bold rounded-xl shadow transition inline-flex items-center space-x-2">
                            <i data-lucide="upload" class="w-4 h-4"></i>
                            <span>Process Bulk Import</span>
                        </button>
                    </form>
                </div>

                <!-- Info Card -->
                <div class="lg:col-span-4 space-y-4">
                    <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-3 text-xs text-slate-600 dark:text-slate-300">
                        <h4 class="font-display font-bold text-slate-900 dark:text-white text-sm flex items-center space-x-1.5">
                            <i data-lucide="info" class="w-4 h-4 text-brand-blue"></i>
                            <span>Role-Aware Import Features</span>
                        </h4>
                        <ul class="list-disc list-inside space-y-2 text-slate-500 dark:text-slate-400">
                            <li><strong class="text-slate-800 dark:text-slate-200">Speaker Tagging:</strong> Marked distinctly in table, pass emails, and check-in logs.</li>
                            <li><strong class="text-slate-800 dark:text-slate-200">Greek to Greeklish:</strong> Handles diphthongs (ου &rarr; ou, μπ &rarr; mp, αυ &rarr; av) for wallet passes and badges.</li>
                            <li><strong class="text-slate-800 dark:text-slate-200">Unique ticket codes:</strong> Cryptographically generated two-letter, four-digit code for every attendee.</li>
                            <li><strong class="text-slate-800 dark:text-slate-200">Pass Banner:</strong> Embedded inline with QR code.</li>
                        </ul>
                    </div>

                    <div id="importReportCard" class="hidden bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-2 text-xs">
                        <h4 class="font-bold text-slate-900 dark:text-white text-sm">Last Import Summary</h4>
                        <div id="importReportContent" class="text-slate-600 dark:text-slate-300"></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- TAB 5: EMAIL TEMPLATES & BANNER EDITOR     -->
        <!-- ========================================== -->
        <section id="tab-templates" class="tab-pane hidden space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Template list & selection -->
                <div class="lg:col-span-4 space-y-4">
                    <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-3">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-base">Email Templates</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Select a template to view and edit its HTML source code & variables.</p>
                        
                        <div class="space-y-2 pt-2" id="templatesListContainer">
                            <button onclick="loadTemplateToEditor('pass_email')" id="tpl-btn-pass_email" class="w-full text-left p-3 rounded-xl border border-brand-blue bg-blue-50 dark:bg-blue-950/40 text-slate-900 dark:text-white transition">
                                <div class="font-bold text-xs">Registration Pass & QR Email</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Sent on import or resend pass</div>
                            </button>
                            <button onclick="loadTemplateToEditor('welcome_schedule_email')" id="tpl-btn-welcome_schedule_email" class="w-full text-left p-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 hover:border-slate-400 transition">
                                <div class="font-bold text-xs">Check-in Welcome & Schedule Email</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Sent on first check-in at Registration</div>
                            </button>
                        </div>
                    </div>

                    <!-- Email Banner Preview -->
                    <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="font-bold text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">Email Banner Asset</h4>
                            <span class="text-[10px] font-mono text-brand-blue">fosscomm-banner.png</span>
                        </div>
                        <div class="rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-950">
                            <img src="/assets/img/fosscomm-banner.png" alt="FOSSCOMM 2026 Banner" class="w-full h-auto object-cover" />
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            This banner is attached inline (<code class="text-blue-500">cid:banner_img</code>) in both pass and schedule emails.
                        </p>
                    </div>

                    <!-- Placeholders cheat sheet -->
                    <div class="bg-white dark:bg-[#131d31] p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-2 text-xs">
                        <h4 class="font-bold text-slate-900 dark:text-white text-xs uppercase tracking-wider">Available Placeholders</h4>
                        <div class="font-mono text-[11px] space-y-1 text-slate-600 dark:text-slate-400">
                            <div><code class="text-blue-500">{{NAME_GREEK}}</code> - Full Name</div>
                            <div><code class="text-blue-500">{{NAME_LATIN}}</code> - Greeklish Name</div>
                            <div><code class="text-blue-500">{{ATTENDEE_TYPE}}</code> - Attendee / Speaker</div>
                            <div><code class="text-blue-500">{{TICKET_TYPE}}</code> - Access Tier</div>
                            <div><code class="text-blue-500">{{GUID}}</code> - Unique ticket code</div>
                            <div><code class="text-blue-500">{{APPLE_WALLET_URL}}</code> - Apple Pass link</div>
                            <div><code class="text-blue-500">{{GOOGLE_WALLET_URL}}</code> - Google Pass link</div>
                            <div><code class="text-blue-500">{{WIFI_SSID}}</code> / <code class="text-blue-500">{{WIFI_PASS}}</code></div>
                        </div>
                    </div>
                </div>

                <!-- Template Code Editor -->
                <div class="lg:col-span-8 bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <h3 id="currentEditorTitle" class="font-display font-bold text-slate-900 dark:text-white text-lg">Editing: Registration Pass & QR Email</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Customize the subject and HTML body directly stored in the database.</p>
                        </div>
                        <input type="hidden" id="currentEditorKey" value="pass_email" />
                    </div>

                    <form onsubmit="handleSaveTemplate(event)" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Email Subject Line</label>
                            <input type="text" id="editorSubject" required class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:border-brand-blue outline-none" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">HTML Email Source</label>
                            <textarea id="editorBodyHtml" rows="18" required class="w-full bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl p-3.5 text-xs text-slate-900 dark:text-white font-mono focus:border-brand-blue outline-none transition"></textarea>
                        </div>

                        <!-- Send Test Email row -->
                        <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <label class="text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1 flex-shrink-0">Send Test Email</label>
                            <input type="email" id="testEmailInput" placeholder="you@example.com" class="flex-1 min-w-[200px] bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:border-brand-blue outline-none" />
                            <input type="text" id="testNameInput" placeholder="Test User" class="w-[140px] bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:border-brand-blue outline-none" />
                            <button type="button" onclick="sendTestEmail()" id="sendTestEmailBtn" class="px-4 py-2.5 bg-emerald-100 hover:bg-emerald-200 dark:bg-emerald-900/20 dark:hover:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-xs font-bold rounded-xl border border-emerald-200 dark:border-emerald-800 transition inline-flex items-center space-x-1.5">
                                <i data-lucide="mail" class="w-4 h-4"></i>
                                <span>Send Test Email</span>
                            </button>
                            <span id="testEmailFeedback" class="text-xs font-semibold hidden flex-shrink-0"></span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                            <span id="templateSaveFeedback" class="text-xs font-semibold text-emerald-500 hidden">✓ Template saved successfully!</span>
                            <div class="flex items-center space-x-2 ml-auto">
                                <button type="button" onclick="previewCurrentTemplate()" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-bold rounded-xl border border-slate-200 dark:border-slate-700 transition inline-flex items-center space-x-1.5">
                                    <i data-lucide="eye" class="w-4 h-4"></i>
                                    <span>Preview Email</span>
                                </button>
                                <button type="submit" id="saveTemplateBtn" class="px-5 py-2.5 bg-brand-blue hover:bg-brand-darkblue text-white text-xs font-bold rounded-xl shadow transition inline-flex items-center space-x-1.5">
                                    <i data-lucide="save" class="w-4 h-4"></i>
                                    <span>Save Template Changes</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- TAB 6: DETAILED LOGS                       -->
        <!-- ========================================== -->
        <section id="tab-logs" class="tab-pane hidden space-y-4">
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-100 dark:border-slate-800 pb-4">
                    <div>
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">Full Audit Check-In Logs</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Every check-in event, timestamp, location, operator, and scanner device</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <input id="logSearchFilter" oninput="debounceLogsSearch()" placeholder="Search name, email, ticket, operator..." class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                        <input id="logFromFilter" type="date" onchange="loadLogs()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-2 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                        <select id="logTypeFilter" onchange="loadLogs()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none"><option value="">All roles</option><option>Attendee</option><option>Speaker</option></select>
                        <select id="logLocationFilter" onchange="loadLogs()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                            <option value="">All Locations</option>
                            <option value="Registration">Registration Desk</option>
                        </select>
                        <select id="logDayFilter" onchange="loadLogs()" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none">
                            <option value="">All Days</option>
                            <option value="day_1">Day 1 — Saturday</option>
                            <option value="day_2">Day 2 — Sunday</option>
                        </select>
                        <button onclick="loadLogs()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-semibold inline-flex items-center space-x-1 border border-slate-200 dark:border-slate-700">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                            <span>Refresh Logs</span>
                        </button>
                        <button onclick="exportLogsCsv()" class="px-3 py-1.5 bg-brand-blue text-white rounded-xl text-xs font-semibold">Export CSV</button>
                    </div>
                </div>
                <p id="logsSummary" class="text-xs text-slate-500 dark:text-slate-400">Loading check-in activity…</p>

                <!-- Logs Table -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-500 dark:text-slate-400 uppercase bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="p-3">ID</th>
                                <th class="p-3">Timestamp</th>
                                <th class="p-3">Location</th>
                                <th class="p-3">Event Day</th>
                                <th class="p-3">Attendee Name</th>
                                <th class="p-3">Role</th>
                                <th class="p-3">Email</th>
                                <th class="p-3">Operator / Source</th>
                                <th class="p-3">Device / Scanner</th>
                            </tr>
                        </thead>
                        <tbody id="logs-table-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium text-slate-700 dark:text-slate-300">
                            <tr><td colspan="9" class="p-6 text-center text-slate-400">Loading audit logs...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($userRole === 'admin'): ?>
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div><h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">System & email activity</h3><p class="text-xs text-slate-500 dark:text-slate-400">Email sends, resends, imports, logins, user changes, and real client IPs.</p></div>
                    <select id="systemAuditActionFilter" onchange="loadAuditLogs('system')" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white outline-none"><option value="">Everything</option><option value="email_send">Email delivery attempts</option><option value="resend_email">Resends</option><option value="import">Imports</option><option value="login">Logins</option><option value="user_create">User created</option><option value="user_role_change">Role changed</option><option value="user_password_reset">Password reset</option></select>
                </div>
                <div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead class="text-slate-500 dark:text-slate-400 uppercase bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800"><tr><th class="p-3">Time</th><th class="p-3">Action</th><th class="p-3">Status</th><th class="p-3">Actor</th><th class="p-3">Technical details</th><th class="p-3">Real IP</th></tr></thead><tbody id="system-audit-logs-table-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/60"><tr><td colspan="6" class="p-5 text-center text-slate-400">Loading system activity…</td></tr></tbody></table></div>
            </div>
            <?php endif; ?>

        <?php if ($userRole === 'admin'): ?>
        <!-- ========================================== -->
        <!-- TAB 6: SYSTEM SETTINGS                     -->
        <!-- ========================================== -->
        <section id="tab-settings" class="tab-pane hidden space-y-4">
            <div class="bg-white dark:bg-[#131d31] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-lg">System Settings</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Configure email triggers, venue info, and other system settings stored in the database.</p>
                    </div>
                    <button onclick="loadSettings()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-semibold inline-flex items-center space-x-1 border border-slate-200 dark:border-slate-700">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span>Refresh</span>
                    </button>
                </div>

                <!-- Email Triggers Section -->
                <div class="space-y-4">
                    <h4 class="font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider">Email Triggers</h4>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Choose which email template is sent for each attendee action.</p>
                    <div id="emailTriggersContainer" class="space-y-3">
                        <!-- Settings rows injected by JS -->
                    </div>
                </div>

                <!-- General Settings Section -->
                <div class="space-y-4">
                    <h4 class="font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider">General Settings</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4" id="generalSettingsContainer">
                        <!-- Settings rows injected by JS -->
                    </div>
                </div>

                <div id="settingsFeedback" class="hidden p-3 rounded-xl text-xs font-semibold"></div>
            </div>
        </section>
        <?php endif; ?>

    </main>

    <!-- QR Viewer Modal -->
    <div id="qrModal" class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-[#131d31] border border-slate-200 dark:border-slate-700 rounded-3xl w-full max-w-sm p-6 shadow-2xl relative text-center">
            <button onclick="closeQrModal()" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 dark:hover:text-white">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
            <div id="qrModalTypeBadge" class="inline-block px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider mb-2"></div>
            <h3 id="qrModalName" class="font-display font-bold text-slate-900 dark:text-white text-lg mb-0.5"></h3>
            <p id="qrModalEmail" class="text-xs text-slate-500 dark:text-slate-400 mb-4"></p>
            <div class="bg-white p-4 rounded-2xl inline-block shadow-inner mb-4 border border-slate-200 dark:border-slate-700">
                <img id="qrModalImg" src="" alt="Attendee QR" class="w-52 h-52 mx-auto">
            </div>
            <div id="qrModalGuid" class="font-mono text-xs text-slate-600 dark:text-slate-400 bg-slate-50 dark:bg-slate-900 p-2.5 rounded-xl break-all border border-slate-200 dark:border-slate-800"></div>
            <div class="mt-4 flex justify-center space-x-2">
                <a id="qrModalAppleLink" href="#" target="_blank" class="px-3 py-1.5 bg-black hover:bg-gray-800 text-white rounded-lg text-xs font-semibold inline-flex items-center space-x-1">
                    <span> Apple Pass</span>
                </a>
                <a id="qrModalGoogleLink" href="#" target="_blank" class="px-3 py-1.5 bg-white hover:bg-gray-100 text-slate-900 border border-slate-300 rounded-lg text-xs font-semibold inline-flex items-center space-x-1">
            </div>
        </div>
    </div>

    <!-- Email Preview Modal -->
    <div id="emailPreviewModal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm hidden flex items-center justify-center p-2 sm:p-4">
        <div class="bg-white dark:bg-[#131d31] border border-slate-200 dark:border-slate-700 rounded-3xl w-full max-w-2xl max-h-[92vh] flex flex-col shadow-2xl overflow-hidden">
            <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h3 id="emailPreviewTitle" class="font-display font-bold text-slate-900 dark:text-white text-base">Email Preview</h3>
                    <p id="emailPreviewSubject" class="text-xs text-brand-blue font-semibold mt-0.5 truncate max-w-lg"></p>
                </div>
                <button type="button" onclick="closeEmailPreviewModal(event)" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 rounded-lg">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <!-- Render Container -->
            <div class="flex-1 overflow-y-auto p-4 bg-[#FAFAF7]">
                <div id="emailPreviewContainer" class="max-w-[620px] mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden"></div>
            </div>
            <div class="p-3 border-t border-slate-200 dark:border-slate-800 flex justify-between items-center text-xs text-slate-500">
                <span>Rendered with simulated attendee & banner asset</span>
                <button type="button" onclick="closeEmailPreviewModal(event)" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-semibold transition">
                    Close Preview
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Scripts -->
    <script>
        // Keep shared UI controls available to inline handlers.
        function toggleTheme() {
            const isDark = document.documentElement.classList.contains('dark');
            document.documentElement.classList.toggle('dark', !isDark);
            localStorage.setItem('fc_theme', isDark ? 'light' : 'dark');
            if (window.lucide) lucide.createIcons();
        }

        async function handleLogin(event) {
            event.preventDefault();
            const errorBox = document.getElementById('loginErrorMsg');
            const button = document.getElementById('loginSubmitBtn');
            const formData = new FormData();
            formData.append('action', 'login');
            formData.append('username', document.getElementById('loginUsername').value.trim());
            formData.append('password', document.getElementById('loginPassword').value);
            const turnstile = document.querySelector('[name="cf-turnstile-response"]');
            if (turnstile && turnstile.value) formData.append('cf-turnstile-response', turnstile.value);
            if (errorBox) errorBox.classList.add('hidden');
            if (button) { button.disabled = true; button.innerText = 'Verifying credentials...'; }
            try {
                const response = await fetch('/api/auth.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Login failed');
                window.location.reload();
            } catch (error) {
                if (errorBox) { errorBox.innerText = error.message; errorBox.classList.remove('hidden'); }
            } finally {
                if (button) { button.disabled = false; button.innerText = 'Sign In'; }
            }
        }

        async function logoutUser() {
            await fetch('/api/auth.php?action=logout');
            window.location.reload();
        }

        let activeTab = 'scanner';
        let statsInterval = null;
        let html5QrScanner = null;
        const recentScanKeys = new Map();
        const completedScanKeys = new Set();
        let repeatScanResolver = null;
        const stationCookieName = 'fc_scanner_station';
        const dayCookieName = 'fc_scanner_day';

        function switchTab(tabId) {
            const pane = document.getElementById('tab-' + tabId);
            const button = document.getElementById('tab-btn-' + tabId);
            if (!pane || !button) return;
            activeTab = tabId;
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('.tab-btn').forEach(el => {
                el.classList.remove('bg-brand-blue', 'text-white');
                el.classList.add('text-slate-500', 'dark:text-slate-400');
            });
            pane.classList.remove('hidden');
            button.classList.add('bg-brand-blue', 'text-white');
            button.classList.remove('text-slate-500', 'dark:text-slate-400');
            if (tabId === 'stats') fetchStats();
            if (tabId === 'attendees') loadAttendees();
            if (tabId === 'logs') { loadLogs(); <?php if ($userRole === 'admin'): ?>loadAuditLogs('system');<?php endif; ?> }
            if (tabId === 'templates') loadTemplateToEditor('pass_email');
            if (tabId === 'users') loadUsers();
            if (tabId === 'settings') loadSettings();
        }

        function getCookie(name) {
            const item = document.cookie.split('; ').find(cookie => cookie.startsWith(name + '='));
            return item ? decodeURIComponent(item.substring(name.length + 1)) : '';
        }
        function saveScannerStation() {
            const select = document.getElementById('scannerLocationSelect');
            if (select) document.cookie = `${stationCookieName}=${encodeURIComponent(select.value)}; max-age=31536000; path=/; SameSite=Lax`;
        }
        function saveScannerDay() {
            const select = document.getElementById('scannerDaySelect');
            if (select) document.cookie = `${dayCookieName}=${encodeURIComponent(select.value)}; max-age=31536000; path=/; SameSite=Lax`;
        }
        const stationSelect = document.getElementById('scannerLocationSelect');
        if (stationSelect) {
            const savedStation = getCookie(stationCookieName);
            if (savedStation && Array.from(stationSelect.options).some(option => option.value === savedStation)) stationSelect.value = savedStation;
            stationSelect.addEventListener('change', saveScannerStation);
        }
        const daySelect = document.getElementById('scannerDaySelect');
        if (daySelect) {
            const savedDay = getCookie(dayCookieName);
            if (savedDay && Array.from(daySelect.options).some(option => option.value === savedDay)) daySelect.value = savedDay;
            daySelect.addEventListener('change', saveScannerDay);
        }
        if (window.lucide) lucide.createIcons();

        function statsQueryParams() {
            const params = new URLSearchParams();
            const fields = { from: 'stats-from', to: 'stats-to', location: 'stats-location', event_day: 'stats-day', attendee_type: 'stats-type' };
            Object.entries(fields).forEach(([key, id]) => {
                const value = document.getElementById(id)?.value || '';
                if (value) params.set(key, value);
            });
            return params;
        }

        function exportStatsCsv() {
            const params = statsQueryParams();
            params.set('format', 'csv');
            window.location.href = '/api/stats.php?' + params.toString();
        }

        async function fetchStats() {
            try {
                const params = statsQueryParams();
                const res = await fetch('/api/stats.php?' + params.toString());
                if (!res.ok) return;
                const data = await res.json();
                if (!data.success) return;

                document.getElementById('metric-total-attendees').innerText = data.total_attendees;
                document.getElementById('metric-checked-in').innerText = data.total_checked_in;
                document.getElementById('metric-checkin-pct').innerText = data.checkin_percentage + '%';
                document.getElementById('metric-unique-scanned').innerText = data.unique_scanned || 0;
                document.getElementById('metric-scans-today').innerText = data.scans_today || 0;
                document.getElementById('metric-repeat-rate').innerText = (data.repeat_scan_rate || 0) + '%';

                let locHtml = '';
                (data.by_location || []).forEach(loc => {
                    locHtml += `
                        <div class="bg-slate-50 dark:bg-slate-900/80 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <div class="w-8 h-8 rounded-lg bg-blue-500/10 text-brand-blue flex items-center justify-center font-bold text-xs">
                                    ${loc.location.charAt(0)}
                                </div>
                                <div>
                                    <div class="font-semibold text-slate-900 dark:text-white text-xs">${loc.location}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400">${loc.unique_attendees} unique people</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-bold text-brand-blue text-sm">${loc.scan_count}</div>
                                <div class="text-[10px] text-slate-400 uppercase tracking-wider">Scans</div>
                            </div>
                        </div>
                    `;
                });
                document.getElementById('metric-total-scans').innerText = data.total_scans || 0;
                document.getElementById('location-stats-container').innerHTML = locHtml || '<div class="text-xs text-slate-400 text-center py-4">No scans logged yet</div>';

                let dayHtml = '';
                (data.by_day || []).forEach(d => {
                    dayHtml += `
                        <div class="bg-slate-50 dark:bg-slate-900/80 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 flex items-center justify-between">
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-white text-xs">${d.event_day}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">${d.unique_attendees} unique people checked in</div>
                            </div>
                            <div class="text-right">
                                <div class="font-bold text-emerald-600 dark:text-emerald-400 text-sm">${d.scan_count}</div>
                                <div class="text-[10px] text-slate-400 uppercase tracking-wider">Scans</div>
                            </div>
                        </div>
                    `;
                });
                document.getElementById('day-stats-container').innerHTML = dayHtml || '<div class="text-xs text-slate-400 text-center py-4">No day activity yet</div>';

                let typeHtml = '';
                (data.by_type || []).forEach(type => {
                    typeHtml += `
                        <div class="bg-slate-50 dark:bg-slate-900/80 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 flex items-center justify-between">
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-white text-xs">${escapeHtml(type.attendee_type)}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">${type.unique_attendees} unique people</div>
                            </div>
                            <div class="text-right">
                                <div class="font-bold text-orange-500 text-sm">${type.scan_count}</div>
                                <div class="text-[10px] text-slate-400 uppercase tracking-wider">Scans</div>
                            </div>
                        </div>
                    `;
                });
                document.getElementById('type-stats-container').innerHTML = typeHtml || '<div class="text-xs text-slate-400 text-center py-4">No type activity yet</div>';

                let recentHtml = '';
                (data.recent_scans || []).forEach(s => {
                    recentHtml += `
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition">
                            <td class="p-3 text-slate-500 dark:text-slate-400 font-mono">${s.timestamp}</td>
                            <td class="p-3 font-semibold text-slate-900 dark:text-white">${escapeHtml(s.full_name_greek)}</td>
                            <td class="p-3 text-slate-600 dark:text-slate-400">${escapeHtml(s.full_name_latin)} <span class="text-slate-400">(${escapeHtml(s.email)})</span></td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded bg-blue-500/10 text-brand-blue font-medium">${escapeHtml(s.location)}</span></td>
                            <td class="p-3 text-slate-700 dark:text-slate-300">${escapeHtml(s.event_day)}</td>
                            <td class="p-3 text-slate-500 dark:text-slate-400">${escapeHtml(s.operator_name)}</td>
                        </tr>
                    `;
                });
                document.getElementById('recent-scans-tbody').innerHTML = recentHtml || '<tr><td colspan="6" class="p-4 text-center text-slate-400">Waiting for check-in scans...</td></tr>';
                <?php if ($userRole === 'admin'): ?> loadAuditLogs(); <?php endif; ?>

            } catch (err) {
                console.error('Stats fetch error:', err);
            }
        }

        // Camera Scanner Logic
        function startCameraScanner() {
            document.getElementById('cameraPlaceholder').classList.add('hidden');
            document.getElementById('startScanBtn').classList.add('hidden');
            document.getElementById('stopScanBtn').classList.remove('hidden');

            html5QrScanner = new Html5Qrcode("reader");
            const config = { fps: 10, qrbox: { width: 250, height: 250 } };

            html5QrScanner.start(
                { facingMode: "environment" },
                config,
                onScanSuccess,
                () => {}
            ).catch(err => {
                alert("Camera access failed: " + err);
                stopCameraScanner();
            });
        }

        function stopCameraScanner() {
            if (html5QrScanner) {
                html5QrScanner.stop().then(() => {
                    html5QrScanner.clear();
                    document.getElementById('cameraPlaceholder').classList.remove('hidden');
                    document.getElementById('startScanBtn').classList.remove('hidden');
                    document.getElementById('stopScanBtn').classList.add('hidden');
                }).catch(console.error);
            }
        }

        function onScanSuccess(decodedText) {
            const scanKey = `${decodedText.trim()}|${document.getElementById('scannerLocationSelect').value}|${document.getElementById('scannerDaySelect').value}`;
            const now = Date.now();
            if (recentScanKeys.has(scanKey) && now - recentScanKeys.get(scanKey) < 2000) {
                return;
            }
            recentScanKeys.set(scanKey, now);
            playBeep();
            sendCheckinRequest(decodedText);
        }

        function playBeep() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.type = "sine";
                osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.2, ctx.currentTime);
                osc.start();
                osc.stop(ctx.currentTime + 0.15);
            } catch (e) {}
        }

        function askRepeatScan() {
            return new Promise(resolve => {
                repeatScanResolver = resolve;
                document.getElementById('repeatScanModal').classList.remove('hidden');
                document.getElementById('repeatScanModal').classList.add('flex');
            });
        }

        function resolveRepeatScan(shouldScanAgain) {
            document.getElementById('repeatScanModal').classList.add('hidden');
            document.getElementById('repeatScanModal').classList.remove('flex');
            if (repeatScanResolver) {
                repeatScanResolver(shouldScanAgain);
                repeatScanResolver = null;
            }
        }

        function handleManualCheckin(e) {
            e.preventDefault();
            const val = document.getElementById('manualGuidInput').value.trim();
            if (!val) return;
            sendCheckinRequest(val);
        }

        async function sendCheckinRequest(guid, allowDuplicate = true) {
            const location = document.getElementById('scannerLocationSelect').value;
            const eventDay = document.getElementById('scannerDaySelect').value;
            const scanKey = `${guid.trim()}|${location}|${eventDay}`;

            if (completedScanKeys.has(scanKey) && !(await askRepeatScan())) {
                return;
            }
            if (completedScanKeys.has(scanKey)) {
                allowDuplicate = true;
            }

            try {
                const res = await fetch('/api/checkin.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        guid: guid,
                        location: location,
                        event_day: eventDay,
                        allow_duplicate: allowDuplicate,
                        operator: '<?= addslashes($currentUser['full_name'] ?? 'Scanner User') ?>'
                    })
                });

                const data = await res.json();
                if (!data.success && data.status === 'ALREADY_SCANNED') {
                    if (!completedScanKeys.has(scanKey)) {
                        if (await askRepeatScan()) {
                            return sendCheckinRequest(guid, true);
                        }
                    }
                    return;
                }
                const card = document.getElementById('scanResultCard');
                card.classList.remove('hidden');

                if (data.success) {
                    completedScanKeys.add(scanKey);
                    const att = data.attendee;
                    document.getElementById('scanResultTitle').innerText = data.message;
                    document.getElementById('scanResGreek').innerText = att.full_name_greek;
                    document.getElementById('scanResLatin').innerText = att.full_name_latin;
                    document.getElementById('scanResType').innerText = att.attendee_type || 'Attendee';
                    document.getElementById('scanResEmail').innerText = att.email;
                    document.getElementById('scanResLocDay').innerText = `${location} (${eventDay})`;
                    document.getElementById('scanResFirst').innerText = att.first_time_checkin ? 'YES (First badge pickup!)' : 'Already checked-in previously';
                    document.getElementById('scanResScheduleMail').innerText = att.schedule_email_sent ? 'Sent successfully' : 'Not triggered / Already sent';
                } else {
                    document.getElementById('scanResultTitle').innerText = 'Check-in Error: ' + data.message;
                    document.getElementById('scanResGreek').innerText = 'N/A';
                    document.getElementById('scanResLatin').innerText = 'N/A';
                    document.getElementById('scanResType').innerText = '-';
                    document.getElementById('scanResEmail').innerText = 'N/A';
                    document.getElementById('scanResLocDay').innerText = `${location} (${eventDay})`;
                    document.getElementById('scanResFirst').innerText = 'No';
                    document.getElementById('scanResScheduleMail').innerText = 'None';
                }

                <?php if ($userRole === 'admin'): ?>fetchStats();<?php endif; ?>
            } catch (err) {
                alert('Network or Check-in error: ' + err.message);
            } finally {
                setTimeout(() => recentScanKeys.delete(scanKey), 2000);
            }
        }

        // Attendees Directory
        let searchTimeout = null;
        function debounceAttendeeSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(loadAttendees, 300);
        }

        async function loadAttendees() {
            const search = document.getElementById('attendeeSearchInput').value.trim();
            const filter = document.getElementById('attendeeFilterSelect').value;
            const type   = document.getElementById('attendeeTypeSelect').value;

            try {
                const res = await fetch(`/api/data.php?action=attendees&search=${encodeURIComponent(search)}&filter=${encodeURIComponent(filter)}&type=${encodeURIComponent(type)}`);
                const data = await res.json();
                if (!data.success) return;

                let html = '';
                (data.attendees || []).forEach(a => {
                    const checkedIn = parseInt(a.registered_checked_in) === 1;
                    const emailSent = parseInt(a.initial_email_sent) === 1;
                    const isSpeaker = a.attendee_type === 'Speaker';

                    html += `
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition">
                            <td class="p-3 font-semibold text-slate-900 dark:text-white">${escapeHtml(a.full_name_greek)}</td>
                            <td class="p-3 text-slate-600 dark:text-slate-300 font-mono text-[11px]">${escapeHtml(a.full_name_latin)}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${isSpeaker ? 'bg-purple-100 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300 border border-purple-300 dark:border-purple-800' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-300 dark:border-slate-700'}">
                                    ${escapeHtml(a.attendee_type || 'Attendee')}
                                </span>
                            </td>
                            <td class="p-3 text-slate-500 dark:text-slate-400 font-mono text-[11px]">${escapeHtml(a.email)}</td>
                            <td class="p-3">
                                ${checkedIn ? 
                                    '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-300 dark:border-emerald-500/20">Checked In</span>' : 
                                    '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">Pending</span>'}
                            </td>
                            <td class="p-3">
                                ${emailSent ? 
                                    '<span class="text-emerald-600 dark:text-emerald-400 font-medium">✓ Sent</span>' : 
                                    '<span class="text-slate-400">Not sent</span>'}
                            </td>
                            <td class="p-3">
                                <button onclick="viewQrModal('${a.guid}', '${escapeHtml(a.full_name_greek)}', '${escapeHtml(a.email)}', '${escapeHtml(a.attendee_type || 'Attendee')}')" class="inline-flex items-center space-x-1 text-brand-blue hover:underline text-xs">
                                    <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                    <span>Pass & QR</span>
                                </button>
                            </td>
                            <td class="p-3 text-right space-x-1">
                                <button onclick="resendEmail(${a.id}, 'pass')" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-[10px] font-semibold rounded border border-slate-200 dark:border-slate-700">
                                    Resend Pass
                                </button>
                                <button onclick="performDirectCheckin('${a.guid}')" class="px-2 py-1 bg-brand-blue hover:bg-brand-darkblue text-white text-[10px] font-semibold rounded">
                                    Check In
                                </button>
                            </td>
                        </tr>
                    `;
                });

                document.getElementById('attendees-table-tbody').innerHTML = html || '<tr><td colspan="8" class="p-6 text-center text-slate-400">No attendees found</td></tr>';
                lucide.createIcons();
            } catch (err) {
                console.error('Attendees fetch error:', err);
            }
        }

        function performDirectCheckin(guid) {
            sendCheckinRequest(guid);
            switchTab('scanner');
        }

        async function resendEmail(attendeeId, type) {
            if (!confirm(`Resend ${type} email to attendee?`)) return;
            const res = await fetch('/api/data.php?action=resend_email', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `attendee_id=${attendeeId}&type=${type}`
            });
            const data = await res.json();
            if (data.success) {
                alert(`Email accepted by SMTP.${data.message_id ? `\nMessage ID: ${data.message_id}` : ''}`);
                loadAttendees();
            } else {
                alert('Failed sending email: ' + (data.error || data.message));
            }
        }

        function viewQrModal(guid, name, email, type) {
            document.getElementById('qrModalName').innerText = name;
            document.getElementById('qrModalEmail').innerText = email;
            document.getElementById('qrModalGuid').innerText = 'Ticket code: ' + guid;
            document.getElementById('qrModalImg').src = `/qr.php?guid=${encodeURIComponent(guid)}&size=250`;
            document.getElementById('qrModalAppleLink').href = `/wallet/apple/pass.php?guid=${encodeURIComponent(guid)}`;
            document.getElementById('qrModalGoogleLink').href = `/wallet/google/pass.php?guid=${encodeURIComponent(guid)}`;
            
            const badge = document.getElementById('qrModalTypeBadge');
            badge.innerText = type + ' Pass';
            badge.className = type === 'Speaker' 
                ? 'inline-block px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider mb-2 bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300 border border-purple-300 dark:border-purple-800'
                : 'inline-block px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider mb-2 bg-blue-100 text-brand-blue dark:bg-blue-950 dark:text-blue-300 border border-blue-300 dark:border-blue-800';

            document.getElementById('qrModal').classList.remove('hidden');
        }

        function closeQrModal() {
            document.getElementById('qrModal').classList.add('hidden');
        }

        <?php if ($userRole === 'admin'): ?>
        async function loadAuditLogs(source = 'stats') {
            const filterId = source === 'system' ? 'systemAuditActionFilter' : 'auditActionFilter';
            const action = document.getElementById(filterId)?.value || '';
            try {
                const res = await fetch('/api/data.php?action=audit_logs&audit_action=' + encodeURIComponent(action));
                const data = await res.json(); if (!data.success) return;
                const rows = (data.audit_logs || []).map(log => `<tr><td class="p-3 font-mono text-slate-500">${escapeHtml(log.created_at)}</td><td class="p-3 font-semibold">${escapeHtml(log.action)}</td><td class="p-3"><span class="${log.status === 'success' ? 'text-emerald-500' : 'text-red-500'}">${escapeHtml(log.status)}</span></td><td class="p-3">${escapeHtml(log.actor_name || 'System')}</td><td class="p-3 text-slate-500">${escapeHtml(JSON.stringify(log.details || {}))}</td><td class="p-3 font-mono text-slate-500">${escapeHtml(log.ip_address || '-')}</td></tr>`).join('') || '<tr><td colspan="6" class="p-5 text-center text-slate-400">No administrative activity yet.</td></tr>';
                const target = document.getElementById(source === 'system' ? 'system-audit-logs-table-tbody' : 'audit-logs-table-tbody');
                if (target) target.innerHTML = rows;
            } catch (err) { console.error('Audit logs fetch error:', err); }
        }
        <?php endif; ?>

        // Detailed Audit Logs
        async function loadLogs() {
            const loc = document.getElementById('logLocationFilter').value;
            const day = document.getElementById('logDayFilter').value;
            const search = document.getElementById('logSearchFilter').value;
            const from = document.getElementById('logFromFilter').value;
            const type = document.getElementById('logTypeFilter').value;

            try {
                const params = new URLSearchParams({action: 'logs', location: loc, day, search, from, type});
                const res = await fetch(`/api/data.php?${params.toString()}`);
                const data = await res.json();
                if (!data.success) return;

                let html = '';
                (data.logs || []).forEach(l => {
                    const isSpeaker = l.attendee_type === 'Speaker';
                    html += `
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition">
                            <td class="p-3 text-slate-400 font-mono">#${l.id}</td>
                            <td class="p-3 font-mono text-slate-500 dark:text-slate-400">${l.timestamp}</td>
                            <td class="p-3 font-semibold text-brand-blue">${escapeHtml(l.location)}</td>
                            <td class="p-3 text-slate-700 dark:text-slate-300">${escapeHtml(l.event_day)}</td>
                            <td class="p-3 font-semibold text-slate-900 dark:text-white">${escapeHtml(l.full_name_greek)}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold ${isSpeaker ? 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'}">
                                    ${escapeHtml(l.attendee_type || 'Attendee')}
                                </span>
                            </td>
                            <td class="p-3 text-slate-500 dark:text-slate-400 font-mono text-[11px]">${escapeHtml(l.email)}</td>
                            <td class="p-3 text-slate-600 dark:text-slate-400">${escapeHtml(l.operator_name || 'System')}</td>
                            <td class="p-3 text-slate-400 text-[10px] font-mono truncate max-w-xs" title="${escapeHtml(l.device_info || '')}">${escapeHtml(l.device_info || '-')}</td>
                        </tr>
                    `;
                });

                document.getElementById('logs-table-tbody').innerHTML = html || '<tr><td colspan="9" class="p-6 text-center text-slate-400">No logs matching filters</td></tr>';
                document.getElementById('logsSummary').innerText = `${data.total || 0} matching check-in events${data.total > (data.logs || []).length ? ` (showing latest ${(data.logs || []).length})` : ''}`;
            } catch (err) {
                console.error('Logs fetch error:', err);
            }
        }

        let logsSearchTimer;
        function debounceLogsSearch() { clearTimeout(logsSearchTimer); logsSearchTimer = setTimeout(loadLogs, 250); }
        function exportLogsCsv() {
            const params = new URLSearchParams({action: 'logs', format: 'csv', location: document.getElementById('logLocationFilter').value, day: document.getElementById('logDayFilter').value, search: document.getElementById('logSearchFilter').value, from: document.getElementById('logFromFilter').value, type: document.getElementById('logTypeFilter').value});
            window.location.href = '/api/data.php?' + params.toString();
        }

        <?php if ($userRole === 'admin'): ?>
        async function loadUsers() {
            const table = document.getElementById('users-table-tbody');
            try {
                const res = await fetch('/api/users.php?action=list', {headers: {'Accept': 'application/json'}});
                const data = await res.json();
                if (!res.ok || !data.success || !Array.isArray(data.users)) throw new Error(data.message || 'Could not load users.');
                table.innerHTML = data.users.map(u => `<tr><td class="p-3"><div class="font-semibold text-slate-900 dark:text-white">${escapeHtml(u.full_name)}</div><div class="text-slate-500 font-mono">@${escapeHtml(u.username)}</div></td><td class="p-3"><select onchange="changeUserRole(${u.id}, this.value)" class="bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg p-1"><option value="scanner" ${u.role === 'scanner' ? 'selected' : ''}>Scanner</option><option value="admin" ${u.role === 'admin' ? 'selected' : ''}>Admin</option></select></td><td class="p-3 text-slate-500">${escapeHtml(u.created_at)}</td><td class="p-3 text-right"><button onclick="resetUserPassword(${u.id}, '${escapeHtml(u.username)}')" class="text-brand-blue font-semibold">Reset password</button></td></tr>`).join('') || '<tr><td colspan="4" class="p-5 text-center text-slate-400">No users found.</td></tr>';
            } catch (err) {
                console.error('Users fetch error:', err);
                table.innerHTML = `<tr><td colspan="4" class="p-5 text-center text-red-500">${escapeHtml(err.message || 'Could not load users.')} <button onclick="loadUsers()" class="underline font-semibold">Try again</button></td></tr>`;
            }
        }
        async function userRequest(values) { const body = new URLSearchParams(values); const res = await fetch('/api/users.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body}); return res.json(); }
        function showUserFeedback(message, error = false) { const el = document.getElementById('userFeedback'); el.textContent = message; el.className = `text-xs ${error ? 'text-red-500' : 'text-emerald-500'}`; }
        async function createUser(e) { e.preventDefault(); const data = await userRequest({action:'create', full_name:document.getElementById('newUserFullName').value, username:document.getElementById('newUsername').value, password:document.getElementById('newUserPassword').value, role:document.getElementById('newUserRole').value}); showUserFeedback(data.message, !data.success); if (data.success) { e.target.reset(); loadUsers(); } }
        async function changeUserRole(userId, role) { const data = await userRequest({action:'set_role', user_id:userId, role}); if (!data.success) alert(data.message); loadUsers(); }
        async function resetUserPassword(userId, username) { const password = prompt(`New password for ${username} (at least 10 characters):`); if (!password) return; const data = await userRequest({action:'reset_password', user_id:userId, password}); if (!data.success) alert(data.message); else alert('Password reset.'); }

        // Bulk Import
        async function handleBulkImport(e) {
            e.preventDefault();
            const bulkData = document.getElementById('bulkDataTextarea').value;
            const defaultType = document.getElementById('importDefaultTypeSelect').value;
            const sendEmail = document.getElementById('sendEmailCheckbox').checked ? 1 : 0;
            const btn = document.getElementById('submitImportBtn');

            btn.disabled = true;
            btn.innerHTML = `<i data-lucide="loader" class="w-4 h-4 animate-spin"></i><span>Processing Import...</span>`;
            lucide.createIcons();

            try {
                const formData = new FormData();
                formData.append('bulk_data', bulkData);
                formData.append('default_type', defaultType);
                formData.append('send_email', sendEmail);

                const res = await fetch('/api/import.php', { method: 'POST', body: formData });
                const data = await res.json();
                const reportCard = document.getElementById('importReportCard');
                reportCard.classList.remove('hidden');

                if (data.success) {
                    const emailRows = (data.email_results || []).map(result => {
                        const accepted = result.status === 'accepted';
                        const detail = accepted ? (result.message_id ? `SMTP message ID: ${escapeHtml(result.message_id)}` : 'Accepted by SMTP server') : escapeHtml(result.error || 'Unknown mail error');
                        return `<tr><td class="py-1.5 pr-3">${result.line}</td><td class="py-1.5 pr-3">${escapeHtml(result.name)}</td><td class="py-1.5 pr-3 font-mono">${escapeHtml(result.email)}</td><td class="py-1.5 ${accepted ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500'} font-semibold">${accepted ? 'Accepted by SMTP' : 'Failed'}</td><td class="py-1.5 text-slate-500 dark:text-slate-400">${detail}</td></tr>`;
                    }).join('');
                    document.getElementById('importReportContent').innerHTML = `
                        <div class="space-y-1 text-emerald-600 dark:text-emerald-400 font-semibold mb-2">
                            <div>✓ ${data.message}</div>
                        </div>
                        <div class="space-y-1 text-slate-600 dark:text-slate-400">
                            <div>Newly Imported: <strong class="text-slate-900 dark:text-white">${data.imported_count}</strong></div>
                            <div>Updated: <strong class="text-slate-900 dark:text-white">${data.updated_count}</strong></div>
                            <div>Failed: <strong class="text-slate-900 dark:text-white">${data.failed_count}</strong></div>
                            <div>Emails accepted by SMTP: <strong class="text-emerald-600 dark:text-emerald-400">${data.emails_sent}</strong></div>
                            <div>Email send failures: <strong class="${data.emails_failed ? 'text-red-500' : 'text-slate-900 dark:text-white'}">${data.emails_failed || 0}</strong></div>
                        </div>
                        ${emailRows ? `<details class="mt-4 text-xs"><summary class="cursor-pointer font-semibold text-brand-blue">View email delivery report (${data.email_results.length})</summary><p class="mt-2 text-slate-500 dark:text-slate-400">“Accepted by SMTP” confirms our mail server accepted the message for delivery; inbox placement is confirmed later by the recipient provider.</p><div class="mt-2 overflow-x-auto"><table class="w-full text-left"><thead class="text-slate-500"><tr><th>Line</th><th>Name</th><th>Recipient</th><th>Status</th><th>Technical detail</th></tr></thead><tbody>${emailRows}</tbody></table></div></details>` : ''}
                        ${(data.errors && data.errors.length > 0) ? `
                            <div class="mt-2 text-red-500 text-[11px] bg-red-50 dark:bg-red-950/40 p-2 rounded border border-red-200 dark:border-red-900">
                                ${data.errors.map(escapeHtml).join('<br>')}
                            </div>
                        ` : ''}
                    `;
                    document.getElementById('bulkDataTextarea').value = '';
                    fetchStats();
                } else {
                    document.getElementById('importReportContent').innerHTML = `
                        <div class="text-red-500 font-semibold">Import Failed: ${data.message}</div>
                    `;
                }
            } catch (err) {
                alert('Import request failed: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<i data-lucide="upload" class="w-4 h-4"></i><span>Process Bulk Import</span>`;
                lucide.createIcons();
            }
        }

        function loadSampleImport() {
            document.getElementById('bulkDataTextarea').value = 
`Giorgos Papadopoulos;george.papadopoulos@example.com;Speaker
Maria Konstantinou;maria.konstantinou@example.com;Speaker
Dimitris Oikonomou;dimitris.oikonomou@example.org;Attendee
Eleni Antoniou;eleni.antoniou@example.gr;Attendee
Alex Johnson;alex.j@example.com;Speaker`;
        }

        // Email Templates Editor
        async function loadTemplateToEditor(key) {
            document.querySelectorAll('#templatesListContainer button').forEach(b => {
                b.className = 'w-full text-left p-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 hover:border-slate-400 transition';
            });
            const selBtn = document.getElementById('tpl-btn-' + key);
            if (selBtn) {
                selBtn.className = 'w-full text-left p-3 rounded-xl border border-brand-blue bg-blue-50 dark:bg-blue-950/40 text-slate-900 dark:text-white transition';
            }

            try {
                const res = await fetch(`/api/templates.php?action=get&key=${encodeURIComponent(key)}`);
                const data = await res.json();
                if (data.success && data.template) {
                    const t = data.template;
                    document.getElementById('currentEditorKey').value = t.template_key;
                    document.getElementById('currentEditorTitle').innerText = 'Editing: ' + t.template_name;
                    document.getElementById('editorSubject').value = t.subject;
                    document.getElementById('editorBodyHtml').value = t.body_html;
                    document.getElementById('templateSaveFeedback').classList.add('hidden');
                }
            } catch (err) {
                console.error('Failed to load template:', err);
            }
        }

        async function handleSaveTemplate(e) {
            e.preventDefault();
            const key = document.getElementById('currentEditorKey').value;
            const subject = document.getElementById('editorSubject').value;
            const body = document.getElementById('editorBodyHtml').value;
            const btn = document.getElementById('saveTemplateBtn');
            const feedback = document.getElementById('templateSaveFeedback');

            btn.disabled = true;
            btn.innerHTML = `<i data-lucide="loader" class="w-4 h-4 animate-spin"></i><span>Saving...</span>`;
            lucide.createIcons();

            try {
                const formData = new FormData();
                formData.append('action', 'save');
                formData.append('template_key', key);
                formData.append('subject', subject);
                formData.append('body_html', body);

                const res = await fetch('/api/templates.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    feedback.innerText = '✓ ' + data.message;
                    feedback.classList.remove('hidden');
                    setTimeout(() => feedback.classList.add('hidden'), 4000);
                } else {
                    alert('Error saving template: ' + data.message);
                }
            } catch (err) {
                alert('Save failed: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<i data-lucide="save" class="w-4 h-4"></i><span>Save Template Changes</span>`;
                lucide.createIcons();
            }
        }

        // Preview Email Modal
        async function previewCurrentTemplate() {
            const key = document.getElementById('currentEditorKey').value || 'pass_email';
            try {
                const res = await fetch(`/api/templates.php?action=preview&key=${encodeURIComponent(key)}`);
                const data = await res.json();
                if (data.success) {
                    document.getElementById('emailPreviewTitle').innerText = 'Preview: ' + data.template_name;
                    document.getElementById('emailPreviewSubject').innerText = 'Subject: ' + data.subject;
                    const container = document.getElementById('emailPreviewContainer');
                    container.innerHTML = data.body_html;
                    // Prevent only external/new-tab links inside the email preview from opening new tabs.
                    // mailto: and anchor (#) links are allowed to work normally.
                    container.onclick = function (e) {
                        const link = e.target.closest('a');
                        if (!link) return;
                        const href = (link.getAttribute('href') || '').trim();
                        const target = link.getAttribute('target');
                        const isExternal = href.startsWith('http') || target === '_blank';
                        const isMailto = href.startsWith('mailto:');
                        const isAnchor = href.startsWith('#') || href === '';
                        if (isExternal && !isMailto && !isAnchor) {
                            e.preventDefault();
                        }
                    };
                    // Close when clicking the backdrop (outside the modal card)
                    const modal = document.getElementById('emailPreviewModal');
                    modal.onclick = function (e) {
                        if (e.target === modal) closeEmailPreviewModal();
                    };
                    document.getElementById('emailPreviewModal').classList.remove('hidden');
                } else {
                    alert('Preview failed: ' + (data.message || 'Unknown error'));
                }
            } catch (err) {
                alert('Could not render email preview: ' + err.message);
            }
        }

        async function sendTestEmail() {
            const key = document.getElementById('currentEditorKey').value || 'pass_email';
            const emailInput = document.getElementById('testEmailInput');
            const nameInput  = document.getElementById('testNameInput');
            const btn        = document.getElementById('sendTestEmailBtn');
            const feedback   = document.getElementById('testEmailFeedback');

            const email = emailInput.value.trim();
            const name  = nameInput.value.trim() || 'Test User';

            feedback.classList.add('hidden');
            feedback.innerText = '';
            btn.disabled = true;
            btn.innerText = 'Sending...';

            try {
                const res = await fetch('/api/test_email.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ template_key: key, test_email: email, test_name: name }),
                });
                const data = await res.json();
                if (data.success) {
                    feedback.classList.remove('hidden');
                    feedback.classList.remove('text-red-500');
                    feedback.classList.add('text-emerald-500');
                    feedback.innerText = '✓ ' + data.message;
                    emailInput.value = '';
                } else {
                    feedback.classList.remove('hidden');
                    feedback.classList.remove('text-emerald-500');
                    feedback.classList.add('text-red-500');
                    feedback.innerText = '✗ ' + data.message;
                }
            } catch (err) {
                feedback.classList.remove('hidden');
                feedback.classList.remove('text-emerald-500');
                feedback.classList.add('text-red-500');
                feedback.innerText = '✗ Error: ' + err.message;
            } finally {
                btn.disabled = false;
                btn.innerText = 'Send Test Email';
            }
        }

        function closeEmailPreviewModal(event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            const container = document.getElementById('emailPreviewContainer');
            if (container) container.onclick = null;
            const modal = document.getElementById('emailPreviewModal');
            if (modal) modal.onclick = null;
            document.getElementById('emailPreviewModal').classList.add('hidden');
        }
        <?php endif; ?>

        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
        }


        // ===== System Settings =====
        async function loadSettings() {
            try {
                const res = await fetch('/api/settings.php?action=list');
                const data = await res.json();
                if (!data.success) {
                    showSettingsFeedback('Failed to load settings: ' + (data.message || 'unknown error'), 'error');
                    return;
                }
                renderSettingsUI(data.settings || []);
                showSettingsFeedback('Settings loaded.', 'success');
            } catch (err) {
                showSettingsFeedback('Error loading settings: ' + err.message, 'error');
            }
        }

        function renderSettingsUI(settings) {
            const emailTriggersContainer = document.getElementById('emailTriggersContainer');
            const generalSettingsContainer = document.getElementById('generalSettingsContainer');

            // Load email triggers separately for nicer UI
            loadEmailTriggers();

            // Render general settings (non-email-trigger)
            const generalSettings = settings.filter(s => !s.setting_key.startsWith('email_trigger_'));
            generalSettingsContainer.innerHTML = generalSettings.map(setting => `
                <div class="bg-slate-50 dark:bg-slate-900/50 rounded-xl p-3 border border-slate-200 dark:border-slate-700">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-xs font-mono text-slate-500 dark:text-slate-400 truncate">${escapeHtml(setting.setting_key)}</span>
                        <button onclick="deleteSetting('${escapeHtml(setting.setting_key)}')" class="text-xs text-red-500 hover:text-red-700 dark:hover:text-red-400">Delete</button>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="text" id="setting-value-${escapeHtml(setting.setting_key)}" value="${escapeHtml(setting.setting_value || '')}" class="flex-1 bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg px-2 py-1 text-xs text-slate-900 dark:text-white focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none">
                        <button onclick="saveSetting('${escapeHtml(setting.setting_key)}', document.getElementById('setting-value-${escapeHtml(setting.setting_key)}').value)" class="text-xs bg-brand-blue text-white px-2 py-1 rounded hover:bg-brand-darkblue transition">Save</button>
                    </div>
                </div>
            `).join('') || '<div class="text-xs text-slate-400">No general settings configured.</div>';
        }

        async function loadEmailTriggers() {
            try {
                const res = await fetch('/api/settings.php?action=email_triggers');
                const data = await res.json();
                if (!data.success) {
                    showSettingsFeedback('Failed to load email triggers: ' + (data.message || 'unknown error'), 'error');
                    return;
                }
                const triggers = data.email_triggers || {};
                const container = document.getElementById('emailTriggersContainer');

                const triggerLabels = {
                    'on_registration_pass': 'On Registration / Pass Email Sent',
                    'on_first_checkin_day1': 'On First Check-In — Day 1',
                    'on_first_checkin_day2': 'On First Check-In — Day 2',
                    'on_resend_pass': 'On Resend Pass Email',
                    'on_resend_welcome': 'On Resend Welcome Email',
                };

                container.innerHTML = Object.entries(triggers).map(([key, templateKey]) => {
                    const uiKey = 'email_trigger_' + key;
                    return `
                    <div class="bg-slate-50 dark:bg-slate-900/50 rounded-xl p-3 border border-slate-200 dark:border-slate-700">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-xs font-medium text-slate-700 dark:text-slate-300">${escapeHtml(triggerLabels[key] || key)}</span>
                            <span class="text-[10px] font-mono text-slate-400 dark:text-slate-500">${escapeHtml(key)}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="text" id="trigger-${escapeHtml(key)}" value="${escapeHtml(templateKey)}" class="flex-1 bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg px-2 py-1 text-xs text-slate-900 dark:text-white focus:border-brand-blue focus:ring-1 focus:ring-brand-blue outline-none" placeholder="Template key (e.g. welcome_schedule_email)">
                            <button onclick="saveSetting('${escapeHtml(uiKey)}', document.getElementById('trigger-${escapeHtml(key)}').value)" class="text-xs bg-brand-blue text-white px-2 py-1 rounded hover:bg-brand-darkblue transition">Save</button>
                        </div>
                    </div>
                `;
                }).join('');
            } catch (err) {
                showSettingsFeedback('Error loading email triggers: ' + err.message, 'error');
            }
        }

        async function saveSetting(key, value) {
            try {
                const formData = new FormData();
                formData.append('action', 'save');
                formData.append('setting_key', key);
                formData.append('setting_value', value);

                const res = await fetch('/api/settings.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    showSettingsFeedback('Setting saved: ' + key, 'success');
                    loadSettings();
                } else {
                    showSettingsFeedback('Save failed: ' + (data.message || 'unknown error'), 'error');
                }
            } catch (err) {
                showSettingsFeedback('Error saving setting: ' + err.message, 'error');
            }
        }

        async function deleteSetting(key) {
            if (!confirm('Delete setting ' + key + '?')) return;
            try {
                const res = await fetch('/api/settings.php?action=delete&key=' + encodeURIComponent(key));
                const data = await res.json();
                if (data.success) {
                    showSettingsFeedback('Setting deleted: ' + key, 'success');
                    loadSettings();
                } else {
                    showSettingsFeedback('Delete failed: ' + (data.message || 'unknown error'), 'error');
                }
            } catch (err) {
                showSettingsFeedback('Error deleting setting: ' + err.message, 'error');
            }
        }

        function showSettingsFeedback(msg, type) {
            const fb = document.getElementById('settingsFeedback');
            if (!fb) return;
            fb.innerText = msg;
            fb.className = type === 'error'
                ? 'block p-3 rounded-xl text-xs font-semibold bg-red-50 dark:bg-red-950/40 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-900'
                : 'block p-3 rounded-xl text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-900';
            setTimeout(() => fb.classList.add('hidden'), 4000);
        }

        <?php if ($userRole === 'admin'): ?>
        statsInterval = setInterval(fetchStats, 8000);
        <?php endif; ?>
    </script>
</body>
</html>
