<?php
/** Admin-only user management API. */
header('Content-Type: application/json; charset=utf-8');
// config.php starts the application session; load it before checking the role.
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/audit.php';

if (empty($_SESSION['admin_user']) || ($_SESSION['admin_user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator access is required.']);
    exit;
}

function userResponse(bool $success, string $message, int $status = 200, array $extra = []): void {
    http_response_code($status);
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = Database::getConnection();
    $action = $_POST['action'] ?? $_GET['action'] ?? 'list';
    $actorId = (int)$_SESSION['admin_user']['id'];

    if ($action === 'list') {
        $result = $db->query('SELECT id, username, full_name, role, created_at FROM admins ORDER BY role = \'admin\' DESC, full_name ASC');
        userResponse(true, 'Users loaded.', 200, ['users' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role = $_POST['role'] ?? 'scanner';
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username) || $fullName === '' || strlen($fullName) > 120 || strlen($password) < 10 || !in_array($role, ['admin', 'scanner'], true)) {
            userResponse(false, 'Use a 3–64 character username, a name, a password of at least 10 characters, and a valid role.', 422);
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $db->prepare('INSERT INTO admins (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssss', $username, $hash, $fullName, $role);
            $stmt->execute();
            AuditLogger::record($db, 'user_create', 'success', ['username' => $username, 'role' => $role], $actorId);
            userResponse(true, 'User created.');
        } catch (mysqli_sql_exception $e) {
            AuditLogger::record($db, 'user_create', 'failure', ['username' => $username, 'reason' => 'duplicate_or_database_error'], $actorId);
            userResponse(false, 'That username is already in use.', 409);
        }
    }

    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId < 1) userResponse(false, 'A valid user is required.', 422);
    $stmt = $db->prepare('SELECT id, username, role FROM admins WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    if (!$target) userResponse(false, 'User not found.', 404);

    if ($action === 'reset_password') {
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 10) userResponse(false, 'The new password must be at least 10 characters.', 422);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $userId);
        $stmt->execute();
        AuditLogger::record($db, 'user_password_reset', 'success', ['username' => $target['username']], $actorId);
        userResponse(true, 'Password reset.');
    }

    if ($action === 'set_role') {
        $role = $_POST['role'] ?? '';
        if (!in_array($role, ['admin', 'scanner'], true)) userResponse(false, 'Invalid role.', 422);
        if ($userId === $actorId && $role !== 'admin') userResponse(false, 'You cannot remove your own administrator access.', 422);
        $stmt = $db->prepare('UPDATE admins SET role = ? WHERE id = ?');
        $stmt->bind_param('si', $role, $userId);
        $stmt->execute();
        AuditLogger::record($db, 'user_role_change', 'success', ['username' => $target['username'], 'role' => $role], $actorId);
        userResponse(true, 'Role updated.');
    }
    userResponse(false, 'Invalid action.', 400);
} catch (Throwable $e) {
    userResponse(false, 'Unable to complete the request.', 500);
}
