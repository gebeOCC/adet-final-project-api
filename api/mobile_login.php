<?php
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Use POST']);
}

$data = jsonInput();
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';

if ($username === '' || $password === '') {
    respond(422, ['success' => false, 'message' => 'Enter your username and password']);
}

// Accept username or email
$stmt = $conn->prepare('SELECT id, password FROM users WHERE username = ? OR email = ?');
if (!$stmt) queryFailed($conn, 'mobile_login.php (finding the user)');
$stmt->bind_param('ss', $username, $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || !password_verify($password, $user['password'])) {
    respond(401, ['success' => false, 'message' => 'Invalid username or password']);
}

// New token for this device; other devices stay logged in
$token = bin2hex(random_bytes(32));
$hash = hash('sha256', $token);
$stmt = $conn->prepare(
    'INSERT INTO user_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
);
if (!$stmt) {
    respond(500, ['success' => false, 'message' => 'The user_tokens table is missing. Create it in your database (see README).']);
}
$stmt->bind_param('is', $user['id'], $hash);
if (!$stmt->execute()) queryFailed($conn, 'mobile_login.php (saving the token)');

// Give the token to the app. The app gets the profile later from me.php.
respond(200, ['success' => true, 'token' => $token]);
