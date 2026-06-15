<?php
// d:\Code\note.foto\api\save_note.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method');
}

if (!verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    jsonResponse(false, 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.');
}

// Rate Limiting (Anti-Spam)
$maxAttempts = 30; // 30 req per min
$windowSeconds = 60;
if (!isset($_SESSION['note_spam_attempts'])) $_SESSION['note_spam_attempts'] = [];
$_SESSION['note_spam_attempts'] = array_filter($_SESSION['note_spam_attempts'], fn($t) => $t > time() - $windowSeconds);
if (count($_SESSION['note_spam_attempts']) >= $maxAttempts) {
    jsonResponse(false, 'Bạn đã thao tác quá nhanh. Vui lòng đợi 1 phút.');
}
$_SESSION['note_spam_attempts'][] = time();

header('Content-Type: application/json');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
if (strpos($origin, 'chrome-extension://') === 0 || strpos($origin, 'http://localhost') === 0 || strpos($origin, 'https://QR.foto.vn') === 0) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
}

$input = json_decode(file_get_contents('php://input'), true);

$currentSlug = $input['slug'] ?? '';
$content = $input['content'] ?? '';
$password = $input['password'] ?? '';
$passwordHint = $input['password_hint'] ?? '';
$newSlugRaw = $input['custom_slug'] ?? '';
$newSlug = preg_replace('/[^a-zA-Z0-9-]/', '', $newSlugRaw);
$action = $input['action'] ?? ''; // 'remove_password', 'change_password'

$userId = getCurrentUserId();
$userRole = getCurrentUserRole();
$hasPassword = !empty($password);

// Check if content is empty (Auto-delete feature)
$isContentEmpty = false;
// Chỉ kích hoạt xóa khi client chủ động gửi nội dung lưu trữ (không phải là rename hay password action)
if ($action === '') {
    $isContentEmpty = true;
    if (!empty($content)) {
        $parsed = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
            $hasTitle = !empty(trim($parsed['title'] ?? ''));
            $hasBlocks = false;
            if (isset($parsed['blocks']) && is_array($parsed['blocks'])) {
                foreach ($parsed['blocks'] as $block) {
                    if (!empty(trim($block))) {
                        $hasBlocks = true;
                        break;
                    }
                }
            }
            if ($hasTitle || $hasBlocks) $isContentEmpty = false;
        } else {
            if (!empty(trim($content))) $isContentEmpty = false;
        }
    }
}

// 1. Xác định Note đang thao tác
$note = null;
if (!empty($currentSlug)) {
    $stmt = $db->prepare("SELECT * FROM notes WHERE slug = ?");
    $stmt->execute([$currentSlug]);
    $note = $stmt->fetch();
}

// === ACTION: Xóa mật khẩu ===
if ($action === 'remove_password' && $note) {
    // Chỉ chủ sở hữu (user_id) hoặc admin mới xóa được
    if ($note['user_id'] && $note['user_id'] != $userId && $userRole !== 'admin') {
        jsonResponse(false, 'Chỉ chủ sở hữu mới có quyền xóa mật khẩu.');
    }
    // Nếu note guest (không user_id) — cần verify password hiện tại
    if (!$note['user_id']) {
        $verify = $input['verify_password'] ?? '';
        if (!$note['password'] || !password_verify($verify, $note['password'])) {
            jsonResponse(false, 'Cần xác nhận mật khẩu hiện tại.');
        }
    }
    $stmt = $db->prepare("UPDATE notes SET password = NULL, password_hint = NULL WHERE id = ?");
    $stmt->execute([$note['id']]);
    jsonResponse(true, 'Đã xóa mật khẩu.');
}

// === ACTION: Đổi mật khẩu (dành cho thành viên chiếm note guest) ===
if ($action === 'change_password' && $note) {
    $oldPwd = $input['old_password'] ?? '';
    $newPwd = $input['new_password'] ?? '';
    $newHint = $input['new_hint'] ?? '';

    if (empty($newPwd)) {
        jsonResponse(false, 'Mật khẩu mới không được để trống.');
    }

    // Nếu note có password, cần verify old password
    if ($note['password']) {
        if (!password_verify($oldPwd, $note['password'])) {
            jsonResponse(false, 'Mật khẩu cũ không đúng.');
        }
    }

    // Nếu user đã đăng ký — chiếm note guest
    $newUserId = $note['user_id'];
    if ($userId && !$note['user_id']) {
        $newUserId = $userId; // Chuyển ownership sang thành viên
    }

    $hashedNew = password_hash($newPwd, PASSWORD_DEFAULT);
    $stmt = $db->prepare("UPDATE notes SET password = ?, password_hint = ?, user_id = ? WHERE id = ?");
    $stmt->execute([$hashedNew, $newHint ?: null, $newUserId, $note['id']]);

    $msg = 'Đã đổi mật khẩu thành công.';
    if ($userId && !$note['user_id']) {
        $msg .= ' Note đã chuyển sang quyền quản lý của bạn.';
    }
    jsonResponse(true, $msg);
}

// 2. Kiểm tra Quyền Hạn (Nếu note đã tồn tại)
if ($note) {
    if ($note['password']) {
        $verify = $input['verify_password'] ?? '';
        if (!password_verify($verify, $note['password'])) {
            // Chỉ chủ sở hữu hoặc admin mới được sửa không cần pass
            if ($userRole !== 'admin' && ($note['user_id'] === null || $note['user_id'] != $userId)) {
                jsonResponse(false, 'Unauthorized: Cần mật khẩu để sửa ghi chú này');
            }
        }
    } else if ($note['user_id'] !== null) {
        // Ghi chú có chủ nhưng không có mật khẩu
        if ($userRole !== 'admin' && $note['user_id'] != $userId) {
            jsonResponse(false, 'Unauthorized: Chỉ chủ sở hữu mới có quyền sửa ghi chú này.');
        }
    }

    // Đổi slug: chỉ chủ sở hữu hoặc nếu note không có chủ
    if (!empty($newSlug) && $newSlug !== $currentSlug) {
        if ($note['user_id'] && $note['user_id'] != $userId && $userRole !== 'admin') {
            jsonResponse(false, 'Chỉ chủ sở hữu mới có quyền đổi đường dẫn.');
        }
    }
}

// 3. Xử lý đổi Slug (Rename)
$finalSlug = $currentSlug;
if (!empty($newSlug) && $newSlug !== $currentSlug) {
    $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?"); $stmt1->execute([$newSlug]);
    $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ?"); $stmt2->execute([$newSlug]);
    $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?"); $stmt3->execute([$newSlug]);
    if ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch()) {
        jsonResponse(false, 'Đường dẫn này đã được sử dụng!');
    }
    
    if ($note) {
        $stmt = $db->prepare("UPDATE notes SET slug = ? WHERE id = ?");
        $stmt->execute([$newSlug, $note['id']]);
        $finalSlug = $newSlug;
    } else {
        $finalSlug = $newSlug;
    }
}

// 4. Lưu Content & Password (hoặc Xóa nếu rỗng)
if ($note) {
    // Kiểm tra xem note có ảnh nào trong database không
    if ($isContentEmpty) {
        $stmtImg = $db->prepare("SELECT COUNT(*) FROM images WHERE note_id = ?");
        $stmtImg->execute([$note['id']]);
        if ($stmtImg->fetchColumn() > 0) {
            $isContentEmpty = false; // Có ảnh thì note không trống, KHÔNG được xóa
        }
    }

    if ($isContentEmpty) {
        deleteNoteWithImages($db, $note['id']);
        jsonResponse(true, 'Ghi chú trống đã được xóa.', ['deleted' => true]);
    }

    $isNoteOwner = ($note['user_id'] !== null && $note['user_id'] == $userId);
    if (isset($note['is_readonly']) && $note['is_readonly'] == 1) {
        if (!$isNoteOwner && $userRole !== 'admin') {
            jsonResponse(false, 'Unauthorized: Ghi chú này đang ở chế độ Chỉ xem (Read-Only).');
        }
    }

    if (!empty($content)) {
        $sql = "UPDATE notes SET content = ?, updated_at = CURRENT_TIMESTAMP";
        $params = [$content];
    } else {
        $sql = "UPDATE notes SET updated_at = CURRENT_TIMESTAMP";
        $params = [];
    }
    
    if ($hasPassword) {
        $sql .= ", password = ?, password_hint = ?";
        $params[] = password_hash($password, PASSWORD_DEFAULT);
        $params[] = $passwordHint ?: null;

        // Guest đặt MK lần đầu, nếu user đã đăng ký → gán ownership
        if ($userId && !$note['user_id']) {
            $sql .= ", user_id = ?";
            $params[] = $userId;
            $isNoteOwner = true; // They became owner
        }
    }
    
    if ($userRole === 'vip' && $isNoteOwner && isset($input['is_readonly'])) {
        $sql .= ", is_readonly = ?";
        $params[] = $input['is_readonly'] ? 1 : 0;
    }
    
    $sql .= " WHERE id = ?";
    $params[] = $note['id'];
    
    $stmt = $db->prepare($sql);
    try {
        if ($stmt->execute($params)) {
            jsonResponse(true, 'Đã lưu ✓', ['slug' => $finalSlug]);
        } else {
            $errorInfo = $stmt->errorInfo();
            jsonResponse(false, 'Lỗi cập nhật Database: ' . ($errorInfo[2] ?? 'Unknown error'));
        }
    } catch (PDOException $e) {
        jsonResponse(false, 'Lỗi cập nhật Database (Exception): ' . $e->getMessage());
    }
} else {
    // INSERT (Note mới)
    if (empty($finalSlug)) {
        do {
            $finalSlug = generateRandomSlug(5);
            $stmt1 = $db->prepare("SELECT id FROM notes WHERE slug = ?"); $stmt1->execute([$finalSlug]);
            $stmt2 = $db->prepare("SELECT id FROM pages WHERE slug = ?"); $stmt2->execute([$finalSlug]);
            $stmt3 = $db->prepare("SELECT id FROM short_links WHERE slug = ?"); $stmt3->execute([$finalSlug]);
        } while ($stmt1->fetch() || $stmt2->fetch() || $stmt3->fetch());
    }

    if ($isContentEmpty) {
        jsonResponse(true, 'Không có nội dung để lưu.', ['slug' => $finalSlug, 'created' => false]);
    }

    if ($userId && $userRole === 'free') {
        $stmt = $db->prepare("SELECT COUNT(*) as note_count FROM notes WHERE user_id = ?");
        $stmt->execute([$userId]);
        $count = $stmt->fetch()['note_count'];
        if ($count >= 30) {
            jsonResponse(false, 'Bạn đã vượt quá giới hạn 30 ghi chú của gói Free.');
        }
    }

    $hashedPassword = $hasPassword ? password_hash($password, PASSWORD_DEFAULT) : null;
    $hintValue = ($hasPassword && $passwordHint) ? $passwordHint : null;
    $expiresAt = calculateExpireTime($db, $userId, $hasPassword);
    
    $isReadonlyVal = ($userRole === 'vip' && isset($input['is_readonly']) && $input['is_readonly']) ? 1 : 0;

    $stmt = $db->prepare("INSERT INTO notes (slug, user_id, content, password, password_hint, expires_at, is_readonly) VALUES (?, ?, ?, ?, ?, ?, ?)");
    try {
        if ($stmt->execute([$finalSlug, $userId, $content, $hashedPassword, $hintValue, $expiresAt, $isReadonlyVal])) {
            jsonResponse(true, 'Đã lưu ✓', ['slug' => $finalSlug]);
        } else {
            $errorInfo = $stmt->errorInfo();
            jsonResponse(false, 'Lỗi tạo ghi chú: ' . ($errorInfo[2] ?? 'Unknown error'));
        }
    } catch (PDOException $e) {
        jsonResponse(false, 'Lỗi tạo ghi chú (Exception): ' . $e->getMessage());
    }
}
?>

