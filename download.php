<?php
require_once "config.php";
require_login();

$id = (int)($_GET["id"] ?? 0);

$stmt = $conn->prepare(
    "SELECT file_name, file_path, assigned_to
     FROM media_files
     WHERE id=? LIMIT 1"
);
$stmt->bind_param("i", $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) exit("File not found.");

if ($_SESSION["role"] === "employee" &&
    $file["assigned_to"] !== null &&
    (int)$file["assigned_to"] !== (int)$_SESSION["user_id"]) {
    http_response_code(403);
    exit("You are not allowed to download this file.");
}

$stmt = $conn->prepare("INSERT INTO download_logs (user_id, media_id, ip_address) VALUES (?, ?, ?)");
$ip = $_SERVER["REMOTE_ADDR"] ?? "";
$stmt->bind_param("iis", $_SESSION["user_id"], $id, $ip);
$stmt->execute();
$stmt->close();

log_activity($conn, $_SESSION["user_id"], "DOWNLOAD_MEDIA", "Downloaded " . $file["file_name"]);

/* Ask Cloudinary to deliver the cloud file as a download attachment. */
if (preg_match('#^https://#i', (string)$file["file_path"])) {
    $cloudDownloadUrl = preg_replace('#/upload/#', '/upload/fl_attachment/', $file["file_path"], 1);
    header("Location: " . $cloudDownloadUrl, true, 302);
    exit;
}

$fullPath = __DIR__ . "/" . $file["file_path"];
if (!is_file($fullPath)) {
    http_response_code(404);
    exit("Physical file not found.");
}

header("Content-Type: application/octet-stream");
header("Content-Disposition: attachment; filename=\"" . basename($file["file_name"]) . "\"");
header("Content-Length: " . filesize($fullPath));
readfile($fullPath);
exit;
?>
