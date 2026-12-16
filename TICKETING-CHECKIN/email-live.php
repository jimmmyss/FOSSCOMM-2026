<?php
/** Admin-only, resumable one-to-one live-event email campaign. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (empty($_SESSION['admin_user']) || ($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Forbidden: administrator login required.');
}
$db = Database::getConnection();
$liveUrl = 'https://www.youtube.com/watch?v=xbMdskfGEtM';
$subject = 'We’re live today! Join FOSS COMM /26 online 🚀';
$config = require __DIR__ . '/config.php';
$bannerPath = $config['branding']['banner_path'] ?? (__DIR__ . '/assets/img/fosscomm-banner.png');
$bannerPath = is_file($bannerPath) ? $bannerPath : __DIR__ . '/assets/img/fosscomm-banner.png';
$bannerUrl = rtrim((string)($config['app']['base_url'] ?? ''), '/') . '/assets/img/fosscomm-banner.png';
$render = static function (string $name, string $bannerSrc) use ($liveUrl): string {
    $name = htmlspecialchars($name ?: 'there', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $url = htmlspecialchars($liveUrl, ENT_QUOTES, 'UTF-8');
    $bannerSrc = htmlspecialchars($bannerSrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no"><title>FOSS COMM /26 is live</title><style>html,body{margin:0!important;padding:0!important;width:100%!important;background:#FAFAF7}body,table,td,p,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}table,td{border-collapse:collapse}@media only screen and (max-width:620px){.outer{padding:12px 7px!important}.container{width:100%!important}.content{padding:25px 17px!important}.headline{font-size:25px!important}}</style></head><body style="margin:0;padding:0;background:#FAFAF7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#111827"><div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#FAFAF7;font-size:1px">Still time to join us in person—or tune in to the FOSS COMM /26 livestream.</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;background:#FAFAF7"><tr><td class="outer" align="center" style="padding:30px 12px"><table role="presentation" class="container" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fff;border:1px solid #E5E7EB;border-radius:18px;overflow:hidden"><tr><td align="center" style="padding:0;line-height:0;background:#0033FF"><img src="'.$bannerSrc.'" alt="FOSS COMM /26 — Free as in freedom" width="560" style="display:block;width:100%;max-width:560px;height:auto;border:0"></td></tr><tr><td class="content" align="center" style="padding:34px 30px;text-align:center"><table role="presentation" align="center"><tr><td style="padding:7px 14px;border-radius:20px;background:#EEF2FF;color:#0033FF;font-size:11px;font-weight:bold;letter-spacing:1.4px">YOU’RE INVITED · LIVE TODAY</td></tr></table><h1 class="headline" style="margin:20px 0 12px;font-size:29px;line-height:1.25;color:#111827">Hi '.$name.', we haven’t seen you check in yet!</h1><p style="margin:0 0 15px;font-size:16px;line-height:1.7;color:#374151">There’s still time to join us in person at the University of West Attica and experience the talks, people and open-source community together.</p><table role="presentation" width="100%" style="margin:22px 0;background:#F8FAFC;border-radius:12px"><tr><td align="center" style="padding:18px 16px"><p style="margin:0 0 6px;color:#0033FF;font-size:11px;font-weight:bold;letter-spacing:1.3px">CAN’T MAKE IT TO THE VENUE?</p><p style="margin:0;font-size:15px;line-height:1.65;color:#475569">No problem—you can still catch the action online. The livestream is ready for you.</p></td></tr></table><table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:22px auto"><tr><td align="center" bgcolor="#0033FF" style="border-radius:8px"><a href="'.$url.'" target="_blank" style="display:inline-block;padding:15px 25px;color:#fff;font-size:15px;font-weight:bold;text-decoration:none">WATCH THE LIVE STREAM &rarr;</a></td></tr></table><p style="margin:0;font-size:12px;line-height:1.6;color:#64748B">Or copy this link into your browser:<br><a href="'.$url.'" style="color:#0033FF;word-break:break-all">'.$url.'</a></p><p style="margin:26px 0 0;font-size:14px;line-height:1.7;color:#374151">We hope to see you—onsite or online!</p><p style="margin:8px 0 0;font-size:13px;font-weight:bold;color:#0033FF">The FOSS COMM /26 Organising Team</p></td></tr><tr><td align="center" style="padding:18px 20px;background:#F8FAFC;border-top:1px solid #E5E7EB"><p style="margin:0 0 5px;font-size:13px;font-weight:bold;color:#374151">FOSS COMM /26 · Athens, Greece</p><p style="margin:0;font-size:11px;line-height:1.6;color:#94A3B8">You are receiving this message because you registered for FOSS COMM /26.<br>Free as in freedom. Powered by the community.</p></td></tr></table></td></tr></table></body></html>';
};
$message = '';
$error = '';
$csrf = $_SESSION['email_live_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); $error = 'Invalid form token. Reload and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            $tableCheck = $db->query("SHOW TABLES LIKE 'email_live_sends'");
            if (!$tableCheck->num_rows) throw new RuntimeException('Run migrate_email_live.php from the command line before using the sender.');
            $config = require __DIR__ . '/config.php';
            if ($action === 'test') {
                $to = trim((string)($_POST['test_email'] ?? ''));
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid test email address.');
                $name = trim((string)($_POST['test_name'] ?? 'Test recipient'));
                $mail = new PHPMailer(true); $smtp = $config['smtp'];
                $mail->isSMTP(); $mail->Host=$smtp['host']; $mail->SMTPAuth=$smtp['auth']; $mail->Username=$smtp['username']; $mail->Password=$smtp['password'];
                $mail->SMTPSecure=$smtp['secure']==='ssl'?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS; $mail->Port=(int)$smtp['port'];
                $mail->CharSet='UTF-8'; $mail->setFrom($smtp['from_email'],$smtp['from_name']); $mail->addAddress($to,$name); if (is_file($bannerPath)) $mail->addEmbeddedImage($bannerPath, 'banner_img', 'fosscomm-banner.png', 'base64', 'image/png'); $mail->isHTML(true); $mail->Subject='[TEST] '.$subject; $mail->Body=$render($name, 'cid:banner_img'); $mail->AltBody="Hi {$name}, FOSS COMM /26 is live today: {$liveUrl}"; $mail->send();
                $message = 'Test message sent to '.htmlspecialchars($to, ENT_QUOTES, 'UTF-8').'.';
            } elseif ($action === 'batch') {
                $sent = 0; $failed = 0;
                $rows = $db->query("SELECT a.id,a.email,a.full_name_latin FROM attendees a LEFT JOIN email_live_sends q ON q.attendee_id=a.id WHERE a.registered_checked_in=0 AND (q.attendee_id IS NULL OR q.status='failed') ORDER BY CASE WHEN q.status='failed' THEN 0 ELSE 1 END,a.id LIMIT 20")->fetch_all(MYSQLI_ASSOC);
                foreach ($rows as $a) {
                    if ($sent + $failed > 0) sleep(3);
                    $claim=$db->prepare("INSERT INTO email_live_sends (attendee_id,recipient_email,status,attempts) VALUES (?,?,'sending',1) ON DUPLICATE KEY UPDATE recipient_email=VALUES(recipient_email),status='sending',attempts=attempts+1,last_error=NULL"); $claim->bind_param('is',$a['id'],$a['email']); $claim->execute();
                    try {
                        $mail = new PHPMailer(true); $smtp=$config['smtp']; $mail->isSMTP(); $mail->Host=$smtp['host']; $mail->SMTPAuth=$smtp['auth']; $mail->Username=$smtp['username']; $mail->Password=$smtp['password']; $mail->SMTPSecure=$smtp['secure']==='ssl'?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS; $mail->Port=(int)$smtp['port']; $mail->CharSet='UTF-8'; $mail->setFrom($smtp['from_email'],$smtp['from_name']); $mail->addAddress($a['email'],$a['full_name_latin']); if (is_file($bannerPath)) $mail->addEmbeddedImage($bannerPath, 'banner_img', 'fosscomm-banner.png', 'base64', 'image/png'); $mail->isHTML(true); $mail->Subject=$subject; $mail->Body=$render($a['full_name_latin'], 'cid:banner_img'); $mail->AltBody='Hi '.$a['full_name_latin'].', FOSS COMM /26 is live today: '.$liveUrl; $mail->send();
                        $update=$db->prepare("UPDATE email_live_sends SET status='sent',sent_at=NOW(),last_error=NULL WHERE attendee_id=?"); $update->bind_param('i',$a['id']); $update->execute(); $sent++;
                    } catch (Throwable $e) {
                        $reason=substr($e->getMessage(),0,2000); $update=$db->prepare("UPDATE email_live_sends SET status='failed',last_error=? WHERE attendee_id=?"); $update->bind_param('si',$reason,$a['id']); $update->execute(); $failed++;
                    }
                }
                $message="Batch finished: {$sent} sent, {$failed} failed. Failed recipients remain eligible for retry in the next batch; successful sends are not repeated.";
            }
        } catch (Throwable $e) { $error=$e->getMessage(); }
    }
}
$eligible=(int)$db->query('SELECT COUNT(*) n FROM attendees WHERE registered_checked_in=0')->fetch_assoc()['n'];
$sentCount=0; $failedCount=0;
try { $stats=$db->query("SELECT status,COUNT(*) n FROM email_live_sends GROUP BY status"); while($r=$stats->fetch_assoc()){if($r['status']==='sent')$sentCount=(int)$r['n'];if($r['status']==='failed')$failedCount=(int)$r['n'];} } catch(Throwable $e) {}
$remaining=(int)$db->query("SELECT COUNT(*) n FROM attendees a LEFT JOIN email_live_sends q ON q.attendee_id=a.id WHERE a.registered_checked_in=0 AND (q.attendee_id IS NULL OR q.status<>'sent')")->fetch_assoc()['n'];
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FOSS COMM /26 Live Email</title><style>body{margin:0;background:#f4f5f8;font:16px Arial;color:#172033}.wrap{max-width:880px;margin:36px auto;padding:18px}.card{background:#fff;border:1px solid #e1e5ed;border-radius:14px;padding:24px;margin-bottom:18px}h1{color:#0033ff}button{background:#03f;color:#fff;border:0;border-radius:7px;padding:12px 18px;font-weight:bold;cursor:pointer}input{padding:10px;border:1px solid #cbd5e1;border-radius:6px;max-width:100%}.notice{padding:12px;background:#e9efff;border-radius:8px}.error{background:#fee2e2;padding:12px;border-radius:8px}</style></head><body><main class="wrap"><section class="card"><h1>FOSS COMM /26 · Live email</h1><p>Send one personalized message per eligible attendee, in controlled batches of 20.</p><div class="notice"><b>Live stream:</b> <a href="<?=htmlspecialchars($liveUrl)?>">Watch on YouTube →</a><br>Eligible now: <?=$eligible?> · Left to send (including failed retries): <?=$remaining?> · Sent: <?=$sentCount?> · Failed: <?=$failedCount?></div><?php if($message):?><p class="notice"><?=$message?></p><?php endif;?><?php if($error):?><p class="error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><?php endif;?></section><section class="card"><h2>Template check / send test</h2><p>Preview below uses a sample name; the test sends only to the address you enter.</p><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>"><input type="hidden" name="action" value="test"><label>Name <input name="test_name" value="Alex Example"></label> <label>Test email <input type="email" required name="test_email"></label> <button>Send test only</button></form><div style="margin-top:20px;border:1px solid #ddd;border-radius:10px;overflow:hidden"><iframe title="Email preview" style="width:100%;height:460px;border:0" srcdoc="<?=htmlspecialchars($render('Alex Example',$bannerUrl),ENT_QUOTES,'UTF-8')?>"></iframe></div></section><section class="card"><h2>Send next batch</h2><p>Only currently non-checked-in attendees with no prior recorded campaign send are included. Each email is sent separately; successful recipients are skipped on subsequent runs.</p><form method="post" onsubmit="return confirm('Send up to 20 personalized emails now?')"><input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>"><input type="hidden" name="action" value="batch"><button <?= $eligible===0?'disabled':'' ?>>Send next 20</button></form></section></main></body></html>