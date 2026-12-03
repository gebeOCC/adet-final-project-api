<?php
// Shared setup for every API file: JSON output, CORS, database connection, helpers.

header('Content-Type: application/json');

// CORS: lets the app's web version (Expo web) call this API. Phones don't need it.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli('localhost', 'root', '', 'student_profiling');
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

// Reads the JSON body the app sent.
function jsonInput() {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// Sends a JSON response and stops.
function respond($status, $body) {
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// Stops with a readable error when a query fails (wrong table or column name, etc.).
// $where says which part of the code failed, so you know what to fix.
function queryFailed($conn, $where) {
    respond(500, ['success' => false, 'message' => "Query failed in $where: " . $conn->error]);
}

// Gets the token from the "Authorization: Bearer <token>" header.
function bearerToken() {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) {
        $headers = array_change_key_case(getallheaders(), CASE_LOWER);
        $auth = $headers['authorization'] ?? '';
    }
    return preg_match('/Bearer\s+(\S+)/', $auth, $m) ? $m[1] : null;
}

// Returns the logged-in user (with token_id), or null if the token is missing, wrong or expired.
function currentUser($conn) {
    $token = bearerToken();
    if (!$token) return null;

    $hash = hash('sha256', $token);
    $stmt = $conn->prepare(
        'SELECT u.id, u.username, u.email, t.id AS token_id
         FROM user_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW()'
    );
    if (!$stmt) {
        respond(500, ['success' => false, 'message' => 'The user_tokens table is missing. Create it in your database (see README).']);
    }
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Returns the student profile for a user.
function getStudentProfile($conn, $userId) {
    $stmt = $conn->prepare(
        'SELECT s.student_no, s.first_name, s.middle_name, s.last_name, s.sex, s.birthdate,
                s.contact_no, s.address, s.course, s.year_level, s.section,
                s.guardian_name, s.guardian_contact, s.photo_url, u.username, u.email
         FROM students s JOIN users u ON u.id = s.user_id
         WHERE s.user_id = ?'
    );
    if (!$stmt) queryFailed($conn, 'getStudentProfile() in db.php');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    if ($profile) $profile['year_level'] = (int) $profile['year_level'];
    return $profile;
}
