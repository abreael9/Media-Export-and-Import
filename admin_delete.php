<?php
require_once "config.php";
require_admin();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: admin_dashboard.php");
    exit;
}

$action = $_POST["action"] ?? "";
$id = (int)($_POST["id"] ?? 0);
$adminId = (int)$_SESSION["user_id"];

function set_admin_message($type, $message) {
    $_SESSION["upload_message_type"] = $type;
    $_SESSION["upload_message"] = $message;
}

function remove_file_if_exists($relativeOrAbsolutePath) {
    $path = (string)$relativeOrAbsolutePath;
    if ($path === "") return;

    // The application stores paths relative to this project, such as uploads/file.mp4.
    if (!preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $path)) {
        $absolute = __DIR__ . "/" . ltrim($path, "/\\");
    } else {
        $absolute = $path;
    }

    if (is_file($absolute)) {
        @unlink($absolute);
    }
}

function remove_directory_recursive($dir) {
    if (!is_dir($dir)) return;

    $items = scandir($dir);
    if ($items === false) return;

    foreach ($items as $item) {
        if ($item === "." || $item === "..") continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($path)) {
            remove_directory_recursive($path);
        } elseif (is_file($path)) {
            @unlink($path);
        }
    }

    @rmdir($dir);
}

try {
    if ($id <= 0) {
        throw new Exception("Invalid item selected.");
    }

    if ($action === "delete_media") {
        $stmt = $conn->prepare("SELECT id, file_name, file_path, cloudinary_public_id FROM media_files WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $media = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$media) {
            throw new Exception("The selected media file could not be found.");
        }

        $stmt = $conn->prepare("DELETE FROM media_files WHERE id = ?");
        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("The media record could not be deleted: " . $error);
        }
        $stmt->close();

        if (!empty($media["cloudinary_public_id"])) {
            try { cloudinary_delete_video($media["cloudinary_public_id"]); } catch (Throwable $ignored) {}
        } else {
            remove_file_if_exists($media["file_path"]);
        }

        log_activity(
            $conn,
            $adminId,
            "DELETE_MEDIA",
            "Admin deleted media file: " . $media["file_name"] . " (ID " . $id . ")"
        );

        set_admin_message("success", "Media file deleted successfully: " . $media["file_name"]);
        header("Location: admin_dashboard.php");
        exit;
    }

    if ($action === "delete_employee") {
        $stmt = $conn->prepare("SELECT id, username, full_name FROM users WHERE id = ? AND role = 'employee' LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $employee = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$employee) {
            throw new Exception("The selected employee could not be found.");
        }

        // Capture employee-owned physical files/folders before the database CASCADE removes their rows.
        $paths = [];

        $stmt = $conn->prepare("SELECT file_path, cloudinary_public_id FROM employee_uploads WHERE employee_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $paths[] = $row;
        }
        $stmt->close();

        $folderPaths = [];
        $stmt = $conn->prepare("SELECT folder_path FROM employee_folders WHERE employee_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $folderPaths[] = $row["folder_path"];
        }
        $stmt->close();

        // Keep the administrator's audit record. The employee's own records will cascade.
        log_activity(
            $conn,
            $adminId,
            "DELETE_EMPLOYEE",
            "Admin removed employee: " . $employee["full_name"] . " (" . $employee["username"] . ", ID " . $id . ")"
        );

        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'employee'");
        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("The employee could not be removed: " . $error);
        }
        $stmt->close();

        foreach ($paths as $storedFile) {
            if (!empty($storedFile["cloudinary_public_id"])) {
                try { cloudinary_delete_video($storedFile["cloudinary_public_id"]); } catch (Throwable $ignored) {}
            } else {
                remove_file_if_exists($storedFile["file_path"]);
            }
        }

        foreach ($folderPaths as $folderPath) {
            if (!$folderPath) continue;
            $absolute = preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $folderPath)
                ? $folderPath
                : __DIR__ . "/" . ltrim($folderPath, "/\\");
            remove_directory_recursive($absolute);
        }

        set_admin_message("success", "Employee removed successfully: " . $employee["full_name"]);
        header("Location: admin_dashboard.php");
        exit;
    }

    throw new Exception("Unknown delete action.");

} catch (Throwable $e) {
    set_admin_message("error", $e->getMessage());
    header("Location: admin_dashboard.php");
    exit;
}
?>
