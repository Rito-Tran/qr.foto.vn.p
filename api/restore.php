<?php
// d:\Code\note.foto\api\restore.php
require_once __DIR__ . '/../config/session.php';
set_time_limit(0);
ini_set('memory_limit', '512M');

require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

// 1. Authentication Check
$isAdmin = (isset($_SESSION['user_id']) && getCurrentUserRole() === 'admin');
if (!$isAdmin) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Quyền truy cập bị từ chối. Chỉ Admin mới được thực hiện.']));
}

// 2. CSRF Verification
$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verifyCsrfToken($csrfToken)) {
    die(json_encode(['success' => false, 'message' => 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die(json_encode(['success' => false, 'message' => 'Phương thức yêu cầu không hợp lệ.']));
}

$zipPath = '';

// Check ZipArchive
if (!class_exists('ZipArchive')) {
    die(json_encode(['success' => false, 'message' => 'Lỗi máy chủ: Thiếu extension ZipArchive (Thường bị tắt trên localhost/XAMPP. Hãy vào php.ini bỏ dấu ; trước extension=zip).']));
}

// 3. Get ZIP Path
if (isset($_FILES['backup_file'])) {
    if ($_FILES['backup_file']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['backup_file']['error'] === UPLOAD_ERR_FORM_SIZE) {
        die(json_encode(['success' => false, 'message' => 'File quá lớn. Vui lòng tăng giới hạn upload_max_filesize và post_max_size trong php.ini của localhost.']));
    }
    if ($_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['backup_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            die(json_encode(['success' => false, 'message' => 'Vui lòng tải lên file định dạng ZIP (.zip).']));
        }
        $zipPath = $_FILES['backup_file']['tmp_name'];
    }
}

if (empty($zipPath) && isset($_POST['file_name'])) {
    $fileName = basename($_POST['file_name']);
    if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'zip') {
        die(json_encode(['success' => false, 'message' => 'File khôi phục không hợp lệ.']));
    }
    $zipPath = __DIR__ . '/../backups/' . $fileName;
    if (!file_exists($zipPath)) {
        die(json_encode(['success' => false, 'message' => 'File sao lưu không tồn tại trên hệ thống.']));
    }
}

if (empty($zipPath)) {
    die(json_encode(['success' => false, 'message' => 'Thiếu dữ liệu tệp khôi phục hoặc file vượt quá dung lượng upload (upload_max_filesize).']));
}

// 4. Open ZipArchive and restore
$zip = new ZipArchive();
if ($zip->open($zipPath) !== TRUE) {
    die(json_encode(['success' => false, 'message' => 'Không thể mở file nén ZIP. File có thể bị hỏng.']));
}

// Find database.sql inside ZIP
$sqlContent = '';
$hasSql = false;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $filename = $zip->getNameIndex($i);
    if (basename($filename) === 'database.sql') {
        $sqlContent = $zip->getFromIndex($i);
        $hasSql = true;
        break;
    }
}

if (!$hasSql) {
    $zip->close();
    die(json_encode(['success' => false, 'message' => 'Không tìm thấy file cơ sở dữ liệu `database.sql` bên trong file ZIP.']));
}

try {
    // A. Import Database
    $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
    
    // We execute the whole SQL contents
    $db->exec($sqlContent);
    
    $db->exec("SET FOREIGN_KEY_CHECKS = 1;");
} catch (Exception $e) {
    $zip->close();
    die(json_encode(['success' => false, 'message' => 'Lỗi khi khôi phục Cơ sở dữ liệu: ' . $e->getMessage()]));
}

// B. Restore Uploaded Images (only files in uploads/ folder)
$uploadsDir = __DIR__ . '/../uploads';
if (!file_exists($uploadsDir)) {
    @mkdir($uploadsDir, 0755, true);
}

// Create secure .htaccess inside uploads/ to completely disable PHP execution
$htaccessPath = __DIR__ . '/../uploads/.htaccess';
$htaccessContent = "<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|pl|py|jsp|asp|sh|cgi)$\">\n"
                 . "    Order Deny,Allow\n"
                 . "    Deny from all\n"
                 . "</FilesMatch>\n"
                 . "RemoveHandler .php\n"
                 . "RemoveType .php\n";
@file_put_contents($htaccessPath, $htaccessContent);

$restoreCount = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $entryName = $zip->getNameIndex($i);
    
    // Check if the entry is inside the uploads folder
    if (strpos(strtolower($entryName), 'uploads/') === 0 || strpos(strtolower($entryName), 'uploads\\') === 0) {
        // Skip directory entries themselves
        if (substr($entryName, -1) === '/' || substr($entryName, -1) === '\\') {
            continue;
        }
        
        // Whitelist safe image files only (Defense against RCE)
        $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (!in_array($ext, $allowedExts)) {
            continue; // Skip any unsafe files
        }
        
        $destPath = __DIR__ . '/../' . $entryName;
        $destDir = dirname($destPath);
        
        if (!file_exists($destDir)) {
            @mkdir($destDir, 0755, true);
        }
        
        // Extract the file
        $content = $zip->getFromIndex($i);
        if ($content !== false) {
            if (file_put_contents($destPath, $content) !== false) {
                $restoreCount++;
            }
        }
    }
}

$zip->close();

echo json_encode([
    'success' => true,
    'message' => 'Khôi phục thành công! Đã phục hồi Cơ sở dữ liệu và ' . $restoreCount . ' tệp ảnh an toàn.',
]);
?>
