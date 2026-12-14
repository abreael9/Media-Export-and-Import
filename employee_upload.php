<?php
require_once "config.php";
require_employee();

if (!isset($_FILES["completed_file"], $_POST["folder_id"])) {
    exit("Missing upload data.");
}

$file = $_FILES["completed_file"];
$folderId = (int)$_POST["folder_id"];
$originalMediaId = !empty($_POST["original_media_id"]) ? (int)$_POST["original_media_id"] : null;
$employeeId = (int)$_SESSION["user_id"];
$employeeName = $_SESSION["full_name"] ?? "Employee";

/* Get the employee-owned folder and its display name. */
$stmt = $conn->prepare(
    "SELECT folder_name, folder_path FROM employee_folders WHERE id=? AND employee_id=?"
);
$stmt->bind_param("ii", $folderId, $employeeId);
$stmt->execute();
$folder = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$folder) {
    exit("Invalid folder.");
}

if ($file["error"] !== UPLOAD_ERR_OK) {
    exit("Upload failed.");
}

if ((int)$file["size"] > MAX_FILE_SIZE) {
    exit("File is too large. Maximum is 500 MB.");
}

/* Send the completed video to Cloudinary instead of the local employee_files folder. */
try {
    $cloudAsset = cloudinary_upload_file(
        $file["tmp_name"],
        basename($file["name"]),
        "mediahub_employee_" . $employeeId
    );
} catch (Throwable $e) {
    http_response_code(500);
    exit("Cloudinary upload failed: " . e($e->getMessage()));
}

$cloudUrl = $cloudAsset["secure_url"] ?? "";
$cloudPublicId = $cloudAsset["public_id"] ?? "";

if ($cloudUrl === "" || $cloudPublicId === "") {
    http_response_code(500);
    exit("Cloudinary did not return the uploaded video's URL.");
}

$relativePath = $cloudUrl;
$submittedAt = date("Y-m-d H:i:s");
$submissionId = 0;

/*
 * ACTIVITY 3: ONE EVENT -> MULTIPLE HANDLERS
 *
 * Event: completedFileSubmitted
 * Event data: employee ID, employee name, folder ID, folder name,
 * file name, file size, status, and date/time.
 *
 * The handlers below are callbacks/delegates. Every handler receives
 * the same event data.
 */
$eventData = [
    "employee_id" => $employeeId,
    "employee_name" => $employeeName,
    "folder_id" => $folderId,
    "folder_name" => $folder["folder_name"],
    "file_name" => $file["name"],
    "file_path" => $relativePath,
    "cloudinary_public_id" => $cloudPublicId,
    "file_type" => $file["type"] ?? "application/octet-stream",
    "file_size" => (int)$file["size"],
    "status" => "submitted",
    "submitted_at" => $submittedAt,
    "original_media_id" => $originalMediaId
];

$handlers = [
    /* Handler 1: Save the completed submission. */
    "save_submission" => function (array $data, string $eventName) use ($conn, &$submissionId) {
        $stmt = $conn->prepare(
            "INSERT INTO employee_uploads
            (employee_id, folder_id, original_media_id, file_name, file_path, cloudinary_public_id, file_type, file_size, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'submitted')"
        );

        if (!$stmt) {
            throw new Exception("Could not prepare the submission record.");
        }

        $type = $data["file_type"];
        $size = $data["file_size"];
        $stmt->bind_param(
            "iiissssi",
            $data["employee_id"],
            $data["folder_id"],
            $data["original_media_id"],
            $data["file_name"],
            $data["file_path"],
            $data["cloudinary_public_id"],
            $type,
            $size
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Could not save the submission: " . $error);
        }

        $submissionId = (int)$stmt->insert_id;
        $stmt->close();

        error_log("[Activity 3] Handler 1 - Submission saved. Event: {$eventName}, Submission ID: {$submissionId}");
    },

    /* Handler 2: Record the action in the existing activity log. */
    "log_activity" => function (array $data, string $eventName) use ($conn) {
        log_activity(
            $conn,
            $data["employee_id"],
            "UPLOAD_COMPLETED",
            "Submitted " . $data["file_name"] . " to folder " . $data["folder_name"] . "."
        );

        error_log("[Activity 3] Handler 2 - Activity logged. Event: {$eventName}, Employee ID: {$data["employee_id"]}");
    },

    /* Handler 3: Prepare a browser notification/console demonstration. */
    "prepare_notification" => function (array $data, string $eventName) use (&$submissionId) {
        $_SESSION["activity3_event"] = [
            "event" => $eventName,
            "submission_id" => $submissionId,
            "employee_id" => $data["employee_id"],
            "employee_name" => $data["employee_name"],
            "folder_id" => $data["folder_id"],
            "folder_name" => $data["folder_name"],
            "file_name" => $data["file_name"],
            "status" => $data["status"],
            "submitted_at" => $data["submitted_at"]
        ];

        error_log("[Activity 3] Handler 3 - Notification prepared. Event: {$eventName}, File: {$data["file_name"]}");
    }
];

try {
    dispatch_event("completedFileSubmitted", $eventData, $handlers);
} catch (Throwable $e) {
    /* If a handler fails, remove the Cloudinary asset so storage stays consistent. */
    if (!empty($cloudPublicId)) {
        try { cloudinary_delete_video($cloudPublicId); } catch (Throwable $ignored) {}
    }

    unset($_SESSION["activity3_event"]);
    http_response_code(500);
    exit("The completed file could not be submitted. Please try again.");
}

header("Location: employee_dashboard.php?page=completed");
exit;
?>