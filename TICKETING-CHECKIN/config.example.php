<?php
/**
 * Safe configuration template. Copy to config.php and provide secrets through
 * environment variables. Never commit the resulting config.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

return [
    'app' => [
        'name' => 'FOSSCOMM 2026 Check-in System',
        'event_name' => 'FOSSCOMM 2026',
        'event_location' => 'Athens, Greece',
        'base_url' => getenv('APP_BASE_URL') ?: 'https://registration.example.org',
        'official_site' => getenv('OFFICIAL_SITE_URL') ?: 'https://2026.fosscomm.gr',
        'timezone' => getenv('APP_TIMEZONE') ?: 'Europe/Athens',
    ],
    'database' => [
        'host' => getenv('DB_HOST') ?: 'localhost',
        'port' => (int)(getenv('DB_PORT') ?: 3306),
        'user' => getenv('DB_USER') ?: '',
        'password' => getenv('DB_PASS') ?: '',
        'dbname' => getenv('DB_NAME') ?: '',
        'charset' => 'utf8mb4',
    ],
    'turnstile' => [
        'enabled' => filter_var(getenv('TURNSTILE_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'site_key' => getenv('TURNSTILE_SITE_KEY') ?: '',
        'secret_key' => getenv('TURNSTILE_SECRET_KEY') ?: '',
    ],
    'smtp' => [
        'host' => getenv('SMTP_HOST') ?: '',
        'port' => (int)(getenv('SMTP_PORT') ?: 587),
        'secure' => getenv('SMTP_SECURE') ?: 'tls',
        'auth' => filter_var(getenv('SMTP_AUTH') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'username' => getenv('SMTP_USERNAME') ?: '',
        'password' => getenv('SMTP_PASSWORD') ?: '',
        'from_email' => getenv('SMTP_FROM_EMAIL') ?: '',
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'FOSSCOMM 2026',
        'reply_to' => getenv('SMTP_REPLY_TO') ?: '',
    ],
    'api' => [
        'api_key' => getenv('APP_API_KEY') ?: '',
        'forms_import_key' => getenv('FORMS_IMPORT_KEY') ?: '',
        'allowed_locations' => ['Registration' => 'Registration Desk'],
        'event_days' => [
            'day_1' => 'Day 1 — Saturday 31 Oct',
            'day_2' => 'Day 2 — Sunday 1 Nov',
        ],
    ],
    'branding' => [
        'primary_color' => '#0033FF',
        'secondary_color' => '#111827',
        'accent_cyan' => '#00d084',
        'accent_orange' => '#ff6900',
        'bg_light' => '#FAFAF7',
        'font_display' => "'Space Grotesk', -apple-system, sans-serif",
        'font_sans' => "'Inter', 'Geist', -apple-system, sans-serif",
        'font_mono' => "'JetBrains Mono', monospace",
        'logo_text' => 'FOSSCOMM 2026',
        'banner_path' => __DIR__ . '/assets/img/fosscomm-banner.png',
    ],
    'wallet' => [
        'apple' => [
            'pass_type_id' => getenv('APPLE_PASS_TYPE_ID') ?: '',
            'team_id' => getenv('APPLE_TEAM_ID') ?: '',
            'organization_name' => 'FOSSCOMM 2026',
            'cert_path' => getenv('APPLE_CERT_PATH') ?: '',
            'cert_password' => getenv('APPLE_CERT_PASSWORD') ?: '',
            'wwdr_path' => getenv('APPLE_WWDR_PATH') ?: '',
            'background_color' => 'rgb(0, 51, 255)',
            'foreground_color' => 'rgb(255, 255, 255)',
            'label_color' => 'rgb(200, 220, 255)',
        ],
        'google' => [
            'issuer_id' => getenv('GOOGLE_WALLET_ISSUER_ID') ?: '',
            'class_id' => getenv('GOOGLE_WALLET_CLASS_ID') ?: '',
            'service_account_key' => getenv('GOOGLE_WALLET_KEY_PATH') ?: '',
            'hex_bg_color' => '#0033FF',
        ],
    ],
    'schedule' => [
        'url' => 'https://2026.fosscomm.gr/#schedule',
        'venue_map_url' => 'https://2026.fosscomm.gr/#venue',
        'coc_url' => 'https://2026.fosscomm.gr/coc/',
        'wifi_ssid' => getenv('EVENT_WIFI_SSID') ?: '',
        'wifi_pass' => getenv('EVENT_WIFI_PASSWORD') ?: '',
        'telegram_group' => getenv('EVENT_TELEGRAM_URL') ?: 'https://t.me/fosscomm',
    ],
    'venue' => [
        'name' => 'University of West Attica (UniWA)',
        'address' => 'Thivon 250, Egaleo 122 44, Athens, Greece',
        'latitude' => 37.9787573,
        'longitude' => 23.6710666,
        'radius_m' => 2000,
        'phone' => '+302102209380',
    ],
    'email_triggers' => [
        'on_registration_pass' => 'pass_email',
        'on_first_checkin_day1' => 'welcome_schedule_email',
        'on_first_checkin_day2' => 'welcome_schedule_email',
        'on_resend_pass' => 'pass_email',
        'on_resend_welcome' => 'welcome_schedule_email',
    ],
];