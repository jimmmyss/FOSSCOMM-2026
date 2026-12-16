<?php
/**
 * Rebuild both email templates with mobile-friendly HTML.
 * Run once from CLI: php rebuild_email_templates.php
 */
$config = require __DIR__ . '/config.php';
$db_cfg = $config['database'];
$db = new mysqli($db_cfg['host'], $db_cfg['user'], $db_cfg['password'], $db_cfg['dbname'], $db_cfg['port']);
if ($db->connect_error) { die("DB Error: " . $db->connect_error); }

$baseUrl     = $config['app']['base_url'];
$appleBadge  = $baseUrl . '/assets/img/apple.png';
$googleBadge = $baseUrl . '/assets/img/google.png';

// ============================================================
// TEMPLATE 1 – pass_email (registration + QR + wallet buttons)
// ============================================================
$passEmail = <<<HTML
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title>FOSSCOMM 2026 – Your Event Pass</title>
<style>
  /* Reset */
  body,table,td,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
  table,td{mso-table-lspace:0;mso-table-rspace:0}
  img{-ms-interpolation-mode:bicubic;border:0;outline:none;text-decoration:none}
  body{margin:0;padding:0;background:#FAFAF7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif}
  /* Mobile */
  @media only screen and (max-width:620px){
    .email-wrapper{width:100%!important;padding:10px!important}
    .email-card{width:100%!important;border-radius:12px!important}
    .email-body{padding:24px 16px!important}
    .qr-img{width:180px!important;height:180px!important}
    .wallet-btn img{width:180px!important;height:43px!important}
    .wallet-btn{display:block!important;margin:6px auto!important}
    h2{font-size:20px!important}
  }
</style>
</head>
<body>
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FAFAF7">
<tr><td align="center" style="padding:30px 10px" class="email-wrapper">

  <!-- Card -->
  <table width="600" cellpadding="0" cellspacing="0" border="0" class="email-card" style="background:#ffffff;border-radius:18px;border:1px solid #E5E7EB;overflow:hidden;box-shadow:0 10px 25px -5px rgba(0,51,255,0.08)">

    <!-- Banner -->
    <tr><td style="padding:0;margin:0;line-height:0;background:#0033FF" align="center">
      <img src="cid:banner_img" alt="FOSSCOMM 2026" width="600" style="display:block;max-width:600px;width:100%;height:auto">
    </td></tr>

    <!-- Body -->
    <tr><td style="padding:35px 30px;text-align:center" class="email-body">

      <!-- Badge -->
      <div style="display:inline-block;padding:4px 14px;background:#EEF2FF;color:#0033FF;border-radius:9999px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
        {{ATTENDEE_TYPE}} PASS
      </div>

      <h2 style="margin:0 0 8px;font-size:24px;font-weight:800;color:#111827">Hello, {{NAME_LATIN}}!</h2>
      <p style="margin:0 0 24px;font-size:14px;color:#6B7280">
        Name in Greek: <strong style="color:#111827">{{NAME_GREEK}}</strong>
      </p>

      <!-- QR Card -->
      <table width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr><td align="center">
          <table cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:2px dashed #CBD5E1;border-radius:16px;padding:25px;max-width:440px;width:100%">
            <tr><td align="center">
              <div style="font-size:11px;font-weight:700;color:#0033FF;letter-spacing:.1em;text-transform:uppercase;margin-bottom:12px">Attendee Check-in QR</div>
              <table cellpadding="0" cellspacing="0" border="0">
                <tr><td style="background:#ffffff;padding:15px;border-radius:12px;box-shadow:0 4px 6px -1px rgba(0,0,0,0.06)">
                  <img src="cid:qrcode_img" alt="Check-in QR" width="220" height="220" class="qr-img" style="display:block">
                </td></tr>
              </table>
              <div style="margin-top:14px;font-family:monospace;font-size:12px;color:#4B5563;word-break:break-all;background:#ffffff;padding:6px 12px;border-radius:6px;border:1px solid #E2E8F0">Ticket code: {{GUID}}</div>
              <div style="margin-top:10px;font-size:13px;color:#4B5563">
                Role: <strong style="color:#0033FF">{{ATTENDEE_TYPE}}</strong> &bull; Ticket: <strong>{{TICKET_TYPE}}</strong>
              </div>
            </td></tr>
          </table>
        </td></tr>
      </table>

      <p style="margin:25px 0 20px;font-size:15px;line-height:1.5;color:#374151">
        Present this QR at the <strong>Registration Desk</strong> and lecture rooms for contactless check-in!
      </p>

      <!-- Wallet Buttons -->
      <p style="margin:0 0 12px;font-size:12px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.05em">Add your digital pass:</p>
      <table cellpadding="0" cellspacing="0" border="0" align="center">
        <tr>
          <td align="center" style="padding:6px" class="wallet-btn">
            <a href="{{APPLE_WALLET_URL}}" target="_blank" title="Add to Apple Wallet" style="display:inline-block;text-decoration:none;color:#ffffff;background:#000000">
              <img src="{$appleBadge}" alt="Add to Apple Wallet" width="221" height="70" border="0" class="wallet-image" style="display:block;width:221px;height:70px;border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic">
            </a>
          </td>
          <td align="center" style="padding:6px" class="wallet-btn">
            <a href="{{GOOGLE_WALLET_URL}}" target="_blank" title="Add to Google Wallet" style="display:inline-block;text-decoration:none;color:#202124;background:#ffffff">
              <img src="{$googleBadge}" alt="Add to Google Wallet" width="199" height="55" border="0" class="wallet-image" style="display:block;width:199px;height:55px;border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic">
            </a>
          </td>
        </tr>
      </table>

    </td></tr>

    <!-- Footer -->
    <tr><td style="background:#F8FAFC;border-top:1px solid #E5E7EB;padding:20px 30px;text-align:center;font-size:13px;color:#9CA3AF">
      <p style="margin:0 0 6px">FOSSCOMM 2026 – Panhellenic Conference of Free and Open Source Software Communities</p>
      <p style="margin:0 0 6px">Athens, Greece &bull; contact: <a href="mailto:info@fosscomm.gr" style="color:#0033FF;text-decoration:none">info@fosscomm.gr</a></p>
      <p style="margin:0"><a href="https://2026.fosscomm.gr" target="_blank" style="color:#0033FF;text-decoration:none;font-weight:600">2026.fosscomm.gr</a> &bull;
         <a href="mailto:info@fosscomm.gr?subject=unsubscribe" style="color:#9CA3AF;text-decoration:none">Unsubscribe</a></p>
    </td></tr>

  </table>
</td></tr>
</table>
</body>
</html>
HTML;

// ============================================================
// TEMPLATE 2 – welcome_schedule_email (post check-in welcome)
// ============================================================
$welcomeEmail = <<<HTML
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title>Welcome to FOSSCOMM 2026!</title>
<style>
  body,table,td,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
  table,td{mso-table-lspace:0;mso-table-rspace:0}
  img{-ms-interpolation-mode:bicubic;border:0;outline:none;text-decoration:none}
  body{margin:0;padding:0;background:#FAFAF7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif}
  @media only screen and (max-width:620px){
    .email-wrapper{width:100%!important;padding:10px!important}
    .email-card{width:100%!important;border-radius:12px!important}
    .email-body{padding:24px 16px!important}
    .action-btn{font-size:14px!important;padding:12px 20px!important}
    .wallet-btn img{width:180px!important;height:43px!important}
    .wallet-btn{display:block!important;margin:6px auto!important}
    h2{font-size:20px!important}
  }
</style>
</head>
<body>
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FAFAF7">
<tr><td align="center" style="padding:30px 10px" class="email-wrapper">

  <table width="600" cellpadding="0" cellspacing="0" border="0" class="email-card" style="background:#ffffff;border-radius:18px;border:1px solid #E5E7EB;overflow:hidden;box-shadow:0 10px 25px -5px rgba(0,51,255,0.08)">

    <!-- Banner -->
    <tr><td style="padding:0;margin:0;line-height:0;background:#0033FF" align="center">
      <img src="cid:banner_img" alt="FOSSCOMM 2026" width="600" style="display:block;max-width:600px;width:100%;height:auto">
    </td></tr>

    <!-- Body -->
    <tr><td style="padding:35px 30px" class="email-body">

      <!-- Status badge -->
      <div style="display:inline-block;padding:4px 14px;background:#DCFCE7;color:#15803D;border-radius:9999px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
        ✓ Check-in Verified ({{EVENT_DAY}} &bull; {{LOCATION}})
      </div>

      <h2 style="margin:0 0 14px;font-size:24px;font-weight:800;color:#111827">Welcome to FOSSCOMM 2026, {{NAME_LATIN}}! 🎉</h2>
      <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#4B5563">
        Your check-in was successful. Below is everything you need for the conference:
      </p>

      <!-- Wi-Fi -->
      <table width="100%" cellpadding="18" cellspacing="0" border="0" style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:12px;margin-bottom:25px">
        <tr><td>
          <div style="font-weight:700;color:#0033FF;font-size:13px;margin-bottom:8px;text-transform:uppercase;letter-spacing:.05em">📶 Conference Wi-Fi</div>
          <div style="font-size:14px;color:#1E3A8A">
            Network: <strong>{{WIFI_SSID}}</strong><br>
            Password: <code style="background:#ffffff;padding:2px 6px;border-radius:4px;font-size:13px;font-weight:700">{{WIFI_PASS}}</code>
          </div>
        </td></tr>
      </table>

      <!-- Action Buttons -->
      <table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 25px">
        <tr><td align="center">
          <a href="{{SCHEDULE_URL}}" target="_blank" class="action-btn" style="display:inline-block;background:#0033FF;color:#ffffff;text-decoration:none;padding:14px 28px;border-radius:10px;font-weight:700;font-size:15px">📅 View Full Schedule</a>
        </td></tr>
        <tr><td align="center" style="padding-top:14px">
          <a href="{{VENUE_MAP_URL}}" target="_blank" style="display:inline-block;margin:0 8px;color:#0033FF;font-weight:600;font-size:14px;text-decoration:none">📍 Venue Map</a>
          &bull;
          <a href="{{TELEGRAM_GROUP}}" target="_blank" style="display:inline-block;margin:0 8px;color:#0284C7;font-weight:600;font-size:14px;text-decoration:none">💬 Telegram</a>
        </td></tr>
      </table>

      <!-- Tracks -->
      <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #F3F4F6;padding-top:20px">
        <tr><td style="font-size:14px;color:#4B5563;line-height:1.6;padding-top:20px">
          <h4 style="margin:0 0 10px;font-size:15px;color:#111827">Venue Tracks:</h4>
          <ul style="margin:0;padding-left:20px">
            <li><strong>Main Venue:</strong> Main Auditorium (Keynotes &amp; General Talks)</li>
            <li><strong>Room 1 &amp; Room 2:</strong> Parallel Technical Tracks</li>
            <li><strong>Room 0:</strong> Hands-on Workshops &amp; Hacking Sessions</li>
          </ul>
        </td></tr>
      </table>

      <!-- Wallet Buttons -->
      <table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px">
        <tr><td align="center">
          <p style="margin:0 0 12px;font-size:12px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.05em">Add your digital pass:</p>
          <table cellpadding="0" cellspacing="0" border="0" align="center">
            <tr>
              <td align="center" style="padding:6px">
                <a href="{{APPLE_WALLET_URL}}" target="_blank" title="Add to Apple Wallet" style="display:inline-block;text-decoration:none;color:#ffffff;background:#000000">
                  <img src="{$appleBadge}" alt="Add to Apple Wallet" width="221" height="70" border="0" class="wallet-image" style="display:block;width:221px;height:70px;border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic">
                </a>
              </td>
              <td align="center" style="padding:6px">
                <a href="{{GOOGLE_WALLET_URL}}" target="_blank" title="Add to Google Wallet" style="display:inline-block;text-decoration:none;color:#202124;background:#ffffff">
                  <img src="{$googleBadge}" alt="Add to Google Wallet" width="199" height="55" border="0" class="wallet-image" style="display:block;width:199px;height:55px;border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic">
                </a>
              </td>
            </tr>
          </table>
        </td></tr>
      </table>

    </td></tr>

    <!-- Footer -->
    <tr><td style="background:#F8FAFC;border-top:1px solid #E5E7EB;padding:20px 30px;text-align:center;font-size:13px;color:#9CA3AF">
      We hope you enjoy FOSSCOMM 2026!<br>
      <a href="https://2026.fosscomm.gr" target="_blank" style="color:#0033FF;text-decoration:none;font-weight:600">2026.fosscomm.gr</a>
    </td></tr>

  </table>
</td></tr>
</table>
</body>
</html>
HTML;

// ---- Update DB ----
foreach ([
    'pass_email'             => $passEmail,
    'welcome_schedule_email' => $welcomeEmail,
] as $key => $html) {
    $stmt = $db->prepare("UPDATE email_templates SET body_html = ? WHERE template_key = ?");
    $stmt->bind_param('ss', $html, $key);
    $stmt->execute();
    echo "✅ $key updated (" . strlen($html) . " bytes)\n";
}

$db->close();
echo "Done.\n";
