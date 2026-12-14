<?php
session_start();

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/cloudinary.php";

define("UPLOAD_DIR", __DIR__ . "/uploads/");
define("MAX_FILE_SIZE", 500 * 1024 * 1024); // 500 MB

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function require_login() {
    if (!isset($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }
}

function require_admin() {
    require_login();
    if ($_SESSION["role"] !== "admin") {
        http_response_code(403);
        exit("Access denied.");
    }
}

function require_employee() {
    require_login();
    if ($_SESSION["role"] !== "employee") {
        http_response_code(403);
        exit("Access denied.");
    }
}

/**
 * Simple event dispatcher for Activity 3.
 * The handlers array acts like a delegate/callback list: one event
 * can notify multiple handlers and pass the same event data to each one.
 */
function dispatch_event($eventName, array $eventData, array $handlers = []) {
    foreach ($handlers as $handlerName => $handler) {
        if (is_callable($handler)) {
            call_user_func($handler, $eventData, $eventName);
        }
    }
}

function log_activity($conn, $userId, $action, $description = "") {
    $stmt = $conn->prepare(
        "INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)"
    );
    $stmt->bind_param("iss", $userId, $action, $description);
    $stmt->execute();
    $stmt->close();
}
?>