CREATE DATABASE IF NOT EXISTS media_import_export;
USE media_import_export;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    role ENUM('admin','employee') NOT NULL DEFAULT 'employee',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_date DATE NOT NULL,
    login_time TIME NOT NULL,
    logout_time TIME NULL,
    ip_address VARCHAR(45),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS media_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uploaded_by INT NOT NULL,
    assigned_to INT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    cloudinary_public_id VARCHAR(255) NULL,
    file_type VARCHAR(100),
    file_size BIGINT,
    media_type ENUM('video','image','audio','other') DEFAULT 'video',
    status ENUM('uploaded','assigned','in_progress','completed') DEFAULT 'uploaded',
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS employee_folders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    folder_name VARCHAR(255) NOT NULL,
    folder_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS employee_uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    folder_id INT NULL,
    original_media_id INT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    cloudinary_public_id VARCHAR(255) NULL,
    file_type VARCHAR(100),
    file_size BIGINT,
    status ENUM('uploaded','submitted','approved','revision') DEFAULT 'uploaded',
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (folder_id) REFERENCES employee_folders(id) ON DELETE SET NULL,
    FOREIGN KEY (original_media_id) REFERENCES media_files(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS download_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    media_id INT NOT NULL,
    downloaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (media_id) REFERENCES media_files(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ==========================================
-- DEFAULT SYSTEM ACCOUNTS
-- ==========================================
-- Admin: admin / admin123
-- Employee 1: employee1 / employee123
-- Employee 2: employee2 / employee123
-- Passwords are stored using PHP password_hash() (bcrypt).

INSERT INTO users (username, password, full_name, role, status)
VALUES
('admin', '$2y$12$d7VkcU9kRGSgwEb6nsnASelxI4dprouv5XDM2KHI6Z/Rzc5EEltxO', 'System Administrator', 'admin', 'active'),
('employee1', '$2y$12$Kbh9Rl5uPbc65A1novwiIe7QgM9hee9aUwm5H8QiMzCzrHjt/Oecy', 'Video Editor 1', 'employee', 'active'),
('employee2', '$2y$12$1hl8sUg2BAg9RyVW/pwlROLR6/uvT4h9kJLumehMqMWGyy80CaaN6', 'Video Editor 2', 'employee', 'active')
ON DUPLICATE KEY UPDATE
    password = VALUES(password),
    full_name = VALUES(full_name),
    role = VALUES(role),
    status = VALUES(status);
ALTER TABLE media_files
    ADD COLUMN cloudinary_public_id VARCHAR(255) NULL AFTER file_path;

ALTER TABLE employee_uploads
    ADD COLUMN cloudinary_public_id VARCHAR(255) NULL AFTER file_path;
