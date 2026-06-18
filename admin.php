<?php
// d:\Code\note.foto\admin.php
require_once 'config/session.php';
// Thiết lập header UTF-8 để chống lỗi font tiếng Việt trên cPanel
header('Content-Type: text/html; charset=utf-8');
require_once 'config/database.php';
require_once 'api/utils.php';

if (!isLoggedIn() || getCurrentUserRole() !== 'admin') {
    http_response_code(403);
    die("Access Denied");
}
$db = getDB();

// Update DB schema
try { $db->exec("ALTER TABLE site_settings MODIFY setting_value TEXT"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN user_id INT NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD CONSTRAINT fk_pages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN redirect_url VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN redirect_delay INT DEFAULT 0"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN page_footer TEXT NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN global_page_footer TEXT NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN global_page_header TEXT NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE short_links ADD COLUMN seo_title VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE short_links ADD COLUMN seo_image VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN seo_title VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE pages ADD COLUMN seo_image VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE notes ADD COLUMN seo_title VARCHAR(255) NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE notes ADD COLUMN seo_image VARCHAR(255) NULL"); } catch (Exception $e) {}

// Ensure site_footer setting exists
$db->exec("INSERT IGNORE INTO site_settings (setting_key, setting_value, description) VALUES ('site_footer', '<p style=\"color: var(--text-muted); font-size: 0.9rem; line-height: 1.6;\">© 2026 <strong>QR.foto.vn</strong> - Nền tảng ghi chú chia sẻ siêu tốc.<br><a href=\"#\" style=\"color: #888; text-decoration: none; margin: 0 10px;\">Về chúng tôi</a> | <a href=\"#\" style=\"color: #888; text-decoration: none; margin: 0 10px;\">Điều khoản</a> | <a href=\"#\" style=\"color: #888; text-decoration: none; margin: 0 10px;\">Bảo mật</a></p>', 'Nội dung Footer (Hỗ trợ mã HTML)')");

// Create pages table
$db->exec("CREATE TABLE IF NOT EXISTS `pages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `title` VARCHAR(255) NOT NULL,
    `content` LONGTEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$siteSettings = getSiteSettings($db);
$siteFont = $siteSettings['site_font'] ?: 'Inter';

$page = $_GET['page'] ?? 'dashboard';
// Xử lý thông báo
$msg = '';

// Tự động thêm các cấu hình (Settings) còn thiếu vào DB
$defaultSettings = [
    'guest_max_blocks' => ['3', 'Số khối (blocks) tối đa cho Khách (Guest)'],
    'free_max_blocks' => ['10', 'Số khối tối đa cho User Free'],
    'vip_max_blocks' => ['50', 'Số khối tối đa cho VIP'],
    'guest_max_images' => ['3', 'Số lượng ảnh tối đa cho Khách'],
    'free_max_images' => ['10', 'Số lượng ảnh tối đa cho User Free'],
    'vip_max_images' => ['50', 'Số lượng ảnh tối đa cho VIP'],
    'guest_retention_days' => ['7', 'Thời gian lưu trữ cho Guest (ngày)'],
    'guest_retention_pwd_hours' => ['168', 'Lưu trữ Guest có mật khẩu (giờ)'],
    'free_retention_months' => ['6', 'Thời gian lưu trữ Free (tháng)'],
    'site_logo' => ['', 'Link Logo website (Để trống sẽ hiển thị chữ)'],
    'site_tagline' => ['tạo chia sẻ note/QR code siêu tốc', 'Tagline hiển thị dưới Logo trên mobile/desktop'],
    'site_editor_hint' => ['Hỗ trợ copy/paste tối đa 3 ảnh. Tự động lưu sau mỗi lần Enter.', 'Ghi chú/Hướng dẫn dưới phần soạn thảo Note'],
    'site_editor_placeholder' => ['Bắt đầu gõ nội dung hoặc paste hình ảnh vào đây...', 'Gợi ý hiển thị bên trong vùng soạn thảo Note (Placeholder)'],
    'site_dashboard_hint' => ['Hệ thống tự động dọn dẹp ghi chú rác. Ghi chú có mật khẩu sẽ được lưu trữ an toàn.', 'Ghi chú/Hướng dẫn trong màn hình Dashboard'],
    'site_qr_notice' => ['Đăng ký để sử dụng các tính năng nâng cao như Mã QR động, tùy chỉnh và thiết lập Mã QR nâng cao.', 'Ghi chú hiển thị trên Form Customize QR Code'],
    'site_shortlink_notice' => ['Đăng ký để quản lý link rút gọn, theo dõi thống kê truy cập và chỉnh sửa thẻ meta mạng xã hội.', 'Ghi chú hiển thị trên Tab Rút gọn Link'],
    'site_seo_header' => ['', 'Mã chèn thẻ &lt;head&gt; (Google Analytics, Search Console, Schema...)'],
    'site_seo_body' => ['', 'Mã chèn sau thẻ &lt;body&gt; (Google Tag Manager noscript...)'],
    'site_seo_view_track' => ['1', 'Đếm lượt xem (Views) trên từng ghi chú (Khuyên TẮT khi có Sự kiện đông người quét QR để chống sập Server)'],
    'site_favicon' => ['', 'Link Favicon'],
    'site_font' => ['Inter', 'Google Font (Ví dụ: Roboto, Inter)'],
    'site_footer' => ['<p>© 2026 QR.foto.vn</p>', 'Nội dung Footer (Hỗ trợ HTML)'],
    'backup_frequency' => ['manual', 'Tần suất sao lưu (manual, daily, weekly, monthly)'],
    'backup_last_run' => ['0', 'Lần sao lưu cuối cùng'],
    'backup_cron_token' => [bin2hex(random_bytes(16)), 'Mã bảo mật Cron Job'],
    'backup_max_files' => ['3', 'Số lượng file sao lưu tối đa'],
    'fov_title' => ['Công cụ tính khoảng cách & góc nhìn (FOV) cho Photobooth', 'Tiêu đề hiển thị trên trang FOV Calculator'],
    'fov_footer' => ['', 'Nội dung hiển thị dưới cùng của FOV Calculator (Hỗ trợ mã HTML, ví dụ các lưu ý hay link)']
];
foreach ($defaultSettings as $key => $val) {
    $db->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value, description) VALUES (?, ?, ?)")
       ->execute([$key, $val[0], $val[1]]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    // CSRF Protection
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Phiên làm việc không hợp lệ. Vui lòng tải lại trang.";
        $action = ''; // Block all actions
    }
    if ($action === 'update_settings') {
        // Handle file uploads for settings
        $uploadErrors = [];
        foreach ($_FILES as $inputName => $fileInfo) {
            if (strpos($inputName, 'file_settings_') !== 0) continue;
            if ($fileInfo['error'] === UPLOAD_ERR_NO_FILE) continue; // không chọn file thì bỏ qua
            $settingKey = substr($inputName, strlen('file_settings_'));
            if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
                $uploadErrors[] = "$settingKey: lỗi tải lên (mã #{$fileInfo['error']}, có thể file quá lớn)";
                continue;
            }
            $uploadDir = __DIR__ . '/uploads/brand/';
            if (!file_exists($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }
            $ext = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico'];
            if (!in_array($ext, $allowed)) {
                $uploadErrors[] = "$settingKey: định dạng .$ext không được phép";
                continue;
            }
            $filename = $settingKey . '_' . time() . '.' . $ext;
            if (move_uploaded_file($fileInfo['tmp_name'], $uploadDir . $filename)) {
                $_POST['settings'][$settingKey] = 'uploads/brand/' . $filename;
            } else {
                $uploadErrors[] = "$settingKey: không ghi được file (kiểm tra quyền CHMOD thư mục uploads/brand)";
            }
        }

        $stmt = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
        foreach ($_POST['settings'] as $key => $value) {
            // Bỏ qua nếu vẫn là chuỗi placeholder do chưa upload xong (tránh lưu nhầm vào đường dẫn)
            if (is_string($value) && strpos($value, 'Đã chọn tệp:') === 0) {
                continue;
            }
            $stmt->execute([$value, $key]);
        }
        $msg = "Cập nhật cấu hình thành công!" . (!empty($uploadErrors) ? " ⚠️ Một số ảnh không tải lên được — " . implode('; ', $uploadErrors) : "");
        $siteSettings = getSiteSettings($db); // Refresh
    } elseif ($action === 'update_role') {
        $uid = (int)$_POST['user_id'];
        $role = $_POST['role'];
        $db->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$role, $uid]);
        $msg = "Cập nhật quyền thành công!";
    } elseif ($action === 'reset_user_password') {
        $uid = (int)$_POST['user_id'];
        $newPass = $_POST['new_password'];
        if (!empty($newPass)) {
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hashed, $uid]);
            $msg = "Đã đặt lại mật khẩu cho User ID $uid!";
        }
    } elseif ($action === 'reset_note_password') {
        $nid = (int)$_POST['note_id'];
        $newPass = $_POST['new_password'];
        if (empty($newPass)) {
            $db->prepare("UPDATE notes SET password = NULL WHERE id = ?")->execute([$nid]);
            $msg = "Đã gỡ mật khẩu cho Note ID $nid!";
        } else {
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $db->prepare("UPDATE notes SET password = ? WHERE id = ?")->execute([$hashed, $nid]);
            $msg = "Đã đặt lại mật khẩu cho Note ID $nid!";
        }
    } elseif ($action === 'create_page' || $action === 'update_page') {
        $pageId = $_POST['page_id'] ?? '';
        $pageSlug = preg_replace('/[^a-zA-Z0-9-\.]/', '', $_POST['slug']);
        $title = $_POST['title'] ?? '';
        $content = $_POST['content'] ?? '';
        $redirectUrl = !empty($_POST['redirect_url']) ? trim($_POST['redirect_url']) : null;
        $redirectDelay = (int)($_POST['redirect_delay'] ?? 0);
        $seoTitle = trim($_POST['seo_title'] ?? '');
        $seoImage = trim($_POST['seo_image'] ?? '');

        // Validate unique slug across all tables
        $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?"); $stmt1->execute([$pageSlug]);
        $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ? AND id != ?"); $stmt2->execute([$pageSlug, $pageId ?: -1]);
        $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?"); $stmt3->execute([$pageSlug]);
        
        if ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch()) {
            $msg = "⚠️ Lỗi: Đường dẫn (slug) '$pageSlug' đã tồn tại. Vui lòng chọn tên khác.";
        } else {
            if ($action === 'create_page') {
                $stmt = $db->prepare("INSERT INTO pages (slug, title, content, redirect_url, redirect_delay, seo_title, seo_image) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$pageSlug, $title, $content, $redirectUrl, $redirectDelay, $seoTitle, $seoImage]);
                $msg = "Đã tạo trang mới!";
            } else {
                $stmt = $db->prepare("UPDATE pages SET slug = ?, title = ?, content = ?, redirect_url = ?, redirect_delay = ?, seo_title = ?, seo_image = ? WHERE id = ?");
                $stmt->execute([$pageSlug, $title, $content, $redirectUrl, $redirectDelay, $seoTitle, $seoImage, $pageId]);
                $msg = "Đã cập nhật trang!";
            }
        }
        $page = 'pages';
    } elseif ($action === 'update_redirect_type') {
        $linkId = $_POST['link_id'] ?? '';
        $redirectType = $_POST['redirect_type'] ?? '301';
        $db->prepare("UPDATE short_links SET redirect_type = ? WHERE id = ?")->execute([$redirectType, $linkId]);
        $msg = "Đã cập nhật loại chuyển hướng!";
        $page = 'shortlinks';
    } elseif ($action === 'update_shortlink') {
        $linkId = $_POST['link_id'] ?? '';
        $newSlug = trim($_POST['slug'] ?? '');
        $newOriginalUrl = trim($_POST['original_url'] ?? '');
        $seoTitle = trim($_POST['seo_title'] ?? '');
        $seoImage = trim($_POST['seo_image'] ?? '');
        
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
        
        if ($linkId && $newSlug && $newOriginalUrl) {
            if (!filter_var($newOriginalUrl, FILTER_VALIDATE_URL)) {
                $newOriginalUrl = 'http://' . $newOriginalUrl;
            }
            if (preg_match('/^[a-zA-Z0-9\-_]+$/', $newSlug)) {
                $stmt = $db->prepare("SELECT slug FROM short_links WHERE id = ?");
                $stmt->execute([$linkId]);
                $link = $stmt->fetch();
                if ($link && $link['slug'] !== $newSlug) {
                    $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?"); $stmt1->execute([$newSlug]);
                    $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ?"); $stmt2->execute([$newSlug]);
                    $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?"); $stmt3->execute([$newSlug]);
                    if ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch()) {
                        $msg = "⚠️ Đường dẫn đã tồn tại!";
                    } else {
                        $db->prepare("UPDATE short_links SET slug = ?, original_url = ?, seo_title = ?, seo_image = ? WHERE id = ?")->execute([$newSlug, $newOriginalUrl, $seoTitle, $seoImage, $linkId]);
                        $msg = "✅ Đã cập nhật shortlink!";
                    }
                } else {
                    $db->prepare("UPDATE short_links SET original_url = ?, seo_title = ?, seo_image = ? WHERE id = ?")->execute([$newOriginalUrl, $seoTitle, $seoImage, $linkId]);
                    $msg = "✅ Đã cập nhật shortlink!";
                }
            } else {
                $msg = "⚠️ Slug không hợp lệ!";
            }
        }
        $page = 'shortlinks';
    }
}

if (isset($_GET['delete_note'])) {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $delId = (int)$_GET['delete_note'];
        deleteNoteWithImages($db, $delId);
        $msg = "Đã xóa ghi chú!";
    }
    $page = 'notes';
}

if (isset($_GET['delete_page'])) {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $delId = (int)$_GET['delete_page'];
        $db->prepare("DELETE FROM pages WHERE id = ?")->execute([$delId]);
        $msg = "Đã xóa trang!";
    }
    $page = 'pages';
}

if (isset($_GET['delete_shortlink'])) {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $delId = (int)$_GET['delete_shortlink'];
        $db->prepare("DELETE FROM short_links WHERE id = ?")->execute([$delId]);
        $msg = "Đã xóa Link Rút gọn!";
    }
    $page = 'shortlinks';
}

if (isset($_GET['delete_qrcode'])) {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $delId = (int)$_GET['delete_qrcode'];
        $db->prepare("DELETE FROM qr_codes WHERE id = ?")->execute([$delId]);
        $msg = "Đã xóa QR Code!";
    }
    $page = 'qrcodes';
}

if (isset($_GET['action']) && $_GET['action'] === 'run_cleanup') {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $stmt = $db->query("SELECT id FROM notes WHERE expires_at IS NOT NULL AND expires_at < NOW()");
        $expiredNotes = $stmt->fetchAll();
        foreach ($expiredNotes as $n) {
            deleteNoteWithImages($db, $n['id']);
        }
        $msg = "Đã dọn dẹp " . count($expiredNotes) . " ghi chú quá hạn.";
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'run_image_cleanup') {
    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
    } else {
        $stmt = $db->query("SELECT i.id, i.file_path, i.note_id, n.id as n_id FROM images i LEFT JOIN notes n ON i.note_id = n.id");
        $images = $stmt->fetchAll();
        $deletedCount = 0;
        
        foreach ($images as $img) {
            // Chỉ coi là ảnh rác (Orphaned) khi note chứa nó đã bị xóa hoàn toàn khỏi DB
            if ($img['n_id'] === null) {
                $filePath = __DIR__ . '/' . $img['file_path'];
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
                $db->prepare("DELETE FROM images WHERE id = ?")->execute([$img['id']]);
                $deletedCount++;
            }
        }
        $msg = "Đã dọn dẹp " . $deletedCount . " ảnh rác (Orphaned Images).";
    }
}
?>
<!DOCTYPE html>
<html lang="vi" data-theme="<?= htmlspecialchars($_COOKIE['theme'] ?? 'dark') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - <?= htmlspecialchars($siteSettings['site_title'] ?? '') ?></title>
    <?php if($siteSettings['site_favicon']): ?>
    <link rel="icon" href="<?= htmlspecialchars($siteSettings['site_favicon'] ?? '') ?>">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=<?= urlencode($siteFont) ?>:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime('assets/css/style.css') ?>">
    <style>
        body { font-family: '<?= htmlspecialchars($siteFont) ?>', sans-serif !important; display: flex; flex-direction: column; padding: 0; min-height: 100vh; }
        .admin-layout { display: flex; flex: 1; }
        .sidebar { width: 250px; background: var(--glass-bg); border-right: 1px solid var(--glass-border); padding: 20px; display: flex; flex-direction: column; gap: 10px; }
        .sidebar a { display: block; padding: 10px 15px; text-decoration: none; color: var(--text-main); border-radius: 8px; font-weight: 500; transition: background 0.2s; }
        .sidebar a:hover, .sidebar a.active { background: rgba(0,0,0,0.05); }
        [data-theme="dark"] .sidebar a:hover, [data-theme="dark"] .sidebar a.active { background: rgba(255,255,255,0.05); }
        .main-content { flex: 1; padding: 30px; overflow-y: auto; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 600; color: var(--text-main); }
        .form-group input, .form-group select { width: 100%; max-width: 500px; padding: 10px; border-radius: 6px; border: 1px solid var(--border-strong); font-family: inherit; }
        [data-theme="dark"] .form-group input, [data-theme="dark"] .form-group select { background: #282a2c; color: #e3e3e3; border: 1px solid #444; }
        .table { width: 100%; border-collapse: collapse; margin-top: 15px; background: var(--surface); border-radius: 8px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table th, .table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid var(--border); color: var(--text-muted); }
        .table th { background: var(--surface-2); color: var(--text-main); }
        [data-theme="dark"] .table { background: #1e1f20; }
        [data-theme="dark"] .table th { background: #282a2c; color: #e3e3e3; border-bottom: 1px solid #333; }
        [data-theme="dark"] .table td { border-bottom: 1px solid #333; color: #e3e3e3; }
        .card-stats { display: flex; gap: 20px; margin-bottom: 30px; }
        .card { flex: 1; background: var(--surface); padding: 20px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        [data-theme="dark"] .card { background: #1e1f20; box-shadow: none; border: 1px solid #333; }
        .card h3 { margin-bottom: 10px; color: var(--text-muted); font-size: 1rem; }
        [data-theme="dark"] .card h3 { color: #9aa0a6; }
        .card p { font-size: 2rem; font-weight: 600; color: var(--text-main); }
        [data-theme="dark"] .card p { color: #e3e3e3; }
        @media (max-width: 768px) { .admin-layout { flex-direction: column; } .sidebar { width: 100%; border-right: none; border-bottom: 1px solid var(--glass-border); } }
    </style>
</head>
<body>
    <header class="glass-header" style="border-radius: 0; box-shadow: none; border-bottom: 1px solid var(--glass-border);">
        <?php if($siteSettings['site_logo']): ?>
            <div class="logo"><img src="<?= htmlspecialchars($siteSettings['site_logo'] ?? '') ?>" alt="Logo" style="max-height: 40px; display: block;"></div>
        <?php else: ?>
            <div class="logo">QR<span>.foto.vn</span></div>
        <?php endif; ?>
        <div class="actions">
            <button type="button" id="themeToggleBtn" class="btn btn-ghost" title="Giao diện Sáng/Tối" style="font-size: 1.2rem; padding: 4px 8px;">🌓</button>
            <span class="btn btn-ghost" style="cursor:default; padding: 8px 4px; font-weight:bold; color:var(--primary);">👤 <?= htmlspecialchars(mb_substr(getCurrentUsername(), 0, 5)) ?></span>
            <a href="index.php" class="btn btn-outline">Về Trang chủ</a>
            <a href="api/auth.php?action=logout" class="btn btn-ghost text-red">Thoát</a>
        </div>
    </header>

    <div class="admin-layout">
        <aside class="sidebar">
            <a href="?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>">📊 Dashboard</a>
            <a href="?page=users" class="<?= $page === 'users' ? 'active' : '' ?>">👥 Quản lý User</a>
            <a href="?page=notes" class="<?= $page === 'notes' ? 'active' : '' ?>">📝 Quản lý Note</a>
            <a href="?page=pages" class="<?= $page === 'pages' ? 'active' : '' ?>">📄 Quản lý Page</a>
            <a href="?page=shortlinks" class="<?= $page === 'shortlinks' ? 'active' : '' ?>">🔗 Quản lý Short Links</a>
            <a href="?page=qrcodes" class="<?= $page === 'qrcodes' ? 'active' : '' ?>">🔳 Quản lý QR Code</a>
            <a href="?page=limits" class="<?= $page === 'limits' ? 'active' : '' ?>">⚙️ Giới hạn (Limits)</a>
            <a href="?page=branding" class="<?= $page === 'branding' ? 'active' : '' ?>">🎨 Giao diện (Branding)</a>
            <a href="?page=seo" class="<?= $page === 'seo' ? 'active' : '' ?>">📈 Cấu hình SEO</a>
            <a href="?page=backup" class="<?= $page === 'backup' ? 'active' : '' ?>">💾 Sao lưu (Backup)</a>
            <a href="?page=fov" class="<?= $page === 'fov' ? 'active' : '' ?>">📐 Cấu hình FOV</a>
        </aside>

        <main class="main-content glass-panel" style="margin: 20px; border-radius: 12px;">
            <?php if($msg) echo "<div style='padding: 15px; background: #d4edda; color: #155724; border-radius: 6px; margin-bottom: 20px;'>$msg</div>"; ?>

            <?php if($page === 'dashboard'): 
                $totalNotes = $db->query("SELECT COUNT(*) FROM notes")->fetchColumn();
                $guestNotes = $db->query("SELECT COUNT(*) FROM notes WHERE user_id IS NULL")->fetchColumn();
                $totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
                $totalImages = $db->query("SELECT COUNT(*) FROM images")->fetchColumn();
                
                $textSize = $db->query("SELECT SUM(LENGTH(COALESCE(content, ''))) FROM notes")->fetchColumn();
                $imagesSize = $db->query("SELECT SUM(size_bytes) FROM images")->fetchColumn();
                
                $totalSize = (int)$textSize + (int)$imagesSize;
                $sizeFormatted = $totalSize > 1048576 ? round($totalSize / 1048576, 2) . ' MB' : round($totalSize / 1024, 2) . ' KB';
            ?>
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <h2 style="margin: 0;">Tổng quan hệ thống</h2>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px; margin-bottom: 30px;">
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid var(--primary);">
                        <h3 style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Tổng số Ghi chú</h3>
                        <p style="margin: 10px 0 0 0; font-size: 2.2rem; font-weight: 700; color: var(--text-main);"><?= number_format($totalNotes) ?></p>
                    </div>
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid #ff9800;">
                        <h3 style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Note Khách (Vãng lai)</h3>
                        <p style="margin: 10px 0 0 0; font-size: 2.2rem; font-weight: 700; color: var(--text-main);"><?= number_format($guestNotes) ?></p>
                    </div>
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid #4caf50;">
                        <h3 style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Tổng Người dùng</h3>
                        <p style="margin: 10px 0 0 0; font-size: 2.2rem; font-weight: 700; color: var(--text-main);"><?= number_format($totalUsers) ?></p>
                    </div>
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid #9c27b0;">
                        <h3 style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Tổng số Ảnh</h3>
                        <p style="margin: 10px 0 0 0; font-size: 2.2rem; font-weight: 700; color: var(--text-main);"><?= number_format($totalImages) ?></p>
                    </div>
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid #e91e63;">
                        <h3 style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Tổng Dung lượng Data</h3>
                        <p style="margin: 10px 0 0 0; font-size: 2.2rem; font-weight: 700; color: var(--text-main);"><?= $sizeFormatted ?></p>
                    </div>
                </div>

                <?php
                // Get Weekly Notes Data
                $weeklyNotes = $db->query("SELECT DATE_FORMAT(created_at, '%Y-W%v') as week, COUNT(*) as count FROM notes GROUP BY week ORDER BY week ASC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
                $weeklyLabels = [];
                $weeklyData = [];
                foreach($weeklyNotes as $wn) {
                    if (!$wn['week']) continue; // skip null
                    $weeklyLabels[] = $wn['week'];
                    $weeklyData[] = $wn['count'];
                }

                // Get User Roles Data
                $rolesCount = $db->query("SELECT role, COUNT(*) as count FROM users WHERE role IN ('free', 'vip') GROUP BY role")->fetchAll(PDO::FETCH_ASSOC);
                $freeCount = 0;
                $vipCount = 0;
                foreach($rolesCount as $rc) {
                    if($rc['role'] === 'free') $freeCount = $rc['count'];
                    if($rc['role'] === 'vip') $vipCount = $rc['count'];
                }
                ?>
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                        <h3 style="margin: 0 0 15px 0; color: var(--text-muted); font-size: 1rem;">Biểu đồ Ghi chú theo tuần</h3>
                        <div style="position: relative; height: 250px;">
                            <canvas id="notesChart"></canvas>
                        </div>
                    </div>
                    <div style="background: var(--surface); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                        <h3 style="margin: 0 0 15px 0; color: var(--text-muted); font-size: 1rem;">Tỉ lệ Người dùng</h3>
                        <div style="position: relative; height: 250px;">
                            <canvas id="usersChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        const ctxNotes = document.getElementById('notesChart').getContext('2d');
                        new Chart(ctxNotes, {
                            type: 'line',
                            data: {
                                labels: <?= json_encode($weeklyLabels) ?>,
                                datasets: [{
                                    label: 'Số lượng Ghi chú mới',
                                    data: <?= json_encode($weeklyData) ?>,
                                    borderColor: '#4e73df',
                                    backgroundColor: 'rgba(78, 115, 223, 0.1)',
                                    borderWidth: 2,
                                    fill: true,
                                    tension: 0.3
                                }]
                            },
                            options: { responsive: true, maintainAspectRatio: false }
                        });

                        const ctxUsers = document.getElementById('usersChart').getContext('2d');
                        new Chart(ctxUsers, {
                            type: 'doughnut',
                            data: {
                                labels: ['Thành viên Thường (Free)', 'Thành viên VIP'],
                                datasets: [{
                                    data: [<?= (int)$freeCount ?>, <?= (int)$vipCount ?>],
                                    backgroundColor: ['#36b9cc', '#f6c23e'],
                                    hoverBackgroundColor: ['#2c9faf', '#dda20a'],
                                    hoverBorderColor: "rgba(234, 236, 244, 1)",
                                }]
                            },
                            options: { responsive: true, maintainAspectRatio: false }
                        });
                    });
                </script>
                
                <h3 style="margin-bottom: 15px;">Công cụ bảo trì (Maintenance)</h3>
                <div style="display: flex; gap: 15px; flex-wrap: wrap; background: rgba(0,0,0,0.02); padding: 20px; border-radius: 12px; border: 1px dashed #ccc;">
                    <a href="?page=dashboard&action=run_cleanup&csrf_token=<?= generateCsrfToken() ?>" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;">
                        <span>🧹</span> Dọn dẹp Note quá hạn
                    </a>
                    <a href="?page=dashboard&action=run_image_cleanup&csrf_token=<?= generateCsrfToken() ?>" class="btn btn-outline" style="color: #d9534f; border-color: #d9534f; display: flex; align-items: center; gap: 8px;">
                        <span>🗑️</span> Dọn dẹp Ảnh rác (Orphaned)
                    </a>
                </div>

            <?php elseif($page === 'users'): 
                $filterRole = $_GET['role'] ?? 'all';
                $where = "";
                $params = [];
                if ($filterRole !== 'all') {
                    $where = "WHERE u.role = ?";
                    $params[] = $filterRole;
                }
                
                $sql = "SELECT u.*, 
                        (SELECT COUNT(*) FROM notes WHERE user_id = u.id) as total_notes,
                        (SELECT COALESCE(SUM(views), 0) FROM notes WHERE user_id = u.id) as total_views
                        FROM users u 
                        $where
                        ORDER BY u.id DESC";
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $users = $stmt->fetchAll();
            ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h2 style="margin: 0;">Quản lý Người dùng</h2>
                    <form method="GET" style="display: flex; gap: 10px; align-items: center;">
                        <input type="hidden" name="page" value="users">
                        <label style="font-weight: 600;">Lọc theo quyền:</label>
                        <select name="role" onchange="this.form.submit()" style="padding: 6px; border-radius: 6px; border: 1px solid var(--border-strong);">
                            <option value="all" <?= $filterRole === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            <option value="free" <?= $filterRole === 'free' ? 'selected' : '' ?>>Thành viên thường (Free)</option>
                            <option value="vip" <?= $filterRole === 'vip' ? 'selected' : '' ?>>Thành viên VIP</option>
                            <option value="admin" <?= $filterRole === 'admin' ? 'selected' : '' ?>>Quản trị viên (Admin)</option>
                        </select>
                    </form>
                </div>
                
                <table class="table">
                    <tr><th>ID</th><th>Username</th><th>Ngày đăng ký</th><th>Quyền (Role)</th><th>Số Ghi chú</th><th>Tổng Lượt xem (Views)</th><th>Hành động</th><th>Đặt lại Mật khẩu</th></tr>
                    <?php foreach($users as $u): ?>
                    <tr>
                        <td><?= $u['id'] ?></td>
                        <td><?= htmlspecialchars($u['username']) ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
                        <td>
                            <?php if($u['role']==='vip'): ?>
                                <span style="background: #fff3e0; color: #ff9800; padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem; border: 1px solid #ffcc80;">VIP</span>
                            <?php elseif($u['role']==='admin'): ?>
                                <span style="background: #ffebee; color: #f44336; padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem; border: 1px solid #ffcdd2;">ADMIN</span>
                            <?php else: ?>
                                <span style="background: #e3f2fd; color: #2196f3; padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem; border: 1px solid #bbdefb;">FREE</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-weight: bold;"><?= $u['total_notes'] ?></td>
                        <td style="font-weight: bold; color: #009688;"><?= number_format($u['total_views']) ?></td>
                        <td>
                            <?php if($u['role'] !== 'admin'): ?>
                            <form method="POST" style="display:inline-flex; gap: 5px;">
                                <input type="hidden" name="action" value="update_role">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <select name="role" style="padding: 4px; border-radius: 4px;">
                                    <option value="free" <?= $u['role']==='free' ? 'selected' : '' ?>>Free</option>
                                    <option value="vip" <?= $u['role']==='vip' ? 'selected' : '' ?>>VIP</option>
                                </select>
                                <button type="submit" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem;">Lưu</button>
                            </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" style="display:inline-flex; gap: 5px;">
                                <input type="hidden" name="action" value="reset_user_password">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <input type="text" name="new_password" placeholder="Mật khẩu mới" required style="width: 120px; padding: 4px; border-radius: 4px; border: 1px solid var(--border-strong);">
                                <button type="submit" class="btn btn-outline text-red" style="padding: 2px 8px; font-size: 0.8rem;" onclick="return confirm('Đặt lại mật khẩu cho user này?')">Đổi</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>

            <?php elseif($page === 'notes'): 
                // Xử lý Xóa hàng loạt
                if (isset($_POST['action']) && $_POST['action'] === 'bulk_delete_notes' && !empty($_POST['note_ids'])) {
                    $ids = array_map('intval', $_POST['note_ids']);
                    foreach ($ids as $id) {
                        deleteNoteWithImages($db, $id);
                    }
                    echo "<div style='padding: 15px; background: #d4edda; color: #155724; border-radius: 6px; margin-bottom: 20px;'>Đã xóa thành công " . count($ids) . " ghi chú.</div>";
                }

                $sort = $_GET['sort'] ?? 'newest';
                $orderBy = "n.id DESC";
                if ($sort === 'oldest') $orderBy = "n.id ASC";
                if ($sort === 'size_desc') $orderBy = "(LENGTH(COALESCE(n.content, '')) + (SELECT COALESCE(SUM(size_bytes), 0) FROM images WHERE note_id = n.id)) DESC";
                if ($sort === 'views_desc') $orderBy = "n.views DESC";

                $page_num = max(1, (int)($_GET['p'] ?? 1));
                $limit = 30;
                $offset = ($page_num - 1) * $limit;
                
                $totalNotesStr = $db->query("SELECT COUNT(*) FROM notes")->fetchColumn();
                $totalPages = max(1, ceil($totalNotesStr / $limit));
                
                $notes = $db->query("SELECT n.*, u.username, 
                    (SELECT COUNT(*) FROM images WHERE note_id = n.id) as img_c,
                    (SELECT COALESCE(SUM(size_bytes), 0) FROM images WHERE note_id = n.id) as img_size
                    FROM notes n 
                    LEFT JOIN users u ON n.user_id = u.id 
                    ORDER BY $orderBy LIMIT $limit OFFSET $offset")->fetchAll();
                ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h2 style="margin: 0;">Quản lý Ghi chú (Trang <?= $page_num ?>/<?= $totalPages ?>)</h2>
                    <form method="GET" style="display: flex; gap: 10px; align-items: center;">
                        <input type="hidden" name="page" value="notes">
                        <label style="font-weight: 600;">Sắp xếp theo:</label>
                        <select name="sort" onchange="this.form.submit()" style="padding: 6px; border-radius: 6px; border: 1px solid var(--border-strong);">
                            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Mới nhất</option>
                            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Cũ nhất</option>
                            <option value="size_desc" <?= $sort === 'size_desc' ? 'selected' : '' ?>>Dung lượng lớn nhất</option>
                            <option value="views_desc" <?= $sort === 'views_desc' ? 'selected' : '' ?>>Xem nhiều nhất</option>
                        </select>
                    </form>
                </div>
                
                <?php foreach($notes as $n): ?>
                <form id="form_pwd_<?= $n['id'] ?>" method="POST" style="display:none;">
                    <input type="hidden" name="action" value="reset_note_password">
                    <?= csrfField() ?>
                    <input type="hidden" name="note_id" value="<?= $n['id'] ?>">
                    <input type="hidden" name="new_password" id="hidden_pwd_<?= $n['id'] ?>">
                </form>
                <?php endforeach; ?>

                <form method="POST">
                    <input type="hidden" name="action" value="bulk_delete_notes">
                    <?= csrfField() ?>
                    <div style="margin-bottom: 15px;">
                        <button type="submit" class="btn btn-outline text-red" onclick="return confirm('Bạn chắc chắn muốn xóa các ghi chú đã chọn? Hành động này không thể hoàn tác!');">🗑 Xóa các Note đã chọn</button>
                    </div>
                    <table class="table">
                        <tr>
                            <th style="width: 40px; text-align: center;"><input type="checkbox" id="checkAllNotes"></th>
                            <th>Slug</th><th>Người tạo</th><th>Ngày tạo</th><th>Ảnh</th><th>Dung lượng</th><th>Views</th><th>Đổi/Gỡ MK</th><th>Xóa</th>
                        </tr>
                        <?php foreach($notes as $n): 
                            $totalSize = $n['img_size'] + strlen((string)$n['content']);
                            $sizeFormatted = $totalSize > 1048576 ? round($totalSize / 1048576, 2) . ' MB' : round($totalSize / 1024, 2) . ' KB';
                        ?>
                        <tr>
                            <td style="text-align: center;"><input type="checkbox" name="note_ids[]" value="<?= $n['id'] ?>" class="note-checkbox"></td>
                            <td><a href="/<?= htmlspecialchars($n['slug']) ?>" target="_blank">/<?= htmlspecialchars($n['slug']) ?></a></td>
                            <td><?= $n['username'] ? htmlspecialchars($n['username']) : 'Khách' ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></td>
                            <td><?= $n['img_c'] ?></td>
                            <td><span style="font-size: 0.85rem; font-family: monospace; background: #eee; padding: 2px 6px; border-radius: 4px;"><?= $sizeFormatted ?></span></td>
                            <td><?= $n['views'] ?></td>
                            <td>
                                <div style="display:inline-flex; gap: 5px;">
                                    <input type="text" placeholder="<?= $n['password'] ? '(Đang khóa)' : 'Khóa Note' ?>" style="width: 100px; padding: 4px; border-radius: 4px; border: 1px solid var(--border-strong); font-size: 0.8rem;" onchange="document.getElementById('hidden_pwd_<?= $n['id'] ?>').value = this.value;">
                                    <button type="submit" form="form_pwd_<?= $n['id'] ?>" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem;" onclick="return confirm('Thay đổi bảo mật của note này?')">Lưu</button>
                                </div>
                            </td>
                            <td><a href="?page=notes&delete_note=<?= $n['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" onclick="return confirm('Xóa?')" class="text-red">Xóa</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </form>

                <div class="pagination" style="margin-top: 20px; display: flex; gap: 5px; flex-wrap: wrap;">
                    <?php for($i=1; $i<=$totalPages; $i++): ?>
                        <a href="?page=notes&p=<?= $i ?>" class="btn <?= $i === $page_num ? 'btn-primary' : 'btn-outline' ?>" style="padding: 5px 10px;"><?= $i ?></a>
                    <?php endfor; ?>
                </div>

                <script>
                    document.getElementById('checkAllNotes').addEventListener('change', function(e) {
                        document.querySelectorAll('.note-checkbox').forEach(cb => cb.checked = e.target.checked);
                    });
                </script>

            <?php elseif($page === 'shortlinks'):
                $links = $db->query("SELECT s.*, u.username FROM short_links s LEFT JOIN users u ON s.user_id = u.id ORDER BY s.id DESC")->fetchAll();
            ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h2 style="margin: 0;">🔗 Quản lý Link Rút gọn</h2>
                </div>
                
                <table class="table">
                    <tr>
                        <th>ID</th><th>Slug</th><th>URL Gốc</th><th>Người tạo</th><th>Loại Redirect</th><th>Views</th><th>Ngày tạo</th><th>Hành động</th>
                    </tr>
                    <?php foreach($links as $l): ?>
                    <tr>
                        <td><?= $l['id'] ?></td>
                        <td><a href="/<?= htmlspecialchars($l['slug']) ?>" target="_blank">/<?= htmlspecialchars($l['slug']) ?></a></td>
                        <td style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars($l['original_url']) ?>"><a href="<?= htmlspecialchars($l['original_url']) ?>" target="_blank"><?= htmlspecialchars($l['original_url']) ?></a></td>
                        <td><?= $l['username'] ? htmlspecialchars($l['username']) : 'Khách' ?></td>
                        <td>
                            <form method="POST" style="display:inline-flex; gap: 5px;">
                                <input type="hidden" name="action" value="update_redirect_type">
                                <?= csrfField() ?>
                                <input type="hidden" name="link_id" value="<?= $l['id'] ?>">
                                <select name="redirect_type" style="padding: 4px; border-radius: 4px;">
                                    <option value="301" <?= ($l['redirect_type'] ?? '301') == '301' ? 'selected' : '' ?>>301 (Permanent)</option>
                                    <option value="302" <?= ($l['redirect_type'] ?? '301') == '302' ? 'selected' : '' ?>>302 (Temporary)</option>
                                    <option value="307" <?= ($l['redirect_type'] ?? '301') == '307' ? 'selected' : '' ?>>307 (Temporary)</option>
                                </select>
                                <button type="submit" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem;">Lưu</button>
                            </form>
                        </td>
                        <td><?= $l['views'] ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($l['created_at'])) ?></td>
                        <td>
                            <button type="button" class="btn btn-ghost" style="padding: 2px 8px; font-size: 0.8rem;" onclick="openEditShortLinkModal(<?= $l['id'] ?>, '<?= htmlspecialchars($l['slug'], ENT_QUOTES) ?>', '<?= htmlspecialchars($l['original_url'], ENT_QUOTES) ?>', '<?= htmlspecialchars($l['seo_title'] ?? '', ENT_QUOTES) ?>', '<?= htmlspecialchars($l['seo_image'] ?? '', ENT_QUOTES) ?>')">Sửa</button>
                            <a href="?page=shortlinks&delete_shortlink=<?= $l['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" onclick="return confirm('Xóa link này?')" class="text-red">Xóa</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <!-- Edit Shortlink Modal for Admin -->
                <div id="editShortlinkModalAdmin" class="modal hidden">
                    <div class="modal-content glass-panel" style="max-width: 450px;">
                        <span class="close" onclick="document.getElementById('editShortlinkModalAdmin').classList.add('hidden')">&times;</span>
                        <h3>Sửa Link Rút gọn</h3>
                        <form method="POST" style="margin-top: 15px;">
                            <input type="hidden" name="action" value="update_shortlink">
                            <?= csrfField() ?>
                            <input type="hidden" id="editShortlinkIdAdmin" name="link_id">
                            
                            <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Đường dẫn (Slug):</label>
                            <div style="display:flex; align-items:center; gap:5px; margin-bottom:12px;">
                                <span style="font-size:0.9rem; color:var(--text-muted);">/</span>
                                <input type="text" id="editShortlinkSlugAdmin" name="slug" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-strong);" required>
                            </div>
                            
                            <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">URL Gốc (Đích):</label>
                            <input type="url" id="editShortlinkOriginalAdmin" name="original_url" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-strong); margin-bottom:12px;" required>
                            
                            <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px; color:var(--text-muted);">Tiêu đề SEO:</label>
                            <input type="text" id="editShortlinkSeoTitleAdmin" name="seo_title" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-strong); margin-bottom:12px;" placeholder="Tùy chọn">
                            
                            <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px; color:var(--text-muted);">Ảnh Banner SEO:</label>
                            <input type="url" id="editShortlinkSeoImageAdmin" name="seo_image" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-strong); margin-bottom:15px;" placeholder="Tùy chọn">
                            
                            <button type="submit" class="btn btn-primary w-100">Lưu thay đổi</button>
                        </form>
                    </div>
                </div>
                <script>
                    function openEditShortLinkModal(id, slug, originalUrl, seoTitle = '', seoImage = '') {
                        document.getElementById('editShortlinkIdAdmin').value = id;
                        document.getElementById('editShortlinkSlugAdmin').value = slug;
                        document.getElementById('editShortlinkOriginalAdmin').value = originalUrl;
                        document.getElementById('editShortlinkSeoTitleAdmin').value = seoTitle;
                        document.getElementById('editShortlinkSeoImageAdmin').value = seoImage;
                        document.getElementById('editShortlinkModalAdmin').classList.remove('hidden');
                    }
                    
                </script>

            <?php elseif($page === 'qrcodes'):
                $qrcodes = $db->query("SELECT q.*, u.username FROM qr_codes q LEFT JOIN users u ON q.user_id = u.id ORDER BY q.id DESC")->fetchAll();
            ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h2 style="margin: 0;">🔳 Quản lý QR Code</h2>
                </div>
                
                <table class="table">
                    <tr>
                        <th>ID</th><th>Dữ liệu</th><th>Loại</th><th>Người tạo</th><th>Ngày tạo</th><th>Hành động</th>
                    </tr>
                    <?php foreach($qrcodes as $q): ?>
                    <tr>
                        <td><?= $q['id'] ?></td>
                        <td style="max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars($q['qr_data']) ?>"><?= htmlspecialchars($q['qr_data']) ?></td>
                        <td><?= htmlspecialchars($q['qr_type']) ?></td>
                        <td><?= $q['username'] ? htmlspecialchars($q['username']) : 'Khách' ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($q['created_at'])) ?></td>
                        <td><a href="?page=qrcodes&delete_qrcode=<?= $q['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" onclick="return confirm('Xóa QR này?')" class="text-red">Xóa</a></td>
                    </tr>
                    <?php endforeach; ?>
                </table>

            <?php elseif($page === 'limits'): 
                // Migrate old settings to days
                $check1 = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'guest_retention_pwd_hours'")->fetch();
                if ($check1) {
                    $days = max(1, round((float)$check1['setting_value'] / 24));
                    $exists1 = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'guest_retention_pwd_days'")->fetch();
                    if (!$exists1) {
                        $db->prepare("INSERT INTO site_settings (setting_key, setting_value, description) VALUES ('guest_retention_pwd_days', ?, 'Thời gian lưu trữ cho Guest có mật khẩu (ngày)')")->execute([$days]);
                    }
                    $db->exec("DELETE FROM site_settings WHERE setting_key = 'guest_retention_pwd_hours'");
                }
                $check2 = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'free_retention_months'")->fetch();
                if ($check2) {
                    $days = max(1, (float)$check2['setting_value'] * 30);
                    $exists2 = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'free_retention_days'")->fetch();
                    if (!$exists2) {
                        $db->prepare("INSERT INTO site_settings (setting_key, setting_value, description) VALUES ('free_retention_days', ?, 'Thời gian lưu trữ cho user Free (ngày)')")->execute([$days]);
                    }
                    $db->exec("DELETE FROM site_settings WHERE setting_key = 'free_retention_months'");
                }

                // Group limits visually
                $stmt = $db->query("SELECT * FROM site_settings WHERE setting_key LIKE '%_max_%' OR setting_key LIKE '%retention%' ORDER BY setting_key ASC");
                $lims = $stmt->fetchAll();

                $limitLabels = [
                    'guest_retention_days' => 'Thời gian lưu trữ mặc định cho Khách (ngày)',
                    'guest_retention_pwd_days' => 'Thời gian lưu trữ cho Khách CÓ MẬT KHẨU (ngày)',
                    'free_retention_days' => 'Thời gian lưu trữ cho User Free (ngày)',
                    'guest_max_blocks' => 'Số khối (blocks) nội dung tối đa cho Khách',
                    'free_max_blocks' => 'Số khối nội dung tối đa cho User Free',
                    'vip_max_blocks' => 'Số khối nội dung tối đa cho VIP',
                    'guest_max_images' => 'Số lượng ảnh tối đa cho Khách',
                    'free_max_images' => 'Số lượng ảnh tối đa cho User Free',
                    'vip_max_images' => 'Số lượng ảnh tối đa cho VIP',
                    'free_max_size_mb' => 'Dung lượng mỗi ảnh tối đa cho User Free (MB)',
                    'guest_max_size_mb' => 'Dung lượng mỗi ảnh tối đa cho Khách (MB)',
                    'vip_max_size_mb' => 'Dung lượng mỗi ảnh tối đa cho VIP (MB)'
                ];
            ?>
                <h2>Cấu hình Giới hạn (Limits)</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <?= csrfField() ?>
                    <?php foreach($lims as $l): 
                        $key = $l['setting_key'];
                        $label = $limitLabels[$key] ?? $l['description'];
                    ?>
                    <div class="form-group">
                        <label><?= htmlspecialchars($label) ?> (<?= htmlspecialchars($key) ?>)</label>
                        <input type="number" step="0.1" name="settings[<?= htmlspecialchars($key) ?>]" value="<?= htmlspecialchars($l['setting_value'] ?? '') ?>">
                    </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                </form>

            <?php elseif($page === 'seo'): 
                $stmt = $db->query("SELECT * FROM site_settings WHERE setting_key LIKE 'site_seo_%'");
                $seo = $stmt->fetchAll();
            ?>
                <h2>Cấu hình SEO (Tracking & Custom Scripts)</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <?= csrfField() ?>
                    <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 20px;">Dán các mã nhúng theo dõi (Google Analytics, Search Console, Facebook Pixel...) hoặc các đoạn mã Schema tuỳ chỉnh vào các ô bên dưới. Chúng sẽ tự động được thêm vào trang chủ (index.php).</p>
                    
                    <?php foreach($seo as $s): ?>
                    <div class="form-group" style="margin-bottom: 25px;">
                        <label><?= htmlspecialchars($s['description'] ?? '') ?> (<?= $s['setting_key'] ?>)</label>
                        <?php if ($s['setting_key'] === 'site_seo_view_track'): ?>
                            <select name="settings[<?= $s['setting_key'] ?>]" style="width: 100%; max-width: 300px; padding: 12px; border-radius: 8px; border: 1px solid var(--border-strong); font-size: 1rem;">
                                <option value="1" <?= $s['setting_value'] == '1' ? 'selected' : '' ?>>✅ BẬT (Khuyên dùng cho Web thường)</option>
                                <option value="0" <?= $s['setting_value'] == '0' ? 'selected' : '' ?>>❌ TẮT (Chống sập Database khi chạy Sự kiện Fest)</option>
                            </select>
                        <?php else: ?>
                            <textarea name="settings[<?= $s['setting_key'] ?>]" rows="7" style="width: 100%; max-width: 800px; padding: 12px; border-radius: 8px; border: 1px solid var(--border-strong); font-family: monospace; font-size: 0.9rem; line-height: 1.4;"><?= htmlspecialchars($s['setting_value'] ?? '') ?></textarea>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>

                    <button type="submit" class="btn btn-primary" style="margin-top: 10px;">💾 Lưu cấu hình SEO</button>
                </form>

            <?php elseif($page === 'branding'): 
                $stmt = $db->query("SELECT * FROM site_settings WHERE setting_key LIKE 'site_%'");
                $brand = $stmt->fetchAll();
            ?>
                <h2>Tùy chỉnh Giao diện (Branding)</h2>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_settings">
                    <?= csrfField() ?>
                    <?php foreach($brand as $b): ?>
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;"><?= htmlspecialchars($b['description'] ?? '') ?> (<?= $b['setting_key'] ?>)</label>
                        <?php if(in_array($b['setting_key'], ['site_footer', 'site_editor_placeholder', 'site_editor_hint', 'site_dashboard_hint'])): ?>
                            <textarea name="settings[<?= $b['setting_key'] ?>]" rows="<?= $b['setting_key'] === 'site_footer' ? 5 : 3 ?>" style="width: 100%; max-width: 500px; padding: 10px; border-radius: 6px; border: 1px solid var(--border-strong); font-family: <?= $b['setting_key'] === 'site_footer' ? 'monospace' : 'inherit' ?>; resize: vertical;"><?= htmlspecialchars($b['setting_value'] ?? '') ?></textarea>
                        <?php elseif(in_array($b['setting_key'], ['site_logo', 'site_favicon'])):
                            $curVal = $b['setting_value'] ?? '';
                            $key = $b['setting_key'];
                        ?>
                            <div style="max-width: 500px;">
                                <?php if(!empty($curVal)): ?>
                                <div style="margin-bottom:8px; display:flex; align-items:center; gap:10px;">
                                    <img src="<?= htmlspecialchars($curVal) ?>" alt="preview" style="height:44px; max-width:160px; object-fit:contain; background:var(--surface-2); border:1px solid var(--border); border-radius:8px; padding:4px;">
                                    <span style="font-size:0.8rem; color:var(--text-muted); word-break:break-all;"><?= htmlspecialchars($curVal) ?></span>
                                </div>
                                <?php endif; ?>
                                <div style="display:flex; gap:10px;">
                                    <input type="text" name="settings[<?= $key ?>]" id="input_<?= $key ?>" value="<?= htmlspecialchars($curVal) ?>" style="flex:1; padding: 10px; border-radius: 6px; border: 1px solid var(--border-strong);" placeholder="Nhập link hoặc tải lên...">
                                    <input type="file" name="file_settings_<?= $key ?>" accept="image/*" style="display:none;" id="file_<?= $key ?>" onchange="if(this.files[0]) document.getElementById('fname_<?= $key ?>').textContent = '📎 ' + this.files[0].name + ' (bấm Lưu để tải lên)';">
                                    <button type="button" class="btn btn-outline" style="white-space:nowrap; padding: 10px;" onclick="document.getElementById('file_<?= $key ?>').click()">Upload File</button>
                                </div>
                                <span id="fname_<?= $key ?>" style="font-size:0.8rem; color:var(--primary); display:block; margin-top:6px;"></span>
                                <?php
                                    $brandDir = __DIR__ . '/uploads/brand/';
                                    $brandFiles = is_dir($brandDir) ? array_values(array_filter(scandir($brandDir), fn($f) => preg_match('/\.(png|jpe?g|gif|svg|webp|ico)$/i', $f))) : [];
                                    if($brandFiles):
                                ?>
                                <div style="margin-top:10px;">
                                    <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:6px;">Chọn lại ảnh đã upload:</div>
                                    <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                        <?php foreach(array_reverse($brandFiles) as $bf): $bp = 'uploads/brand/' . $bf; ?>
                                        <img src="<?= htmlspecialchars($bp) ?>" title="<?= htmlspecialchars($bf) ?>" onclick="document.getElementById('input_<?= $key ?>').value='<?= htmlspecialchars($bp, ENT_QUOTES) ?>'; document.getElementById('fname_<?= $key ?>').textContent='✓ Đã chọn: <?= htmlspecialchars($bf, ENT_QUOTES) ?>';" style="height:40px; width:40px; object-fit:contain; background:var(--surface-2); border:1px solid var(--border); border-radius:6px; padding:3px; cursor:pointer;">
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <input type="text" name="settings[<?= $b['setting_key'] ?>]" value="<?= htmlspecialchars($b['setting_value'] ?? '') ?>" style="width: 100%; max-width: 500px; padding: 10px; border-radius: 6px; border: 1px solid var(--border-strong);" placeholder="Để trống nếu không dùng...">
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <div style="margin-top: 20px; font-size: 0.9rem; color: var(--text-muted);">
                        <p><b>Gợi ý Google Font:</b> Nhập "Inter", "Roboto", "Open Sans", "Oswald", "Outfit"...</p>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top: 15px;">Lưu Giao diện</button>
                </form>

            <?php elseif($page === 'pages'): 
                $pagesList = $db->query("SELECT p.*, u.username as creator_name FROM pages p LEFT JOIN users u ON p.user_id = u.id ORDER BY p.created_at DESC")->fetchAll();
                $editPage = null;
                if(isset($_GET['edit'])) {
                    $stmt = $db->prepare("SELECT * FROM pages WHERE id = ?");
                    $stmt->execute([$_GET['edit']]);
                    $editPage = $stmt->fetch();
                }
                $isFormView = (isset($_GET['action']) && $_GET['action'] === 'create') || $editPage;
            ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h2 style="margin: 0;">Quản lý Trang tĩnh (Pages)</h2>
                </div>

                <div style="margin-bottom: 20px; display: flex; gap: 10px;">
                    <a href="?page=pages" class="btn <?= !$isFormView ? 'btn-primary' : 'btn-outline' ?>">📑 Danh sách Trang</a>
                    <a href="?page=pages&action=create" class="btn <?= $isFormView ? 'btn-primary' : 'btn-outline' ?>">➕ Tạo Trang Mới</a>
                </div>

                <?php if($isFormView): ?>
                <form method="POST" style="background: var(--surface-2); padding: 20px; border-radius: 8px; margin-bottom: 30px;">
                    <h3><?= $editPage ? 'Chỉnh sửa Trang' : 'Tạo Trang Mới' ?></h3>
                    <input type="hidden" name="action" value="<?= $editPage ? 'update_page' : 'create_page' ?>">
                    <?= csrfField() ?>
                    <?php if($editPage): ?><input type="hidden" name="page_id" value="<?= $editPage['id'] ?>"><?php endif; ?>
                    
                    <div class="form-group">
                        <label>Đường dẫn (Slug)</label>
                        <input type="text" name="slug" value="<?= htmlspecialchars($editPage['slug'] ?? '') ?>" placeholder="VD: bao-mat, dieu-khoan..." required>
                        <small style="color:var(--text-muted);">Sẽ hiển thị thành: <?= $_SERVER['HTTP_HOST'] ?? 'QR.foto.vn' ?>/slug-cua-ban</small>
                    </div>
                    <div class="form-group">
                        <label>Tiêu đề (Title)</label>
                        <input type="text" name="title" value="<?= htmlspecialchars($editPage['title'] ?? '') ?>" placeholder="Nhập tiêu đề trang..." required>
                    </div>
                    <div class="form-group">
                        <label>Tiêu đề SEO (Tùy chọn - Hiển thị khi chia sẻ MXH)</label>
                        <input type="text" name="seo_title" value="<?= htmlspecialchars($editPage['seo_title'] ?? '') ?>" placeholder="VD: Khám phá sản phẩm mới...">
                    </div>
                    <div class="form-group">
                        <label>Ảnh Banner SEO (Tùy chọn - Hiển thị khi chia sẻ MXH)</label>
                        <input type="url" name="seo_image" value="<?= htmlspecialchars($editPage['seo_image'] ?? '') ?>" placeholder="VD: https://domain.com/banner.jpg">
                        <div style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
                            <?php if($editPage): ?>
                            <button type="button" class="btn btn-outline" style="font-size: 0.85rem; padding: 4px 10px;" onclick="createQRForPage('<?= htmlspecialchars($editPage['slug']) ?>')">🔲 Tạo mã QR cho Trang này</button>
                            <button type="button" class="btn btn-outline" style="font-size: 0.85rem; padding: 4px 10px;" onclick="createShortLinkForPage('<?= htmlspecialchars($editPage['slug']) ?>')">🔗 Tạo Link Rút Gọn cho Trang này</button>
                            <?php else: ?>
                            <span style="font-size: 0.85rem; color: #888;">(Vui lòng "Tạo trang" trước khi tạo QR/Link rút gọn)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-group" style="display: flex; gap: 15px;">
                        <div style="flex: 1;">
                            <label>URL Chuyển hướng (Tùy chọn)</label>
                            <input type="url" name="redirect_url" value="<?= htmlspecialchars($editPage['redirect_url'] ?? '') ?>" placeholder="VD: https://google.com">
                        </div>
                        <div style="width: 150px;">
                            <label>Số giây trễ (giây)</label>
                            <input type="number" name="redirect_delay" value="<?= (int)($editPage['redirect_delay'] ?? 0) ?>" min="0">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Nội dung HTML</label>
                        <textarea id="pageContentEditor" name="content"><?= htmlspecialchars($editPage['content'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editPage ? 'Lưu thay đổi' : 'Tạo trang' ?></button>
                </form>
                <?php else: ?>
                <table class="table">
                    <tr><th>ID</th><th>Slug</th><th>Tiêu đề</th><th>Lượt xem</th><th>Người tạo</th><th>Ngày tạo</th><th>Hành động</th></tr>
                    <?php foreach($pagesList as $p): ?>
                    <tr>
                        <td><?= $p['id'] ?></td>
                        <td><a href="/<?= htmlspecialchars($p['slug']) ?>" target="_blank">/<?= htmlspecialchars($p['slug']) ?></a></td>
                        <td><?= htmlspecialchars($p['title']) ?></td>
                        <td><span class="badge">👁️ <?= number_format($p['views'] ?? 0) ?></span></td>
                        <td>
                            <?php if(!empty($p['creator_name'])): ?>
                                <span class="badge" style="background:#17a2b8; color:#fff; padding:3px 8px; border-radius:4px; font-size:0.8rem;">👤 <?= htmlspecialchars($p['creator_name']) ?></span>
                            <?php else: ?>
                                <span class="badge" style="background:#6c757d; color:#fff; padding:3px 8px; border-radius:4px; font-size:0.8rem;">⚙️ Admin</span>
                            <?php endif; ?>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></td>
                        <td>
                            <a href="?page=pages&edit=<?= $p['id'] ?>" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem;">Sửa</a>
                            <a href="?page=pages&delete_page=<?= $p['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" onclick="return confirm('Xóa trang này?')" class="text-red" style="margin-left: 10px;">Xóa</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
                <script>
                function createQRForPage(slug) {
                    const url = window.location.origin + '/' + slug;
                    fetch('api/create_qr.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ type: 'url', data: url, csrf_token: '<?= generateCsrfToken() ?>' })
                    }).then(r=>r.json()).then(data => {
                        if(data.success) {
                            alert('Tạo QR thành công! Hãy sang mục Quản lý QR Code để xem.');
                        } else alert('Lỗi: ' + data.message);
                    });
                }
                function createShortLinkForPage(slug) {
                    const url = window.location.origin + '/' + slug;
                    fetch('api/shorten.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ url: url, csrf_token: '<?= generateCsrfToken() ?>' })
                    }).then(r=>r.json()).then(data => {
                        if(data.success) {
                            alert('Tạo Link rút gọn thành công: /' + data.data.slug + '\nHãy sang mục Quản lý Short Links để xem.');
                        } else alert('Lỗi: ' + data.message);
                    });
                }
                </script>

            <?php elseif($page === 'backup'): 
                $bSettings = [];
                $stmt = $db->query("SELECT * FROM site_settings WHERE setting_key LIKE 'backup_%'");
                while($row = $stmt->fetch()) $bSettings[$row['setting_key']] = $row['setting_value'];
                
                // Handle download
                if (isset($_GET['download'])) {
                    $file = basename($_GET['download']);
                    $filepath = __DIR__ . '/backups/' . $file;
                    if (file_exists($filepath)) {
                        if (ob_get_level()) {
                            ob_end_clean();
                        }
                        header('Content-Description: File Transfer');
                        header('Content-Type: application/zip');
                        header('Content-Disposition: attachment; filename="'.$file.'"');
                        header('Expires: 0');
                        header('Cache-Control: must-revalidate');
                        header('Pragma: public');
                        header('Content-Length: ' . filesize($filepath));
                        flush();
                        readfile($filepath);
                        exit;
                    }
                }
                
                // Handle delete
                if (isset($_GET['delete'])) {
                    if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
                        $msg = "⚠️ Lỗi bảo mật: Yêu cầu không hợp lệ (CSRF). Vui lòng tải lại trang.";
                    } else {
                        $file = basename($_GET['delete']);
                        @unlink(__DIR__ . '/backups/' . $file);
                        // Redirect without the delete query parameter
                        echo "<script>window.location.href = 'admin.php?page=backup';</script>";
                        exit;
                    }
                }
            ?>
                <h2>Quản lý Sao lưu (Auto Backup)</h2>
                <div class="card" style="margin-bottom: 20px;">
                    <h3>Thiết lập Tự động</h3>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_settings">
                        <?= csrfField() ?>
                        <div class="form-group">
                            <label>Tần suất sao lưu (Cron)</label>
                            <select name="settings[backup_frequency]">
                                <option value="manual" <?= ($bSettings['backup_frequency']??'manual') === 'manual' ? 'selected' : '' ?>>Thủ công (Không tự động)</option>
                                <option value="daily" <?= ($bSettings['backup_frequency']??'') === 'daily' ? 'selected' : '' ?>>Hàng ngày</option>
                                <option value="weekly" <?= ($bSettings['backup_frequency']??'') === 'weekly' ? 'selected' : '' ?>>Hàng tuần</option>
                                <option value="monthly" <?= ($bSettings['backup_frequency']??'') === 'monthly' ? 'selected' : '' ?>>Hàng tháng</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Số lượng file tối đa lưu trữ (Max files)</label>
                            <input type="number" name="settings[backup_max_files]" value="<?= htmlspecialchars($bSettings['backup_max_files'] ?? 3) ?>" min="1" max="10">
                        </div>
                        <button type="submit" class="btn btn-primary">Lưu thiết lập</button>
                    </form>
                    
                    <div style="margin-top: 15px; padding: 15px; background: #e9ecef; border-radius: 6px;">
                        <p><b>Cron Job URL:</b> Nếu bạn chọn tự động (Hàng ngày/Tuần...), hãy dán lệnh này vào Cron Job của cPanel (Chạy 1 lần/ngày):</p>
                        <code style="display:block; padding: 10px; background: var(--surface); margin-top: 5px; word-break: break-all; border: 1px solid var(--border-strong);">
                            curl -s "<?= (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']==='on' ? 'https' : 'http') ?>://<?= $_SERVER['HTTP_HOST'] ?>/api/backup.php?token=<?= htmlspecialchars($bSettings['backup_cron_token'] ?? '') ?>"
                        </code>
                        <p style="margin-top: 10px; font-size: 0.9rem; color: var(--text-muted);">Lần sao lưu cuối: <?= !empty($bSettings['backup_last_run']) ? date('d/m/Y H:i:s', $bSettings['backup_last_run']) : 'Chưa từng chạy' ?></p>
                    </div>
                </div>

                <div class="card" style="margin-bottom: 20px; border-left: 5px solid var(--primary);">
                    <h3>Khôi phục dữ liệu từ máy tính (.zip)</h3>
                    <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 10px;">
                        ⚠️ <b>LƯU Ý QUAN TRỌNG:</b> Quá trình này sẽ thay thế toàn bộ Cơ sở dữ liệu hiện tại (bao gồm cấu hình cài đặt, ghi chú, người dùng, trang tĩnh) và giải nén phục hồi các file ảnh trong thư mục <code>uploads/</code>. Để đảm bảo an toàn, các file mã nguồn PHP sẽ được giữ nguyên.
                    </p>
                    <form id="uploadRestoreForm" method="POST" enctype="multipart/form-data" onsubmit="return handleUploadRestore(event)">
                        <?= csrfField() ?>
                        <div class="form-group" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                            <input type="file" name="backup_file" accept=".zip" required style="padding: 6px; border: 1px dashed #ccc; border-radius: 4px;">
                            <button type="submit" class="btn btn-primary" id="btnUploadRestore">📤 Khôi phục từ File (.zip)</button>
                        </div>
                        <div id="uploadRestoreStatus" style="color: #0056b3; font-weight: bold; font-size: 0.9rem; margin-top: 5px;"></div>
                    </form>
                </div>

                <div style="display: flex; align-items: center; margin-bottom: 15px;">
                    <h3 style="margin: 0; margin-right: 15px;">Danh sách các bản sao lưu</h3>
                    <button onclick="triggerBackup()" class="btn btn-primary" id="btnBackupNow">🚀 Sao lưu ngay bây giờ</button>
                    <span id="backupStatus" style="margin-left: 10px; color: green; font-weight: bold;"></span>
                </div>
                
                <table class="table">
                    <tr><th>Tên File</th><th>Kích thước</th><th>Ngày tạo</th><th>Hành động</th></tr>
                    <?php 
                    $backups = glob(__DIR__ . '/backups/*.zip');
                    if(empty($backups)) {
                        echo "<tr><td colspan='4'>Chưa có file sao lưu nào.</td></tr>";
                    } else {
                        foreach(array_reverse($backups) as $b): 
                            $bName = basename($b);
                        ?>
                        <tr>
                            <td><?= $bName ?></td>
                            <td><?= round(filesize($b)/1024/1024, 2) ?> MB</td>
                            <td><?= date('d/m/Y H:i:s', filemtime($b)) ?></td>
                            <td>
                                <a href="?page=backup&download=<?= urlencode($bName) ?>" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem;">Tải về</a>
                                <button onclick="triggerRestore('<?= htmlspecialchars($bName) ?>')" class="btn btn-outline" style="padding: 2px 8px; font-size: 0.8rem; border-color: #28a745; color: #28a745; margin-left: 5px;">🔄 Khôi phục</button>
                                <a href="?page=backup&delete=<?= urlencode($bName) ?>&csrf_token=<?= generateCsrfToken() ?>" class="text-red" style="margin-left: 10px;" onclick="return confirm('Xóa bản sao lưu này?')">Xóa</a>
                            </td>
                        </tr>
                        <?php endforeach; 
                    }
                    ?>
                </table>
                <script>
                    function triggerBackup() {
                        const btn = document.getElementById('btnBackupNow');
                        const status = document.getElementById('backupStatus');
                        btn.disabled = true;
                        btn.textContent = 'Đang nén dữ liệu...';
                        status.textContent = 'Vui lòng không đóng trang. Quá trình này có thể mất vài phút...';
                        fetch('api/backup.php?force=1')
                            .then(r => r.json())
                            .then(res => {
                                if(res.success) {
                                    alert('Sao lưu thành công!');
                                    window.location.reload();
                                } else {
                                    alert('Lỗi: ' + res.message);
                                    btn.disabled = false;
                                    btn.textContent = '🚀 Sao lưu ngay bây giờ';
                                    status.textContent = '';
                                }
                            }).catch(e => {
                                alert('Lỗi mạng!');
                                btn.disabled = false;
                                btn.textContent = '🚀 Sao lưu ngay bây giờ';
                                status.textContent = '';
                            });
                    }

                    function handleUploadRestore(event) {
                        event.preventDefault();
                        if (!confirm('CẢNH BÁO: Hành động này sẽ ghi đè toàn bộ cấu hình, database và các tệp ảnh hiện tại. Bạn có chắc chắn muốn khôi phục?')) {
                            return false;
                        }
                        
                        const form = document.getElementById('uploadRestoreForm');
                        const formData = new FormData(form);
                        const btn = document.getElementById('btnUploadRestore');
                        const status = document.getElementById('uploadRestoreStatus');
                        
                        btn.disabled = true;
                        btn.textContent = 'Đang khôi phục...';
                        status.textContent = 'Vui lòng chờ, hệ thống đang giải nén và nạp cơ sở dữ liệu...';
                        
                        fetch('api/restore.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success) {
                                alert(res.message);
                                window.location.reload();
                            } else {
                                alert('Lỗi: ' + res.message);
                                btn.disabled = false;
                                btn.textContent = '📤 Khôi phục từ File (.zip)';
                                status.textContent = '';
                            }
                        })
                        .catch(e => {
                            alert('Lỗi kết nối mạng!');
                            btn.disabled = false;
                            btn.textContent = '📤 Khôi phục từ File (.zip)';
                            status.textContent = '';
                        });
                    }

                    function triggerRestore(fileName) {
                        if (!confirm(`CẢNH BÁO: Khôi phục từ bản sao lưu [${fileName}] sẽ ghi đè toàn bộ cấu hình, database và các tệp ảnh hiện tại. Bạn có chắc chắn muốn tiếp tục?`)) {
                            return;
                        }
                        
                        const status = document.getElementById('backupStatus');
                        status.textContent = 'Đang tiến hành khôi phục từ file máy chủ...';
                        
                        const formData = new FormData();
                        formData.append('file_name', fileName);
                        formData.append('csrf_token', '<?= generateCsrfToken() ?>');
                        
                        fetch('api/restore.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success) {
                                alert(res.message);
                                window.location.reload();
                            } else {
                                alert('Lỗi: ' + res.message);
                                status.textContent = '';
                            }
                        })
                        .catch(e => {
                            alert('Lỗi kết nối mạng!');
                            status.textContent = '';
                        });
                    }
                </script>
            <?php elseif($page === 'fov'): 
                $stmt = $db->query("SELECT * FROM site_settings WHERE setting_key IN ('fov_title', 'fov_footer')");
                $fovSettings = [];
                while($row = $stmt->fetch()) {
                    $fovSettings[$row['setting_key']] = $row['setting_value'];
                }
            ?>
                <h2>Cấu hình FOV Calculator</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <?= csrfField() ?>
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label>Tiêu đề Công cụ FOV</label>
                        <input type="text" name="settings[fov_title]" value="<?= htmlspecialchars($fovSettings['fov_title'] ?? '') ?>" style="width: 100%; max-width: 600px; padding: 10px; border-radius: 6px; border: 1px solid var(--border-strong);">
                    </div>
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label>Nội dung Footer (Hỗ trợ HTML)</label>
                        <textarea name="settings[fov_footer]" rows="5" style="width: 100%; max-width: 800px; padding: 12px; border-radius: 8px; border: 1px solid var(--border-strong); font-family: monospace;"><?= htmlspecialchars($fovSettings['fov_footer'] ?? '') ?></textarea>
                        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 5px;">Ví dụ: &lt;p&gt;Ghi chú: Kết quả mang tính tham khảo.&lt;/p&gt;</p>
                    </div>
                    <button type="submit" class="btn btn-primary">Lưu cấu hình FOV</button>
                </form>
            <?php endif; ?>
        </main>
    </div>


    <?php if($page === 'pages'): ?>
    <script src="https://cdn.tiny.cloud/1/7bstkakbe2g0bwp6wjdjyb4lb3oe5fik7ylqg2r2qmktryco/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
    <script>
      tinymce.init({
        selector: '#pageContentEditor',
        height: 500,
        plugins: 'advlist autolink lists link image charmap preview anchor searchreplace visualblocks code fullscreen insertdatetime media table code help wordcount',
        toolbar: 'undo redo | formatselect | bold italic backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | removeformat | code | help',
        content_style: 'body { font-family:Inter,sans-serif; font-size:16px }'
      });
    </script>
    <?php endif; ?>

    <script>
    // Theme Toggle Logic
    const themeToggleBtn = document.getElementById('themeToggleBtn');
    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', newTheme);
            document.cookie = "theme=" + newTheme + "; path=/; max-age=31536000";
            localStorage.setItem('theme', newTheme);
        });
    }
    </script>
</body>
</html>

