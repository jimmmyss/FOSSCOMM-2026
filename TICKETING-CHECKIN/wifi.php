<?php
/** Admin-only tool for sending the conference Wi-Fi information to an attendee. */
require_once __DIR__ . '/includes/db.php';
$config = require __DIR__ . '/config.php';

if (empty($_SESSION['admin_user'])) {
    header('Location: /index.php?action=login');
    exit;
}
if (($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Forbidden: administrator access required.');
}

require_once __DIR__ . '/includes/mail_service.php';
require_once __DIR__ . '/includes/audit.php';

if (empty($_SESSION['wifi_csrf_token'])) {
    $_SESSION['wifi_csrf_token'] = bin2hex(random_bytes(32));
}

$email = '';
$notice = '';
$noticeType = 'error';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['wifi_csrf_token'], $token)) {
        http_response_code(400);
        $notice = 'Your session expired. Reload the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = 'Enter a valid attendee email address.';
    } else {
        try {
            $db = Database::getConnection();
            $attendee = ['email' => $email, 'full_name_latin' => 'there'];
            $result = MailService::sendWifiEmail($attendee);
            $sent = !empty($result['success']);
            $noticeType = $sent ? 'success' : 'error';
            $notice = $sent ? 'Wi-Fi details sent to ' . $email . '.' : 'Email could not be sent. Please check the server mail logs and try again.';

            AuditLogger::record($db, 'email_send', $sent ? 'success' : 'failure', [
                'source' => 'wifi_page',
                'email_type' => 'wifi_details',
                'recipient' => $email,
                'error' => $result['error'] ?? null,
            ], (int)$_SESSION['admin_user']['id']);
        } catch (Throwable $e) {
            error_log('Wi-Fi email page error: ' . $e->getMessage());
            $notice = 'The email could not be processed. Please try again or check the server logs.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Wi-Fi Information · FOSSCOMM 2026</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-5">
    <main class="w-full max-w-xl rounded-2xl border border-slate-800 bg-slate-900 p-7 shadow-2xl">
        <p class="text-xs font-bold uppercase tracking-[.2em] text-blue-400">FOSSCOMM /26 · Admin</p>
        <h1 class="mt-3 text-2xl font-bold">Send conference Wi-Fi</h1>
        <p class="mt-2 text-sm leading-6 text-slate-400">Enter any email address to send a short email containing only the conference Wi-Fi credentials and connection instructions.</p>

        <?php if ($notice !== ''): ?>
            <div role="status" class="mt-6 rounded-xl border px-4 py-3 text-sm <?= $noticeType === 'success' ? 'border-green-800 bg-green-950 text-green-200' : 'border-red-800 bg-red-950 text-red-200' ?>">
                <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['wifi_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <label for="email" class="block text-sm font-semibold text-slate-200">Attendee email address</label>
            <div class="flex flex-col gap-3 sm:flex-row">
                <input id="email" name="email" type="email" required autocomplete="email" autofocus
                       value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="attendee@example.com"
                       class="min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/30">
                <button type="submit" class="rounded-lg bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-400">Send email</button>
            </div>
            <p class="text-xs text-slate-500">Press Enter in the email field to send.</p>
        </form>
    </main>
</body>
</html>