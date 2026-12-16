<?php
/** Admin-only one-off transactional email to a selected attendee. */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

if (empty($_SESSION['admin_user']) || ($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Forbidden: administrator login required.');
}

if (empty($_SESSION['transactional_email_csrf'])) {
    $_SESSION['transactional_email_csrf'] = bin2hex(random_bytes(32));
}

$db = Database::getConnection();
$notice = '';
$noticeType = 'error';
$selectedId = (int)($_POST['attendee_id'] ?? 0);
$subject = trim((string)($_POST['subject'] ?? ''));
$body = (string)($_POST['body'] ?? '');
$useBcc = isset($_POST['use_bcc']);
$bccEmail = trim((string)($_POST['bcc_email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['transactional_email_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        $notice = 'Your session expired. Reload the page and try again.';
    } elseif ($useBcc && !filter_var($bccEmail, FILTER_VALIDATE_EMAIL)) {
        $notice = 'Enter a valid BCC email address or uncheck the BCC option.';
    } elseif ($selectedId < 1 || $subject === '' || trim(strip_tags($body)) === '') {
        $notice = 'Select an attendee and enter both a subject and message.';
    } elseif (strlen($subject) > 255) {
        $notice = 'The subject must be no longer than 255 characters.';
    } else {
        try {
            $stmt = $db->prepare('SELECT id, full_name_latin, email FROM attendees WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $selectedId);
            $stmt->execute();
            $attendee = $stmt->get_result()->fetch_assoc();

            if (!$attendee || !filter_var($attendee['email'], FILTER_VALIDATE_EMAIL)) {
                $notice = 'The selected attendee or their email address is invalid.';
            } else {
                $config = require __DIR__ . '/config.php';
                $smtp = $config['smtp'];
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = $smtp['host'];
                $mail->SMTPAuth = $smtp['auth'];
                $mail->Username = $smtp['username'];
                $mail->Password = $smtp['password'];
                $mail->SMTPSecure = ($smtp['secure'] === 'ssl')
                    ? PHPMailer::ENCRYPTION_SMTPS
                    : PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = (int)$smtp['port'];
                $mail->CharSet = 'UTF-8';
                $mail->Encoding = 'base64';
                $mail->Timeout = 10;
                $mail->setFrom($smtp['from_email'], $smtp['from_name']);
                if (!empty($smtp['reply_to'])) {
                    $mail->addReplyTo($smtp['reply_to'], $smtp['from_name']);
                }

                $mail->addAddress($attendee['email'], $attendee['full_name_latin']);
                if ($useBcc) {
                    $mail->addBCC($bccEmail);
                }

                $mail->Subject = $subject;
                $mail->isHTML(true);
                $mail->Body = sanitizeEmailHtml($body);
                $mail->AltBody = htmlToPlainText($mail->Body);
                $mail->send();

                $notice = 'Email sent to ' . $attendee['full_name_latin'] . ' (' . $attendee['email'] . ').';
                $noticeType = 'success';
                $subject = '';
                $body = '';
                $selectedId = 0;
                $useBcc = false;
                $bccEmail = '';
            }
        } catch (Throwable $e) {
            error_log('Transactional email page error: ' . $e->getMessage());
            $notice = 'The email could not be sent. Please check the server logs and try again.';
        }
    }
}

$attendees = $db->query("SELECT id, full_name_latin, email FROM attendees WHERE email <> '' ORDER BY full_name_latin ASC");
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

function sanitizeEmailHtml(string $html): string
{
    $html = preg_replace('/<(script|style|iframe|object|svg|math)\b[^>]*>.*?<\/\1\s*>/is', '', $html) ?? '';
    $html = preg_replace('/<(script|style|iframe|object|svg|math)\b[^>]*\/?>/i', '', $html) ?? '';
    $allowedTags = '<p><br><strong><b><em><i><u><s><ul><ol><li><a><h1><h2><h3><blockquote><hr>';
    $clean = preg_replace_callback('/<[^>]*>|[^<]+/', static function (array $token) use ($allowedTags): string {
        $part = $token[0];
        if ($part === '' || $part[0] !== '<') {
            return htmlspecialchars(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (preg_match('/^<\s*\/\s*([a-z][a-z0-9]*)\s*>$/i', $part, $closing)) {
            $tag = strtolower($closing[1]);
            return strpos($allowedTags, '<' . $tag . '>') !== false ? '</' . $tag . '>' : '';
        }
        if (!preg_match('/^<\s*([a-z][a-z0-9]*)(\s[^>]*)?\s*\/?>$/i', $part, $opening)) {
            return '';
        }

        $tag = strtolower($opening[1]);
        if (strpos($allowedTags, '<' . $tag . '>') === false) {
            return '';
        }
        if ($tag !== 'a') {
            return '<' . $tag . '>';
        }

        $attributes = $opening[2] ?? '';
        if (preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attributes, $hrefMatch)) {
            $url = html_entity_decode($hrefMatch[1] ?: ($hrefMatch[2] ?: ($hrefMatch[3] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/^(https?:\/\/|mailto:)/i', trim($url)) && !preg_match('/[\x00-\x20]/', $url)) {
                return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">';
            }
        }
        return '<a>';
    }, $html) ?? '';

    return preg_replace('/<a>\s*<\/a>/i', '', $clean) ?? $clean;
}

function htmlToPlainText(string $html): string
{
    $text = preg_replace('/<\/(p|h[1-3]|li|blockquote)>/i', "\n", $html);
    $text = preg_replace('/<br\s*\/?\s*>/i', "\n", $text ?? $html);
    return trim(html_entity_decode(strip_tags($text ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Send transactional email · FOSSCOMM</title>
    <style>
        body{margin:0;background:#f4f5f8;color:#172033;font:16px Arial,sans-serif}
        main{max-width:760px;margin:36px auto;padding:18px}
        section{background:#fff;border:1px solid #e1e5ed;border-radius:14px;padding:24px}
        h1{margin-top:0;color:#03f}.field{display:block;margin:18px 0 7px;font-weight:bold}
        input,select,textarea{box-sizing:border-box;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:7px;font:inherit}
        #attendee-search{margin-bottom:8px}
        textarea{min-height:220px;resize:vertical}.editor-toolbar{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:6px}.editor-toolbar button{padding:8px 11px}.editor{min-height:220px;padding:11px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;outline-color:#03f}.editor:empty:before{content:attr(data-placeholder);color:#94a3b8;pointer-events:none}.bcc{display:flex;gap:9px;align-items:center;margin:16px 0}.bcc input[type=checkbox]{width:auto}
        button{background:#03f;color:#fff;border:0;border-radius:7px;padding:12px 18px;font-weight:bold;cursor:pointer}
        .notice{padding:12px;border-radius:8px;background:#e9efff}.success{background:#dcfce7;color:#166534}.hint{color:#64748b;font-size:13px}
    </style>
</head>
<body>
<main><section>
    <h1>Send transactional email</h1>
    <p class="hint">Send a one-off message to one attendee. Use the formatting buttons to style text or add links and lists.</p>
    <?php if ($notice !== ''): ?>
        <div class="notice <?= $noticeType === 'success' ? 'success' : '' ?>" role="status"><?= $escape($notice) ?></div>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['transactional_email_csrf']) ?>">
        <label class="field" for="attendee_id">Attendee</label>
        <input id="attendee-search" type="search" placeholder="Search by attendee name or email" autocomplete="off" aria-controls="attendee_id">
        <select id="attendee_id" name="attendee_id" required size="8">
            <option value="">Select an attendee</option>
            <?php while ($attendee = $attendees->fetch_assoc()): ?>
                <option value="<?= (int)$attendee['id'] ?>" data-search="<?= $escape($attendee['full_name_latin'] . ' ' . $attendee['email']) ?>" <?= $selectedId === (int)$attendee['id'] ? 'selected' : '' ?>>
                    <?= $escape($attendee['full_name_latin']) ?> — <?= $escape($attendee['email']) ?>
                </option>
            <?php endwhile; ?>
        </select>
        <label class="field" for="subject">Subject</label>
        <input id="subject" name="subject" type="text" maxlength="255" required value="<?= $escape($subject) ?>">
        <label class="field" for="body-editor">Message</label>
        <div class="editor-toolbar" role="toolbar" aria-label="Message formatting">
            <button type="button" data-command="bold" aria-label="Bold"><strong>B</strong></button>
            <button type="button" data-command="italic" aria-label="Italic"><em>I</em></button>
            <button type="button" data-command="underline" aria-label="Underline"><u>U</u></button>
            <button type="button" data-command="insertUnorderedList" aria-label="Bulleted list">• List</button>
            <button type="button" data-command="insertOrderedList" aria-label="Numbered list">1. List</button>
            <button type="button" id="insert-link" aria-label="Insert link">Link</button>
            <button type="button" data-command="removeFormat" aria-label="Clear formatting">Clear</button>
        </div>
        <div id="body-editor" class="editor" contenteditable="true" role="textbox" aria-multiline="true" data-placeholder="Write your message…"><?= sanitizeEmailHtml($body) ?></div>
        <textarea id="body" name="body" hidden required></textarea>
        <label class="bcc"><input id="use_bcc" type="checkbox" name="use_bcc" value="1" <?= $useBcc ? 'checked' : '' ?>> Add a BCC recipient</label>
        <label class="field" for="bcc_email">BCC email address (optional)</label>
        <input id="bcc_email" name="bcc_email" type="email" autocomplete="email" value="<?= $escape($bccEmail) ?>" placeholder="copy@example.com" <?= $useBcc ? 'required' : '' ?>>
        <button type="submit">Send email</button>
    </form>
</section></main>
<script>
    const attendeeSearch = document.getElementById('attendee-search');
    const attendeeSelect = document.getElementById('attendee_id');
    const attendeeOptions = Array.from(attendeeSelect.options).slice(1);
    const bccToggle = document.getElementById('use_bcc');
    const bccEmail = document.getElementById('bcc_email');
    const editor = document.getElementById('body-editor');
    const bodyInput = document.getElementById('body');

    document.querySelectorAll('[data-command]').forEach((button) => {
        button.addEventListener('click', () => {
            editor.focus();
            document.execCommand(button.dataset.command, false, null);
        });
    });

    document.getElementById('insert-link').addEventListener('click', () => {
        const url = window.prompt('Enter a link URL (https:// or mailto:)');
        if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) {
            editor.focus();
            document.execCommand('createLink', false, url.trim());
        }
    });

    document.querySelector('form').addEventListener('submit', (event) => {
        bodyInput.value = editor.innerHTML;
        if (!editor.innerText.trim()) {
            event.preventDefault();
            editor.focus();
        }
    });

    bccToggle.addEventListener('change', () => {
        bccEmail.required = bccToggle.checked;
    });

    attendeeSearch.addEventListener('input', () => {
        const query = attendeeSearch.value.trim().toLocaleLowerCase();
        attendeeOptions.forEach((option) => {
            option.hidden = query !== '' && !option.dataset.search.toLocaleLowerCase().includes(query);
        });
        const selected = attendeeSelect.selectedOptions[0];
        if (selected && selected.hidden) {
            attendeeSelect.value = '';
        }
    });
</script>
</body>
</html>