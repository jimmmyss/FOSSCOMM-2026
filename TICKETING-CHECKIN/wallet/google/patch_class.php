<?php
/**
 * PATCH (or INSERT) the Google Wallet EventTicketClass from pass.json.template.
 * Usage: php wallet/google/patch_class.php
 */

$config = require __DIR__ . '/../../config.php';
$googleConf = $config['wallet']['google'];
$saKeyFile = $googleConf['service_account_key'] ?? '';

if (!is_readable($saKeyFile)) {
    fwrite(STDERR, "Missing service account key.\n");
    exit(1);
}

$sa = json_decode(file_get_contents($saKeyFile), true);
if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
    fwrite(STDERR, "Invalid service account JSON.\n");
    exit(1);
}

$template = json_decode(file_get_contents(__DIR__ . '/pass.json.template'), true);
$ticketClass = $template['eventTicketClass'] ?? null;
if (!$ticketClass) {
    fwrite(STDERR, "pass.json.template has no eventTicketClass.\n");
    exit(1);
}

$classId = $googleConf['class_id'];
$ticketClass['id'] = $classId;
$ticketClass['hexBackgroundColor'] = $googleConf['hex_bg_color'] ?? ($ticketClass['hexBackgroundColor'] ?? '#0033FF');
// Required when updating an already-reviewed class.
$ticketClass['reviewStatus'] = 'UNDER_REVIEW';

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

$b64url = static function ($data): string {
    $json = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_SLASHES);
    return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
};

$now = time();
$jwtHeader = $b64url(['alg' => 'RS256', 'typ' => 'JWT']);
$jwtBody = $b64url([
    'iss'   => $sa['client_email'],
    'sub'   => $sa['client_email'],
    'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
    'aud'   => 'https://oauth2.googleapis.com/token',
    'iat'   => $now,
    'exp'   => $now + 3600,
]);
$unsigned = $jwtHeader . '.' . $jwtBody;

$tmpKey = tempnam(sys_get_temp_dir(), 'gwpk_');
file_put_contents($tmpKey, $sa['private_key']);
$pkey = openssl_pkey_get_private('file://' . $tmpKey);
@unlink($tmpKey);
if (!$pkey) {
    fwrite(STDERR, "Unable to load service-account private key.\n");
    exit(1);
}

$signature = '';
if (!openssl_sign($unsigned, $signature, $pkey, OPENSSL_ALGO_SHA256)) {
    fwrite(STDERR, "Failed to sign OAuth JWT.\n");
    exit(1);
}
$assertion = $unsigned . '.' . $b64url($signature);

$tokenCh = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($tokenCh, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_POSTFIELDS     => http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion'  => $assertion,
    ]),
]);
$tokenRaw = curl_exec($tokenCh);
$tokenErr = curl_error($tokenCh);
$tokenCode = curl_getinfo($tokenCh, CURLINFO_HTTP_CODE);
curl_close($tokenCh);

$tokenJson = json_decode((string) $tokenRaw, true);
if ($tokenCode !== 200 || empty($tokenJson['access_token'])) {
    fwrite(STDERR, "OAuth token request failed (HTTP {$tokenCode}): {$tokenErr}\n{$tokenRaw}\n");
    exit(1);
}

$accessToken = $tokenJson['access_token'];
$apiUrl = 'https://walletobjects.googleapis.com/walletobjects/v1/eventTicketClass/' . rawurlencode($classId);
$body = json_encode($ticketClass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$patch = static function (string $method, string $url) use ($accessToken, $body): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => $body,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $err, $raw];
};

[$code, $err, $raw] = $patch('PATCH', $apiUrl);
$methodUsed = 'PATCH';

if ($code === 404) {
    [$code, $err, $raw] = $patch('POST', 'https://walletobjects.googleapis.com/walletobjects/v1/eventTicketClass');
    $methodUsed = 'INSERT';
}

echo $methodUsed . " HTTP {$code}\n";
if ($err) {
    fwrite(STDERR, $err . "\n");
}
echo $raw . "\n";
exit(($code >= 200 && $code < 300) ? 0 : 1);
