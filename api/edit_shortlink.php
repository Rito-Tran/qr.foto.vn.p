<?php
// d:\Code\qr.foto.vn\api\edit_shortlink.php
require_once '../config/session.php';
require_once '../config/database.php';
require_once 'utils.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Bạn chưa đăng nhập.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Yêu cầu không hợp lệ.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ.']);
    exit;
}

$linkId = (int)($input['link_id'] ?? 0);
$newSlug = trim($input['slug'] ?? '');
$newOriginalUrl = trim($input['original_url'] ?? '');
$seoTitle = trim($input['seo_title'] ?? '');
$seoImage = trim($input['seo_image'] ?? '');

if ($linkId <= 0 || empty($newSlug) || empty($newOriginalUrl)) {
    echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ thông tin.']);
    exit;
}

if (!filter_var($newOriginalUrl, FILTER_VALIDATE_URL)) {
    $newOriginalUrl = 'http://' . $newOriginalUrl;
    if (!filter_var($newOriginalUrl, FILTER_VALIDATE_URL)) {
        echo json_encode(['success' => false, 'message' => 'URL gốc không hợp lệ.']);
        exit;
    }
}

if (!preg_match('/^[a-zA-Z0-9\-_]+$/', $newSlug)) {
    echo json_encode(['success' => false, 'message' => 'Đường dẫn rút gọn chỉ được chứa chữ cái, số, gạch ngang và gạch dưới.']);
    exit;
}

$db = getDB();
$userId = getCurrentUserId();
$userRole = getCurrentUserRole();

// Check if link exists and belongs to user
$stmt = $db->prepare("SELECT * FROM short_links WHERE id = ? AND user_id = ?");
$stmt->execute([$linkId, $userId]);
$link = $stmt->fetch();

if (!$link) {
    echo json_encode(['success' => false, 'message' => 'Liên kết không tồn tại hoặc bạn không có quyền sửa.']);
    exit;
}

// Check if slug is changing
if ($newSlug !== $link['slug']) {
    // Check if new slug is unique
    $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?");
    $stmt1->execute([$newSlug]);
    $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ?");
    $stmt2->execute([$newSlug]);
    $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?");
    $stmt3->execute([$newSlug]);

    if ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Đường dẫn này đã tồn tại, vui lòng chọn tên khác.']);
        exit;
    }
}

// Auto fetch meta tags if not provided
if (empty($seoTitle) || empty($seoImage)) {
    $meta = fetchUrlMeta($newOriginalUrl);
    if (empty($seoTitle) && !empty($meta['title'])) {
        $seoTitle = $meta['title'] . ' - qr.foto.vn';
    }
    if (empty($seoImage) && !empty($meta['image'])) {
        $seoImage = $meta['image'];
        if (!filter_var($seoImage, FILTER_VALIDATE_URL) && strpos($seoImage, '/') === 0) {
            $parsedOriginal = parse_url($newOriginalUrl);
            $seoImage = ($parsedOriginal['scheme'] ?? 'http') . '://' . ($parsedOriginal['host'] ?? '') . $seoImage;
        }
    }
}

try {
    $stmt = $db->prepare("UPDATE short_links SET slug = ?, original_url = ?, seo_title = ?, seo_image = ? WHERE id = ?");
    $stmt->execute([$newSlug, $newOriginalUrl, $seoTitle, $seoImage, $linkId]);

    echo json_encode([
        'success' => true,
        'message' => 'Cập nhật liên kết rút gọn thành công!',
        'slug' => $newSlug,
        'original_url' => $newOriginalUrl
    ]);
} catch (PDOException $e) {
    error_log("Edit Shortlink Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu vào hệ thống.']);
}
?>
