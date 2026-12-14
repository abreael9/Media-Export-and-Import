<?php
require_once "config.php";
require_admin();

$id = (int)($_GET["id"] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit("Invalid media file.");
}

$stmt = $conn->prepare("SELECT file_name, file_path, file_type, media_type FROM media_files WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    http_response_code(404);
    exit("Media file not found.");
}

/* Cloudinary handles video streaming and byte-range requests for cloud-stored files. */
if (preg_match('#^https://#i', (string)$file["file_path"])) {
    header("Location: " . $file["file_path"], true, 302);
    exit;
}

$storedPath = str_replace(["/", "\\"], DIRECTORY_SEPARATOR, (string)$file["file_path"]);
$filename = basename($storedPath);
$fullPath = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . $filename;

if (!is_file($fullPath)) {
    http_response_code(404);
    exit("Physical media file not found.");
}

$size = filesize($fullPath);
$mime = $file["file_type"] ?: "video/mp4";

$allowed = [
    "video/mp4","video/webm","video/quicktime","video/x-msvideo",
    "video/mpeg","video/x-matroska"
];
if (!in_array(strtolower($mime), $allowed, true)) {
    $mime = "video/mp4";
}

$start = 0;
$end = $size - 1;

header("Content-Type: " . $mime);
header("Accept-Ranges: bytes");
header("Cache-Control: private, max-age=0, must-revalidate");
header("Content-Disposition: inline; filename=\"" . basename($file["file_name"]) . "\"");

if (isset($_SERVER["HTTP_RANGE"]) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER["HTTP_RANGE"], $matches)) {
    if ($matches[1] !== "") {
        $start = (int)$matches[1];
    }

    if ($matches[2] !== "") {
        $end = (int)$matches[2];
    }

    if ($end >= $size) {
        $end = $size - 1;
    }

    if ($start > $end || $start >= $size) {
        header("Content-Range: bytes */" . $size);
        http_response_code(416);
        exit;
    }

    $length = $end - $start + 1;

    http_response_code(206);
    header("Content-Range: bytes " . $start . "-" . $end . "/" . $size);
    header("Content-Length: " . $length);

    $fp = fopen($fullPath, "rb");
    fseek($fp, $start);

    $remaining = $length;
    while ($remaining > 0 && !feof($fp)) {
        $chunk = fread($fp, min(1024 * 1024, $remaining));
        if ($chunk === false) break;
        echo $chunk;
        $remaining -= strlen($chunk);
        flush();
    }

    fclose($fp);
    exit;
}

header("Content-Length: " . $size);
readfile($fullPath);
exit;
?>
