<?php
require_once "config.php";
require_employee();

$name = trim($_POST["folder_name"] ?? "");
if ($name === "") exit("Folder name is required.");

$clean = preg_replace("/[^a-zA-Z0-9_-]/", "_", $name);
$folderPath = "employee_files/" . $_SESSION["user_id"] . "/" . $clean;

$stmt = $conn->prepare("INSERT INTO employee_folders (employee_id, folder_name, folder_path) VALUES (?, ?, ?)");
$stmt->bind_param("iss", $_SESSION["user_id"], $name, $folderPath);
$stmt->execute();
$stmt->close();

log_activity($conn, $_SESSION["user_id"], "CREATE_FOLDER", "Created folder " . $name);

header("Location: employee_dashboard.php");
exit;
?>
