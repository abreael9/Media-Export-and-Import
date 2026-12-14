<?php
require_once "config.php";

if (isset($_SESSION["user_id"])) {
    $userId = $_SESSION["user_id"];

    $stmt = $conn->prepare(
        "UPDATE login_logs SET logout_time = CURTIME()
         WHERE user_id = ? AND logout_time IS NULL
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();

    log_activity($conn, $userId, "LOGOUT", "User logged out.");
}

session_unset();
session_destroy();

header("Location: login.php");
exit;
?>
