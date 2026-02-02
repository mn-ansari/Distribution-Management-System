<?php
/**
 * Password Setup Script
 * Run this once to generate proper password hashes for sample data
 * Usage: php setup_passwords.php
 */

// Generate password hashes
$admin_hash = password_hash('admin123', PASSWORD_DEFAULT);
$employee_hash = password_hash('employee123', PASSWORD_DEFAULT);

echo "Password Hashes Generated:\n\n";
echo "Admin (admin123):\n";
echo $admin_hash . "\n\n";
echo "Employee (employee123):\n";
echo $employee_hash . "\n\n";

echo "SQL Update Statements:\n\n";
echo "-- Update admin password\n";
echo "UPDATE users SET password = '" . $admin_hash . "' WHERE username = 'admin';\n\n";
echo "-- Update employee passwords\n";
echo "UPDATE users SET password = '" . $employee_hash . "' WHERE role = 'employee';\n\n";

echo "Copy and run these SQL statements in phpMyAdmin or MySQL command line.\n";

