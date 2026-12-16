<?php
/**
 * FOSSCOMM 2026 - Template Management API
 * Endpoint: /api/templates.php
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mail_service.php';
$config = require __DIR__ . '/../config.php';

// Only logged-in admin can view and update email templates
if (empty($_SESSION['admin_user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Please login first']);
    exit;
}

if ($_SESSION['admin_user']['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden: Only admin role can manage email templates']);
    exit;
}

$db = Database::getConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list') {
    $res = $db->query("SELECT template_key, template_name, subject, description, updated_at FROM email_templates");
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    echo json_encode(['success' => true, 'templates' => $list]);
    exit;
}

if ($action === 'get') {
    $key = $_GET['key'] ?? '';
    $stmt = $db->prepare("SELECT * FROM email_templates WHERE template_key = ?");
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        echo json_encode(['success' => true, 'template' => $row]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Template not found']);
    }
    exit;
}

if ($action === 'preview') {
    $key = $_GET['key'] ?? 'pass_email';
    $preview = MailService::previewTemplate($key);
    echo json_encode($preview);
    exit;
}

if ($action === 'save') {
    $key     = trim($_POST['template_key'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $body    = trim($_POST['body_html'] ?? '');

    if (empty($key) || empty($subject) || empty($body)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Template key, subject, and body are required']);
        exit;
    }

    $stmt = $db->prepare("UPDATE email_templates SET subject = ?, body_html = ? WHERE template_key = ?");
    $stmt->bind_param('sss', $subject, $body, $key);
    $stmt->execute();

    echo json_encode(['success' => true, 'message' => 'Template updated successfully!']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
