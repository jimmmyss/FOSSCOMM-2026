<?php
/**
 * Cloudflare Turnstile Verification Helper
 */

class Turnstile {
    private static array $lastResult = [];

    public static function getLastResult(): array {
        return self::$lastResult;
    }

    public static function verify(?string $token, ?string $remoteIp = null): bool {
        $config = require __DIR__ . '/../config.php';
        $turnstileConf = $config['turnstile'] ?? [];

        // If turnstile is disabled in config, bypass check
        if (empty($turnstileConf['enabled'])) {
            return true;
        }

        if (empty($token)) {
            self::$lastResult = ['success' => false, 'error' => 'Missing Turnstile response token'];
            error_log('Turnstile Verify Error: Empty response token received from client');
            return false;
        }

        $secret = trim($turnstileConf['secret_key'] ?? '');
        $endpoint = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

        $data = [
            'secret'   => $secret,
            'response' => $token,
        ];
        if ($remoteIp && filter_var($remoteIp, FILTER_VALIDATE_IP)) {
            $data['remoteip'] = $remoteIp;
        }

        $postFields = http_build_query($data);

        // Prefer cURL with TLS SNI support
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($result === false) {
            // Stream context fallback
            $options = [
                'http' => [
                    'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method'  => 'POST',
                    'content' => $postFields,
                    'timeout' => 8
                ]
            ];
            $context = stream_context_create($options);
            $result  = @file_get_contents($endpoint, false, $context);
        }

        if ($result) {
            $response = json_decode($result, true);
            self::$lastResult = is_array($response) ? $response : ['raw' => $result];
            if (!empty($response['success'])) {
                return true;
            } else {
                $errCodes = isset($response['error-codes']) ? implode(', ', $response['error-codes']) : 'unknown';
                error_log("Turnstile Verification Rejected: " . $errCodes);
                return false;
            }
        }

        self::$lastResult = ['success' => false, 'error' => 'Network error connecting to Cloudflare Turnstile API: ' . $curlError];
        error_log('Turnstile Network Failure: ' . $curlError);
        return false;
    }
}
