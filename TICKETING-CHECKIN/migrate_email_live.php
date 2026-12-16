<?php
/** Run once from CLI to create the isolated live-email delivery ledger. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
require_once __DIR__ . '/includes/db.php';
$db = Database::getConnection();
$db->query("CREATE TABLE IF NOT EXISTS email_live_sends (
    attendee_id INT NOT NULL PRIMARY KEY,
    recipient_email VARCHAR(191) NOT NULL,
    status ENUM('sending','sent','failed') NOT NULL DEFAULT 'sending',
    attempts INT NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    sent_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email_live_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "email_live_sends is ready.\n";