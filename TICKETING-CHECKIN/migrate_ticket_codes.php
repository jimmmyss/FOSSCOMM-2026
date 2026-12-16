<?php
/**
 * Replace legacy attendee UUIDs with six-character ticket codes.
 * Run once from the project root: php migrate_ticket_codes.php
 */

require_once __DIR__ . '/includes/db.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

function generateMigrationTicketCode(array &$usedCodes): string
{
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $digits = '0123456789';

    do {
        $code = $letters[random_int(0, strlen($letters) - 1)]
            . $letters[random_int(0, strlen($letters) - 1)];
        for ($i = 0; $i < 4; $i++) {
            $code .= $digits[random_int(0, strlen($digits) - 1)];
        }
    } while (isset($usedCodes[$code]));

    $usedCodes[$code] = true;
    return $code;
}

$db = Database::getConnection();
$db->begin_transaction();

try {
    $result = $db->query('SELECT id, guid FROM attendees ORDER BY id FOR UPDATE');
    $usedCodes = [];
    $updates = [];

    while ($attendee = $result->fetch_assoc()) {
        $guid = $attendee['guid'];
        if (preg_match('/^[A-Z]{2}[0-9]{4}$/', $guid)) {
            $usedCodes[$guid] = true;
            continue;
        }

        $updates[(int)$attendee['id']] = generateMigrationTicketCode($usedCodes);
    }

    $updateStmt = $db->prepare('UPDATE attendees SET guid = ? WHERE id = ?');
    foreach ($updates as $id => $code) {
        $updateStmt->bind_param('si', $code, $id);
        $updateStmt->execute();
    }
    $updateStmt->close();

    $db->query('ALTER TABLE attendees MODIFY guid VARCHAR(6) NOT NULL');
    $db->commit();

    printf("Migrated %d attendee ticket code(s).\n", count($updates));
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, "Migration failed: {$e->getMessage()}\n");
    exit(1);
}
