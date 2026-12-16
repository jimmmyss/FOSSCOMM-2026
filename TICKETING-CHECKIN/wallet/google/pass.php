<?php
/**
 * Google Wallet Pass generator — creates a signed JWT and redirects to the
 * official "Save to Google Wallet" URL. Falls back to a visual QR preview
 * if the service account key is missing or signing fails.
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/qr_service.php';

$guid = $_GET['guid'] ?? '';
if (empty($guid)) {
    http_response_code(400);
    die("Invalid Pass Request: ticket code required.");
}

$db = Database::getConnection();
$stmt = $db->prepare("SELECT * FROM attendees WHERE guid = ?");
$stmt->bind_param('s', $guid);
$stmt->execute();
$attendee = $stmt->get_result()->fetch_assoc();

if (!$attendee) {
    http_response_code(404);
    die("Ticket not found for ticket code.");
}

$config     = require __DIR__ . '/../../config.php';
$googleConf = $config['wallet']['google'];
$saKeyFile  = $googleConf['service_account_key'] ?? '';

// -----------------------------------------------------------------------
// Try to build a signed "Save to Google Wallet" JWT
// -----------------------------------------------------------------------
$jwtUrl = null;

if (file_exists($saKeyFile)) {
    try {
        $sa = json_decode(file_get_contents($saKeyFile), true);

        $objectId = $googleConf['issuer_id'] . '.attendee_' . $attendee['guid'];
        $classId  = $googleConf['class_id'];
        $ticketType = $attendee['ticket_type'] ?? 'Attendee Pass';

        $template = json_decode(file_get_contents(__DIR__ . '/pass.json.template'), true);
        $ticketClass = $template['eventTicketClass'] ?? [];
        $ticketClass['id'] = $classId;
        $ticketClass['hexBackgroundColor'] = $googleConf['hex_bg_color'] ?? ($ticketClass['hexBackgroundColor'] ?? '#0033FF');

        $ticketObject = $template['eventTicketObject'] ?? [];
        $ticketObject['id'] = $objectId;
        $ticketObject['classId'] = $classId;
        $ticketObject['state'] = 'ACTIVE';
        $ticketObject['ticketHolderName'] = $attendee['full_name_latin'];
        $ticketObject['ticketNumber'] = $attendee['guid'];
        $ticketObject['ticketType'] = [
            'defaultValue' => [
                'language' => 'en',
                'value'    => $ticketType,
            ],
        ];
        $ticketObject['barcode'] = [
            'type'           => 'QR_CODE',
            'value'          => $attendee['guid'],
            'alternateText'  => $attendee['guid'],
        ];
        $ticketObject['hexBackgroundColor'] = $googleConf['hex_bg_color'] ?? '#0033FF';

        // Inject venue location from config for Wallet pass relevance
        $venueConf = $config['venue'] ?? [];
        $venueLat  = $venueConf['latitude'] ?? 37.9787573;
        $venueLng  = $venueConf['longitude'] ?? 23.6710666;

        if (!empty($ticketClass['locations'])) {
            $ticketClass['locations'][0]['latitude']  = $venueLat;
            $ticketClass['locations'][0]['longitude'] = $venueLng;
        }
        if (!empty($ticketClass['merchantLocations'])) {
            $ticketClass['merchantLocations'][0]['latitude']  = $venueLat;
            $ticketClass['merchantLocations'][0]['longitude'] = $venueLng;
        }
        if (!empty($ticketObject['locations'])) {
            $ticketObject['locations'][0]['latitude']  = $venueLat;
            $ticketObject['locations'][0]['longitude'] = $venueLng;
        }

        // JWT payload per Google Wallet spec
        $payload = [
            'iss'     => $sa['client_email'],
            'aud'     => 'google',
            'typ'     => 'savetowallet',
            'iat'     => time(),
            'payload' => [
                'eventTicketClasses' => [$ticketClass],
                'eventTicketObjects' => [$ticketObject],
            ],
            'origins' => [$config['app']['base_url']],
        ];

        // Sign with RS256
        $b64url = fn($d) => rtrim(strtr(base64_encode(is_string($d) ? $d : json_encode($d)), '+/', '-_'), '=');

        $header    = $b64url(['alg' => 'RS256', 'typ' => 'JWT']);
        $body      = $b64url($payload);
        $unsigned  = "$header.$body";

        // Write private key to temp file for openssl_sign
        $tmpKey = tempnam(sys_get_temp_dir(), 'gwpk_');
        file_put_contents($tmpKey, $sa['private_key']);

        $pkeyId = openssl_pkey_get_private('file://' . $tmpKey);
        @unlink($tmpKey);

        if ($pkeyId) {
            $sigRaw = '';
            openssl_sign($unsigned, $sigRaw, $pkeyId, OPENSSL_ALGO_SHA256);
            $sig    = $b64url($sigRaw);
            $jwt    = "$unsigned.$sig";
            $jwtUrl = 'https://pay.google.com/gp/v/save/' . $jwt;
        }
    } catch (Throwable $e) {
        // Fall through to preview
        $jwtUrl = null;
    }
}

// -----------------------------------------------------------------------
// If we have a valid JWT URL, redirect directly — no HTML page needed
// -----------------------------------------------------------------------
if ($jwtUrl) {
    header('Location: ' . $jwtUrl, true, 302);
    exit;
}

// -----------------------------------------------------------------------
// Fallback: visual QR preview (shown when SA key is missing / signing fails)
// -----------------------------------------------------------------------
$qrDataUri = QrService::generateDataUri($attendee['guid'], 260);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Google Wallet Pass – <?= htmlspecialchars($attendee['full_name_latin']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; background-color: #0b0f19; } .font-display { font-family: 'Space Grotesk', sans-serif; }</style>
</head>
<body class="min-h-screen flex flex-col items-center justify-center p-4">
    <div class="w-full max-w-sm bg-white rounded-[28px] p-6 text-gray-900 shadow-2xl border border-gray-200 relative overflow-hidden">
        <!-- Google Wallet style header -->
        <div class="flex items-center justify-between pb-4 border-b border-gray-100">
            <span class="font-bold text-lg tracking-tight text-[#0033FF]">FOSSCOMM 2026</span>
            <div class="text-xs font-semibold px-2.5 py-1 rounded-full bg-blue-50 text-[#0033FF]">Event Ticket</div>
        </div>

        <!-- Event Banner -->
        <div class="mt-4 p-4 rounded-2xl bg-gradient-to-r from-[#0033FF] to-[#0066FF] text-white">
            <div class="text-xs uppercase tracking-wider opacity-80">Annual Conference</div>
            <div class="text-lg font-bold font-display">University of West Attica</div>
            <div class="text-xs mt-1 opacity-90">Thivon 250, Egaleo · Oct 31 – Nov 1, 2026</div>
        </div>

        <!-- Attendee info -->
        <div class="py-4 space-y-3">
            <div>
                <span class="text-[11px] uppercase text-gray-400 font-semibold tracking-wider">Attendee</span>
                <div class="text-lg font-bold text-gray-900"><?= htmlspecialchars($attendee['full_name_greek']) ?></div>
                <div class="text-xs text-gray-500 font-medium"><?= htmlspecialchars($attendee['full_name_latin']) ?></div>
            </div>
            <div class="grid grid-cols-2 gap-2 text-xs">
                <div class="bg-gray-50 p-2.5 rounded-xl border border-gray-100">
                    <span class="text-gray-400 block font-medium">Ticket Type</span>
                    <span class="font-bold text-gray-800"><?= htmlspecialchars($attendee['ticket_type'] ?? 'General') ?></span>
                </div>
                <div class="bg-gray-50 p-2.5 rounded-xl border border-gray-100">
                    <span class="text-gray-400 block font-medium">Status</span>
                    <span class="font-bold text-emerald-600">Active</span>
                </div>
            </div>
            <a href="https://maps.google.com/?q=37.9787573,23.6710666" class="block text-xs text-[#0033FF] font-semibold">Open map · 37.9787573, 23.6710666</a>
        </div>

        <!-- QR Box -->
        <div class="bg-gray-50 border border-gray-200 rounded-2xl p-5 flex flex-col items-center justify-center">
            <img src="<?= $qrDataUri ?>" alt="Check-in QR" class="w-48 h-48 rounded-lg shadow-sm" />
            <div class="font-mono text-[11px] text-gray-500 mt-2 tracking-widest break-all">
                <?= htmlspecialchars($attendee['guid']) ?>
            </div>
        </div>

        <!-- Note -->
        <p class="text-[11px] text-gray-400 mt-4 text-center">
            Google Wallet JWT signing failed — check that <code>service_account.json</code> is valid and the service account is linked to your Wallet Issuer.
        </p>
    </div>
</body>
</html>
