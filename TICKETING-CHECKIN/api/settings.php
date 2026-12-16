<?php
/**
 * FOSSCOMM 2026 - System Settings Management API
 * Endpoint: /api/settings.php
 *
 * Manages key/value settings stored in the system_settings table.
 * Used for email trigger configuration and other admin-configurable settings.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
$config = require __DIR__ . '/../config.php';

// Accept either session admin OR API key auth
$isLoggedIn = !empty($_SESSION['admin_user']);
$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? $_REQUEST['api_key'] ?? '';
$validApiKey = $config['api']['api_key'] ?? '';

$isApiAuthenticated = $isLoggedIn || ($providedKey !== '' && $providedKey === $validApiKey);

if (!$isApiAuthenticated) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Please login first or provide valid API key']);
    exit;
}

// Role check: if logged in via session, must be admin
// If authenticated via API key, allow access (for Cloudflare/session bypass)
if ($isLoggedIn && $_SESSION['admin_user']['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden: Only admin role can manage settings']);
    exit;
}

$db = Database::getConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list') {
    $res = $db->query("SELECT setting_key, setting_value, updated_at FROM system_settings");
    $settings = [];
    while ($row = $res->fetch_assoc()) {
        $settings[] = $row;
    }
    echo json_encode(['success' => true, 'settings' => $settings]);
    exit;
}

if ($action === 'get') {
    $key = trim($_GET['key'] ?? '');
    if (empty($key)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Setting key is required']);
        exit;
    }
    $stmt = $db->prepare("SELECT * FROM system_settings WHERE setting_key = ?");
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        echo json_encode(['success' => true, 'setting' => $row]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Setting not found']);
    }
    exit;
}

if ($action === 'save') {
    $key   = trim($_POST['setting_key'] ?? '');
    $value = trim($_POST['setting_value'] ?? '');

    if (empty($key)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Setting key is required']);
        exit;
    }

    // Upsert: insert or update
    $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP");
    $stmt->bind_param('ss', $key, $value);
    $stmt->execute();

    echo json_encode(['success' => true, 'message' => 'Setting saved successfully!']);
    exit;
}

if ($action === 'delete') {
    $key = trim($_GET['key'] ?? $_POST['setting_key'] ?? '');
    if (empty($key)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Setting key is required']);
        exit;
    }
    $stmt = $db->prepare("DELETE FROM system_settings WHERE setting_key = ?");
    $stmt->bind_param('s', $key);
    $stmt->execute();

    echo json_encode(['success' => true, 'message' => 'Setting deleted successfully!']);
    exit;
}

if ($action === 'email_triggers') {
    // Return email trigger configuration merged from config defaults + DB overrides
    $defaults = $config['email_triggers'] ?? [];
    $res = $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'email_trigger_%'");
    $overrides = [];
    while ($row = $res->fetch_assoc()) {
        $overrides[$row['setting_key']] = $row['setting_value'];
    }
    // Merge: DB overrides take precedence over config defaults
    $merged = array_merge($defaults, $overrides);
    echo json_encode(['success' => true, 'email_triggers' => $merged]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);