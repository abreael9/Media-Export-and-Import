<?php
require_once "config.php";
require_admin();

if (!cloudinary_is_configured()) {
    exit("Cloudinary is not configured. Update cloudinary_config.php first.");
}

$messages = [];
$migrated = 0;
$skipped = 0;
$failed = 0;

function migrate_table_files($conn, $table, $folderPrefix, &$messages, &$migrated, &$skipped, &$failed) {
    $allowedTables = ["media_files", "employee_uploads"];
    if (!in_array($table, $allowedTables, true)) return;

    $result = $conn->query("SELECT id, file_name, file_path, cloudinary_public_id FROM {$table} WHERE cloudinary_public_id IS NULL OR cloudinary_public_id = ''");
    if (!$result) {
        $messages[] = $table . ": Could not read records. Run database_update_cloudinary.sql first.";
        $failed++;
        return;
    }

    while ($row = $result->fetch_assoc()) {
        $storedPath = (string)$row["file_path"];

        if (preg_match('#^https://#i', $storedPath)) {
            $skipped++;
            continue;
        }

        $localPath = realpath(__DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $storedPath), DIRECTORY_SEPARATOR));
        $projectRoot = realpath(__DIR__);

        if (!$localPath || !$projectRoot || strpos($localPath, $projectRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($localPath)) {
            $messages[] = $table . " ID " . $row["id"] . ": Local file not found; left unchanged.";
            $failed++;
            continue;
        }

        try {
            $asset = cloudinary_upload_file($localPath, $row["file_name"], $folderPrefix);
            $url = $asset["secure_url"] ?? "";
            $publicId = $asset["public_id"] ?? "";

            if ($url === "" || $publicId === "") {
                throw new Exception("Cloudinary did not return a file URL.");
            }

            $stmt = $conn->prepare("UPDATE {$table} SET file_path = ?, cloudinary_public_id = ? WHERE id = ?");
            if (!$stmt) {
                cloudinary_delete_video($publicId);
                throw new Exception("Could not prepare database update.");
            }
            $stmt->bind_param("ssi", $url, $publicId, $row["id"]);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                cloudinary_delete_video($publicId);
                throw new Exception($error);
            }
            $stmt->close();

            $migrated++;
            $messages[] = $table . " ID " . $row["id"] . ": migrated successfully.";
        } catch (Throwable $e) {
            $failed++;
            $messages[] = $table . " ID " . $row["id"] . ": " . $e->getMessage();
        }
    }
    $result->free();
}

migrate_table_files($conn, "media_files", "mediahub_old_admin", $messages, $migrated, $skipped, $failed);
migrate_table_files($conn, "employee_uploads", "mediahub_old_employee", $messages, $migrated, $skipped, $failed);

?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>MediaHub Cloud Migration</title></head>
<body style="font-family:Arial,sans-serif;max-width:850px;margin:40px auto;line-height:1.5">
<h2>MediaHub Local-to-Cloudinary Migration</h2>
<p><strong>Migrated:</strong> <?= (int)$migrated ?> |
<strong>Skipped:</strong> <?= (int)$skipped ?> |
<strong>Failed:</strong> <?= (int)$failed ?></p>
<ul>
<?php foreach ($messages as $message): ?>
<li><?= e($message) ?></li>
<?php endforeach; ?>
</ul>
<p>Local source files were not deleted. Check the results and test playback before removing any local copies.</p>
</body>
</html>
