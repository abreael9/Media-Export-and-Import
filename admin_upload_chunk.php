<?php
require_once "config.php";
require_admin();

/*
 * Chunked administrator video upload.
 *
 * Why this exists:
 * A normal multipart POST can be rejected by PHP's post_max_size/upload_max_filesize
 * before admin_upload.php ever receives $_FILES. Each chunk here is only 1 MB,
 * so large camera/360 videos can be uploaded even when the server has a small
 * request limit.
 */

header("Content-Type: application/json; charset=utf-8");

function chunk_json($ok, $message, $extra = []) {
    http_response_code($ok ? 200 : 400);
    echo json_encode(array_merge([
        "ok" => $ok,
        "message" => $message
    ], $extra));
    exit;
}

function chunk_cleanup($dir) {
    if (!is_dir($dir)) return;
    foreach (glob($dir . DIRECTORY_SEPARATOR . "*") ?: [] as $item) {
        if (is_file($item)) @unlink($item);
    }
    @rmdir($dir);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    chunk_json(false, "Invalid upload request.");
}

$action = $_POST["action"] ?? "chunk";
$uploadId = $_POST["upload_id"] ?? "";

if (!preg_match('/^[a-zA-Z0-9_-]{10,80}$/', $uploadId)) {
    chunk_json(false, "Invalid upload session. Please choose the video again.");
}

$baseDir = rtrim(UPLOAD_DIR, "/\\") . DIRECTORY_SEPARATOR . ".chunks";
$sessionDir = $baseDir . DIRECTORY_SEPARATOR . $uploadId;

if (!is_dir($baseDir) && !mkdir($baseDir, 0755, true)) {
    chunk_json(false, "The temporary upload folder could not be created.");
}

if (!is_dir($sessionDir) && !mkdir($sessionDir, 0755, true)) {
    chunk_json(false, "The temporary upload session could not be created.");
}

if ($action === "chunk") {
    if (!isset($_FILES["chunk"])) {
        chunk_json(false, "The upload chunk was not received by PHP.");
    }

    $chunk = $_FILES["chunk"];

    if (($chunk["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => "A video chunk is larger than the server upload limit.",
            UPLOAD_ERR_FORM_SIZE  => "A video chunk exceeded the form upload limit.",
            UPLOAD_ERR_PARTIAL    => "A video chunk was only partially uploaded.",
            UPLOAD_ERR_NO_FILE    => "A video chunk was not received.",
            UPLOAD_ERR_NO_TMP_DIR => "The server temporary upload folder is missing.",
            UPLOAD_ERR_CANT_WRITE => "The server could not write the video chunk.",
            UPLOAD_ERR_EXTENSION  => "A PHP extension stopped the video chunk upload."
        ];
        chunk_json(false, $errors[$chunk["error"]] ?? "The video chunk upload failed.");
    }

    $index = filter_var($_POST["chunk_index"] ?? null, FILTER_VALIDATE_INT);
    $totalChunks = filter_var($_POST["total_chunks"] ?? null, FILTER_VALIDATE_INT);
    $totalSize = filter_var($_POST["total_size"] ?? null, FILTER_VALIDATE_INT);

    if ($index === false || $totalChunks === false || $totalSize === false ||
        $index < 0 || $totalChunks < 1 || $index >= $totalChunks || $totalSize < 1) {
        chunk_json(false, "Invalid chunk information.");
    }

    if ($totalSize > MAX_FILE_SIZE) {
        chunk_cleanup($sessionDir);
        chunk_json(false, "This video is larger than the system limit of " .
            round(MAX_FILE_SIZE / 1024 / 1024 / 1024, 1) . " GB.");
    }

    $chunkPath = $sessionDir . DIRECTORY_SEPARATOR . sprintf("chunk_%08d.part", $index);

    if (!move_uploaded_file($chunk["tmp_name"], $chunkPath)) {
        chunk_json(false, "The server could not save upload part " . ($index + 1) . ".");
    }

    chunk_json(true, "Chunk received.", [
        "chunk_index" => $index,
        "total_chunks" => $totalChunks
    ]);
}

/* FINALIZE */
if ($action !== "finalize") {
    chunk_json(false, "Unknown upload action.");
}

$totalChunks = filter_var($_POST["total_chunks"] ?? null, FILTER_VALIDATE_INT);
$totalSize = filter_var($_POST["total_size"] ?? null, FILTER_VALIDATE_INT);
$originalName = basename((string)($_POST["original_name"] ?? ""));
$assignedTo = !empty($_POST["assigned_to"]) ? (int)$_POST["assigned_to"] : null;

if ($totalChunks === false || $totalChunks < 1 || $totalSize === false || $totalSize < 1 || $originalName === "") {
    chunk_cleanup($sessionDir);
    chunk_json(false, "The final upload information is incomplete.");
}

if ($totalSize > MAX_FILE_SIZE) {
    chunk_cleanup($sessionDir);
    chunk_json(false, "This video is larger than the system limit.");
}

$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$allowedExtensions = ["mp4", "webm", "mov", "avi", "mpeg", "mpg", "m4v"];

if (!in_array($extension, $allowedExtensions, true)) {
    chunk_cleanup($sessionDir);
    chunk_json(false, "Unsupported video format. Please upload MP4, MOV, AVI, MPEG, MPG, M4V, or WebM.");
}

/* Verify every chunk exists before assembling. */
for ($i = 0; $i < $totalChunks; $i++) {
    $path = $sessionDir . DIRECTORY_SEPARATOR . sprintf("chunk_%08d.part", $i);
    if (!is_file($path)) {
        chunk_json(false, "Upload is incomplete. Missing part " . ($i + 1) . " of " . $totalChunks . ".");
    }
}

$assembled = $sessionDir . DIRECTORY_SEPARATOR . "assembled." . $extension;
$out = @fopen($assembled, "wb");

if (!$out) {
    chunk_cleanup($sessionDir);
    chunk_json(false, "The server could not prepare the final video file.");
}

$assembledSize = 0;

for ($i = 0; $i < $totalChunks; $i++) {
    $path = $sessionDir . DIRECTORY_SEPARATOR . sprintf("chunk_%08d.part", $i);
    $in = @fopen($path, "rb");

    if (!$in) {
        fclose($out);
        chunk_cleanup($sessionDir);
        chunk_json(false, "The server could not read upload part " . ($i + 1) . ".");
    }

    while (!feof($in)) {
        $buffer = fread($in, 1024 * 1024);
        if ($buffer === false) {
            fclose($in);
            fclose($out);
            chunk_cleanup($sessionDir);
            chunk_json(false, "The server could not read upload part " . ($i + 1) . ".");
        }
        if ($buffer !== '') {
            fwrite($out, $buffer);
            $assembledSize += strlen($buffer);
        }
    }

    fclose($in);
}

fclose($out);

if ($assembledSize !== $totalSize) {
    @unlink($assembled);
    chunk_cleanup($sessionDir);
    chunk_json(false, "The assembled video size does not match the original file. Please try again.");
}

$mime = $_POST["mime_type"] ?? "application/octet-stream";

if (function_exists("finfo_open")) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detectedMime = finfo_file($finfo, $assembled);
        finfo_close($finfo);
        if ($detectedMime) $mime = $detectedMime;
    }
}

$allowedMimes = [
    "video/mp4", "video/webm", "video/quicktime", "video/x-msvideo",
    "video/mpeg", "video/x-m4v", "application/octet-stream"
];

if (!in_array($mime, $allowedMimes, true) && !in_array($extension, $allowedExtensions, true)) {
    @unlink($assembled);
    chunk_cleanup($sessionDir);
    chunk_json(false, "The selected file does not appear to be a supported video.");
}

/* Transfer the assembled temporary file to Cloudinary, then remove the local copy. */
try {
    $cloudAsset = cloudinary_upload_file($assembled, $originalName, "mediahub_admin");
} catch (Throwable $e) {
    @unlink($assembled);
    chunk_cleanup($sessionDir);
    chunk_json(false, "Cloudinary upload failed: " . $e->getMessage());
}

@unlink($assembled);

$cloudUrl = $cloudAsset["secure_url"] ?? "";
$cloudPublicId = $cloudAsset["public_id"] ?? "";

if ($cloudUrl === "" || $cloudPublicId === "") {
    chunk_cleanup($sessionDir);
    chunk_json(false, "Cloudinary did not return the uploaded video's URL.");
}

$status = $assignedTo ? "assigned" : "uploaded";
$userId = (int)$_SESSION["user_id"];

$stmt = $conn->prepare(
    "INSERT INTO media_files
     (uploaded_by, assigned_to, file_name, file_path, cloudinary_public_id, file_type, file_size, media_type, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, 'video', ?)"
);

if (!$stmt) {
    cloudinary_delete_video($cloudPublicId);
    chunk_cleanup($sessionDir);
    chunk_json(false, "The video was uploaded, but the database statement could not be prepared. Run database_update_cloudinary.sql first.");
}

$stmt->bind_param(
    "iissssis",
    $userId,
    $assignedTo,
    $originalName,
    $cloudUrl,
    $cloudPublicId,
    $mime,
    $assembledSize,
    $status
);

$inserted = $stmt->execute();
$dbError = $stmt->error;
$stmt->close();

if (!$inserted) {
    cloudinary_delete_video($cloudPublicId);
    chunk_cleanup($sessionDir);
    chunk_json(false, "The video could not be recorded in the database. Database error: " . $dbError);
}

log_activity($conn, $userId, "UPLOAD_MEDIA", "Uploaded " . $originalName);

chunk_cleanup($sessionDir);

$_SESSION["upload_message"] = "Video uploaded successfully: " . $originalName;
$_SESSION["upload_message_type"] = "success";

chunk_json(true, "Video uploaded successfully.", [
    "redirect" => "admin_dashboard.php"
]);
?>
