<?php
// d:\Code\qr.foto.vn\api\shorten.php
require_once '../config/session.php';
require_once '../config/database.php';
require_once 'utils.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die(json_encode(['success' => false, 'message' => 'Invalid request method']));
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// CSRF Protection (Optional but recommended, similar to note saving)
if (!isset($input['csrf_token']) || !verifyCsrfToken($input['csrf_token'])) {
    die(json_encode(['success' => false, 'message' => 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.']));
}

$originalUrl = trim($input['original_url'] ?? '');
$customSlug = trim($input['slug'] ?? '');
$password = trim($input['password'] ?? '');
$expiresHours = intval($input['expires_hours'] ?? 0);
$seoTitle = trim($input['seo_title'] ?? '');
$seoImage = trim($input['seo_image'] ?? '');

if (empty($originalUrl)) {
    die(json_encode(['success' => false, 'message' => 'Vui lòng nhập URL gốc.']));
}

if (!filter_var($originalUrl, FILTER_VALIDATE_URL)) {
    // If missing http/https, try prepending it
    $originalUrl = 'http://' . $originalUrl;
    if (!filter_var($originalUrl, FILTER_VALIDATE_URL)) {
        die(json_encode(['success' => false, 'message' => 'URL không hợp lệ.']));
    }
}

$db = getDB();
$userId = $_SESSION['user_id'] ?? null;

// Validate slug
$slug = $customSlug;
if (empty($slug)) {
    // Generate unique slug
    do {
        $slug = generateRandomSlug(5);
        $isUnique = checkSlugUnique($db, $slug);
    } while (!$isUnique);
} else {
    // Check if custom slug is valid and unique
    if (!preg_match('/^[a-zA-Z0-9\-_]+$/', $slug)) {
        die(json_encode(['success' => false, 'message' => 'Đường dẫn rút gọn chỉ được chứa chữ cái, số, gạch ngang và gạch dưới.']));
    }
    if (!checkSlugUnique($db, $slug)) {
        die(json_encode(['success' => false, 'message' => 'Đường dẫn này đã tồn tại, vui lòng chọn tên khác.']));
    }
}

// Prepare expiration
$expiresAt = null;
if ($expiresHours > 0) {
    $expiresAt = date('Y-m-d H:i:s', time() + ($expiresHours * 3600));
}

// Hash password if provided
$hashedPassword = null;
if (!empty($password)) {
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
}

// Auto fetch meta tags if not provided
if (empty($seoTitle) || empty($seoImage)) {
    $meta = fetchUrlMeta($originalUrl);
    if (empty($seoTitle) && !empty($meta['title'])) {
        $seoTitle = $meta['title'] . ' - qr.foto.vn';
    }
    if (empty($seoImage) && !empty($meta['image'])) {
        // Resolve relative URLs if needed, but for simplicity just use as is
        $seoImage = $meta['image'];
        if (!filter_var($seoImage, FILTER_VALIDATE_URL) && strpos($seoImage, '/') === 0) {
            $parsedOriginal = parse_url($originalUrl);
            $seoImage = ($parsedOriginal['scheme'] ?? 'http') . '://' . ($parsedOriginal['host'] ?? '') . $seoImage;
        }
    }
}

try {
    $stmt = $db->prepare("INSERT INTO short_links (user_id, slug, original_url, password, expires_at, seo_title, seo_image) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $userId,
        $slug,
        $originalUrl,
        $hashedPassword,
        $expiresAt,
        $seoTitle,
        $seoImage
    ]);
    
    $fullUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]";
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');
    $shortUrl = $fullUrl . $basePath . '/' . $slug;

    echo json_encode([
        'success' => true,
        'message' => 'Rút gọn link thành công!',
        'slug' => $slug,
        'short_url' => $shortUrl,
        'original_url' => $originalUrl
    ]);
} catch (PDOException $e) {
    error_log("Shorten URL Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu vào hệ thống.']);
}

/**
 * Check if slug is unique across notes, pages, and short_links
 */
function checkSlugUnique($db, $slug) {
    // Check notes
    $stmt = $db->prepare("SELECT id FROM notes WHERE slug = ?");
    $stmt->execute([$slug]);
    if ($stmt->fetch()) return false;
    
    // Check pages
    $stmt = $db->prepare("SELECT id FROM pages WHERE slug = ?");
    $stmt->execute([$slug]);
    if ($stmt->fetch()) return false;

    // Check short_links
    $stmt = $db->prepare("SELECT id FROM short_links WHERE slug = ?");
    $stmt->execute([$slug]);
    if ($stmt->fetch()) return false;

    return true;
}
?>
