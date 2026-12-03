<?php
// Logs out this device only (deletes its token).
require __DIR__ . '/db.php';

$user = currentUser($conn);
if ($user) {
    $stmt = $conn->prepare('DELETE FROM user_tokens WHERE id = ?');
    $stmt->bind_param('i', $user['token_id']);
    $stmt->execute();
}

respond(200, ['success' => true]);
