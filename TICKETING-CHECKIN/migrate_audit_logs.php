<?php
/**
 * Create the audit log table for an existing installation.
 * Run once from the project root: php migrate_audit_logs.php
 */

require_once __DIR__ . '/includes/db.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$db = Database::getConnection();
$db->query(<<<SQL
    CREATE TABLE IF NOT EXISTS audit_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NULL,
        actor_name VARCHAR(120) NULL,
        action VARCHAR(64) NOT NULL,
        status ENUM('success', 'failure') NOT NULL,
        attendee_id INT NULL,
        details MEDIUMTEXT NULL,
        ip_address VARCHAR(45) NULL,
        user_agent VARCHAR(512) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_audit_action (action),
        INDEX idx_audit_status (status),
        INDEX idx_audit_created_at (created_at),
        INDEX idx_audit_admin (admin_id),
        INDEX idx_audit_attendee (attendee_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
);

printf("Audit log table is ready.\n");
