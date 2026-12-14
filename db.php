<?php
$host = "localhost";
$dbname = "media_import_export";
$username = "root";
$password = "root";
$port = 3306;

$conn = new mysqli('localhost', 'root', 'root', 'media_import_export', 3306);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
?>
