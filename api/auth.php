<?php
// d:\Code\note.foto\api\auth.php
require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        jsonResponse(false, 'Lỗi bảo mật (CSRF). Vui lòng tải lại trang.');
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Rate Limiting theo IP (lưu DB) — chống brute-force kể cả khi client xóa cookie.
    $rlIp = $_SERVER['REMOTE_ADDR'] ?? '';
    $maxAttempts = 5; // tối đa 5 lần thử / 5 phút / mỗi IP
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `ip_address` VARCHAR(45) NOT NULL,
            `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (`ip_address`, `attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 HOUR");
    } catch (Exception $e) {}

    $rlAttempts = 0;
    try {
        $stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at >= NOW() - INTERVAL 5 MINUTE");
        $stmt->execute([$rlIp]);
        $rlAttempts = (int)$stmt->fetchColumn();
    } catch (Exception $e) {}

    if ($rlAttempts >= $maxAttempts) {
        jsonResponse(false, 'Quá nhiều lần thử. Vui lòng đợi 5 phút.');
    }

    // Ghi nhận lần thử hiện tại (sẽ được xóa nếu đăng nhập/đăng ký thành công).
    try {
        $db->prepare("INSERT INTO login_attempts (ip_address) VALUES (?)")->execute([$rlIp]);
    } catch (Exception $e) {}

    $clearLoginAttempts = function() use ($db, $rlIp) {
        try { $db->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$rlIp]); } catch (Exception $e) {}
    };
    
    if ($action === 'register') {
        $username = trim($input['username'] ?? '');
        $password = $input['password'] ?? '';
        $email = trim($input['email'] ?? '');
        $phone = trim($input['phone'] ?? '');
        
        if (strlen($username) < 3 || strlen($password) < 6) {
            jsonResponse(false, 'Username >= 3 ký tự và Password >= 6 ký tự.');
        }
        
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            jsonResponse(false, 'Tên đăng nhập đã tồn tại.');
        }
        
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (username, password, email, phone) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$username, $hashed, $email ?: null, $phone ?: null])) {
            $userId = $db->lastInsertId();
            session_regenerate_id(true); // Prevent Session Fixation
            $_SESSION['user_id'] = $userId;
            $_SESSION['username'] = $username;
            $_SESSION['role'] = 'free';
            $clearLoginAttempts();
            jsonResponse(true, 'Đăng ký thành công');
        } else {
            jsonResponse(false, 'Lỗi hệ thống.');
        }
    }
    
    if ($action === 'login') {
        $username = trim($input['username'] ?? '');
        $password = $input['password'] ?? '';
        
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true); // Prevent Session Fixation
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            
            // Check VIP expiration downgrade
            $exp = $user['vip_expires_at'] ?? null;
            if (strtolower($user['role']) === 'vip' && !empty($exp) && $exp !== '0000-00-00 00:00:00') {
                $expTime = strtotime($exp);
                if ($expTime !== false && $expTime < time()) {
                    $db->prepare("UPDATE users SET role = 'free' WHERE id = ?")->execute([$user['id']]);
                    $_SESSION['role'] = 'free';
                }
            }
            
            $clearLoginAttempts();
            jsonResponse(true, 'Đăng nhập thành công', ['role' => $_SESSION['role']]);
        } else {
            jsonResponse(false, 'Tên đăng nhập hoặc mật khẩu không đúng.');
        }
    }

    if ($action === 'update_profile') {
        if (!isLoggedIn()) jsonResponse(false, 'Unauthorized');
        
        $userId = getCurrentUserId();
        $email = trim($input['email'] ?? '');
        $phone = trim($input['phone'] ?? '');
        $newPassword = $input['new_password'] ?? '';
        
        $sql = "UPDATE users SET email = ?, phone = ?";
        $params = [$email ?: null, $phone ?: null];
        
        if (!empty($newPassword)) {
            if (strlen($newPassword) < 6) {
                jsonResponse(false, 'Mật khẩu mới phải >= 6 ký tự.');
            }

            // Lấy mật khẩu hiện tại để xác minh trước khi cho đổi.
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentHash = $stmt->fetchColumn();

            // Nếu tài khoản đã có mật khẩu => bắt buộc nhập đúng mật khẩu hiện tại.
            // (Tài khoản đăng nhập bằng OAuth chưa từng đặt mật khẩu thì được phép đặt lần đầu.)
            if (!empty($currentHash)) {
                $currentPassword = $input['current_password'] ?? '';
                if (empty($currentPassword) || !password_verify($currentPassword, $currentHash)) {
                    jsonResponse(false, 'Mật khẩu hiện tại không đúng.');
                }
            }

            $sql .= ", password = ?";
            $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $userId;
        
        $stmt = $db->prepare($sql);
        if ($stmt->execute($params)) {
            jsonResponse(true, 'Cập nhật thông tin thành công');
        } else {
            jsonResponse(false, 'Lỗi hệ thống khi cập nhật.');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'logout') {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    header("Location: ../index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'me') {
    if (isLoggedIn()) {
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([getCurrentUserId()]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Ensure keys exist even if columns are missing
        $user['vip_expires_at'] = $user['vip_expires_at'] ?? null;
        $user['google_id'] = $user['google_id'] ?? null;
        $user['facebook_id'] = $user['facebook_id'] ?? null;
        
        jsonResponse(true, 'User info', $user);
    } else {
        jsonResponse(false, 'Not logged in');
    }
}

jsonResponse(false, 'Invalid action');
?>
