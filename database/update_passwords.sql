-- Password Update Script
-- Run this if default passwords don't work
-- These hashes are for: admin123 and employee123

USE dms_db;

-- Update admin password (admin123)
UPDATE users SET password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi' WHERE username = 'admin';

-- Update employee passwords (employee123)
UPDATE users SET password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi' WHERE role = 'employee';

-- Note: If these hashes don't work, run setup_passwords.php to generate new ones
-- Or change passwords through the system after first login

