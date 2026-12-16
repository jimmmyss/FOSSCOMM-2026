<?php
// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

$action = $_POST["action"] ?? $_GET["action"] ?? "login";

if ($action === "login") {
    $username = trim($_POST["username"] ?? "");
    $password = trim($_POST["password"] ?? "");

    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT * FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();

    if ($admin && password_verify($password, $admin["password_hash"])) {
        session_regenerate_id(true);
        $_SESSION["admin_user"] = [
            "id" => (int)$admin["id"],
            "username" => $admin["username"],
            "full_name" => $admin["full_name"],
            "role" => $admin["role"]
        ];
        echo json_encode(["success" => true, "message" => "Login successful"]);
    } else {
        echo json_encode(["success" => false, "message" => "Invalid credentials"]);
    }
} elseif ($action === "logout") {
    session_destroy();
    echo json_encode(["success" => true]);
} elseif ($action === "list") {
    if (empty($_SESSION["admin_user"]) || $_SESSION["admin_user"]["role"] !== "admin") {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Unauthorized: Please login first"]);
        exit;
    }
    $db = Database::getConnection();
    $result = $db->query("SELECT setting_key, setting_value FROM system_settings");
    $settings = [];
    while ($row = $result->fetch_assoc()) {
        $settings[$row["setting_key"]] = $row["setting_value"];
    }
    echo json_encode(["success" => true, "settings" => $settings]);
} elseif ($action === "list_all") {
    if (empty($_SESSION["admin_user"]) || $_SESSION["admin_user"]["role"] !== "admin") {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Unauthorized: Please login first"]);
        exit;
    }
    $db = Database::getConnection();
    $result = $db->query("SELECT * FROM admins");
    echo json_encode(["success" => true, "admins" => $result->fetch_all(MYSQLI_ASSOC)]);
} elseif ($action === "list_settings") {
    if (empty($_SESSION["admin_user"]) || $_SESSION["admin_user"]["role"] !== "admin") {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Unauthorized: Please login first"]);
        exit;
    }
    $db = Database::getConnection();
    $result = $db->query("SELECT * FROM system_settings");
    echo json_encode(["success" => true, "settings" => $result->fetch_all(MYSQLI_ASSOC)]);
} else {
    echo json_encode(["success" => false, "message" => "Invalid action"]);
}

