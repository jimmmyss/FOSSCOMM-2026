<?php
/** Repair wallet badges in the stored pass email template. Run from CLI once. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/includes/db.php';

$db = Database::getConnection();
$templateKey = 'pass_email';
$stmt = $db->prepare('SELECT body_html FROM email_templates WHERE template_key = ? LIMIT 1');
$stmt->bind_param('s', $templateKey);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row) {
    fwrite(STDERR, "Template pass_email not found.\n");
    exit(1);
}

$html = $row['body_html'];
foreach ([
    'apple' => ['Add to Apple Wallet', '#000000', '#ffffff', '#000000', '8px'],
    'google' => ['Add to Google Wallet', '#ffffff', '#202124', '#5f6368', '24px'],
] as $brand => [$label, $background, $foreground, $border, $radius]) {
    $pattern = '~<img\b(?=[^>]*\bsrc=["\'][^"\']*' . $brand . '\.svg(?:\?[^"\']*)?["\'])[^>]*>~i';
    $replacement = '<span style="display:inline-block;background:' . $background . ';border:1px solid ' . $border . ';border-radius:' . $radius . ';color:' . $foreground . ';font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:bold;line-height:20px;padding:12px 18px;text-align:center">' . $label . '</span>';
    $updated = preg_replace($pattern, $replacement, $html, 1, $count);
    if ($updated === null || $count !== 1) {
        fwrite(STDERR, "Expected {$brand}.svg badge was not found; no database changes made.\n");
        exit(1);
    }
    $html = $updated;
}

$update = $db->prepare('UPDATE email_templates SET body_html = ? WHERE template_key = ?');
$update->bind_param('ss', $html, $templateKey);
$update->execute();
printf("Updated pass_email wallet badges (%d row affected).\n", $update->affected_rows);
$update->close();
$db->close();