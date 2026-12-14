<?php
require_once "config.php";
require_admin();

function upload_redirect($message, $type = "error") {
    $_SESSION["upload_message"] = $message;
    $_SESSION["upload_message_type"] = $type;
    header("Location: admin_dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !isset($_FILES["media"])) {
    upload_redirect("Please choose at least one video before clicking Upload Video.");
}

$assignedTo = !empty($_POST["assigned_to"]) ? (int)$_POST["assigned_to"] : null;
$files = $_FILES["media"];

// Convert PHP's multi-file structure into one file record per selected video.
$selectedFiles = [];
if (is_array($files["name"])) {
    $count = count($files["name"]);
    for ($i = 0; $i < $count; $i++) {
        $selectedFiles[] = [
            "name" => $files["name"][$i] ?? "",
            "type" => $files["type"][$i] ?? "",
            "tmp_name" => $files["tmp_name"][$i] ?? "",
            "error" => $files["error"][$i] ?? UPLOAD_ERR_NO_FILE,
            "size" => $files["size"][$i] ?? 0
        ];
    }
} else {
    $selectedFiles[] = $files;
}

$allowedExtensions = ["mp4", "webm", "mov", "avi", "mpeg", "mpg", "m4v"];
$allowedMimes = [
    "video/mp4", "video/webm", "video/quicktime", "video/x-msvideo",
    "video/mpeg", "video/x-m4v", "application/octet-stream"
];
$uploadErrors = [
    UPLOAD_ERR_INI_SIZE   => "exceeds the server upload limit",
    UPLOAD_ERR_FORM_SIZE  => "exceeds the form upload limit",
    UPLOAD_ERR_PARTIAL    => "was only partially uploaded",
    UPLOAD_ERR_NO_FILE    => "was not received by the server",
    UPLOAD_ERR_NO_TMP_DIR => "could not be uploaded because the temporary folder is missing",
    UPLOAD_ERR_CANT_WRITE => "could not be written to the server",
    UPLOAD_ERR_EXTENSION  => "was blocked by a PHP extension"
];

$userId = (int)$_SESSION["user_id"];
$status = $assignedTo ? "assigned" : "uploaded";
$successNames = [];
$failedNames = [];

$stmt = $conn->prepare(
    "INSERT INTO media_files
     (uploaded_by, assigned_to, file_name, file_path, cloudinary_public_id, file_type, file_size, media_type, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, 'video', ?)"
);
if (!$stmt) {
    upload_redirect("The database statement could not be prepared. Please check that database_update_cloudinary.sql was applied.");
}

foreach ($selectedFiles as $file) {
    $originalName = basename((string)($file["name"] ?? "video"));
    $errorCode = (int)($file["error"] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode !== UPLOAD_ERR_OK) {
        $reason = $uploadErrors[$errorCode] ?? "failed during upload";
        $failedNames[] = $originalName . " (" . $reason . ")";
        continue;
    }

    if ((int)$file["size"] <= 0) {
        $failedNames[] = $originalName . " (empty file)";
        continue;
    }

    if ((int)$file["size"] > MAX_FILE_SIZE) {
        $failedNames[] = $originalName . " (larger than the system's per-file limit)";
        continue;
    }

    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        $failedNames[] = $originalName . " (unsupported video format)";
        continue;
    }

    $mime = $file["type"] ?? "application/octet-stream";
    if (function_exists("finfo_open")) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detectedMime = finfo_file($finfo, $file["tmp_name"]);
            finfo_close($finfo);
            if ($detectedMime) $mime = $detectedMime;
        }
    }
    if (!in_array($mime, $allowedMimes, true) && !in_array($extension, $allowedExtensions, true)) {
        $failedNames[] = $originalName . " (file does not appear to be a supported video)";
        continue;
    }

    try {
        $cloudAsset = cloudinary_upload_file($file["tmp_name"], $originalName, "mediahub_admin");
    } catch (Throwable $e) {
        $failedNames[] = $originalName . " (Cloudinary: " . $e->getMessage() . ")";
        continue;
    }

    $cloudUrl = $cloudAsset["secure_url"] ?? "";
    $cloudPublicId = $cloudAsset["public_id"] ?? "";
    if ($cloudUrl === "" || $cloudPublicId === "") {
        $failedNames[] = $originalName . " (Cloudinary did not return the file URL)";
        continue;
    }

    $size = (int)$file["size"];
    $stmt->bind_param("iissssis", $userId, $assignedTo, $originalName, $cloudUrl, $cloudPublicId, $mime, $size, $status);
    if ($stmt->execute()) {
        $successNames[] = $originalName;
        log_activity($conn, $userId, "UPLOAD_MEDIA", "Uploaded " . $originalName . " to Cloudinary");
    } else {
        cloudinary_delete_video($cloudPublicId);
        $failedNames[] = $originalName . " (database error: " . $stmt->error . ")";
    }
}
$stmt->close();

$messages = [];
if ($successNames) {
    $messages[] = count($successNames) . " video(s) uploaded successfully: " . implode(", ", $successNames) . ".";
}
if ($failedNames) {
    $messages[] = count($failedNames) . " video(s) failed: " . implode("; ", $failedNames) . ".";
}

if (!$successNames) {
    upload_redirect(implode(" ", $messages) ?: "No videos were uploaded.", "error");
}

upload_redirect(implode(" ", $messages), "success");
?>
