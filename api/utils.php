<?php
// d:\Code\note.foto\api\utils.php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/oauth.php';

function generateRandomSlug($length = 5) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, $charactersLength - 1)];
    }
    return $randomString;
}

function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

function jsonResponse($success, $message, $data = null) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data]);
    exit;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getCurrentUserRole() {
    return $_SESSION['role'] ?? 'guest';
}

function getCurrentUsername() {
    if (!isset($_SESSION['username']) && isLoggedIn()) {
        $db = getDB();
        $stmt = $db->prepare("SELECT username FROM users WHERE id = ?");
        $stmt->execute([getCurrentUserId()]);
        $_SESSION['username'] = $stmt->fetchColumn() ?: 'User';
    }
    return $_SESSION['username'] ?? 'User';
}

// Function lấy expire time dựa trên rule
function calculateExpireTime($db, $userId = null, $hasPassword = false) {
    // Lấy config từ DB
    $stmt = $db->query("SELECT setting_key, setting_value FROM site_settings");
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    $guestDays = (int)($settings['guest_retention_days'] ?? 7);
    $guestPwdDays = (int)($settings['guest_retention_pwd_days'] ?? 7);
    $freeDays = (int)($settings['free_retention_days'] ?? 180); // 180 days = 6 months

    $now = new DateTime();

    if (!$userId) { // Guest
        if ($hasPassword) {
            $now->modify("+$guestPwdDays days");
        } else {
            $now->modify("+$guestDays days");
        }
    } else { // Logged in
        $role = getCurrentUserRole();
        if ($role === 'vip' || $role === 'admin') {
            return null; // Không giới hạn
        } else { // Free
            $now->modify("+$freeDays days");
        }
    }
    
    return $now->format('Y-m-d H:i:s');
}

function getSiteSettings($db) {
    $stmt = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'site_%' OR setting_key LIKE 'fov_%'");
    $settings = [
        'site_title' => 'QR.foto.vn - Ghi chú siêu tốc',
        'site_logo' => '',
        'site_favicon' => '',
        'site_font' => 'Inter',
        'site_footer' => '',
        'site_tagline' => 'tạo chia sẻ note/QR code siêu tốc',
        'site_editor_hint' => 'Hỗ trợ copy/paste tối đa 3 ảnh. Tự động lưu sau mỗi lần Enter.',
        'site_editor_placeholder' => 'Bắt đầu gõ nội dung hoặc paste hình ảnh vào đây...',
        'site_dashboard_hint' => 'Hệ thống tự động dọn dẹp ghi chú rác. Ghi chú có mật khẩu sẽ được lưu trữ an toàn.',
        'site_seo_header' => '',
        'site_seo_body' => ''
    ];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    return $settings;
}

function getUserLimits($db) {
    $stmt = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE '%_max_%'");
    $limits = [];
    while($row = $stmt->fetch()) {
        $limits[$row['setting_key']] = $row['setting_value'];
    }
    $role = getCurrentUserRole();
    $rolePrefix = ($role === 'admin' || $role === 'vip') ? 'vip' : (($role === 'free') ? 'free' : 'guest');
    return [
        'max_images' => (int)($limits["{$rolePrefix}_max_images"] ?? 3),
        'max_chars' => (int)($limits["{$rolePrefix}_max_chars"] ?? 50000),
        'max_size_mb' => (float)($limits["{$rolePrefix}_max_size_mb"] ?? 5)
    ];
}

function deleteNoteWithImages($db, $noteId, $userId = null) {
    if ($userId !== null) {
        $stmt = $db->prepare("SELECT id FROM notes WHERE id = ? AND user_id = ?");
        $stmt->execute([$noteId, $userId]);
        if (!$stmt->fetch()) return false;
    }
    
    $stmt = $db->prepare("SELECT file_path FROM images WHERE note_id = ?");
    $stmt->execute([$noteId]);
    $images = $stmt->fetchAll();
    
    foreach ($images as $img) {
        $filePath = __DIR__ . '/../' . ltrim($img['file_path'], '/');
        if (file_exists($filePath) && is_file($filePath)) {
            @unlink($filePath);
        }
    }
    
    $stmt = $db->prepare("DELETE FROM notes WHERE id = ?");
    $stmt->execute([$noteId]);
    return true;
}

/**
 * Chống SSRF: chỉ cho phép http/https trỏ tới IP công khai.
 * Chặn loopback, dải private (10/8, 172.16/12, 192.168/16) và reserved
 * (vd: 169.254.x.x metadata cloud, 127.x, ::1).
 */
function isPublicHttpUrl($url) {
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return false;
    if (!in_array(strtolower($parts['scheme']), ['http', 'https'])) return false;

    $host = $parts['host'];
    $ips = [];

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records) {
            foreach ($records as $r) {
                if (!empty($r['ip']))   $ips[] = $r['ip'];
                if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
            }
        }
        if (empty($ips)) {
            $resolved = gethostbyname($host);
            if ($resolved && $resolved !== $host) $ips[] = $resolved;
        }
    }

    if (empty($ips)) return false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function fetchUrlMeta($url) {
    $meta = ['title' => '', 'image' => ''];
    if (!filter_var($url, FILTER_VALIDATE_URL)) return $meta;

    // Tự xử lý redirect (FOLLOWLOCATION = false) để kiểm tra SSRF từng hop.
    $html = '';
    $current = $url;
    for ($i = 0; $i <= 3; $i++) {
        if (!isPublicHttpUrl($current)) return $meta; // chặn IP nội bộ / reserved

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $current);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_USERAGENT, 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'); // Giả dạng bot để lấy OG tags
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);

        if ($code >= 300 && $code < 400 && $redirectUrl) {
            $current = $redirectUrl; // kiểm tra lại ở vòng lặp kế tiếp
            continue;
        }
        $html = $body;
        break;
    }

    if ($html) {
        if (preg_match('/<meta[^>]*property=[\"|\']og:title[\"|\'][^>]*content=[\"|\'](.*?)[\"|\']/i', $html, $matches)) {
            $meta['title'] = html_entity_decode(trim($matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        } elseif (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
            $meta['title'] = html_entity_decode(trim($matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        if (preg_match('/<meta[^>]*property=[\"|\']og:image[\"|\'][^>]*content=[\"|\'](.*?)[\"|\']/i', $html, $matches)) {
            $meta['image'] = trim($matches[1]);
        } elseif (preg_match('/<meta[^>]*name=[\"|\']twitter:image[\"|\'][^>]*content=[\"|\'](.*?)[\"|\']/i', $html, $matches)) {
            $meta['image'] = trim($matches[1]);
        }
    }
    return $meta;
}
?>
