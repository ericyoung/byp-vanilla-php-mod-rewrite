<?php
require_once __DIR__ . '/../../includes/db.php';

$conn = db_connect();

// Seed Admin User
$username = 'eric';
$full_name = 'Eric Young';
$email = 'youngeric@gmail.com';
$password_hash = password_hash('kaorder70', PASSWORD_DEFAULT);

$stmt = $conn->prepare("SELECT id FROM users WHERE email = :email");
$stmt->execute(['email' => $email]);

if (!$stmt->fetch()) {
    $stmt = $conn->prepare("INSERT INTO users (username, full_name, password_hash, email, is_verified) VALUES (:username, :full_name, :password_hash, :email, :is_verified)");
    $stmt->execute([
        'username' => $username,
        'full_name' => $full_name,
        'password_hash' => $password_hash,
        'email' => $email,
        'is_verified' -> 1
    ]);
    echo "✅ Admin user created.\n";
} else {
    echo "✅ Admin user already exists.\n";
}
