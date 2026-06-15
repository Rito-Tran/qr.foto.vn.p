<?php
// d:\Code\qr.foto.vn\dashboard.php
require_once 'config/session.php';
require_once 'config/database.php';
require_once 'api/utils.php';

if (!isLoggedIn()) {
    header("Location: index.php");
    exit;
}

$db = getDB();
try { $db->exec("ALTER TABLE users ADD COLUMN global_page_header TEXT NULL"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN global_page_footer TEXT NULL"); } catch (Exception $e) {}

$userId = getCurrentUserId();
$role = strtolower(getCurrentUserRole());

$siteSettings = getSiteSettings($db);
$siteFont = $siteSettings['site_font'] ?: 'Inter';

// --- POST ACTIONS ---
// Action: Delete Note
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $delId = (int)$_POST['delete_id'];
        deleteNoteWithImages($db, $delId, $userId);
    }
    header("Location: dashboard.php?tab=notes");
    exit;
}

// Action: Bulk Delete Notes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete_notes'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $ids = $_POST['delete_ids'] ?? [];
        if (is_array($ids)) {
            foreach ($ids as $delId) {
                deleteNoteWithImages($db, (int)$delId, $userId);
            }
        }
    }
    header("Location: dashboard.php?tab=notes");
    exit;
}

// Action: Change Note Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_pw_id'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $noteId = (int)$_POST['change_pw_id'];
        $newPw = $_POST['new_password'] ?? '';
        if ($newPw === '') {
            $stmt = $db->prepare("UPDATE notes SET password = NULL WHERE id = ? AND user_id = ?");
            $stmt->execute([$noteId, $userId]);
        } else {
            $stmt = $db->prepare("UPDATE notes SET password = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([password_hash($newPw, PASSWORD_DEFAULT), $noteId, $userId]);
        }
    }
    header("Location: dashboard.php?tab=notes");
    exit;
}

// Action: Export All Notes as JSON
if (isset($_GET['action']) && $_GET['action'] === 'export') {
    $stmt = $db->prepare("SELECT slug, content, created_at, updated_at FROM notes WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$userId]);
    $allNotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="note_foto_export_' . date('Y-m-d') . '.json"');
    echo json_encode($allNotes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Action: Import Notes from JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_import'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '') && isset($_FILES['import_file'])) {
        $json = file_get_contents($_FILES['import_file']['tmp_name']);
        $imported = json_decode($json, true);
        if (is_array($imported)) {
            $count = 0;
            foreach ($imported as $item) {
                if (!isset($item['slug']) || !isset($item['content'])) continue;
                $chk = $db->prepare("SELECT id FROM notes WHERE slug = ?");
                $chk->execute([$item['slug']]);
                if ($chk->fetch()) continue;
                $stmt = $db->prepare("INSERT INTO notes (slug, content, user_id) VALUES (?, ?, ?)");
                $stmt->execute([$item['slug'], $item['content'], $userId]);
                $count++;
            }
            $_SESSION['import_msg'] = "Đã import thành công {$count} ghi chú.";
        } else {
            $_SESSION['import_msg'] = "File JSON không hợp lệ.";
        }
    }
    header("Location: dashboard.php?tab=notes");
    exit;
}

// Action: Extend Note Expiry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['extend_note_id'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $extendId = (int)$_POST['extend_note_id'];
        $months = (int)($_POST['extend_months'] ?? 6);
        if (in_array($months, [6, 12])) {
            $stmt = $db->prepare("UPDATE notes SET expires_at = CASE WHEN expires_at < NOW() THEN DATE_ADD(NOW(), INTERVAL ? MONTH) ELSE DATE_ADD(expires_at, INTERVAL ? MONTH) END WHERE id = ? AND user_id = ? AND expires_at IS NOT NULL");
            $stmt->execute([$months, $months, $extendId, $userId]);
        }
    }
    header("Location: dashboard.php?tab=notes");
    exit;
}

// Action: Delete Short Link
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_shortlink_id'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $delId = (int)$_POST['delete_shortlink_id'];
        $stmt = $db->prepare("DELETE FROM short_links WHERE id = ? AND user_id = ?");
        $stmt->execute([$delId, $userId]);
    }
    header("Location: dashboard.php?tab=shortlinks");
    exit;
}

// Action: Bulk Delete Short Links
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete_shortlinks'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $ids = $_POST['delete_shortlink_ids'] ?? [];
        if (is_array($ids)) {
            foreach ($ids as $delId) {
                $stmt = $db->prepare("DELETE FROM short_links WHERE id = ? AND user_id = ?");
                $stmt->execute([(int)$delId, $userId]);
            }
        }
    }
    header("Location: dashboard.php?tab=shortlinks");
    exit;
}

// Action: Manage Pages (VIP Only)
if (($role === 'vip' || $role === 'admin') && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_page'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $actionPage = $_POST['action_page'];
        if ($actionPage === 'delete' && isset($_POST['page_id'])) {
            $stmt = $db->prepare("DELETE FROM pages WHERE id = ? AND user_id = ?");
            $stmt->execute([(int)$_POST['page_id'], $userId]);
        } elseif ($actionPage === 'bulk_delete' && isset($_POST['bulk_delete_pages'])) {
            $ids = $_POST['delete_page_ids'] ?? [];
            if (is_array($ids)) {
                foreach ($ids as $delId) {
                    $stmt = $db->prepare("DELETE FROM pages WHERE id = ? AND user_id = ?");
                    $stmt->execute([(int)$delId, $userId]);
                }
            }
        } elseif ($actionPage === 'save_global') {
            $globalHeader = isset($_POST['global_page_header']) ? sanitizeHtml($_POST['global_page_header']) : null;
            $globalFooter = isset($_POST['global_page_footer']) ? sanitizeHtml($_POST['global_page_footer']) : null;
            $stmt = $db->prepare("UPDATE users SET global_page_header = ?, global_page_footer = ? WHERE id = ?");
            $stmt->execute([$globalHeader, $globalFooter, $userId]);
            $_SESSION['page_msg'] = "Đã lưu cài đặt chung toàn hệ thống!";
            header("Location: dashboard.php?tab=pages&action=global");
            exit;
        } elseif ($actionPage === 'save') {
            $pageId = $_POST['page_id'] ?? '';
            $pageSlug = preg_replace('/[^a-zA-Z0-9-\.]/', '', $_POST['slug']);
            $title = $_POST['title'] ?? '';
            $content = sanitizeHtml($_POST['content'] ?? '');
            $redirectUrl = !empty($_POST['redirect_url']) ? trim($_POST['redirect_url']) : null;
            $redirectDelay = (int)($_POST['redirect_delay'] ?? 0);
            $pageFooter = sanitizeHtml($_POST['page_footer'] ?? '');
            $seoTitle = trim($_POST['seo_title'] ?? '');
            $seoImage = trim($_POST['seo_image'] ?? '');
            
            $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?"); $stmt1->execute([$pageSlug]);
            $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ? AND id != ?"); $stmt2->execute([$pageSlug, $pageId ?: -1]);
            $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?"); $stmt3->execute([$pageSlug]);
            
            if ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch()) {
                $_SESSION['page_msg'] = "⚠️ Đường dẫn đã tồn tại! Vui lòng chọn đường dẫn khác.";
            } else {
                if (empty($pageId)) {
                    $stmt = $db->prepare("INSERT INTO pages (slug, title, content, user_id, redirect_url, redirect_delay, page_footer, seo_title, seo_image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$pageSlug, $title, $content, $userId, $redirectUrl, $redirectDelay, $pageFooter, $seoTitle, $seoImage]);
                    $_SESSION['page_msg'] = "Đã tạo trang mới!";
                } else {
                    $stmt = $db->prepare("UPDATE pages SET slug = ?, title = ?, content = ?, redirect_url = ?, redirect_delay = ?, page_footer = ?, seo_title = ?, seo_image = ? WHERE id = ? AND user_id = ?");
                    $stmt->execute([$pageSlug, $title, $content, $redirectUrl, $redirectDelay, $pageFooter, $seoTitle, $seoImage, $pageId, $userId]);
                    $_SESSION['page_msg'] = "Đã cập nhật trang!";
                }
            }
        }
    }
    header("Location: dashboard.php?tab=pages");
    exit;
}

// --- TAB, PAGINATION, SEARCH, SORT ---
$tab = $_GET['tab'] ?? 'notes';
if ($tab === 'pages' && $role !== 'vip' && $role !== 'admin') $tab = 'notes';

$search = trim($_GET['search'] ?? '');
$sort = $_GET['sort'] ?? 'newest';
$p = max(1, (int)($_GET['p'] ?? 1));
$limit = 20;
$offset = ($p - 1) * $limit;

// Total notes (for limit check)
$stmtLimit = $db->prepare("SELECT COUNT(*) FROM notes WHERE user_id = ?");
$stmtLimit->execute([$userId]);
$totalUserNotes = $stmtLimit->fetchColumn();
$maxNotes = ($role === 'free') ? 30 : 200;
$isLocked = ($role === 'free' && $totalUserNotes > $maxNotes);

$items = [];
$totalItems = 0;
$totalPages = 1;

if ($tab === 'notes') {
    $sortSql = "ORDER BY n.created_at DESC";
    if ($sort === 'az') $sortSql = "ORDER BY n.slug ASC";
    if ($sort === 'za') $sortSql = "ORDER BY n.slug DESC";
    
    $searchCond = "";
    $params = [$userId];
    if ($search !== '') {
        $searchCond = "AND (n.slug LIKE ? OR n.content LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    // Count total
    $stmtC = $db->prepare("SELECT COUNT(*) FROM notes n WHERE n.user_id = ? $searchCond");
    $stmtC->execute($params);
    $totalItems = $stmtC->fetchColumn();
    
    // Fetch items
    $stmt = $db->prepare("SELECT n.*, 
        (SELECT COUNT(*) FROM images i WHERE i.note_id = n.id) as img_count,
        (SELECT COALESCE(SUM(size_bytes), 0) FROM images i WHERE i.note_id = n.id) as img_size,
        LENGTH(COALESCE(n.content, '')) as content_length
        FROM notes n WHERE n.user_id = ? $searchCond $sortSql LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    
} elseif ($tab === 'shortlinks') {
    $sortSql = "ORDER BY id DESC";
    if ($sort === 'az') $sortSql = "ORDER BY slug ASC";
    if ($sort === 'za') $sortSql = "ORDER BY slug DESC";
    
    $searchCond = "";
    $params = [$userId];
    if ($search !== '') {
        $searchCond = "AND (slug LIKE ? OR original_url LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $stmtC = $db->prepare("SELECT COUNT(*) FROM short_links WHERE user_id = ? $searchCond");
    $stmtC->execute($params);
    $totalItems = $stmtC->fetchColumn();
    
    $stmt = $db->prepare("SELECT * FROM short_links WHERE user_id = ? $searchCond $sortSql LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    
} elseif ($tab === 'pages') {
    $sortSql = "ORDER BY created_at DESC";
    if ($sort === 'az') $sortSql = "ORDER BY slug ASC";
    if ($sort === 'za') $sortSql = "ORDER BY slug DESC";
    
    $searchCond = "";
    $params = [$userId];
    if ($search !== '') {
        $searchCond = "AND (slug LIKE ? OR title LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $stmtC = $db->prepare("SELECT COUNT(*) FROM pages WHERE user_id = ? $searchCond");
    $stmtC->execute($params);
    $totalItems = $stmtC->fetchColumn();
    
    $stmt = $db->prepare("SELECT * FROM pages WHERE user_id = ? $searchCond $sortSql LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    
    $editPage = null;
    if (isset($_GET['edit_page'])) {
        $stmtEdit = $db->prepare("SELECT * FROM pages WHERE id = ? AND user_id = ?");
        $stmtEdit->execute([(int)$_GET['edit_page'], $userId]);
        $editPage = $stmtEdit->fetch();
    }
    
    $stmtG = $db->prepare("SELECT global_page_header, global_page_footer FROM users WHERE id = ?");
    $stmtG->execute([$userId]);
    $globalSettings = $stmtG->fetch();
    $globalHeader = $globalSettings['global_page_header'] ?? '';
    $globalFooter = $globalSettings['global_page_footer'] ?? '';
    
    $pageMsg = $_SESSION['page_msg'] ?? '';
    unset($_SESSION['page_msg']);
}

$totalPages = ceil($totalItems / $limit);
if ($totalPages < 1) $totalPages = 1;

?>
<!DOCTYPE html>
<html lang="vi" data-theme="<?= htmlspecialchars($_COOKIE['theme'] ?? 'dark') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= htmlspecialchars($siteSettings['site_title'] ?? '') ?></title>
    <?php if(!empty($siteSettings['site_favicon'])): ?>
    <link rel="icon" href="<?= htmlspecialchars($siteSettings['site_favicon']) ?>">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=<?= urlencode($siteFont) ?>:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime('assets/css/style.css') ?>">
    <style>
        body { font-family: '<?= htmlspecialchars($siteFont) ?>', sans-serif !important; display: flex; flex-direction: column; padding: 0; min-height: 100vh; }
        .admin-layout { display: flex; flex: 1; }
        .sidebar { width: 250px; background: var(--glass-bg); border-right: 1px solid var(--glass-border); padding: 20px; display: flex; flex-direction: column; gap: 10px; }
        .sidebar a { display: block; padding: 10px 15px; text-decoration: none; color: var(--text-main); border-radius: 8px; font-weight: 500; transition: background 0.2s; }
        .sidebar a:hover, .sidebar a.active { background: rgba(0,0,0,0.05); color: var(--primary); font-weight: bold; }
        [data-theme="dark"] .sidebar a:hover, [data-theme="dark"] .sidebar a.active { background: rgba(255,255,255,0.05); }
        .main-content { flex: 1; padding: 30px; overflow-y: auto; background: var(--bg-gradient); }
        .table { width: 100%; border-collapse: collapse; margin-top: 15px; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table th, .table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; font-size: 0.9rem; color: #444; }
        .table th { background: #f8f9fa; font-weight: 600; color: #333; }
        [data-theme="dark"] .table { background: #1e1f20; }
        [data-theme="dark"] .table th { background: #282a2c; color: #e3e3e3; border-bottom: 1px solid #333; }
        [data-theme="dark"] .table td { border-bottom: 1px solid #333; color: #e3e3e3; }
        .alert { padding: 15px; background: rgba(255, 107, 107, 0.2); border: 1px solid var(--danger); border-radius: 8px; margin-bottom: 15px; color: #b33939; }
        [data-theme="dark"] .alert { background: rgba(255, 107, 107, 0.1); color: #ffbaba; }
        .alert-success { padding: 12px; background: rgba(46, 204, 113, 0.15); border: 1px solid #2ecc71; border-radius: 8px; margin-bottom: 15px; color: #27ae60; }
        [data-theme="dark"] .alert-success { background: rgba(46, 204, 113, 0.1); color: #8cf2b1; }
        .badge { padding: 3px 6px; border-radius: 8px; font-size: 0.75rem; background: rgba(0,0,0,0.05); }
        [data-theme="dark"] .badge { background: rgba(255,255,255,0.1); color: #fff; }
        .filter-bar { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; background: rgba(0,0,0,0.02); padding: 15px; border-radius: 8px; border: 1px solid var(--glass-border); align-items: center; }
        .filter-bar input, .filter-bar select { padding: 8px 12px; border-radius: 6px; border: 1px solid #ddd; outline: none; }
        [data-theme="dark"] .filter-bar input, [data-theme="dark"] .filter-bar select { background: #282a2c; color: #e3e3e3; border: 1px solid #444; }
        .pagination { display: flex; gap: 5px; margin-top: 20px; flex-wrap: wrap; }
        .pagination a { padding: 6px 12px; border-radius: 6px; border: 1px solid #ddd; text-decoration: none; color: var(--text-main); background: #fff; }
        .pagination a.active { background: var(--primary); color: #fff; border-color: var(--primary); }
        [data-theme="dark"] .pagination a { background: #282a2c; border-color: #444; color: #e3e3e3; }
        [data-theme="dark"] .pagination a.active { background: var(--primary); color: #fff; border-color: var(--primary); }
        
        @media (max-width: 768px) { 
            .admin-layout { flex-direction: column; } 
            .sidebar { width: 100%; border-right: none; border-bottom: 1px solid var(--glass-border); flex-direction: row; overflow-x: auto; white-space: nowrap; padding: 10px; } 
            .main-content { padding: 15px; }
            .table th:nth-child(4), .table td:nth-child(4), .table th:nth-child(5), .table td:nth-child(5) { display: none; }
        }
    </style>
</head>
<body>
    <header class="glass-header" style="border-radius: 0; box-shadow: none; border-bottom: 1px solid var(--glass-border);">
        <?php if(!empty($siteSettings['site_logo'])): ?>
            <div class="logo"><img src="<?= htmlspecialchars($siteSettings['site_logo']) ?>" alt="Logo" style="max-height: 40px; display: block;"></div>
        <?php else: ?>
            <div class="logo">QR<span>.foto.vn</span></div>
        <?php endif; ?>
        <div class="actions">
            <button type="button" id="themeToggleBtn" class="btn btn-ghost" title="Giao diện Sáng/Tối" style="font-size: 1.2rem; padding: 4px 8px;">🌓</button>
            <span class="btn btn-ghost" style="cursor:default; padding: 8px 4px; font-weight:bold; color:var(--primary);">👤 <?= htmlspecialchars(mb_substr(getCurrentUsername(), 0, 5)) ?></span>
            <button id="btnProfile" class="btn btn-ghost">👤 Thông tin</button>
            <a href="index.php" class="btn btn-outline">Trang chủ</a>
            <a href="api/auth.php?action=logout" class="btn btn-ghost text-red">Thoát</a>
        </div>
    </header>

    <div class="admin-layout">
        <aside class="sidebar">
            <a href="?tab=notes" class="<?= $tab === 'notes' ? 'active' : '' ?>">📝 Quản lý Ghi chú</a>
            <a href="?tab=shortlinks" class="<?= $tab === 'shortlinks' ? 'active' : '' ?>">🔗 Quản lý Link Rút gọn</a>
            <?php if($role === 'vip' || $role === 'admin'): ?>
            <a href="?tab=pages" class="<?= $tab === 'pages' ? 'active' : '' ?>">🌐 Quản lý Landing Page (VIP)</a>
            <?php endif; ?>
        </aside>

        <main class="main-content">
            <?php if(isset($_SESSION['import_msg'])): ?>
                <div class="alert-success"><?= htmlspecialchars($_SESSION['import_msg']) ?></div>
                <?php unset($_SESSION['import_msg']); ?>
            <?php endif; ?>
            
            <?php if($isLocked): ?>
                <div class="alert"><strong>Tài khoản bị giới hạn!</strong> Vui lòng xóa bớt ghi chú (Hiện có: <?= $totalUserNotes ?>/<?= $maxNotes ?>).</div>
            <?php endif; ?>

            <!-- BỘ LỌC TÌM KIẾM VÀ SẮP XẾP -->
            <form method="GET" class="filter-bar">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Từ khóa..." style="flex: 1; min-width: 150px;">
                <select name="sort">
                    <option value="newest" <?= $sort==='newest'?'selected':'' ?>>🕒 Mới nhất</option>
                    <option value="az" <?= $sort==='az'?'selected':'' ?>>🔤 A-Z</option>
                    <option value="za" <?= $sort==='za'?'selected':'' ?>>🔤 Z-A</option>
                </select>
                <button type="submit" class="btn btn-primary">Lọc</button>
                <a href="dashboard.php?tab=<?= htmlspecialchars($tab) ?>" class="btn btn-outline">Xóa</a>
            </form>

            <?php if($tab === 'notes'): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 15px; flex-wrap:wrap; gap:10px;">
                    <h2 style="margin:0;">Danh sách Ghi chú (<?= $totalItems ?>)</h2>
                    <div style="display:flex; gap:10px;">
                        <button id="btnDownloadAllTxt" class="btn btn-outline" style="font-size:0.85rem;">📥 Tải tất cả (.txt)</button>
                        <a href="dashboard.php?action=export" class="btn btn-outline" style="font-size:0.85rem;">📦 Export JSON</a>
                        <button id="btnImportToggle" class="btn btn-outline" style="font-size:0.85rem;">📂 Import JSON</button>
                    </div>
                </div>
                
                <form method="POST" enctype="multipart/form-data" id="importForm" class="hidden" style="margin-bottom:15px; padding:12px; background:rgba(0,0,0,0.03); border-radius:8px;">
                    <?= csrfField() ?>
                    <input type="hidden" name="action_import" value="1">
                    <input type="file" name="import_file" accept=".json" required style="margin-bottom:10px;">
                    <button type="submit" class="btn btn-primary">Thực hiện Import</button>
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('importForm').classList.add('hidden')">Hủy</button>
                </form>

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <button type="button" class="btn btn-outline text-red" onclick="bulkDelete('cb-note', 'bulkDeleteNotesForm', 'delete_ids[]')">🗑️ Xóa đã chọn</button>
                    <!-- Keep existing pagination or anything else if needed, though they are usually at bottom -->
                </div>
                <div style="overflow-x: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input type="checkbox" onclick="toggleSelectAll(this, 'cb-note')"></th>
                                <th>Slug</th>
                                <th>Thông tin</th>
                                <th>Mật khẩu</th>
                                <th>Ngày tạo</th>
                                <th>Hết hạn</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $n): 
                                $isExpired = $n['expires_at'] && strtotime($n['expires_at']) < time();
                            ?>
                            <tr style="<?= $isExpired ? 'opacity: 0.6;' : '' ?>">
                                <td><input type="checkbox" class="cb-note" value="<?= $n['id'] ?>"></td>
                                <td>
                                    <a href="/<?= htmlspecialchars($n['slug']) ?>" target="_blank" style="color:var(--primary); text-decoration:none; font-weight:500;">/<?= htmlspecialchars($n['slug']) ?></a>
                                    <?php if($isExpired): ?><span class="badge" style="color:var(--danger)">Hết hạn</span><?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge">👁️ <?= $n['views'] ?></span>
                                    <span class="badge">📝 <?= number_format($n['content_length']) ?>b</span>
                                    <span class="badge">🖼️ <?= $n['img_count'] ?> (<?= number_format($n['img_size']/1024,1) ?>KB)</span>
                                </td>
                                <td>
                                    <?php if($n['password']): ?>
                                        <span class="badge" style="color:#2ecc71;">🔒 Đã đặt</span>
                                        <button class="btn btn-ghost" style="padding:2px 6px; font-size:0.75rem;" onclick="document.getElementById('pw_form_<?= $n['id'] ?>').classList.toggle('hidden')">Đổi</button>
                                    <?php else: ?>
                                        <span class="badge" style="color:#e74c3c;">🔓 Trống</span>
                                        <button class="btn btn-ghost" style="padding:2px 6px; font-size:0.75rem;" onclick="document.getElementById('pw_form_<?= $n['id'] ?>').classList.toggle('hidden')">Đặt</button>
                                    <?php endif; ?>
                                    <form method="POST" id="pw_form_<?= $n['id'] ?>" class="hidden" style="margin-top:5px; display:flex; gap:4px;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="change_pw_id" value="<?= $n['id'] ?>">
                                        <input type="password" name="new_password" placeholder="Mật khẩu mới (trống=xóa)" style="width:130px; padding:4px; font-size:0.8rem; border:1px solid #ccc; border-radius:4px;">
                                        <button type="submit" class="btn btn-outline" style="padding:4px 8px; font-size:0.8rem;">Lưu</button>
                                    </form>
                                </td>
                                <td><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></td>
                                <td>
                                    <?php if($n['expires_at']): ?>
                                        <?= date('d/m/Y', strtotime($n['expires_at'])) ?>
                                        <form method="POST" style="display:inline-block; margin-left:5px;">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="extend_note_id" value="<?= $n['id'] ?>">
                                            <select name="extend_months" style="padding:2px; font-size:0.75rem;">
                                                <option value="6">+6T</option>
                                                <option value="12">+1N</option>
                                            </select>
                                            <button type="submit" class="btn btn-outline" style="padding:2px 6px; font-size:0.75rem;">Gia hạn</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:#aaa;">Vĩnh viễn</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Xóa ghi chú này? (Bao gồm cả ảnh)');" style="margin:0;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="delete_id" value="<?= $n['id'] ?>">
                                        <button type="submit" class="btn btn-ghost text-red" style="padding: 4px 8px;">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif($tab === 'shortlinks'): ?>
                <h2 style="margin-bottom: 15px;">Danh sách Link Rút gọn (<?= $totalItems ?>)</h2>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <button type="button" class="btn btn-outline text-red" onclick="bulkDelete('cb-shortlink', 'bulkDeleteShortlinksForm', 'delete_shortlink_ids[]')">🗑️ Xóa đã chọn</button>
                </div>
                <div style="overflow-x: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input type="checkbox" onclick="toggleSelectAll(this, 'cb-shortlink')"></th>
                                <th>Slug</th>
                                <th>URL Gốc (Đích)</th>
                                <th>Mật khẩu</th>
                                <th>Lượt Click</th>
                                <th>Ngày tạo</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $s): 
                                $isSExpired = $s['expires_at'] && strtotime($s['expires_at']) < time();
                            ?>
                            <tr style="<?= $isSExpired ? 'opacity: 0.6;' : '' ?>">
                                <td><input type="checkbox" class="cb-shortlink" value="<?= $s['id'] ?>"></td>
                                <td>
                                    <a href="/<?= htmlspecialchars($s['slug']) ?>" target="_blank" style="color:var(--primary); text-decoration:none; font-weight:500;">/<?= htmlspecialchars($s['slug']) ?></a>
                                    <?php if($isSExpired): ?><span class="badge" style="color:var(--danger)">Hết hạn</span><?php endif; ?>
                                </td>
                                <td><div style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars($s['original_url']) ?>"><a href="<?= htmlspecialchars($s['original_url']) ?>" target="_blank" style="color:#666; font-size:0.85rem;"><?= htmlspecialchars($s['original_url']) ?></a></div></td>
                                <td>
                                    <?php if($s['password']): ?><span class="badge" style="color:#2ecc71;">🔒 Đã đặt</span><?php else: ?><span class="badge" style="color:#aaa;">🔓 Trống</span><?php endif; ?>
                                </td>
                                <td><span class="badge">👁️ <?= $s['views'] ?></span></td>
                                <td><?= date('d/m/Y', strtotime($s['created_at'])) ?></td>
                                <td>
                                    <div style="display:inline-flex; gap: 5px;">
                                        <button type="button" class="btn btn-ghost" style="padding: 4px 8px;" onclick="openEditShortLinkModal(<?= $s['id'] ?>, '<?= htmlspecialchars($s['slug'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['original_url'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['seo_title'] ?? '', ENT_QUOTES) ?>', '<?= htmlspecialchars($s['seo_image'] ?? '', ENT_QUOTES) ?>')">Sửa</button>
                                        <form method="POST" onsubmit="return confirm('Xóa link rút gọn này?');" style="margin:0;">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="delete_shortlink_id" value="<?= $s['id'] ?>">
                                            <button type="submit" class="btn btn-ghost text-red" style="padding: 4px 8px;">Xóa</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif($tab === 'pages'): 
                $isFormView = (isset($_GET['action']) && $_GET['action'] === 'create') || $editPage;
                $isGlobalView = isset($_GET['action']) && $_GET['action'] === 'global';
            ?>
                <h2 style="margin-bottom: 15px;">Quản lý Landing Page (<?= $totalItems ?>)</h2>
                <?php if(!empty($pageMsg)): ?>
                    <div class="alert-success"><?= htmlspecialchars($pageMsg) ?></div>
                <?php endif; ?>

                <div style="margin-bottom: 20px; display: flex; gap: 10px;">
                    <a href="?tab=pages" class="btn <?= (!$isFormView && !$isGlobalView) ? 'btn-primary' : 'btn-outline' ?>">📋 Danh sách Trang</a>
                    <a href="?tab=pages&action=create" class="btn <?= $isFormView ? 'btn-primary' : 'btn-outline' ?>">➕ Tạo Trang Mới</a>
                    <a href="?tab=pages&action=global" class="btn <?= $isGlobalView ? 'btn-primary' : 'btn-outline' ?>">⚙️ Cài đặt chung</a>
                </div>

                <?php if ($isGlobalView): ?>
                <form method="POST" style="background: rgba(0,0,0,0.02); padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid var(--glass-border);">
                    <h3>⚙️ Cài đặt Header / Footer Chung</h3>
                    <p style="color:#666; font-size:0.9rem; margin-bottom:15px;">Những nội dung này sẽ được tự động chèn vào <strong>TẤT CẢ</strong> các Landing Page của bạn.</p>
                    <input type="hidden" name="action_page" value="save_global">
                    <?= csrfField() ?>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Global Header (Hiển thị trên cùng trang)</label>
                        <textarea id="globalHeaderEditor" name="global_page_header"><?= htmlspecialchars($globalHeader ?? '') ?></textarea>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Global Footer (Hiển thị dưới cùng trang)</label>
                        <textarea id="globalFooterEditor" name="global_page_footer"><?= htmlspecialchars($globalFooter ?? '') ?></textarea>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary">Lưu cài đặt chung</button>
                    </div>
                </form>

                <?php elseif ($isFormView): ?>
                <form method="POST" style="background: rgba(0,0,0,0.02); padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid var(--glass-border);">
                    <h3><?= $editPage ? 'Chỉnh sửa Trang' : 'Tạo Trang Mới' ?></h3>
                    <input type="hidden" name="action_page" value="save">
                    <?= csrfField() ?>
                    <?php if($editPage): ?><input type="hidden" name="page_id" value="<?= $editPage['id'] ?>"><?php endif; ?>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Đường dẫn (Slug)</label>
                        <input type="text" name="slug" value="<?= htmlspecialchars($editPage['slug'] ?? '') ?>" placeholder="VD: san-pham-1" required style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                        <small style="color:#666;">Sẽ hiển thị thành: <?= $_SERVER['HTTP_HOST'] ?? 'QR.foto.vn' ?>/slug</small>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Tiêu đề (Title)</label>
                        <input type="text" name="title" value="<?= htmlspecialchars($editPage['title'] ?? '') ?>" placeholder="Nhập tiêu đề trang..." required style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px; color:var(--text-muted);">Tiêu đề SEO (Hiển thị khi Share Facebook/Zalo) (Tùy chọn)</label>
                        <input type="text" name="seo_title" value="<?= htmlspecialchars($editPage['seo_title'] ?? '') ?>" placeholder="VD: Khám phá sản phẩm mới..." style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px; color:var(--text-muted);">Link ảnh Banner SEO (Tùy chọn)</label>
                        <input type="url" name="seo_image" value="<?= htmlspecialchars($editPage['seo_image'] ?? '') ?>" placeholder="VD: https://domain.com/banner.jpg" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                        <div style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
                            <?php if($editPage): ?>
                            <button type="button" class="btn btn-outline" style="font-size: 0.85rem; padding: 4px 10px;" onclick="createQRForPage('<?= htmlspecialchars($editPage['slug']) ?>')">🔲 Tạo mã QR cho Trang này</button>
                            <button type="button" class="btn btn-outline" style="font-size: 0.85rem; padding: 4px 10px;" onclick="createShortLinkForPage('<?= htmlspecialchars($editPage['slug']) ?>')">🔗 Tạo Link Rút Gọn cho Trang này</button>
                            <?php else: ?>
                            <span style="font-size: 0.85rem; color: #888;">(Vui lòng "Tạo trang" trước khi tạo QR/Link rút gọn)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="margin-bottom: 15px; display: flex; gap: 15px; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 200px;">
                            <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">URL Chuyển hướng (Tùy chọn)</label>
                            <input type="url" name="redirect_url" value="<?= htmlspecialchars($editPage['redirect_url'] ?? '') ?>" placeholder="VD: https://google.com" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                        </div>
                        <div style="width: 150px; min-width: 150px;">
                            <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Số giây trễ</label>
                            <input type="number" name="redirect_delay" value="<?= (int)($editPage['redirect_delay'] ?? 0) ?>" min="0" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ccc;">
                        </div>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Nội dung chính (HTML)</label>
                        <textarea id="pageContentEditor" name="content"><?= htmlspecialchars($editPage['content'] ?? '') ?></textarea>
                    </div>
                    
                    <h3 style="margin-top: 30px; margin-bottom: 15px; font-size: 1.1rem; border-bottom: 1px solid #ddd; padding-bottom: 5px;">Khu vực Footer / Widget</h3>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; font-size:0.9rem; margin-bottom:5px;">Footer riêng của trang này</label>
                        <textarea id="pageFooterEditor" name="page_footer"><?= htmlspecialchars($editPage['page_footer'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary"><?= $editPage ? 'Lưu thay đổi' : 'Tạo trang' ?></button>
                        <a href="dashboard.php?tab=pages" class="btn btn-outline">Hủy bỏ</a>
                    </div>
                </form>
                <?php else: ?>

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <button type="button" class="btn btn-outline text-red" onclick="bulkDelete('cb-page', 'bulkDeletePagesForm', 'delete_page_ids[]')">🗑️ Xóa đã chọn</button>
                </div>
                <div style="overflow-x: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input type="checkbox" onclick="toggleSelectAll(this, 'cb-page')"></th>
                                <th>Slug</th>
                                <th>Tiêu đề</th>
                                <th>Lượt xem</th>
                                <th>Ngày tạo</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $p): ?>
                            <tr>
                                <td><input type="checkbox" class="cb-page" value="<?= $p['id'] ?>"></td>
                                <td><a href="/<?= htmlspecialchars($p['slug']) ?>" target="_blank" style="color:var(--primary); text-decoration:none; font-weight:500;">/<?= htmlspecialchars($p['slug']) ?></a></td>
                                <td><?= htmlspecialchars($p['title']) ?></td>
                                <td><span class="badge">👁️ <?= number_format($p['views'] ?? 0) ?></span></td>
                                <td><?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></td>
                                <td>
                                    <div style="display:inline-flex; gap: 5px;">
                                        <a href="dashboard.php?tab=pages&edit_page=<?= $p['id'] ?>" class="btn btn-ghost" style="padding: 2px 8px; font-size: 0.8rem;">Sửa</a>
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="action_page" value="delete">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="page_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-ghost text-red" style="padding: 2px 8px; font-size: 0.8rem;" onclick="return confirm('Bạn có chắc chắn muốn xóa trang này?')">Xóa</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

            <?php endif; ?>

            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="?tab=<?= htmlspecialchars($tab) ?>&search=<?= urlencode($search) ?>&sort=<?= urlencode($sort) ?>&p=<?= $i ?>" class="<?= $p === $i ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>

            <div class="info-footer" style="margin-top: 40px; text-align: center; color: var(--text-muted); border-top: 1px solid var(--glass-border); padding-top: 20px;">
                <small><?= htmlspecialchars($siteSettings['site_dashboard_hint'] ?? 'Hệ thống tự động dọn dẹp ghi chú rác. Ghi chú có mật khẩu sẽ được lưu trữ an toàn.') ?></small>
            </div>
        </main>
    </div>

    <!-- MODALS -->
    <!-- User Profile Modal -->
    <div id="profileModal" class="modal hidden">
        <div class="modal-content glass-panel" style="max-width: 400px;">
            <span class="close" onclick="closeProfileModal()">&times;</span>
            <h3>👤 Thông tin tài khoản</h3>
            <div style="margin-top: 15px;">
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Tên đăng nhập (Username):</label>
                <input type="text" id="profUsername" readonly style="background:#f0f0f0; cursor:not-allowed; width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:12px;">
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Email:</label>
                <input type="email" id="profEmail" placeholder="Chưa cập nhật" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:12px;">
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Số điện thoại:</label>
                <input type="text" id="profPhone" placeholder="Chưa cập nhật" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:12px;">
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Loại tài khoản:</label>
                <p id="profRole" style="font-weight:700; color:var(--primary); margin-bottom:12px;"></p>
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Ngày đăng ký:</label>
                <p id="profCreatedAt" style="font-size:0.85rem; color:#666; margin-bottom:12px;"></p>
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Liên kết mạng xã hội:</label>
                <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:12px; font-size:0.85rem;">
                    <div id="statusGoogle" style="padding:6px 10px; border-radius:6px; font-weight:600;"></div>
                    <div id="statusFacebook" style="padding:6px 10px; border-radius:6px; font-weight:600;"></div>
                </div>
                
                <hr style="border:none; border-top:1px solid #eee; margin:15px 0;">
                
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Đổi mật khẩu mới (Để trống nếu không đổi):</label>
                <input type="password" id="profCurrentPassword" placeholder="Mật khẩu hiện tại" autocomplete="current-password" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:8px;">
                <input type="password" id="profNewPassword" placeholder="Nhập mật khẩu mới" autocomplete="new-password" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:15px;">
                
                <button id="btnSaveProfile" class="btn btn-primary w-100">Lưu thay đổi</button>
            </div>
        </div>
    </div>

    <!-- Edit Shortlink Modal -->
    <div id="editShortlinkModal" class="modal hidden">
        <div class="modal-content glass-panel" style="max-width: 450px;">
            <span class="close" onclick="closeEditShortlinkModal()">&times;</span>
            <h3>Sửa Link Rút gọn</h3>
            <div style="margin-top: 15px;">
                <input type="hidden" id="editShortlinkId">
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">Đường dẫn (Slug):</label>
                <div style="display:flex; align-items:center; gap:5px; margin-bottom:12px;">
                    <span style="font-size:0.9rem; color:#666;">/</span>
                    <input type="text" id="editShortlinkSlug" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd;">
                </div>
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px;">URL Gốc (Đích):</label>
                <input type="url" id="editShortlinkOriginal" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:12px;">
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px; color:var(--text-muted);">Tiêu đề SEO (Hiển thị khi chia sẻ):</label>
                <input type="text" id="editShortlinkSeoTitle" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:12px;" placeholder="Tùy chọn">
                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:4px; color:var(--text-muted);">Link ảnh Banner SEO (Tùy chọn):</label>
                <input type="url" id="editShortlinkSeoImage" style="width:100%; padding:10px; border-radius:8px; border:1px solid #ddd; margin-bottom:15px;" placeholder="Tùy chọn">
                <button id="btnSaveShortlink" class="btn btn-primary w-100">Lưu thay đổi</button>
            </div>
        </div>
    </div>

    <script>
    // Profile Modal Logic
    const profileModal = document.getElementById('profileModal');
    document.getElementById('btnProfile').addEventListener('click', async () => {
        try {
            const res = await fetch('api/auth.php?action=me');
            const data = await res.json();
            if (data.success) {
                const u = data.data;
                document.getElementById('profUsername').value = u.username;
                document.getElementById('profEmail').value = u.email || '';
                document.getElementById('profPhone').value = u.phone || '';
                document.getElementById('profRole').textContent = u.role.toUpperCase() + (u.role==='vip' && u.vip_expires_at ? ' (Đến: '+new Date(u.vip_expires_at).toLocaleDateString('vi-VN')+')' : '');
                document.getElementById('profCreatedAt').textContent = new Date(u.created_at).toLocaleString('vi-VN');
                
                const gBadge = document.getElementById('statusGoogle');
                if(u.google_id) { gBadge.textContent='✓ Google'; gBadge.style.background='#d4edda'; gBadge.style.color='#155724'; }
                else { gBadge.textContent='✗ Google'; gBadge.style.background='#f8d7da'; gBadge.style.color='#721c24'; }
                
                const fBadge = document.getElementById('statusFacebook');
                if(u.facebook_id) { fBadge.textContent='✓ Facebook'; fBadge.style.background='#d4edda'; fBadge.style.color='#155724'; }
                else { fBadge.textContent='✗ Facebook'; fBadge.style.background='#f8d7da'; fBadge.style.color='#721c24'; }
                
                profileModal.classList.remove('hidden');
            } else alert('Lỗi tải thông tin!');
        } catch(e) { alert('Lỗi kết nối!'); }
    });

    function closeProfileModal() {
        profileModal.classList.add('hidden');
    }

    document.getElementById('btnSaveProfile').addEventListener('click', async () => {
        const phone = document.getElementById('profPhone').value;
        const newPassword = document.getElementById('profNewPassword').value;
        const currentPassword = document.getElementById('profCurrentPassword').value;
        try {
            const res = await fetch('api/auth.php?action=update_profile', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': '<?= generateCsrfToken() ?>' },
                body: JSON.stringify({ phone, new_password: newPassword, current_password: currentPassword })
            });
            const data = await res.json();
            alert(data.message);
            if (data.success) {
                document.getElementById('profCurrentPassword').value = '';
                document.getElementById('profNewPassword').value = '';
                closeProfileModal();
            }
        } catch(e) { alert('Lỗi kết nối!'); }
    });

    // Import Note Toggle
    const btnImport = document.getElementById('btnImportToggle');
    if (btnImport) {
        btnImport.addEventListener('click', () => {
            document.getElementById('importForm').classList.toggle('hidden');
        });
    }

    // Download All
    const btnDownload = document.getElementById('btnDownloadAllTxt');
    if (btnDownload) {
        btnDownload.addEventListener('click', async () => {
            try {
                const res = await fetch('dashboard.php?action=export');
                const notes = await res.json();
                let text = '=== QR.foto.vn - Tất cả ghi chú ===\n';
                text += 'Xuất ngày: ' + new Date().toLocaleString('vi-VN') + '\n\n';
                notes.forEach((n) => {
                    text += '━━━ /' + n.slug + ' ━━━\n';
                    try {
                        const parsed = JSON.parse(n.content);
                        if (parsed.title) text += 'Tiêu đề: ' + parsed.title + '\n';
                        if (parsed.blocks) parsed.blocks.forEach(b => { text += b + '\n'; });
                    } catch(e) {
                        text += n.content + '\n';
                    }
                    text += '\n';
                });
                const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'all_notes_' + new Date().toISOString().slice(0,10) + '.txt';
                a.click();
            } catch(e) { alert('Lỗi tải xuống!'); }
        });
    }

    // Edit Shortlink Logic
    const editShortlinkModal = document.getElementById('editShortlinkModal');
    function openEditShortLinkModal(id, slug, originalUrl, seoTitle = '', seoImage = '') {
        document.getElementById('editShortlinkId').value = id;
        document.getElementById('editShortlinkSlug').value = slug;
        document.getElementById('editShortlinkOriginal').value = originalUrl;
        document.getElementById('editShortlinkSeoTitle').value = seoTitle;
        document.getElementById('editShortlinkSeoImage').value = seoImage;
        editShortlinkModal.classList.remove('hidden');
    }
    function closeEditShortlinkModal() {
        editShortlinkModal.classList.add('hidden');
    }
    const btnSaveShortlink = document.getElementById('btnSaveShortlink');
    if (btnSaveShortlink) {
        btnSaveShortlink.addEventListener('click', async () => {
            const id = document.getElementById('editShortlinkId').value;
            const newSlug = document.getElementById('editShortlinkSlug').value;
            const newOriginal = document.getElementById('editShortlinkOriginal').value;
            const newSeoTitle = document.getElementById('editShortlinkSeoTitle').value;
            const newSeoImage = document.getElementById('editShortlinkSeoImage').value;
            
            if (!newSlug || !newOriginal) {
                alert('Vui lòng nhập đầy đủ thông tin!');
                return;
            }
            try {
                const res = await fetch('api/edit_shortlink.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ link_id: id, slug: newSlug, original_url: newOriginal, seo_title: newSeoTitle, seo_image: newSeoImage })
                });
                const data = await res.json();
                alert(data.message);
                if (data.success) window.location.reload();
            } catch(e) { alert('Lỗi kết nối khi lưu!'); }
        });
    }

    // Pages specific logic
    <?php if(($role === 'vip' || $role === 'admin') && $tab === 'pages'): ?>
    function createQRForPage(slug) {
        const url = window.location.origin + '/' + slug;
        fetch('api/create_qr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ type: 'url', data: url, csrf_token: '<?= generateCsrfToken() ?>' })
        }).then(r=>r.json()).then(data => {
            if(data.success) {
                alert('Tạo QR thành công! Mã QR mới đã được lưu vào hệ thống.');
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
                alert('Tạo Link rút gọn thành công: /' + data.data.slug + '\nLink đã được lưu vào danh sách Short Links.');
                window.location.reload();
            } else alert('Lỗi: ' + data.message);
        });
    }
    <?php endif; ?>
    </script>

    <?php if(($role === 'vip' || $role === 'admin') && $tab === 'pages'): ?>
    <script src="https://cdn.tiny.cloud/1/7bstkakbe2g0bwp6wjdjyb4lb3oe5fik7ylqg2r2qmktryco/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
    <script>
      tinymce.init({
        selector: '#pageContentEditor, #pageFooterEditor, #globalHeaderEditor, #globalFooterEditor',
        height: 500,
        plugins: 'preview importcss searchreplace autolink autosave save directionality code visualblocks visualchars fullscreen image link media template codesample table charmap pagebreak nonbreaking anchor insertdatetime advlist lists wordcount help charmap quickbars emoticons',
        menubar: 'file edit view insert format tools table help',
        toolbar: 'undo redo | bold italic underline strikethrough | fontfamily fontsize blocks | alignleft aligncenter alignright alignjustify | outdent indent |  numlist bullist | forecolor backcolor removeformat | pagebreak | charmap emoticons | fullscreen  preview save print | insertfile image media template link anchor codesample | ltr rtl',
        toolbar_sticky: true,
        image_advtab: true,
        content_style: 'body { font-family:Helvetica,Arial,sans-serif; font-size:16px }'
      });
    </script>
    <?php endif; ?>

    <script>
    // Bulk Delete Logic
    function toggleSelectAll(source, className) {
        const checkboxes = document.querySelectorAll('.' + className);
        for (let i = 0; i < checkboxes.length; i++) {
            checkboxes[i].checked = source.checked;
        }
    }

    function bulkDelete(cbClass, formId, inputName) {
        const checked = document.querySelectorAll('.' + cbClass + ':checked');
        if (checked.length === 0) { alert('Vui lòng chọn ít nhất 1 mục để xóa'); return; }
        if (!confirm('Bạn có chắc muốn xóa ' + checked.length + ' mục đã chọn?')) return;
        
        const form = document.getElementById(formId);
        checked.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = inputName;
            input.value = cb.value;
            form.appendChild(input);
        });
        form.submit();
    }
    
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
    
    <form id="bulkDeleteNotesForm" method="POST" style="display:none;">
        <?= csrfField() ?>
        <input type="hidden" name="bulk_delete_notes" value="1">
    </form>
    <form id="bulkDeleteShortlinksForm" method="POST" style="display:none;">
        <?= csrfField() ?>
        <input type="hidden" name="bulk_delete_shortlinks" value="1">
    </form>
    <form id="bulkDeletePagesForm" method="POST" style="display:none;">
        <?= csrfField() ?>
        <input type="hidden" name="action_page" value="bulk_delete">
        <input type="hidden" name="bulk_delete_pages" value="1">
    </form>
</body>
</html>

