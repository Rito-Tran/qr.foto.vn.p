<?php
// d:\Code\note.foto\api\delete_image.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method');
}

$input = json_decode(file_get_contents('php://input'), true);

$imageId = $input['image_id'] ?? 0;
$verifyPassword = $input['verify_password'] ?? '';

if (!$imageId) {
    jsonResponse(false, 'Missing image ID');
}

$stmt = $db->prepare("SELECT i.*, n.slug, n.user_id, n.password, n.is_readonly FROM images i JOIN notes n ON i.note_id = n.id WHERE i.id = ?");
$stmt->execute([$imageId]);
$image = $stmt->fetch();

if (!$image) {
    jsonResponse(false, 'Hình ảnh không tồn tại.');
}

$userId = getCurrentUserId();
$userRole = getCurrentUserRole();
$isNoteOwner = ($image['user_id'] !== null && $image['user_id'] == $userId);

// Kiểm tra quyền hạn
if (isset($image['is_readonly']) && $image['is_readonly'] == 1) {
    if (!$isNoteOwner && $userRole !== 'admin') {
        jsonResponse(false, 'Unauthorized: Ghi chú này đang ở chế độ Chỉ xem (Read-Only).');
    }
}
if ($image['password']) {
    if (!password_verify($verifyPassword, $image['password'])) {
        // Chỉ chủ sở hữu hoặc admin mới được xóa không cần pass
        if ($userRole !== 'admin' && ($image['user_id'] === null || $image['user_id'] != $userId)) {
            jsonResponse(false, 'Unauthorized: Cần mật khẩu ghi chú để xóa ảnh này.');
        }
    }
} else {
    // Không có mật khẩu, nếu note có chủ sở hữu, chỉ chủ hoặc admin mới được xóa
    if ($image['user_id'] !== null && $image['user_id'] != $userId && $userRole !== 'admin') {
         jsonResponse(false, 'Unauthorized: Bạn không có quyền xóa ảnh này.');
    }
}

// Thực hiện xóa file thực tế trên server
$filePath = realpath(__DIR__ . '/../') . '/' . ltrim($image['file_path'], '/');
if (file_exists($filePath)) {
    @unlink($filePath);
}

// Xóa dòng tương ứng trong database
$stmt = $db->prepare("DELETE FROM images WHERE id = ?");
$stmt->execute([$imageId]);

jsonResponse(true, 'Đã xóa ảnh thành công.');
?>
