<?php
/**
 * Apple Wallet .pkpass generator endpoint / fallback preview
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/qr_service.php';

$guid = $_GET['guid'] ?? '';
if (empty($guid)) {
    die("Invalid Pass Request: ticket code required.");
}

$db = Database::getConnection();
$stmt = $db->prepare("SELECT * FROM attendees WHERE guid = ?");
$stmt->bind_param('s', $guid);
$stmt->execute();
$res = $stmt->get_result();
$attendee = $res->fetch_assoc();

if (!$attendee) {
    die("Ticket not found for ticket code.");
}

$config = require __DIR__ . '/../../config.php';
$appleConf = $config['wallet']['apple'];

// Check if PKPass certificates are present
$certPath = $appleConf['cert_path'] ?? '';
$wwdrPath = $appleConf['wwdr_path'] ?? '';

if (file_exists($certPath) && file_exists($wwdrPath)) {
    // Generate signed .pkpass bundle (ZipArchive + OpenSSL PKCS7 signature)
    $tmpDir = sys_get_temp_dir() . '/pkpass_' . bin2hex(random_bytes(8));
    mkdir($tmpDir, 0777, true);

    $template = file_get_contents(__DIR__ . '/pass.json.template');
    $venueConf = $config['venue'] ?? [];
    $passJson = str_replace(
        [
            'ATTENDEE_NAME',
            'ATTENDEE_GUID',
            'ATTENDEE_TICKET_TYPE',
            'pass.gr.fosscomm.2026.ticket',
            'XXXXXXXXXX',
            'VENUE_LATITUDE',
            'VENUE_LONGITUDE',
            'MAX_DISTANCE_METERS',
        ],
        [
            $attendee['full_name_latin'],
            $attendee['guid'],
            $attendee['ticket_type'] ?? 'Attendee Pass',
            $appleConf['pass_type_id'],
            $appleConf['team_id'],
            $venueConf['latitude'] ?? 37.9787573,
            $venueConf['longitude'] ?? 23.6710666,
            (int)($venueConf['radius_m'] ?? 2000),
        ],
        $template
    );
    file_put_contents($tmpDir . '/pass.json', $passJson);

    // Use the conference banner for the pass strip; the QR belongs in the barcode field.
    $banner = imagecreatefrompng(__DIR__ . '/../../assets/img/fosscomm-banner.png');
    if ($banner !== false) {
        foreach ([['strip.png', 375, 123], ['strip@2x.png', 750, 246]] as [$filename, $width, $height]) {
            $strip = imagecreatetruecolor($width, $height);
            $blue = imagecolorallocate($strip, 0, 51, 255);
            imagefill($strip, 0, 0, $blue);
            $scaledHeight = (int) round(imagesy($banner) * $width / imagesx($banner));
            $offsetY = (int) round(($height - $scaledHeight) / 2);
            imagecopyresampled($strip, $banner, 0, $offsetY, 0, 0, $width, $scaledHeight, imagesx($banner), imagesy($banner));
            imagepng($strip, $tmpDir . '/' . $filename, 9);
            imagedestroy($strip);
        }
        imagedestroy($banner);
    }

    // Apple requires icon assets in every pass bundle.
    $iconSource = __DIR__ . '/../../assets/img/apple-touch-icon.png';
    $sourceImage = imagecreatefrompng($iconSource);
    if ($sourceImage === false) {
        error_log('Apple Wallet: unable to load the pass icon source image');
    } else {
        foreach ([['icon.png', 29], ['icon@2x.png', 58]] as [$filename, $size]) {
            $icon = imagecreatetruecolor($size, $size);
            imagealphablending($icon, false);
            imagesavealpha($icon, true);
            $transparent = imagecolorallocatealpha($icon, 0, 0, 0, 127);
            imagefill($icon, 0, 0, $transparent);
            imagecopyresampled($icon, $sourceImage, 0, 0, 0, 0, $size, $size, imagesx($sourceImage), imagesy($sourceImage));
            imagepng($icon, $tmpDir . '/' . $filename);
            imagedestroy($icon);
        }
        foreach ([['logo.png', 36, 36], ['logo@2x.png', 72, 72]] as [$filename, $width, $height]) {
            $logo = imagecreatetruecolor($width, $height);
            imagealphablending($logo, false);
            imagesavealpha($logo, true);
            $transparent = imagecolorallocatealpha($logo, 0, 0, 0, 127);
            imagefill($logo, 0, 0, $transparent);
            $logoSize = $height - 10;
            $logoX = 5;
            $logoY = (int) round(($height - $logoSize) / 2);
            imagecopyresampled($logo, $sourceImage, $logoX, $logoY, 0, 0, $logoSize, $logoSize, imagesx($sourceImage), imagesy($sourceImage));
            imagepng($logo, $tmpDir . '/' . $filename);
            imagedestroy($logo);
        }
        imagedestroy($sourceImage);
    }

    // Create manifest.json with sha1 hashes
    $manifest = [];
    foreach (scandir($tmpDir) as $file) {
        if ($file === '.' || $file === '..') continue;
        $manifest[$file] = sha1_file($tmpDir . '/' . $file);
    }
    file_put_contents($tmpDir . '/manifest.json', json_encode($manifest));

    // Sign manifest with Apple Developer certificate
    $certs  = [];
    $pkcs12 = file_get_contents($certPath);

    if (!openssl_pkcs12_read($pkcs12, $certs, $appleConf['cert_password'] ?? '')) {
        // Wrong password or corrupt cert — fall through to HTML preview
        error_log('Apple Wallet: openssl_pkcs12_read failed – check cert_password in config.php');
    } else {
        $manifestFile  = $tmpDir . '/manifest.json';
        $signaturePem  = $tmpDir . '/signature.pem';   // openssl writes PEM/MIME here
        $signatureDer  = $tmpDir . '/signature';        // we write raw DER here

        // Write pem-encoded cert & key to temp files (openssl_pkcs7_sign needs file paths)
        $tmpCert = tempnam(sys_get_temp_dir(), 'apcert_');
        $tmpKey  = tempnam(sys_get_temp_dir(), 'apkey_');
        file_put_contents($tmpCert, $certs['cert']);
        file_put_contents($tmpKey,  $certs['pkey']);

        $signed = openssl_pkcs7_sign(
            $manifestFile,
            $signaturePem,
            'file://' . $tmpCert,
            ['file://' . $tmpKey, ''],
            [],
            PKCS7_BINARY | PKCS7_DETACHED,
            $wwdrPath
        );

        @unlink($tmpCert);
        @unlink($tmpKey);

        if ($signed) {
            // Strip MIME headers and base64-decode to get raw DER
            $pem = file_get_contents($signaturePem);
            // Extract only the base64 body from the detached S/MIME signature part.
            $b64 = '';
            if (preg_match('/Content-Transfer-Encoding:\s*base64.*?\R\s*\R(.*?)\R--/is', $pem, $matches)) {
                $b64 = preg_replace('/\s+/', '', $matches[1]);
            }
            $der = $b64 !== '' ? base64_decode($b64, true) : false;

            if ($der !== false && strlen($der) > 0) {
                file_put_contents($signatureDer, $der);

                // Build the zip (.pkpass)
                $zipFile = sys_get_temp_dir() . '/fosscomm_' . $attendee['guid'] . '.pkpass';
                $zip = new ZipArchive();
                if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
                    foreach (scandir($tmpDir) as $file) {
                        if ($file === '.' || $file === '..' || $file === 'signature.pem') continue;
                        $zip->addFile($tmpDir . '/' . $file, $file);
                    }
                    $zip->close();

                    // inline + .pkpass filename lets Safari open the pass sheet
                    // instead of the "Safari wants to add 1 pass" download prompt.
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    @ini_set('zlib.output_compression', 'Off');
                    header('Content-Type: application/vnd.apple.pkpass');
                    header('Content-Disposition: inline; filename="fosscomm2026.pkpass"');
                    header('Content-Transfer-Encoding: binary');
                    header('Cache-Control: no-store, no-cache, must-revalidate');
                    header('Pragma: no-cache');
                    header('Content-Length: ' . filesize($zipFile));
                    readfile($zipFile);
                    @unlink($zipFile);
                    // Cleanup tmp dir
                    array_map('unlink', glob($tmpDir . '/*'));
                    @rmdir($tmpDir);
                    exit;
                }
            } else {
                error_log('Apple Wallet: DER decode failed – signature extraction error');
            }
        } else {
            error_log('Apple Wallet: openssl_pkcs7_sign failed: ' . openssl_error_string());
        }
    }
}

// Visual HTML Apple Wallet Pass preview when Apple Certs are not yet uploaded
$qrDataUri = QrService::generateDataUri($attendee['guid'], 260);
?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Apple Wallet Pass - <?= htmlspecialchars($attendee['full_name_latin']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #0b0f19; }
        .font-display { font-family: 'Space Grotesk', sans-serif; }
    </style>
</head>
<body class="min-h-screen flex flex-col items-center justify-center p-4">
    <div class="w-full max-w-sm bg-gradient-to-br from-[#0033FF] via-[#0022cc] to-[#001780] rounded-[28px] p-6 text-white shadow-2xl border border-blue-400/30 relative overflow-hidden">
        <img src="/assets/img/fosscomm-banner.png" alt="FOSSCOMM 2026" class="-mx-6 -mt-6 mb-5 w-[calc(100%+3rem)] h-24 object-cover" />
        <!-- Pass Header -->
        <div class="flex items-center justify-between pb-4 border-b border-white/15">
            <div>
                <span class="text-xs uppercase tracking-widest text-blue-200 font-semibold">Event Pass</span>
                    <h1 class="text-xl font-display font-extrabold tracking-tight">FOSSCOMM 2026</h1>
            </div>
            <span class="text-2xl font-bold"></span>
        </div>

        <!-- Pass Body -->
        <div class="py-6 space-y-4">
            <div>
                <span class="text-xs uppercase text-blue-200 tracking-wider">Attendee Name</span>
                <div class="text-xl font-bold tracking-tight text-white"><?= htmlspecialchars($attendee['full_name_greek']) ?></div>
                <div class="text-xs text-blue-200"><?= htmlspecialchars($attendee['full_name_latin']) ?></div>
            </div>

            <div class="pt-2">
                <div>
                    <span class="text-[10px] uppercase text-blue-200 tracking-wider">Dates</span>
                    <div class="text-sm font-semibold">Oct 31 - Nov 1, 2026</div>
                </div>
            </div>
            <div class="pt-1">
                <span class="text-[10px] uppercase text-blue-200 tracking-wider">Venue</span>
                <div class="text-sm font-semibold">University of West Attica (UniWA)</div>
                <div class="text-xs text-blue-200">Thivon 250, Egaleo 122 44, Athens, Greece</div>
                <a href="https://maps.google.com/?q=37.9787573,23.6710666" class="text-xs text-blue-100 underline">Open map · 37.9787573, 23.6710666</a>
            </div>
        </div>

        <!-- QR Box -->
        <div class="bg-white rounded-2xl p-5 flex flex-col items-center justify-center shadow-inner">
            <img src="<?= $qrDataUri ?>" alt="Check-in QR" class="w-48 h-48 rounded-lg shadow-sm" />
            <div class="font-mono text-[11px] text-gray-500 mt-2 tracking-widest break-all">
                <?= htmlspecialchars($attendee['guid']) ?>
            </div>
        </div>

        <div class="mt-4 text-center">
            <p class="text-[11px] text-blue-200">
                To download raw <code>.pkpass</code> directly onto iOS, configure your Apple Developer Certificate in <code>config.php</code>.
            </p>
        </div>
    </div>
</body>
</html>
