<?php
// d:\Code\note.foto\index.php
require_once 'config/session.php';
// Thiết lập header UTF-8
header('Content-Type: text/html; charset=utf-8');

require_once 'config/database.php';
require_once 'api/utils.php';
$db = getDB();
$siteSettings = getSiteSettings($db);
$userLimits = getUserLimits($db);
$siteFont = $siteSettings['site_font'] ?: 'Inter';

$slug = ltrim($_GET['slug'] ?? '', '/');

// Tự động nhận diện thư mục con (Subfolder)
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

// Fallback: Rút trích slug trực tiếp từ URL nếu .htaccess/Rewrite không truyền biến ?slug=
if (empty($slug)) {
    $requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (strpos($requestUri, $basePath) === 0) {
        $path = substr($requestUri, strlen($basePath));
    } else {
        $path = $requestUri;
    }
    $path = ltrim($path, '/');
    if (!empty($path) && $path !== 'index.php') {
        $slug = $path;
    }
}

if (empty($slug)) {
    $randomSlug = generateRandomSlug(4);
    header("Location: " . $basePath . "/" . $randomSlug);
    exit;
}

// Chặn các request chứa dấu gạch chéo hoặc file .php, nhưng cho phép dấu chấm (.) cho các file tĩnh như .html
if (!preg_match('/^[a-zA-Z0-9\-_.]+$/', $slug) || preg_match('/\.php$/i', $slug)) {
    header("Location: /404.html");
    exit;
}

// --- START SHORT LINK CHECK ---
$stmt = $db->prepare("SELECT * FROM short_links WHERE slug = ?");
$stmt->execute([$slug]);
$shortLink = $stmt->fetch();

$isShortLinkLocked = false;
if ($shortLink) {
    if ($shortLink['expires_at'] && strtotime($shortLink['expires_at']) < time()) {
        $db->prepare("DELETE FROM short_links WHERE id = ?")->execute([$shortLink['id']]);
        die("Link này đã hết hạn.");
    }

    if (!empty($shortLink['password'])) {
        // Handle password submission
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shortlink_password'])) {
            if (password_verify($_POST['shortlink_password'], $shortLink['password'])) {
                $db->prepare("UPDATE short_links SET views = views + 1 WHERE id = ?")->execute([$shortLink['id']]);
                $redirectType = isset($shortLink['redirect_type']) ? (int)$shortLink['redirect_type'] : 301;
                header("Location: " . $shortLink['original_url'], true, $redirectType);
                exit;
            } else {
                $shortLinkError = "Sai mật khẩu!";
            }
        }
        $isShortLinkLocked = true;
    } else {
        $db->prepare("UPDATE short_links SET views = views + 1 WHERE id = ?")->execute([$shortLink['id']]);
        $redirectType = isset($shortLink['redirect_type']) ? (int)$shortLink['redirect_type'] : 301;
        
        $seoTitle = $shortLink['seo_title'] ?? '';
        $seoImage = $shortLink['seo_image'] ?? '';
        
        if (!empty($seoTitle) || !empty($seoImage)) {
            // Có SEO => Xuất trang HTML chứa thẻ Meta để FB/Zalo đọc, kèm tự động chuyển hướng
            $titleEscaped = htmlspecialchars($seoTitle ?: 'QR.foto.vn');
            $imageEscaped = htmlspecialchars($seoImage);
            $targetEscaped = htmlspecialchars($shortLink['original_url']);
            // Chuỗi an toàn cho JS: tránh & trong query bị biến thành &amp; làm hỏng tham số
            $targetJs = json_encode($shortLink['original_url'], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            
            echo "<!DOCTYPE html>\n";
            echo "<html lang=\"vi\">\n";
            echo "<head>\n";
            echo "    <meta charset=\"UTF-8\">\n";
            echo "    <title>$titleEscaped</title>\n";
            echo "    <meta property=\"og:title\" content=\"$titleEscaped\">\n";
            if (!empty($seoImage)) {
                echo "    <meta property=\"og:image\" content=\"$imageEscaped\">\n";
                echo "    <meta name=\"twitter:image\" content=\"$imageEscaped\">\n";
            }
            echo "    <meta property=\"og:url\" content=\"$targetEscaped\">\n";
            echo "    <meta property=\"og:type\" content=\"website\">\n";
            echo "    <meta http-equiv=\"refresh\" content=\"0;url=$targetEscaped\">\n";
            echo "</head>\n";
            echo "<body>\n";
            echo "    <p>Đang chuyển hướng... Vui lòng <a href=\"$targetEscaped\">bấm vào đây</a> nếu trình duyệt không tự động chuyển.</p>\n";
            echo "    <script>window.location.replace($targetJs);</script>\n";
            echo "</body>\n";
            echo "</html>\n";
            exit;
        } else {
            // Không có SEO => Chuyển hướng nhanh HTTP Header như cũ
            header("Location: " . $shortLink['original_url'], true, $redirectType);
            exit;
        }
    }
}
// --- END SHORT LINK CHECK ---

// Check if slug belongs to a static page
$stmt = $db->prepare("SELECT p.*, u.global_page_header, u.global_page_footer FROM pages p LEFT JOIN users u ON p.user_id = u.id WHERE p.slug = ?");
$stmt->execute([$slug]);
$staticPage = $stmt->fetch();

if ($staticPage) {
    // Increment page views
    $db->prepare("UPDATE pages SET views = views + 1 WHERE id = ?")->execute([$staticPage['id']]);
}

if ($staticPage && !empty($staticPage['redirect_url'])) {
    if ((int)$staticPage['redirect_delay'] === 0) {
        header("Location: " . $staticPage['redirect_url'], true, 301);
        exit;
    }
}

$initialNoteData = null;
if (!$staticPage) {
    $stmt = $db->prepare("SELECT n.*, u.username as owner_username FROM notes n LEFT JOIN users u ON n.user_id = u.id WHERE n.slug = ?");
    $stmt->execute([$slug]);
    $note = $stmt->fetch();
    
    if ($note) {
        if ($note['expires_at'] && strtotime($note['expires_at']) < time()) {
            deleteNoteWithImages($db, $note['id']);
        } else {
            $ownerDisplay = '';
            if ($note['owner_username']) {
                $name = $note['owner_username'];
                $ownerDisplay = mb_strlen($name) <= 2 ? $name[0] . '***' : mb_substr($name, 0, 1) . '****' . mb_substr($name, -1);
            }
            $currentUserId = $_SESSION['user_id'] ?? null;
            $isOwner = ($note['user_id'] && $currentUserId && $note['user_id'] == $currentUserId);
            
            $isLockedOut = false;
            $lockoutMessage = '';
            if (!empty($note['password'])) {
                $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
                // Check DB lockout
                try {
                    $stmt = $db->prepare("SELECT locked_until FROM password_lockouts WHERE ip_address = ? AND slug = ? AND locked_until > NOW()");
                    $stmt->execute([$ipAddress, $slug]);
                    $lockout = $stmt->fetch();
                    if ($lockout) {
                        $isLockedOut = true;
                        $secondsLeft = strtotime($lockout['locked_until']) - time();
                        $minutesLeft = ceil($secondsLeft / 60);
                        $lockoutMessage = "Chức năng nhập mật khẩu đã bị tạm khóa. Vui lòng thử lại sau $minutesLeft phút (do nhập sai quá 10 lần).";
                    }
                } catch (Exception $e) {}

                // Check Session lockout
                $sessionLockout = $_SESSION['lockout_' . $slug] ?? 0;
                if ($sessionLockout > time()) {
                    $isLockedOut = true;
                    $secondsLeft = $sessionLockout - time();
                    $minutesLeft = ceil($secondsLeft / 60);
                    $lockoutMessage = "Chức năng nhập mật khẩu đã bị tạm khóa. Vui lòng thử lại sau $minutesLeft phút (do nhập sai quá 10 lần).";
                }
            }

            $isReadonly = isset($note['is_readonly']) ? (bool)$note['is_readonly'] : false;
            $canEdit = true;
            $userRole = getCurrentUserRole();
            if (!empty($note['user_id']) && !$isOwner && $userRole !== 'admin') {
                $canEdit = false;
            }
            if ($isReadonly && !$isOwner && $userRole !== 'admin') {
                $canEdit = false;
            }

            $initialNoteData = [
                'is_locked' => !empty($note['password']),
                'has_password' => !empty($note['password']),
                'password_hint' => $note['password_hint'] ?? null,
                'owner_name' => $ownerDisplay,
                'is_owned' => !empty($note['user_id']),
                'is_owner' => $isOwner,
                'note_user_id' => $note['user_id'],
                'is_locked_out' => $isLockedOut,
                'lockout_message' => $lockoutMessage,
                'is_readonly' => $isReadonly,
                'can_edit' => $canEdit
            ];
            
            if (empty($note['password'])) {
                $stmt = $db->prepare("SELECT * FROM images WHERE note_id = ?");
                $stmt->execute([$note['id']]);
                $initialNoteData['images'] = $stmt->fetchAll();
                $initialNoteData['content'] = $note['content'];
                $trackViews = !isset($siteSettings['site_seo_view_track']) || $siteSettings['site_seo_view_track'] == '1';
                $initialNoteData['views'] = $note['views'] + ($trackViews ? 1 : 0);
                $initialNoteData['created_at'] = $note['created_at'];
                $initialNoteData['expires_at'] = $note['expires_at'];
                if ($trackViews) {
                    $db->prepare("UPDATE notes SET views = views + 1 WHERE id = ?")->execute([$note['id']]);
                }
            } else {
                $initialNoteData['wrong_password'] = false;
            }
        }
    }
}

?>
<?php if ($isShortLinkLocked): ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link được bảo vệ</title>
    <style>
        body { font-family: 'Inter', sans-serif; background: #f5f7fa; color: #0f172a; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; -webkit-font-smoothing: antialiased; }
        .box { background: #fff; padding: 32px; border-radius: 16px; box-shadow: 0 14px 32px rgba(16,24,40,0.10); text-align: center; width: 90%; max-width: 400px; border: 1px solid #e6eaf0; }
        .box h2 { letter-spacing: -0.02em; }
        .box p { color: #64748b; }
        input { width: 100%; padding: 12px 14px; margin: 14px 0; border: 1px solid #d3dae3; border-radius: 8px; box-sizing: border-box; font-size: 1rem; outline: none; transition: border-color .15s, box-shadow .15s; }
        input:focus { border-color: #069dcb; box-shadow: 0 0 0 3px rgba(6,157,203,0.22); }
        button { background: #069dcb; color: #fff; border: none; padding: 12px; width: 100%; border-radius: 8px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: background .15s; }
        button:hover { background: #0584ab; }
        .error { color: #ef4444; margin-bottom: 10px; }
    </style>
</head>
<body>
    <div class="box">
        <h2>🔒 Liên kết được bảo vệ</h2>
        <p>Vui lòng nhập mật khẩu để tiếp tục</p>
        <?php if (!empty($shortLinkError)): ?>
            <p class="error"><?= htmlspecialchars($shortLinkError) ?></p>
        <?php endif; ?>
        <form method="POST">
            <input type="password" name="shortlink_password" placeholder="Mật khẩu" required autofocus>
            <button type="submit">Mở khóa</button>
        </form>
    </div>
</body>
</html>
<?php exit; endif; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if($staticPage && !empty($staticPage['redirect_url']) && (int)$staticPage['redirect_delay'] > 0): ?>
    <meta http-equiv="refresh" content="<?= (int)$staticPage['redirect_delay'] ?>;url=<?= htmlspecialchars($staticPage['redirect_url']) ?>">
    <?php endif; ?>
    <?php
        $ogTitle = $siteSettings['site_title'] ?? 'QR.foto.vn';
        $ogImage = '';
        if ($staticPage) {
            if (!empty($staticPage['seo_title'])) $ogTitle = $staticPage['seo_title'];
            if (!empty($staticPage['seo_image'])) $ogImage = $staticPage['seo_image'];
        } elseif ($note) {
            if (!empty($note['seo_title'])) $ogTitle = $note['seo_title'];
            if (!empty($note['seo_image'])) $ogImage = $note['seo_image'];
        }
    ?>
    <title><?= htmlspecialchars($ogTitle) ?></title>
    <meta property="og:title" content="<?= htmlspecialchars($ogTitle) ?>">
    <?php if ($ogImage): ?>
    <meta property="og:image" content="<?= htmlspecialchars($ogImage) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImage) ?>">
    <?php endif; ?>
    <?php if($siteSettings['site_favicon']): ?>
    <link rel="icon" href="<?= htmlspecialchars($siteSettings['site_favicon']) ?>">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=<?= urlencode($siteFont) ?>:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body, .btn, textarea, input, button {
            font-family: '<?= htmlspecialchars($siteFont) ?>', sans-serif !important;
        }
        .note-title-input {
            width: 100%;
            font-size: 1.1rem;
            font-weight: bold;
            padding: 2px 8px;
            border: none;
            background: transparent;
            outline: none;
            color: var(--text-main);
            border-bottom: 1px dashed rgba(0,0,0,0.1);
            margin: 0;
        }
        .note-title-input::placeholder {
            color: rgba(0,0,0,0.3);
        }
        .menu-item {
            display: block;
            width: 100%;
            padding: 16px 20px;
            font-size: 1.1rem;
            text-align: left;
            background: #f8f9fa;
            border: 1px solid #eee;
            border-radius: 12px;
            cursor: pointer;
            color: #333;
            transition: background 0.15s;
            font-family: inherit;
        }
        .menu-item:hover, .menu-item:active { background: #eee; }
        [data-note-font="serif"] .editor-block, [data-note-font="serif"] .note-title-input {
            font-family: 'Times New Roman', Times, serif !important;
        }
        [data-note-font="mono"] .editor-block, [data-note-font="mono"] .note-title-input {
            font-family: Consolas, Monaco, 'Courier New', Courier, monospace !important;
        }
    </style>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime('assets/css/style.css') ?>">
    
    <!-- Theme & Font Initialization -->
    <script>
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        } else {
            document.documentElement.setAttribute('data-theme', 'dark'); // Default Dark
        }
        
        const savedFont = localStorage.getItem('note_font');
        if (savedFont) {
            document.documentElement.setAttribute('data-note-font', savedFont);
        }

        // Khởi tạo icon dark/light ngay khi parse HTML (trước khi render)
        function syncThemeIcon(theme) {
            var sunIcon  = document.getElementById('themeIconSun');
            var moonIcon = document.getElementById('themeIconMoon');
            if (!sunIcon || !moonIcon) return;
            var isDark = (theme === 'dark');
            sunIcon.style.display  = isDark ? 'inline' : 'none';
            moonIcon.style.display = isDark ? 'none'  : 'inline';
        }
        // Gọi ngay lập tức sau khi DOM parse xong button
        document.addEventListener('DOMContentLoaded', function() {
            const currentTheme = localStorage.getItem('theme') === 'light' ? 'light' : 'dark';
            syncThemeIcon(currentTheme);
        });
    </script>

    <!-- QR Code Generator (easyqrcodejs for Advanced features) -->
    <script src="https://cdn.jsdelivr.net/npm/easyqrcodejs@4.6.1/dist/easy.qrcode.min.js"></script>
    <script>
        window.APP_CONFIG = {
            slug: <?= json_encode($slug) ?>,
            isLoggedIn: <?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>,
            limits: <?= json_encode($userLimits) ?>,
            isStaticPage: <?= $staticPage ? 'true' : 'false' ?>,
            csrfToken: <?= json_encode(generateCsrfToken()) ?>,
            initialNoteData: <?= $initialNoteData ? json_encode($initialNoteData) : 'null' ?>,
            editorPlaceholder: <?= json_encode($siteSettings['site_editor_placeholder'] ?? 'Bắt đầu gõ nội dung hoặc paste hình ảnh vào đây...') ?>
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <?= $siteSettings['site_seo_header'] ?? '' ?>
</head>
<body>
    <?= $siteSettings['site_seo_body'] ?? '' ?>
    <div class="app-container">
        <!-- Header -->
        <header class="glass-header" style="flex-wrap: wrap; gap: 15px;">
            <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                <div style="display: flex; flex-direction: column;">
                    <?php if($siteSettings['site_logo']): ?>
                        <div class="logo"><img src="<?= htmlspecialchars($siteSettings['site_logo']) ?>" alt="Logo" style="max-height: 40px; display: block;"></div>
                    <?php else: ?>
                        <div class="logo" style="white-space: nowrap;">QR<span style="display:inline !important; color:inherit;">.foto.vn</span></div>
                    <?php endif; ?>
                    <?php $tagline = $siteSettings['site_tagline'] ?? 'tạo chia sẻ note/QR code siêu tốc'; ?>
                    <?php if(!empty($tagline)): ?>
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; font-weight: normal; line-height: 1.2; text-align: left; padding-left: 2px;"><?= htmlspecialchars($tagline) ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="actions">
                    <button id="fontToggle" class="btn btn-ghost" title="Đổi phông chữ" style="padding: 8px; font-weight: bold; font-family: serif !important; font-size: 1.1rem;">Aa</button>
                    <button id="themeToggle" class="btn btn-ghost" title="Chuyển giao diện Sáng/Tối" style="padding:6px 8px; display:inline-flex; align-items:center; justify-content:center; width:36px; height:36px;">
                        <svg id="themeIconSun" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                        <svg id="themeIconMoon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    </button>
                    <?php if($staticPage): ?>
                        <a href="index.php" class="btn btn-outline">Tạo Ghi chú Mới</a>
                    <?php else: ?>
                        <button id="btnNew" class="btn btn-outline">Tạo Mới</button>
                        <button id="btnSave" class="btn btn-primary">Lưu</button>
                    <?php endif; ?>
                    
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <span class="btn btn-ghost" style="cursor:default; padding: 8px 4px; font-weight:bold; color:var(--primary);">👤 <?= htmlspecialchars(mb_substr(getCurrentUsername(), 0, 5)) ?></span>
                        <?php if(getCurrentUserRole() === 'admin'): ?>
                            <a href="admin.php" class="btn btn-ghost text-red">Admin Panel</a>
                        <?php else: ?>
                            <a href="dashboard.php" class="btn btn-ghost">Dashboard</a>
                        <?php endif; ?>
                        <a href="api/auth.php?action=logout" class="btn btn-ghost">Thoát</a>
                    <?php else: ?>
                        <button id="btnLogin" class="btn btn-ghost">Đăng Nhập</button>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <!-- Main Editor -->
        <main class="editor-container">

            <?php if($staticPage): ?>
                <!-- Giao diện hiển thị Trang tĩnh -->
                <div class="static-page-content glass-panel">
                    <?php if(!empty($staticPage['global_page_header'])): ?>
                    <div class="html-content global-header-area" style="margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px dashed var(--glass-border);">
                        <?= $staticPage['global_page_header'] ?>
                    </div>
                    <?php endif; ?>
                    <h1 class="static-page-title"><?= htmlspecialchars($staticPage['title']) ?></h1>
                    <div class="html-content">
                        <?= $staticPage['content'] ?>
                    </div>
                    <?php if(!empty($staticPage['page_footer'])): ?>
                    <div class="html-content page-footer-area" style="margin-top: 30px; padding-top: 20px; border-top: 1px dashed var(--glass-border);">
                        <?= $staticPage['page_footer'] ?>
                    </div>
                    <?php endif; ?>
                    <?php if(!empty($staticPage['global_page_footer'])): ?>
                    <div class="html-content global-footer-area" style="margin-top: 30px; padding-top: 20px; border-top: 1px dashed var(--glass-border);">
                        <?= $staticPage['global_page_footer'] ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Giao diện hiển thị Ứng dụng Ghi chú -->
                <div class="toolbar" style="width:100%; border-top:1px solid var(--glass-border); padding-top:5px; margin-bottom:0;">
                <div class="url-bar">
                    <span class="domain">qr.foto.vn/</span>
                    <input type="text" id="slugInput" placeholder="slug" maxlength="20" value="<?= htmlspecialchars($slug) ?>">
                    <div class="url-actions" style="display: flex; gap: 4px; align-items: center;">
                        <button id="btnChangeSlug" title="Đổi link">Đổi link</button>
                        <button id="btnSetPasswordInline" class="btn-icon-lg" title="Mật khẩu" style="display:flex; align-items:center; justify-content:center; font-size:1.1rem; width:34px; height:34px;">🔒</button>
                        <button id="btnCopyLink" class="btn-icon-lg" title="Copy Link" style="display:flex; align-items:center; justify-content:center; font-size:1.1rem; width:34px; height:34px;">📋</button>
                        <button id="btnQR" class="btn-icon-lg" title="Tạo QR Code" style="display:flex; align-items:center; justify-content:center; width:34px; height:34px;"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2h2v2H2V2Z"/><path d="M6 0v6H0V0h6ZM5 1H1v4h4V1ZM4 12H2v2h2v-2Z"/><path d="M6 10v6H0v-6h6Zm-5 1v4h4v-4H1Zm11-9h2v2h-2V2Z"/><path d="M16 0v6h-6V0h6Zm-5 1v4h4V1h-4Zm-4 14h2v2H7v-2Zm1-1H6v-2h2v2Zm-2-1H5v-2h2v2Zm-2-1H3v-2h2v2Zm4 0h2v-2h-2v2Zm2-1h2v-2h-2v2Zm2-1h2v-2h-2v2Zm-2 1v2h-2v-2h2Zm1-3v2h-2v-2h2Zm1 0v2h2v-2h-2Z"/><path d="M16 10v6h-6v-6h6Zm-5 1v4h4v-4h-4Z"/></svg></button>
                        <button id="btnMenuToggle" title="Menu" style="display:flex; align-items:center; justify-content:center; font-size:1.2rem; width:34px; height:34px;">☰</button>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Editor -->
        <main class="editor-container">

            <!-- Feature Tabs -->
            <div class="feature-tabs" style="display:flex; justify-content:center; gap:0px; margin-bottom:0px; border-bottom:1px solid var(--glass-border); padding-bottom:0px; flex-wrap:wrap;">
                <button class="tab-btn active" onclick="switchTab('note')" id="tabBtn-note" style="padding:8px 16px; border:none; background:transparent; font-weight:bold; color:var(--primary); border-bottom:2px solid var(--primary); cursor:pointer;">📝 Ghi chú</button>
                <button class="tab-btn" onclick="switchTab('shortlink')" id="tabBtn-shortlink" style="padding:8px 16px; border:none; background:transparent; font-weight:600; color:var(--text-muted); cursor:pointer;">🔗 Rút gọn Link</button>
                <button class="tab-btn" onclick="switchTab('qrcode')" id="tabBtn-qrcode" style="padding:8px 16px; border:none; background:transparent; font-weight:600; color:var(--text-muted); cursor:pointer;">🔳 Tạo QR Code</button>
            </div>

            <script>
            function switchTab(tabId) {
                document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
                document.querySelectorAll('.tab-btn').forEach(el => {
                    el.style.color = 'var(--text-muted)';
                    el.style.borderBottom = 'none';
                    el.style.fontWeight = '600';
                });
                
                document.getElementById('tab-' + tabId).style.display = 'block';
                let btn = document.getElementById('tabBtn-' + tabId);
                btn.style.color = 'var(--primary)';
                btn.style.borderBottom = '2px solid var(--primary)';
                btn.style.fontWeight = 'bold';
            }
            </script>

            <!-- Tab Content: Ghi chú -->
            <div id="tab-note" class="tab-content" style="display:block;">
                <!-- Content Area -->
                <div class="editor-wrapper" id="editorWrapper">
                    <input type="text" id="noteTitle" class="note-title-input" placeholder="Tiêu đề ghi chú (Không bắt buộc)" style="margin:0; padding:2px 8px;">
                    <div id="liveStatsBar" style="background: rgba(0,0,0,0.03); padding: 3px 12px; border-radius: 4px; font-size: 0.78rem; color: #555; font-weight: 600; display:flex; align-items:center; gap:8px; white-space:nowrap; overflow:hidden; margin:0;"><span id="saveStatus" class="status-text" style="flex-shrink:0;"></span><span id="statsContent" style="overflow:hidden; text-overflow:ellipsis;"></span></div>
                    <div id="notesContainer" style="margin-top:0;">
                        <!-- Textareas will be injected here by app.js -->
                    </div>
                    
                    <div style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 10px;">
                        <button id="btnAddNoteBlock" class="btn btn-outline" style="display: none;">+ Thêm Note</button>
                        <button id="btnAddMarkdownBlock" class="btn btn-outline" style="display: none;" title="Soạn thảo định dạng Markdown (In đậm, Nghiêng, Chèn Link...)">+ Thêm Markdown</button>
                        <button id="btnAddQRBlock" class="btn btn-outline" style="display: none; align-items: center; gap: 5px;" title="Tạo QR Code miễn phí">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2h2v2H2V2Z"/><path d="M6 0v6H0V0h6ZM5 1H1v4h4V1ZM4 12H2v2h2v-2Z"/><path d="M6 10v6H0v-6h6Zm-5 1v4h4v-4H1Zm11-9h2v2h-2V2Z"/><path d="M16 0v6h-6V0h6Zm-5 1v4h4V1h-4Zm-4 14h2v2H7v-2Zm1-1H6v-2h2v2Zm-2-1H5v-2h2v2Zm-2-1H3v-2h2v2Zm4 0h2v-2h-2v2Zm2-1h2v-2h-2v2Zm2-1h2v-2h-2v2Zm-2 1v2h-2v-2h2Zm1-3v2h-2v-2h2Zm1 0v2h2v-2h-2Z"/><path d="M16 10v6h-6v-6h6Zm-5 1v4h4v-4h-4Z"/></svg> Tạo QR
                        </button>
                        <button id="btnAddShortlinkBlock" class="btn btn-outline" style="display: none; align-items: center; gap: 5px;" title="Tạo link rút gọn">
                            🔗 Tạo link rút gọn
                        </button>
                    </div>
                    <div class="image-gallery" id="imageGallery">
                        <!-- Images will be inserted here -->
                    </div>
                </div>
            </div>

            <!-- Tab Content: Rút gọn Link -->
            <div id="tab-shortlink" class="tab-content" style="display:none; text-align:center; padding: 20px;">
                <h2 style="margin-bottom:20px; font-weight:700;">🔗 Rút gọn Link siêu tốc</h2>
                <?php if(!empty($siteSettings['site_shortlink_notice'])): ?>
                <div class="qr-notice-box" style="max-width: 500px; margin: 0 auto 20px auto; background: #eff6ff; color: #1d4ed8; padding: 12px 15px; border-radius: 8px; font-size: 0.9rem; display: flex; align-items: flex-start; gap: 10px; border: 1px solid #bfdbfe; text-align: left;">
                    <span style="font-size: 1.2rem; line-height: 1;">💡</span>
                    <div style="flex: 1; line-height: 1.5;">
                        <?= $siteSettings['site_shortlink_notice'] ?>
                    </div>
                </div>
                <?php endif; ?>
                <div style="max-width: 500px; margin: 0 auto; background: var(--glass-bg); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: 1px solid var(--glass-border);">
                    <input type="url" id="slOriginalUrl" placeholder="Dán link dài vào đây (https://...)" style="width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ddd; border-radius: 8px; font-size: 1rem;">
                    
                    <div style="display:flex; align-items:center; margin-bottom: 15px;">
                        <span style="background: #eee; padding: 12px; border-radius: 8px 0 0 8px; border: 1px solid #ddd; border-right: none; color: #555;">qr.foto.vn/</span>
                        <?php $randomShortSlug = substr(str_shuffle("abcdefghijklmnopqrstuvwxyz0123456789"), 0, 4); ?>
                        <input type="text" id="slCustomSlug" value="<?= $randomShortSlug ?>" placeholder="link-tuy-chinh (Tùy chọn)" style="flex:1; padding: 12px; border: 1px solid #ddd; border-radius: 0 8px 8px 0; font-size: 1rem;">
                    </div>
                    
                    <div style="display:flex; gap: 10px; margin-bottom: 15px;">
                        <input type="password" id="slPassword" placeholder="Mật khẩu bảo vệ (Tùy chọn)" style="flex:1; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 1rem;">
                    </div>
                    
                    <div style="text-align: left; margin-bottom: 15px;">
                        <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px; color:var(--text-muted);">Cấu hình hiển thị mạng xã hội (Tùy chọn)</label>
                        <input type="text" id="slSeoTitle" placeholder="Tiêu đề SEO hiển thị" style="width:100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 1rem; margin-bottom:10px;">
                        <input type="url" id="slSeoImage" placeholder="Link ảnh Banner SEO" style="width:100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 1rem;">
                    </div>

                    <button id="btnShortenLink" class="btn btn-primary" style="width: 100%; padding: 12px; font-size: 1.1rem;">Rút gọn ngay</button>
                    
                    <div id="slResult" style="margin-top: 20px; display: none; padding: 15px; background: #e8f5e9; border: 1px solid #c8e6c9; border-radius: 8px;">
                        <p style="color: #2e7d32; font-weight: bold; margin-bottom: 10px;">✅ Thành công!</p>
                        <input type="text" id="slResultUrl" readonly style="width: 100%; padding: 10px; border: 1px solid #a5d6a7; border-radius: 4px; background: #fff; text-align: center; font-weight: bold; color: #333; margin-bottom: 10px;">
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <button onclick="navigator.clipboard.writeText(document.getElementById('slResultUrl').value); alert('Đã copy!')" class="btn btn-outline" style="flex: 1; white-space: nowrap;">📋 Copy Link</button>
                            <button id="btnQuickQR" class="btn btn-outline" style="flex: 1; white-space: nowrap;">🔲 Mã QR Nhanh</button>
                            <button onclick="document.getElementById('qrInputText').value = document.getElementById('slResultUrl').value; switchTab('qrcode'); document.getElementById('btnGenerateAdvancedQR').click();" class="btn btn-outline" style="flex: 1; white-space: nowrap;">🎨 QR Code Nâng cao</button>
                        </div>
                        <div id="slQuickQRDisplay" style="display: none; margin-top: 15px; padding-top: 15px; border-top: 1px dashed #a5d6a7;">
                            <div id="slQuickQRCanvas" style="display: flex; justify-content: center;"></div>
                            <button id="btnDownloadQuickQR" class="btn btn-outline" style="margin-top: 10px; font-size: 0.85rem; width: 100%;">⬇️ Tải ảnh QR Code</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab Content: Tạo QR Code -->
            <div id="tab-qrcode" class="tab-content" style="display:none; padding: 20px;">
                <div class="qr-app-layout">
                    <!-- Left Side: Controls -->
                    <div class="qr-app-left">
                        
                        <!-- 1. Destination Box -->
                        <div class="qr-builder-box">
                            <div class="qr-box-header">Set QR code destination</div>
                            
                            <!-- Destination Tabs -->
                            <div class="qr-dest-tabs">
                                <button class="dest-tab active" data-dest="link">Link</button>
                                <button class="dest-tab" data-dest="pdf" disabled title="Tính năng đang phát triển">PDF</button>
                                <div class="dest-dropdown-container">
                                    <button class="dest-tab" id="btnDestMore">More ▾</button>
                                    <div class="dest-dropdown-menu" id="destDropdownMenu">
                                        <a href="#" data-dest="text">Text</a>
                                        <a href="#" data-dest="email">Email</a>
                                        <a href="#" data-dest="phone">Call</a>
                                        <a href="#" data-dest="sms">SMS</a>
                                        <a href="#" data-dest="wifi">WiFi</a>
                                        <a href="#" data-dest="vcard">vCard</a>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Dynamic Inputs -->
                            <div class="qr-dest-inputs" id="qrDestInputs">
                                <!-- Link Input (Default) -->
                                <div class="dest-input-group active" id="input-link">
                                    <input type="text" id="qrInputLink" class="qr-input-clean" placeholder="https://example.com">
                                </div>
                                
                                <!-- Text Input -->
                                <div class="dest-input-group" id="input-text" style="display:none;">
                                    <textarea id="qrInputTextVal" class="qr-input-clean" placeholder="Nhập văn bản bất kỳ..." rows="3"></textarea>
                                </div>
                                
                                <!-- Email Input -->
                                <div class="dest-input-group" id="input-email" style="display:none;">
                                    <input type="email" id="qrInputEmailTo" class="qr-input-clean mb-2" placeholder="Email tới (VD: contact@example.com)">
                                    <input type="text" id="qrInputEmailSub" class="qr-input-clean mb-2" placeholder="Tiêu đề">
                                    <textarea id="qrInputEmailBody" class="qr-input-clean" placeholder="Nội dung" rows="2"></textarea>
                                </div>
                                
                                <!-- Phone Input -->
                                <div class="dest-input-group" id="input-phone" style="display:none;">
                                    <input type="tel" id="qrInputPhone" class="qr-input-clean" placeholder="Số điện thoại (VD: +84912345678)">
                                </div>
                                
                                <!-- SMS Input -->
                                <div class="dest-input-group" id="input-sms" style="display:none;">
                                    <input type="tel" id="qrInputSmsTo" class="qr-input-clean mb-2" placeholder="Gửi tin nhắn tới số...">
                                    <textarea id="qrInputSmsBody" class="qr-input-clean" placeholder="Nội dung tin nhắn" rows="2"></textarea>
                                </div>
                                
                                <!-- WiFi Input -->
                                <div class="dest-input-group" id="input-wifi" style="display:none;">
                                    <input type="text" id="qrInputWifiSsid" class="qr-input-clean mb-2" placeholder="Tên mạng WiFi (SSID)">
                                    <input type="text" id="qrInputWifiPass" class="qr-input-clean mb-2" placeholder="Mật khẩu">
                                    <select id="qrInputWifiType" class="qr-input-clean">
                                        <option value="WPA">Bảo mật: WPA/WPA2</option>
                                        <option value="WEP">Bảo mật: WEP</option>
                                        <option value="nopass">Không mật khẩu</option>
                                    </select>
                                </div>
                                
                                <!-- vCard Input -->
                                <div class="dest-input-group" id="input-vcard" style="display:none;">
                                    <input type="text" id="qrInputVcardName" class="qr-input-clean mb-2" placeholder="Họ và Tên">
                                    <input type="tel" id="qrInputVcardPhone" class="qr-input-clean mb-2" placeholder="Số điện thoại">
                                    <input type="email" id="qrInputVcardEmail" class="qr-input-clean mb-2" placeholder="Email">
                                    <input type="text" id="qrInputVcardOrg" class="qr-input-clean" placeholder="Công ty">
                                </div>
                            </div>
                        </div>

                        <!-- View: Customize Design -->
                        <div id="viewCustomize">
                            <?php if(!empty($siteSettings['site_qr_notice'])): ?>
                            <div class="qr-notice-box" style="background: #eff6ff; color: #1d4ed8; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; display: flex; align-items: flex-start; gap: 10px; border: 1px solid #bfdbfe;">
                                <span style="font-size: 1.2rem; line-height: 1;">💡</span>
                                <div style="flex: 1; line-height: 1.5;">
                                    <?= $siteSettings['site_qr_notice'] ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <h3 class="qr-section-title">Customize design</h3>
                            
                            <div class="qr-builder-box">
                                
                                <!-- Add Logo -->
                                <div class="qr-customize-section">
                                    <h4>Add a logo</h4>
                                    <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 5px;">
                                        <label class="qr-custom-btn" title="Thêm Logo">
                                            🖼️ Upload logo
                                            <input type="file" id="qrLogoFile" accept="image/png, image/jpeg, image/gif" style="display: none;">
                                        </label>
                                        <button id="btnClearLogo" class="qr-custom-btn text-red" style="display: none;" title="Xóa Logo">🗑️ Xóa</button>
                                    </div>
                                    <small style="color: #94a3b8;">Square or circle png/jpeg, max size 2Mb</small>
                                </div>
                                
                                
                                <!-- Colors -->
                                <div class="qr-customize-section" style="background: #f8fafc; padding: 20px; border-radius: 8px;">
                                    <h4 style="margin-bottom: 5px;">Colors</h4>
                                    <small style="color: #64748b; display: block; margin-bottom: 15px;">⚠ Low-contrast QR codes may not scan well.</small>
                                    
                                    <div class="color-row">
                                        <span>Pattern color</span>
                                        <div class="color-swatches" id="swatchPattern">
                                            <div class="color-swatch active" style="background: #000000;" data-color="#000000"></div>
                                            <div class="color-swatch" style="background: #10b981;" data-color="#10b981"></div>
                                            <div class="color-swatch" style="background: #3b82f6;" data-color="#3b82f6"></div>
                                            <div class="color-swatch" style="background: #6366f1;" data-color="#6366f1"></div>
                                            <div class="color-swatch" style="background: #f43f5e;" data-color="#f43f5e"></div>
                                            <input type="color" id="qrColorDark" value="#000000" class="color-picker-input">
                                        </div>
                                    </div>
                                    
                                    <div class="color-row">
                                        <span>Eye color</span>
                                        <div class="color-swatches" id="swatchEye">
                                            <div class="color-swatch active" style="background: #000000;" data-color="#000000"></div>
                                            <div class="color-swatch" style="background: #10b981;" data-color="#10b981"></div>
                                            <div class="color-swatch" style="background: #3b82f6;" data-color="#3b82f6"></div>
                                            <div class="color-swatch" style="background: #6366f1;" data-color="#6366f1"></div>
                                            <div class="color-swatch" style="background: #f43f5e;" data-color="#f43f5e"></div>
                                            <input type="color" id="qrColorEye" value="#000000" class="color-picker-input">
                                        </div>
                                    </div>

                                    <div class="color-row">
                                        <span>Background color</span>
                                        <div class="color-swatches" id="swatchBg">
                                            <div class="color-swatch active" style="background: #ffffff; border: 1px solid #cbd5e1;" data-color="#ffffff"></div>
                                            <div class="color-swatch" style="background: #f1f5f9;" data-color="#f1f5f9"></div>
                                            <div class="color-swatch" style="background: #e0f2fe;" data-color="#e0f2fe"></div>
                                            <div class="color-swatch" style="background: #fce7f3;" data-color="#fce7f3"></div>
                                            <input type="color" id="qrColorLight" value="#ffffff" class="color-picker-input">
                                        </div>
                                    </div>
                                </div>
                                
                            </div>
                        </div>
                        
                        <input type="hidden" id="qrLogoDataUrl" value="">
                        <input type="hidden" id="qrSelectedTemplate" value="default">
                        
                    </div>
                    
                    <!-- Right Side: Preview -->
                    <div class="qr-app-right">
                        <div class="qr-preview-box">
                            <div id="advancedQrContainer">
                                <svg width="40" height="40" fill="#cbd5e1" viewBox="0 0 16 16"><path d="M2 2h2v2H2V2Z"/><path d="M6 0v6H0V0h6ZM5 1H1v4h4V1ZM4 12H2v2h2v-2Z"/><path d="M6 10v6H0v-6h6Zm-5 1v4h4v-4H1Zm11-9h2v2h-2V2Z"/><path d="M10 0h6v6h-6V0Zm5 1h-4v4h4V1ZM8 1V0h1v2H8v2H7V1h1Zm0 5V4h1v2H8ZM6 8V7h1V6h1v2h1V7h5v1h-4v1H7V8H6Zm0 0v1H2V8H1v1H0V7h3v1h3Zm10 1h-1V7h1v2Zm-1 0h-1v2h2v-1h-1V9Zm-4 0h2v1h-1v1h-1V9Zm2 3v-1h-1v1h-1v1H9v1h3v-2h1Zm0 0h3v1h-2v1h-1v-2Zm-4-1v1h1v-2H7v1h2Z"/></svg>
                                <p style="color: #64748b; font-weight: 500; margin-top: 15px;">Preview</p>
                                <small style="color: #94a3b8; font-size: 0.8rem; display: block; padding: 0 20px;">Add QR code destination to see live preview</small>
                            </div>
                        </div>
                        <div style="margin-top: 20px; text-align: center;">
                            <button id="btnDownloadAdvancedQR" class="btn-generate-big" style="width: 100%;">Download QR code →</button>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="info-footer">
                <small><?= htmlspecialchars($siteSettings['site_editor_hint'] ?? 'Hỗ trợ copy/paste tối đa 3 ảnh. Tự động lưu sau mỗi lần Enter.') ?></small>
            </div>
            <?php endif; ?>
        </main>

        <!-- Footer Block cho người dùng tự chỉnh sửa HTML -->
        <footer class="custom-footer" style="margin-top: 20px; text-align: center; border-top: 1px solid rgba(0,0,0,0.1); padding-top: 20px;">
            <div id="footer-html-block">
                <?= $siteSettings['site_footer'] ?? '' ?>
            </div>
        </footer>
    </div>

    <!-- Modals -->
    <div id="passwordOverlay" class="hidden" style="position:fixed; top:0; left:0; width:100%; height:100%; z-index:3000; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,0.4); backdrop-filter:blur(15px);">
        <div class="unlock-box glass-panel" style="width:90%; max-width:340px; padding:30px 24px; text-align:center; box-shadow: 0 10px 30px rgba(0,0,0,0.2); border-radius: 20px;">
            <div style="font-size:3rem; margin-bottom:15px;">🔒</div>
            <h3 style="margin-bottom:6px; font-size:1.2rem; font-weight:700;">Ghi chú được bảo vệ</h3>
            <p id="noteOwnerInfo" class="hidden" style="font-size:0.85rem; color:var(--text-muted); margin-bottom:15px; background:rgba(0,0,0,0.05); padding:6px; border-radius:8px;"></p>
            <input type="password" id="unlockPassword" placeholder="Nhập mật khẩu" style="width:100%; padding:14px; font-size:1.1rem; border-radius:12px; border:1px solid var(--glass-border); margin-top:10px; text-align:center; background:var(--glass-bg); color:var(--text-main);">
            <button id="btnUnlock" class="btn btn-primary" style="width:100%; padding:14px; font-size:1.1rem; margin-top:15px; border-radius:12px; font-weight:700; cursor:pointer;">Mở khóa</button>
            <p id="passwordHintText" class="hidden" style="font-size:0.85rem; color:var(--text-muted); margin-top:15px; padding-top:10px; border-top:1px dashed var(--glass-border);">💡 Gợi ý: <span></span></p>
            <p id="unlockErrorMsg" class="hidden" style="font-size:0.9rem; color:var(--danger); margin-top:12px; font-weight:600;">❌ Sai mật khẩu, vui lòng thử lại.</p>
        </div>
    </div>

    <div id="qrModal" class="modal hidden">
        <div class="modal-content glass-panel">
            <span class="close">&times;</span>
            <h3>QR Code của bạn</h3>
            <div id="qrcode"></div>
            <p id="qrUrl"></p>
        </div>
    </div>

    <div id="passwordModal" class="modal hidden">
        <div class="modal-content glass-panel">
            <span class="close">&times;</span>
            <h3>🔒 Đặt mật khẩu cho ghi chú</h3>
            <input type="password" id="notePassword" placeholder="Nhập mật khẩu bảo vệ">
            <input type="text" id="notePasswordHint" placeholder="Gợi ý mật khẩu (Tùy chọn)" style="margin-top:10px;">
            <?php if(isLoggedIn()): ?>
                <div style="margin-top:15px; display:flex; align-items:center; gap:8px;">
                    <input type="checkbox" id="noteReadonly" <?= (isset($note['is_readonly']) && $note['is_readonly']) ? 'checked' : '' ?> style="width:16px; height:16px; cursor:pointer;" onchange="document.getElementById('bioLinkSettings').style.display = this.checked ? 'block' : 'none'">
                    <label for="noteReadonly" style="font-size:0.95rem; font-weight:600; color:var(--text-main); cursor:pointer;">Bật chế độ Trang Profile cá nhân (Chỉ xem)</label>
                </div>
                <div id="bioLinkSettings" style="display: <?= (isset($note['is_readonly']) && $note['is_readonly']) ? 'block' : 'none' ?>; margin-top: 10px; padding: 10px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <p style="font-size: 0.85rem; margin: 0; font-weight: 600; color: #475569;">Tùy chỉnh màu sắc Profile:</p>
                        <button id="btnPreviewBioLink" class="btn btn-outline" style="padding: 4px 10px; font-size: 0.8rem; display: flex; align-items: center; gap: 5px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/><path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z"/></svg>
                            Xem trước
                        </button>
                    </div>
                    <div style="display: flex; gap: 15px;">
                        <div style="display: flex; flex-direction: column; gap: 5px;">
                            <label style="font-size: 0.8rem; color: #64748b;">Màu nền</label>
                            <input type="color" id="bioBgColor" value="#ffffff" style="width: 40px; height: 30px; padding: 0; border: none; cursor: pointer;">
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 5px;">
                            <label style="font-size: 0.8rem; color: #64748b;">Màu chữ</label>
                            <input type="color" id="bioTextColor" value="#333333" style="width: 40px; height: 30px; padding: 0; border: none; cursor: pointer;">
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <button id="btnSavePassword" class="btn btn-primary w-100" style="margin-top:15px;">Lưu thiết lập</button>
            <p style="font-size:0.8rem; color:#999; margin-top:10px;">*Ghi chú của khách sẽ bị xóa sau 60 ngày nếu không đặt mật khẩu.</p>
        </div>
    </div>

    <div id="timerModal" class="modal hidden">
        <div class="modal-content glass-panel">
            <span class="close">&times;</span>
            <h3>⏳ Hẹn giờ tự hủy</h3>
            <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:15px;">Ghi chú này sẽ tự động bị xóa hoàn toàn khỏi hệ thống sau khoảng thời gian bạn thiết lập dưới đây.</p>
            <select id="timerHours" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; font-family:inherit; margin-bottom:15px; font-size:1rem;">
                <option value="1">1 Giờ</option>
                <option value="2">2 Giờ</option>
                <option value="12">12 Giờ</option>
                <option value="24">24 Giờ</option>
                <option value="72">3 Ngày</option>
                <option value="168">7 Ngày</option>
                <option value="240">10 Ngày</option>
                <option value="360">15 Ngày</option>
                <option value="720">30 Ngày</option>
            </select>
            <div style="display:flex; gap:10px;">
                <button id="btnSaveTimer" class="btn btn-primary" style="flex:1;">Lưu thiết lập</button>
                <button id="btnRemoveTimer" class="btn btn-outline" style="flex:1; border-color:var(--danger); color:var(--danger);">Gỡ bỏ hẹn giờ</button>
            </div>
        </div>
    </div>

    <div id="loginModal" class="modal hidden">
        <div class="modal-content glass-panel">
            <span class="close">&times;</span>
            <div class="tabs">
                <button class="tab active" data-target="loginForm">Đăng nhập</button>
                <button class="tab" data-target="registerForm">Đăng ký</button>
            </div>
            <form id="loginForm">
                <input type="text" name="username" placeholder="Tên đăng nhập" required>
                <input type="password" name="password" placeholder="Mật khẩu" required>
                <button type="submit" class="btn btn-primary w-100">Vào</button>
            </form>
            <form id="registerForm" class="hidden">
                <input type="text" name="username" placeholder="Tên đăng nhập (>=3 ký tự)" required>
                <input type="password" name="password" placeholder="Mật khẩu (>=6 ký tự)" required>
                <input type="email" name="email" placeholder="Email (Không bắt buộc)">
                <input type="text" name="phone" placeholder="Số điện thoại (Không bắt buộc)">
                <div style="margin: 10px 0; font-size: 0.85rem; text-align: left; display: flex; align-items: flex-start; gap: 8px;">
                    <input type="checkbox" id="agreeTerms" name="agreeTerms" required style="margin-top: 3px; width: auto;">
                    <label for="agreeTerms" style="color: var(--text-muted); line-height: 1.4;">
                        Tôi đồng ý với <a href="/dieu-khoan.html" target="_blank" style="color: var(--primary); text-decoration: none; font-weight: bold;">Điều khoản sử dụng</a> và <a href="/bao-mat.html" target="_blank" style="color: var(--primary); text-decoration: none; font-weight: bold;">Chính sách bảo mật</a>
                    </label>
                </div>
                <button type="submit" class="btn btn-primary w-100">Tạo tài khoản</button>
            </form>
            
            <!-- Social Login Integration -->
            <?php if (isGoogleOAuthEnabled() || isFacebookOAuthEnabled()): ?>
                <div class="social-login-separator">
                    <span>hoặc đăng nhập nhanh bằng</span>
                </div>
                <div class="social-login-buttons">
                    <?php if (isGoogleOAuthEnabled()): ?>
                        <a href="api/oauth_redirect.php?provider=google" class="btn-social btn-google">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 488 512" class="social-icon"><path fill="currentColor" d="M488 261.8C488 403.3 391.1 504 248 504 110.8 504 0 393.2 0 256S110.8 8 248 8c66.8 0 123 24.5 166.3 64.9l-67.5 64.9C258.5 52.6 94.3 116.6 94.3 256c0 86.5 69.1 156.6 153.7 156.6 98.2 0 135-70.4 140.8-106.9H248v-85.3h236.1c2.3 12.7 3.9 24.9 3.9 41.4z"/></svg>
                            Tiếp tục với Google
                        </a>
                    <?php endif; ?>
                    <?php if (isFacebookOAuthEnabled()): ?>
                        <a href="api/oauth_redirect.php?provider=facebook" class="btn-social btn-facebook">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" class="social-icon"><path fill="currentColor" d="M504 256C504 119 393 8 256 8S8 119 8 256c0 123.78 90.69 226.38 209.25 245V327.69h-63V256h63v-54.64c0-62.15 37-96.48 93.67-96.48 27.14 0 55.52 4.84 55.52 4.84v61h-31.28c-30.8 0-40.41 19.12-40.41 38.73V256h68.78l-11 71.69h-57.78V501C413.31 482.38 504 379.78 504 256z"/></svg>
                            Tiếp tục với Facebook
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Fullscreen Menu -->
    <div id="fullscreenMenu" class="hidden" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(255,255,255,0.97); z-index:2000; display:flex; flex-direction:column; justify-content:center; align-items:center; backdrop-filter:blur(10px);">
        <button id="btnCloseMenu" style="position:absolute; top:12px; right:12px; width:48px; height:48px; font-size:1.8rem; line-height:48px; text-align:center; background:#f0f0f0; border:none; border-radius:50%; cursor:pointer; color:#333; box-shadow:0 2px 8px rgba(0,0,0,0.1);">&times;</button>
        <div style="display:flex; flex-direction:column; gap:12px; width:90%; max-width:360px;">
            <button class="menu-item" id="menuRenameSlug">✏️ Đặt lại tên URL</button>
            <button class="menu-item" id="menuCopyLink">📋 Copy link chia sẻ</button>
            <button class="menu-item" id="menuQR" style="display:flex; align-items:center; gap:8px;"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2h2v2H2V2Z"/><path d="M6 0v6H0V0h6ZM5 1H1v4h4V1ZM4 12H2v2h2v-2Z"/><path d="M6 10v6H0v-6h6Zm-5 1v4h4v-4H1Zm11-9h2v2h-2V2Z"/><path d="M16 0v6h-6V0h6Zm-5 1v4h4V1h-4Zm-4 14h2v2H7v-2Zm1-1H6v-2h2v2Zm-2-1H5v-2h2v2Zm-2-1H3v-2h2v2Zm4 0h2v-2h-2v2Zm2-1h2v-2h-2v2Zm2-1h2v-2h-2v2Zm-2 1v2h-2v-2h2Zm1-3v2h-2v-2h2Zm1 0v2h2v-2h-2Z"/><path d="M16 10v6h-6v-6h6Zm-5 1v4h4v-4h-4Z"/></svg> Tạo QR chia sẻ note</button>
            <button class="menu-item" id="menuSetPassword">🔒 Đặt mật khẩu</button>
            <button class="menu-item" id="menuSetTimer">⏳ Hẹn giờ tự hủy</button>
            <button class="menu-item hidden" id="menuChangePassword">🔑 Đổi mật khẩu</button>
            <button class="menu-item hidden" id="menuRemovePassword">🔓 Xóa mật khẩu note</button>
            <button class="menu-item" id="menuDeleteNote" style="color:var(--danger);">🗑️ Xóa toàn bộ ghi chú</button>
            <?php if(isset($_SESSION['user_id'])): ?>
            <button class="menu-item" id="menuDownloadTxt">💾 Tải xuống dạng .txt</button>
            <?php endif; ?>
            <hr style="border:none; border-top:1px solid #eee; margin:5px 0;">
            <a href="/huong-dan.html" class="menu-item" style="text-decoration:none; text-align:center;">📖 Hướng dẫn sử dụng</a>
            <a href="/dang-ky" class="menu-item" style="text-decoration:none; text-align:center;">👤 Đăng ký tài khoản</a>
        </div>
    </div>

    <!-- Script for Short Link & QR Features -->
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        // --- Short Link Logic ---
        const btnShorten = document.getElementById('btnShortenLink');
        if (btnShorten) {
            btnShorten.addEventListener('click', async () => {
                const url = document.getElementById('slOriginalUrl').value.trim();
                const slug = document.getElementById('slCustomSlug').value.trim();
                const password = document.getElementById('slPassword').value.trim();
                
                if (!url) {
                    alert('Vui lòng nhập URL!');
                    return;
                }
                
                btnShorten.disabled = true;
                btnShorten.innerText = 'Đang xử lý...';
                
                try {
                    const response = await fetch('api/shorten.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            original_url: url,
                            slug: slug,
                            password: password,
                            seo_title: document.getElementById('slSeoTitle')?.value.trim(),
                            seo_image: document.getElementById('slSeoImage')?.value.trim(),
                            csrf_token: window.APP_CONFIG.csrfToken
                        })
                    });
                    
                    const data = await response.json();
                    if (data.success) {
                        document.getElementById('slResult').style.display = 'block';
                        document.getElementById('slResultUrl').value = data.short_url;
                    } else {
                        alert(data.message || 'Có lỗi xảy ra.');
                    }
                } catch (e) {
                    alert('Lỗi kết nối máy chủ.');
                }
                
                btnShorten.disabled = false;
                btnShorten.innerText = 'Rút gọn ngay';
            });
            
            const btnQuickQR = document.getElementById('btnQuickQR');
            if (btnQuickQR) {
                btnQuickQR.addEventListener('click', () => {
                    const url = document.getElementById('slResultUrl').value;
                    const qrDisplay = document.getElementById('slQuickQRDisplay');
                    const qrCanvas = document.getElementById('slQuickQRCanvas');
                    
                    if (!url) return;
                    
                    if (qrDisplay.style.display === 'block') {
                        qrDisplay.style.display = 'none';
                        return;
                    }
                    
                    qrDisplay.style.display = 'block';
                    qrCanvas.innerHTML = '';
                    
                    try {
                        const toUtf8 = (str) => {
                            let out = "", i, len = str.length, c;
                            for(i = 0; i < len; i++) {
                                c = str.charCodeAt(i);
                                if ((c >= 0x0001) && (c <= 0x007F)) { out += str.charAt(i); }
                                else if (c > 0x07FF) { out += String.fromCharCode(0xE0 | ((c >> 12) & 0x0F), 0x80 | ((c >>  6) & 0x3F), 0x80 | ((c >>  0) & 0x3F)); }
                                else { out += String.fromCharCode(0xC0 | ((c >>  6) & 0x1F), 0x80 | ((c >>  0) & 0x3F)); }
                            }
                            return out;
                        };
                        new QRCode(qrCanvas, { 
                            text: toUtf8(url), 
                            width: 250, 
                            height: 250,
                            correctLevel: QRCode.CorrectLevel.H
                        });
                    } catch (e) {
                        alert('Lỗi tạo QR Code.');
                    }
                });
            }
            
            const btnDownloadQuickQR = document.getElementById('btnDownloadQuickQR');
            if (btnDownloadQuickQR) {
                btnDownloadQuickQR.addEventListener('click', () => {
                    const domainName = window.location.hostname.replace('www.', '');
                    const qrCanvas = document.getElementById('slQuickQRCanvas');
                    const canvas = qrCanvas.querySelector('canvas');
                    if (!canvas) return;
                    
                    const link = document.createElement('a');
                    link.download = `QR_${domainName}.png`;
                    link.href = canvas.toDataURL("image/png");
                    link.click();
                });
            }
        }
        
        // --- Advanced QR Logic V2 (Hovercode Clone) ---
        let qrDebounceTimeout = null;
        
        
        // Handle Destination Tabs & Dropdown
        const destTabs = document.querySelectorAll('.dest-tab[data-dest]');
        const inputGroups = document.querySelectorAll('.dest-input-group');
        let currentDestType = 'link';
        
        const btnDestMore = document.getElementById('btnDestMore');
        const destDropdownMenu = document.getElementById('destDropdownMenu');
        
        if (btnDestMore) {
            btnDestMore.addEventListener('click', (e) => {
                e.stopPropagation();
                btnDestMore.parentElement.classList.toggle('show');
            });
            document.addEventListener('click', () => {
                btnDestMore.parentElement.classList.remove('show');
            });
        }
        
        function switchDestination(destType) {
            currentDestType = destType;
            // update tabs
            document.querySelectorAll('.dest-tab').forEach(t => t.classList.remove('active'));
            const targetTab = document.querySelector(`.dest-tab[data-dest="${destType}"]`);
            if (targetTab) {
                targetTab.classList.add('active');
            } else {
                btnDestMore.classList.add('active'); // It's from dropdown
            }
            
            // update inputs
            inputGroups.forEach(ig => ig.classList.remove('active'));
            const targetInput = document.getElementById(`input-${destType}`);
            if (targetInput) {
                targetInput.classList.add('active');
                targetInput.style.display = 'block';
            }
            inputGroups.forEach(ig => {
                if (ig.id !== `input-${destType}`) ig.style.display = 'none';
            });
            
            triggerGenerateQR();
        }
        
        destTabs.forEach(tab => {
            tab.addEventListener('click', () => switchDestination(tab.getAttribute('data-dest')));
        });
        
        if (destDropdownMenu) {
            destDropdownMenu.querySelectorAll('a').forEach(a => {
                a.addEventListener('click', (e) => {
                    e.preventDefault();
                    switchDestination(a.getAttribute('data-dest'));
                });
            });
        }
        
        
        
        // Handle Color Swatches
        function setupSwatches(swatchContainerId, inputId) {
            const container = document.getElementById(swatchContainerId);
            const input = document.getElementById(inputId);
            if (!container || !input) return;
            
            const swatches = container.querySelectorAll('.color-swatch');
            swatches.forEach(sw => {
                sw.addEventListener('click', () => {
                    swatches.forEach(s => s.classList.remove('active'));
                    sw.classList.add('active');
                    input.value = sw.getAttribute('data-color');
                    triggerGenerateQR();
                });
            });
            input.addEventListener('input', () => {
                swatches.forEach(s => s.classList.remove('active'));
                triggerGenerateQR();
            });
        }
        setupSwatches('swatchPattern', 'qrColorDark');
        setupSwatches('swatchEye', 'qrColorEye');
        setupSwatches('swatchBg', 'qrColorLight');
        
        
        
        // Handle Logo Upload
        function handleQRLogoUpload(e) {
            const file = e.target.files[0];
            if (!file) return;
            if (file.size > 2 * 1024 * 1024) {
                alert("File quá lớn! Vui lòng chọn ảnh dưới 2MB.");
                e.target.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function(event) {
                document.getElementById('qrLogoDataUrl').value = event.target.result;
                const btnClear = document.getElementById('btnClearLogo');
                if (btnClear) btnClear.style.display = 'inline-flex';
                triggerGenerateQR();
            };
            reader.readAsDataURL(file);
        }
        
        const logoFileInput = document.getElementById('qrLogoFile');
        if(logoFileInput) logoFileInput.addEventListener('change', handleQRLogoUpload);
        
        const btnClearLogo = document.getElementById('btnClearLogo');
        if(btnClearLogo) {
            btnClearLogo.addEventListener('click', () => {
                if(logoFileInput) logoFileInput.value = '';
                document.getElementById('qrLogoDataUrl').value = '';
                btnClearLogo.style.display = 'none';
                triggerGenerateQR();
            });
        }
        
        // Generate QR Payload String based on Destination
        function getQRPayload() {
            if (currentDestType === 'link') {
                return document.getElementById('qrInputLink').value.trim();
            } else if (currentDestType === 'text') {
                return document.getElementById('qrInputTextVal').value.trim();
            } else if (currentDestType === 'email') {
                const to = document.getElementById('qrInputEmailTo').value.trim();
                const sub = document.getElementById('qrInputEmailSub').value.trim();
                const body = document.getElementById('qrInputEmailBody').value.trim();
                if (!to) return '';
                return `MATMSG:TO:${to};SUB:${sub};BODY:${body};;`;
            } else if (currentDestType === 'phone') {
                const tel = document.getElementById('qrInputPhone').value.trim();
                return tel ? `tel:${tel}` : '';
            } else if (currentDestType === 'sms') {
                const to = document.getElementById('qrInputSmsTo').value.trim();
                const body = document.getElementById('qrInputSmsBody').value.trim();
                return to ? `smsto:${to}:${body}` : '';
            } else if (currentDestType === 'wifi') {
                const ssid = document.getElementById('qrInputWifiSsid').value.trim();
                const pass = document.getElementById('qrInputWifiPass').value.trim();
                const type = document.getElementById('qrInputWifiType').value;
                if (!ssid) return '';
                return `WIFI:T:${type};S:${ssid};P:${pass};;`;
            } else if (currentDestType === 'vcard') {
                const name = document.getElementById('qrInputVcardName').value.trim();
                const phone = document.getElementById('qrInputVcardPhone').value.trim();
                const email = document.getElementById('qrInputVcardEmail').value.trim();
                const org = document.getElementById('qrInputVcardOrg').value.trim();
                if (!name && !phone) return '';
                return `BEGIN:VCARD\nVERSION:3.0\nN:${name}\nTEL:${phone}\nEMAIL:${email}\nORG:${org}\nEND:VCARD`;
            }
            return '';
        }
        
        function triggerGenerateQR() {
            clearTimeout(qrDebounceTimeout);
            qrDebounceTimeout = setTimeout(() => {
                const payload = getQRPayload();
                const container = document.getElementById('advancedQrContainer');
                
                if (!payload) {
                    container.innerHTML = `
                        <svg width="40" height="40" fill="#cbd5e1" viewBox="0 0 16 16"><path d="M2 2h2v2H2V2Z"/><path d="M6 0v6H0V0h6ZM5 1H1v4h4V1ZM4 12H2v2h2v-2Z"/><path d="M6 10v6H0v-6h6Zm-5 1v4h4v-4H1Zm11-9h2v2h-2V2Z"/><path d="M10 0h6v6h-6V0Zm5 1h-4v4h4V1ZM8 1V0h1v2H8v2H7V1h1Zm0 5V4h1v2H8ZM6 8V7h1V6h1v2h1V7h5v1h-4v1H7V8H6Zm0 0v1H2V8H1v1H0V7h3v1h3Zm10 1h-1V7h1v2Zm-1 0h-1v2h2v-1h-1V9Zm-4 0h2v1h-1v1h-1V9Zm2 3v-1h-1v1h-1v1H9v1h3v-2h1Zm0 0h3v1h-2v1h-1v-2Zm-4-1v1h1v-2H7v1h2Z"/></svg>
                        <p style="color: #64748b; font-weight: 500; margin-top: 15px;">Preview</p>
                        <small style="color: #94a3b8; font-size: 0.8rem; display: block; padding: 0 20px;">Add QR code destination to see live preview</small>
                    `;
                    return;
                }
                
                const colorDark = document.getElementById('qrColorDark').value;
                const colorLight = document.getElementById('qrColorLight').value;
                let colorEye = '#000000';
                const eyeEl = document.getElementById('qrColorEye');
                if (eyeEl) colorEye = eyeEl.value;
                else colorEye = colorDark;
                
                const logoDataUrl = document.getElementById('qrLogoDataUrl').value;
                container.innerHTML = ''; // clear old
                
                let options = {
                    text: payload,
                    width: 700,
                    height: 700,
                    colorDark: colorDark,
                    colorLight: colorLight,
                    correctLevel: QRCode.CorrectLevel.H,
                    quietZone: 30,
                    quietZoneColor: colorLight,
                    PO: colorEye,
                    PI: colorEye,
                    timing_H: colorDark,
                    timing_V: colorDark,
                    dotScale: 1.0
                };
                
                
                if (logoDataUrl) {
                    options.logo = logoDataUrl;
                    options.logoWidth = 160;
                    options.logoHeight = 160;
                    options.logoBackgroundColor = colorLight;
                    options.logoBackgroundTransparent = false;
                }
                
                if (typeof QRCode !== 'undefined') {
                    new QRCode(container, options);
                }
            }, 300); // 300ms debounce
        }
        
        // Bind auto generation to all inputs
        document.querySelectorAll('.qr-dest-inputs input, .qr-dest-inputs textarea, .qr-dest-inputs select').forEach(el => {
            el.addEventListener('input', triggerGenerateQR);
            el.addEventListener('change', triggerGenerateQR);
        });
        
        // Setup Download button
        const btnDownloadQR = document.getElementById('btnDownloadAdvancedQR');
        if (btnDownloadQR) {
            btnDownloadQR.addEventListener('click', () => {
                const img = document.querySelector('#advancedQrContainer img');
                const canvas = document.querySelector('#advancedQrContainer canvas');
                let url = '';
                if (img && img.src) url = img.src;
                else if (canvas) url = canvas.toDataURL("image/png");
                
                if (url) {
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'qrcode.png';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                } else {
                    alert('Vui lòng tạo mã QR trước khi tải xuống!');
                }
            });
        }
    });
    </script>
    
    <!-- Scripts -->
    <script src="assets/js/app.js?v=12" defer></script>
    <script>
    // Auto-open external links in new window (target="_blank")
    document.addEventListener('click', function(e) {
        const link = e.target.closest('a');
        if (link) {
            const href = link.getAttribute('href');
            if (href && (href.startsWith('http://') || href.startsWith('https://'))) {
                try {
                    const linkOrigin = new URL(href).origin;
                    if (linkOrigin !== window.location.origin) {
                        link.setAttribute('target', '_blank');
                        link.setAttribute('rel', 'noopener noreferrer');
                    }
                } catch (err) {}
            }
        }
    });
    </script>
</body>
</html>
