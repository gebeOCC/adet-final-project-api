<?php
// Creates a new login account. The app sends: { "username": "...", "email": "...", "password": "..." }
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Use POST']);
}

$data = jsonInput();
$username = trim($data['username'] ?? '');
$email    = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

// 1. Check the input
if ($username === '' || $email === '' || $password === '') {
    respond(422, ['success' => false, 'message' => 'Fill in username, email and password']);
}
// The limits match the column sizes in the users table (VARCHAR(50) and VARCHAR(100))
if (strlen($username) > 50) {
    respond(422, ['success' => false, 'message' => 'Username must be 50 characters or less']);
}
if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, ['success' => false, 'message' => 'Enter a valid email']);
}
if (strlen($password) < 6) {
    respond(422, ['success' => false, 'message' => 'Password must be at least 6 characters']);
}

// 2. Make sure the username and email are not taken yet
$stmt = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
if (!$stmt) queryFailed($conn, 'mobile_register.php (checking the username)');
$stmt->bind_param('ss', $username, $email);
$stmt->execute();
if ($stmt->get_result()->fetch_assoc()) {
    respond(409, ['success' => false, 'message' => 'Username or email is already taken']);
}

// 3. Hash the password. NEVER save the plain password.
$hash = password_hash($password, PASSWORD_DEFAULT);

// 4. Save the new account
$stmt = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
if (!$stmt) queryFailed($conn, 'mobile_register.php (saving the account)');
$stmt->bind_param('sss', $username, $email, $hash);
if (!$stmt->execute()) queryFailed($conn, 'mobile_register.php (saving the account)');

respond(201, ['success' => true, 'message' => 'Account created. You can now log in.']);
