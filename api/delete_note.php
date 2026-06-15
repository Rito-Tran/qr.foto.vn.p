<?php
// d:\Code\note.foto\api\delete_note.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method');
}

if (!verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    jsonResponse(false, 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.');
}

$input = json_decode(file_get_contents('php://input'), true);
$slug = $input['slug'] ?? '';
$verifyPassword = $input['verify_password'] ?? '';

if (empty($slug)) {
    jsonResponse(false, 'Missing slug');
}

$stmt = $db->prepare("SELECT * FROM notes WHERE slug = ?");
$stmt->execute([$slug]);
$note = $stmt->fetch();

if (!$note) {
    jsonResponse(false, 'Ghi chú không tồn tại.');
}

$userId = getCurrentUserId();
$userRole = getCurrentUserRole();

// Kiểm tra quyền xóa
$canDelete = false;

// Admin luôn được xóa
if ($userRole === 'admin') {
    $canDelete = true;
}
// Chủ sở hữu được xóa
elseif ($note['user_id'] !== null && $note['user_id'] == $userId) {
    $canDelete = true;
}
// Guest (note không có user_id) + biết password
elseif ($note['user_id'] === null) {
    if ($note['password']) {
        if (!empty($verifyPassword) && password_verify($verifyPassword, $note['password'])) {
            $canDelete = true;
        }
    } else {
        $canDelete = true; // Note công khai, không owner
    }
}

if (!$canDelete) {
    jsonResponse(false, 'Bạn không có quyền xóa ghi chú này.');
}

// Xóa note và toàn bộ ảnh vật lý
deleteNoteWithImages($db, $note['id']);

jsonResponse(true, 'Ghi chú đã bị xóa vĩnh viễn.');
?>
