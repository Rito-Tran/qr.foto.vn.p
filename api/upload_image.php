<?php
// d:\Code\note.foto\api\upload_image.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method');
}

if (!verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    jsonResponse(false, 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.');
}

// Rate Limiting (Anti-Spam Upload)
$maxAttempts = 15; // 15 req per min
$windowSeconds = 60;
if (!isset($_SESSION['img_spam_attempts'])) $_SESSION['img_spam_attempts'] = [];
$_SESSION['img_spam_attempts'] = array_filter($_SESSION['img_spam_attempts'], fn($t) => $t > time() - $windowSeconds);
if (count($_SESSION['img_spam_attempts']) >= $maxAttempts) {
    jsonResponse(false, 'Tải ảnh quá nhanh. Vui lòng đợi 1 phút.');
}
$_SESSION['img_spam_attempts'][] = time();

$slug = $_POST['slug'] ?? '';
if (empty($slug)) {
    jsonResponse(false, 'Missing slug');
}

$stmt = $db->prepare("SELECT * FROM notes WHERE slug = ?");
$stmt->execute([$slug]);
$note = $stmt->fetch();

if (!$note) {
    jsonResponse(false, 'Note not found');
}

// Check authorization (Guest vs Logged In)
$userId = getCurrentUserId();
$isNoteOwner = ($note['user_id'] !== null && $note['user_id'] == $userId);
$role = getCurrentUserRole();

if (isset($note['is_readonly']) && $note['is_readonly'] == 1) {
    if (!$isNoteOwner && $role !== 'admin') {
        jsonResponse(false, 'Unauthorized: Ghi chú này đang ở chế độ Chỉ xem (Read-Only).');
    }
}

if ($note['user_id'] !== null && !$isNoteOwner) {
     jsonResponse(false, 'Unauthorized');
}

// Fetch limits from settings
$stmt = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE '%_max_%'");
$limits = [];
while($row = $stmt->fetch()) {
    $limits[$row['setting_key']] = $row['setting_value'];
}

$rolePrefix = ($role === 'admin' || $role === 'vip') ? 'vip' : (($role === 'free') ? 'free' : 'guest');
$maxImageCount = (int)($limits["{$rolePrefix}_max_images"] ?? 3);
$maxFileSizeMb = (float)($limits["{$rolePrefix}_max_size_mb"] ?? 5);
$maxFileSize = $maxFileSizeMb * 1024 * 1024;

// Check image count limit
$stmt = $db->prepare("SELECT COUNT(*) as count, SUM(size_bytes) as total_size FROM images WHERE note_id = ?");
$stmt->execute([$note['id']]);
$stats = $stmt->fetch();

if ($stats['count'] >= $maxImageCount) {
    jsonResponse(false, "Chỉ được phép tối đa {$maxImageCount} ảnh cho mỗi ghi chú.");
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(false, 'Lỗi upload ảnh.');
}

$file = $_FILES['image'];
$fileSize = $file['size'];

if ($fileSize > $maxFileSize) {
    jsonResponse(false, "Ảnh vượt quá dung lượng cho phép ({$maxFileSizeMb}MB).");
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
if (!in_array($mime, $allowedMimes)) {
    jsonResponse(false, 'Định dạng ảnh không hợp lệ.');
}

// Create uploads directory if not exists
$uploadDir = __DIR__ . '/../uploads/' . date('Y/m/');
if (!file_exists($uploadDir)) {
    if (!@mkdir($uploadDir, 0755, true)) {
        jsonResponse(false, 'Không thể tạo thư mục lưu trữ ảnh. Hãy kiểm tra CHMOD (755) của thư mục uploads.');
    }
}

$mimeToExt = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp'
];
$ext = $mimeToExt[$mime] ?? 'jpg';

$filename = uniqid('img_') . '.' . $ext;
$targetPath = $uploadDir . $filename;
$publicPath = 'uploads/' . date('Y/m/') . $filename;

if (move_uploaded_file($file['tmp_name'], $targetPath)) {
    $stmt = $db->prepare("INSERT INTO images (note_id, file_path, size_bytes) VALUES (?, ?, ?)");
    $stmt->execute([$note['id'], $publicPath, $fileSize]);
    
    jsonResponse(true, 'Upload thành công', [
        'url' => $publicPath,
        'id' => $db->lastInsertId()
    ]);
} else {
    $err = error_get_last();
    jsonResponse(false, 'Không thể lưu ảnh trên máy chủ. Lỗi hệ thống: ' . ($err['message'] ?? 'Thư mục không cho phép ghi.'));
}
?>
