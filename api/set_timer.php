<?php
// d:\Code\note.foto\api\set_timer.php
require_once __DIR__ . '/../config/session.php';
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method');
}

if (!verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    jsonResponse(false, 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.');
}

if (!isLoggedIn()) {
    jsonResponse(false, 'Vui lòng đăng ký tài khoản Miễn phí để sử dụng tính năng Hẹn giờ tự hủy!');
}

$input = json_decode(file_get_contents('php://input'), true);
$slug = $input['slug'] ?? '';
$hours = isset($input['hours']) ? (int)$input['hours'] : 0;

if (empty($slug)) {
    jsonResponse(false, 'Không tìm thấy ghi chú.');
}

$userId = getCurrentUserId();
$userRole = getCurrentUserRole();

// Fetch Note
$stmt = $db->prepare("SELECT id, user_id, password FROM notes WHERE slug = ?");
$stmt->execute([$slug]);
$note = $stmt->fetch();

if (!$note) {
    jsonResponse(false, 'Ghi chú không tồn tại.');
}

// Permissions Check
if ($userRole !== 'admin' && ($note['user_id'] === null || $note['user_id'] != $userId)) {
    jsonResponse(false, 'Chỉ chủ sở hữu ghi chú mới có quyền thiết lập hẹn giờ tự hủy.');
}

try {
    if ($hours > 0) {
        $stmt = $db->prepare("UPDATE notes SET expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR) WHERE id = ?");
        $stmt->execute([$hours, $note['id']]);
        jsonResponse(true, "Đã thiết lập hẹn giờ tự hủy sau $hours giờ.");
    } else {
        // Hủy hẹn giờ, tính lại thời gian dựa trên policy
        $expiresAt = calculateExpireTime($db, $userId, !empty($note['password']));
        $stmt = $db->prepare("UPDATE notes SET expires_at = ? WHERE id = ?");
        $stmt->execute([$expiresAt, $note['id']]);
        jsonResponse(true, "Đã gỡ bỏ hẹn giờ tự hủy.");
    }
} catch (PDOException $e) {
    jsonResponse(false, 'Lỗi cơ sở dữ liệu: ' . $e->getMessage());
}
