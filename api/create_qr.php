<?php
// d:\Code\qr.foto.vn\api\create_qr.php
require_once '../config/session.php';
require_once '../config/database.php';
require_once 'utils.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die(json_encode(['success' => false, 'message' => 'Invalid request method']));
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// CSRF Protection
if (!isset($input['csrf_token']) || !verifyCsrfToken($input['csrf_token'])) {
    die(json_encode(['success' => false, 'message' => 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.']));
}

$type = trim($input['type'] ?? 'url');
$data = trim($input['data'] ?? '');
$userId = getCurrentUserId();

if (empty($data)) {
    die(json_encode(['success' => false, 'message' => 'Dữ liệu QR không được để trống.']));
}

try {
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO qr_codes (user_id, qr_type, qr_data) VALUES (?, ?, ?)");
    $stmt->execute([$userId, $type, $data]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Tạo mã QR thành công!'
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Lỗi cơ sở dữ liệu: ' . $e->getMessage()]);
}
