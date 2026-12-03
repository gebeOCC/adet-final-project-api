<?php
// Who is logged in? The app calls this on startup with its saved token.
require __DIR__ . '/db.php';

$user = currentUser($conn);
if (!$user) {
    respond(401, ['success' => false, 'message' => 'Not logged in']);
}

respond(200, ['success' => true, 'profile' => getStudentProfile($conn, $user['id'])]);
