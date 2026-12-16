<?php
/**
 * FOSSCOMM 2026 - QR Code direct rendering endpoint
 * Usage: /qr.php?guid=YOUR-TICKET-CODE
 */

require_once __DIR__ . '/includes/qr_service.php';

$guid = $_GET['guid'] ?? '';
if (empty($guid)) {
    http_response_code(400);
    die('Ticket code required');
}

$png = QrService::generatePng($guid, (int)($_GET['size'] ?? 300));
header('Content-Type: image/png');
header('Content-Length: ' . strlen($png));
echo $png;
