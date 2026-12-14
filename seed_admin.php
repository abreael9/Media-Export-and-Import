<?php
require_once "config.php";

/*
Run this file once in your browser after importing database.sql.
Then DELETE this file for security.

Default admin:
Username: admin
Password: admin123
*/

$username = "admin";
$password = "admin123";
$fullName = "System Administrator";
$role = "admin";

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare("INSERT INTO users (username,password,full_name,role) VALUES (?,?,?,?)");
$stmt->bind_param("ssss", $username, $hash, $fullName, $role);

if ($stmt->execute()) {
    echo "Admin created successfully.<br>Username: admin<br>Password: admin123<br><br>DELETE seed_admin.php now.";
} else {
    echo "Could not create admin: " . e($stmt->error);
}
$stmt->close();
?>
