<?php
// d:\Code\note.foto\api\get_note.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

$slug = $_GET['slug'] ?? '';
$password = $_POST['password'] ?? $_GET['password'] ?? '';

if (empty($slug)) {
    jsonResponse(false, 'Missing slug');
}

$stmt = $db->prepare("SELECT n.*, u.username as owner_username FROM notes n LEFT JOIN users u ON n.user_id = u.id WHERE n.slug = ?");
$stmt->execute([$slug]);
$note = $stmt->fetch();

if (!$note) {
    jsonResponse(false, 'Ghi chú không tồn tại hoặc đã bị xóa.');
}

// Check if expired
if ($note['expires_at'] && strtotime($note['expires_at']) < time()) {
    deleteNoteWithImages($db, $note['id']);
    jsonResponse(false, 'Ghi chú đã hết hạn và bị xóa.');
}

// Mask owner name: "admin" -> "a***n"
$ownerDisplay = '';
if ($note['owner_username']) {
    $name = $note['owner_username'];
    if (mb_strlen($name) <= 2) {
        $ownerDisplay = $name[0] . '***';
    } else {
        $ownerDisplay = mb_substr($name, 0, 1) . '****' . mb_substr($name, -1);
    }
}

// Ensure rate limiting tables exist
try {
    $db->exec("CREATE TABLE IF NOT EXISTS `password_attempts` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `ip_address` VARCHAR(45) NOT NULL,
        `slug` VARCHAR(100) NOT NULL,
        `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`ip_address`, `slug`, `attempted_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $db->exec("CREATE TABLE IF NOT EXISTS `password_lockouts` (
        `ip_address` VARCHAR(45) NOT NULL,
        `slug` VARCHAR(100) NOT NULL,
        `locked_until` TIMESTAMP NOT NULL,
        PRIMARY KEY (`ip_address`, `slug`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
} catch (Exception $e) {}

// Check password
if ($note['password']) {
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $isLockedOut = false;
    $lockoutTimeRemaining = 0;

    // DB lockout check
    try {
        $stmt = $db->prepare("SELECT locked_until FROM password_lockouts WHERE ip_address = ? AND slug = ? AND locked_until > NOW()");
        $stmt->execute([$ipAddress, $slug]);
        $lockout = $stmt->fetch();
        if ($lockout) {
            $isLockedOut = true;
            $lockoutTimeRemaining = strtotime($lockout['locked_until']) - time();
        }
    } catch (Exception $e) {}

    // Session lockout check
    $sessionLockout = $_SESSION['lockout_' . $slug] ?? 0;
    if ($sessionLockout > time()) {
        $isLockedOut = true;
        $lockoutTimeRemaining = max($lockoutTimeRemaining, $sessionLockout - time());
    }

    if ($isLockedOut) {
        $minutesLeft = ceil($lockoutTimeRemaining / 60);
        jsonResponse(true, 'Locked', [
            'is_locked' => true,
            'is_locked_out' => true,
            'lockout_message' => "Chức năng nhập mật khẩu đã bị tạm khóa. Vui lòng thử lại sau $minutesLeft phút (do nhập sai quá 10 lần).",
            'password_hint' => $note['password_hint'] ?? null,
            'owner_name' => $ownerDisplay,
            'is_owned' => !empty($note['user_id']),
            'note_user_id' => $note['user_id']
        ]);
    }

    if (empty($password)) {
        // No password provided — show lock screen
        jsonResponse(true, 'Locked', [
            'is_locked' => true,
            'wrong_password' => false,
            'password_hint' => $note['password_hint'] ?? null,
            'owner_name' => $ownerDisplay,
            'is_owned' => !empty($note['user_id']),
            'note_user_id' => $note['user_id']
        ]);
    }
    
    if (!password_verify($password, $note['password'])) {
        // Log wrong attempt in DB
        try {
            $stmt = $db->prepare("INSERT INTO password_attempts (ip_address, slug) VALUES (?, ?)");
            $stmt->execute([$ipAddress, $slug]);
        } catch (Exception $e) {}

        // Log wrong attempt in Session
        if (!isset($_SESSION['attempts_' . $slug])) {
            $_SESSION['attempts_' . $slug] = [];
        }
        $_SESSION['attempts_' . $slug][] = time();

        // Clean up session attempts older than 1 minute
        $_SESSION['attempts_' . $slug] = array_filter($_SESSION['attempts_' . $slug], function($t) {
            return $t >= time() - 60;
        });

        // Count DB attempts in last 1 minute
        $dbAttempts = 0;
        try {
            $stmt = $db->prepare("SELECT COUNT(*) FROM password_attempts WHERE ip_address = ? AND slug = ? AND attempted_at >= NOW() - INTERVAL 1 MINUTE");
            $stmt->execute([$ipAddress, $slug]);
            $dbAttempts = (int)$stmt->fetchColumn();
        } catch (Exception $e) {}

        $sessionAttempts = count($_SESSION['attempts_' . $slug]);

        // If >= 10 failed attempts, activate lockout!
        if ($dbAttempts >= 10 || $sessionAttempts >= 10) {
            $lockedUntil = date('Y-m-d H:i:s', time() + 15 * 60);
            try {
                $stmt = $db->prepare("INSERT INTO password_lockouts (ip_address, slug, locked_until) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE locked_until = ?");
                $stmt->execute([$ipAddress, $slug, $lockedUntil, $lockedUntil]);
            } catch (Exception $e) {}
            
            $_SESSION['lockout_' . $slug] = time() + 15 * 60;

            jsonResponse(true, 'Wrong password', [
                'is_locked' => true,
                'wrong_password' => false,
                'is_locked_out' => true,
                'lockout_message' => "Bạn đã nhập sai mật khẩu 10 lần. Chức năng nhập mật khẩu đã bị khóa trong 15 phút.",
                'password_hint' => $note['password_hint'] ?? null,
                'owner_name' => $ownerDisplay,
                'is_owned' => !empty($note['user_id']),
                'note_user_id' => $note['user_id']
            ]);
        }

        // Wrong password
        jsonResponse(true, 'Wrong password', [
            'is_locked' => true,
            'wrong_password' => true,
            'password_hint' => $note['password_hint'] ?? null,
            'owner_name' => $ownerDisplay,
            'is_owned' => !empty($note['user_id']),
            'note_user_id' => $note['user_id']
        ]);
    }

    // Clear attempts and lockouts on correct password
    try {
        $stmt = $db->prepare("DELETE FROM password_attempts WHERE ip_address = ? AND slug = ?");
        $stmt->execute([$ipAddress, $slug]);
        $stmt = $db->prepare("DELETE FROM password_lockouts WHERE ip_address = ? AND slug = ?");
        $stmt->execute([$ipAddress, $slug]);
    } catch (Exception $e) {}
    unset($_SESSION['attempts_' . $slug]);
    unset($_SESSION['lockout_' . $slug]);
}

// Update views
$db->prepare("UPDATE notes SET views = views + 1 WHERE id = ?")->execute([$note['id']]);

// Get images
$stmt = $db->prepare("SELECT * FROM images WHERE note_id = ?");
$stmt->execute([$note['id']]);
$images = $stmt->fetchAll();

// Check if current logged-in user is the owner
$currentUserId = getCurrentUserId();
$isOwner = ($note['user_id'] && $currentUserId && $note['user_id'] == $currentUserId);

jsonResponse(true, 'Success', [
    'content' => $note['content'],
    'is_locked' => false,
    'images' => $images,
    'views' => $note['views'] + 1,
    'created_at' => $note['created_at'],
    'expires_at' => $note['expires_at'],
    'has_password' => !empty($note['password']),
    'password_hint' => $note['password_hint'] ?? null,
    'owner_name' => $ownerDisplay,
    'is_owned' => !empty($note['user_id']),
    'is_owner' => $isOwner,
    'note_user_id' => $note['user_id']
]);
?>
