<?php
// d:\Code\note.foto\api\extension.php
require_once __DIR__ . '/../config/session.php';

require_once '../config/database.php';
require_once 'utils.php';

header('Content-Type: application/json');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
if (strpos($origin, 'chrome-extension://') === 0 || strpos($origin, 'http://localhost') === 0 || strpos($origin, 'https://QR.foto.vn') === 0) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
}

$userId = getCurrentUserId();
$username = getCurrentUsername();
$role = getCurrentUserRole();
$csrfToken = generateCsrfToken();

if ($userId) {
    echo json_encode([
        'success' => true,
        'logged_in' => true,
        'user_id' => $userId,
        'username' => $username,
        'role' => $role,
        'csrf_token' => $csrfToken
    ]);
} else {
    echo json_encode([
        'success' => true,
        'logged_in' => false,
        'csrf_token' => $csrfToken
    ]);
}

