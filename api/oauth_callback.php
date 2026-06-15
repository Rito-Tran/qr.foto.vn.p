<?php
// api/oauth_callback.php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/oauth.php';
require_once __DIR__ . '/../config/database.php';

$code = $_GET['code'] ?? '';
$stateParam = $_GET['state'] ?? '';

if (empty($code) || empty($stateParam)) {
    die("Yêu cầu không hợp lệ. Vui lòng thử lại.");
}

// 1. Phân tích provider và mã bảo mật state
$provider = '';
$state = '';

if (strpos($stateParam, 'google_') === 0) {
    $provider = 'google';
    $state = substr($stateParam, 7);
} else if (strpos($stateParam, 'facebook_') === 0) {
    $provider = 'facebook';
    $state = substr($stateParam, 9);
} else {
    die("Nhà cung cấp dịch vụ không được hỗ trợ.");
}

// 2. Kiểm tra tính hợp lệ của mã state chống CSRF
if (empty($_SESSION['oauth_state']) || $_SESSION['oauth_state'] !== $state) {
    die("Lỗi bảo mật (State CSRF mismatch). Vui lòng tải lại trang đăng nhập.");
}
// Xóa state trong session sau khi đã kiểm tra xong
unset($_SESSION['oauth_state']);

$db = getDB();

// Hàm thực hiện HTTP request bằng cURL (có fallback sang file_get_contents)
function makeHttpRequest($url, $method = 'GET', $data = [], $headers = []) {
    if (function_exists('curl_init')) {
        $ch = curl_init();
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
        } else {
            $queryUrl = !empty($data) ? $url . '?' . http_build_query($data) : $url;
            curl_setopt($ch, CURLOPT_URL, $queryUrl);
        }
        
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        
        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    } else {
        // Fallback sử dụng stream context
        $opts = [
            'http' => [
                'method' => $method,
                'timeout' => 15,
                'ignore_errors' => true
            ]
        ];
        if (!empty($headers)) {
            $opts['http']['header'] = implode("\r\n", $headers);
        }
        if ($method === 'POST') {
            $opts['http']['header'] = ($opts['http']['header'] ?? '') . "\r\nContent-type: application/x-www-form-urlencoded";
            $opts['http']['content'] = is_array($data) ? http_build_query($data) : $data;
            $targetUrl = $url;
        } else {
            $targetUrl = !empty($data) ? $url . '?' . http_build_query($data) : $url;
        }
        return @file_get_contents($targetUrl, false, stream_context_create($opts));
    }
}

// 3. Thực hiện trao đổi mã xác thực lấy Access Token & Lấy thông tin user
$email = '';
$socialId = '';
$fullName = '';

if ($provider === 'google') {
    // Đổi code lấy Access Token
    $tokenResponseJson = makeHttpRequest('https://oauth2.googleapis.com/token', 'POST', [
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => OAUTH_REDIRECT_BASE . '/api/oauth_callback.php',
        'grant_type' => 'authorization_code'
    ]);
    
    $tokenData = json_decode($tokenResponseJson, true);
    $accessToken = $tokenData['access_token'] ?? '';
    
    if (empty($accessToken)) {
        die("Không thể lấy mã truy cập Google.");
    }
    
    // Lấy thông tin người dùng từ Google userinfo API
    $userResponseJson = makeHttpRequest('https://www.googleapis.com/oauth2/v3/userinfo', 'GET', [], [
        'Authorization: Bearer ' . $accessToken
    ]);
    
    $userData = json_decode($userResponseJson, true);
    $socialId = $userData['sub'] ?? '';
    $email = $userData['email'] ?? '';
    $fullName = $userData['name'] ?? '';
    
} else if ($provider === 'facebook') {
    // Đổi code lấy Access Token
    $tokenResponseJson = makeHttpRequest('https://graph.facebook.com/v12.0/oauth/access_token', 'GET', [
        'client_id' => FB_APP_ID,
        'client_secret' => FB_APP_SECRET,
        'redirect_uri' => OAUTH_REDIRECT_BASE . '/api/oauth_callback.php',
        'code' => $code
    ]);
    
    $tokenData = json_decode($tokenResponseJson, true);
    $accessToken = $tokenData['access_token'] ?? '';
    
    if (empty($accessToken)) {
        die("Không thể lấy mã truy cập Facebook.");
    }
    
    // Lấy thông tin người dùng từ Facebook Graph API
    $userResponseJson = makeHttpRequest('https://graph.facebook.com/me', 'GET', [
        'fields' => 'id,name,email',
        'access_token' => $accessToken
    ]);
    
    $userData = json_decode($userResponseJson, true);
    $socialId = $userData['id'] ?? '';
    $email = $userData['email'] ?? '';
    $fullName = $userData['name'] ?? '';
}

if (empty($socialId)) {
    die("Không thể xác thực danh tính mạng xã hội.");
}

// 4. Luồng xử lý Đăng nhập / Đăng ký tự động
$isLoggedIn = isset($_SESSION['user_id']);

if ($isLoggedIn) {
    // Nếu người dùng đã đăng nhập, thực hiện liên kết tài khoản này với Social ID
    $userId = $_SESSION['user_id'];
    $column = ($provider === 'google') ? 'google_id' : 'facebook_id';
    
    $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
    $stmt->execute([$socialId, $userId]);
    
    header("Location: ../dashboard.php");
    exit;
} else {
    // Kiểm tra xem đã có tài khoản nào liên kết với Social ID này chưa
    $column = ($provider === 'google') ? 'google_id' : 'facebook_id';
    $stmt = $db->prepare("SELECT * FROM users WHERE $column = ?");
    $stmt->execute([$socialId]);
    $user = $stmt->fetch();
    
    if ($user) {
        // Đã có tài khoản liên kết -> Đăng nhập luôn
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        
        // Kiểm tra hạ cấp VIP hết hạn nếu có
        if ($user['role'] === 'vip' && $user['vip_expires_at'] && strtotime($user['vip_expires_at']) < time()) {
            $db->prepare("UPDATE users SET role = 'free' WHERE id = ?")->execute([$user['id']]);
            $_SESSION['role'] = 'free';
        }
        
        header("Location: ../dashboard.php");
        exit;
    }
    
    // Nếu chưa có Social ID, kiểm tra trùng khớp Email trong hệ thống (đăng ký qua mật khẩu từ trước)
    if (!empty($email)) {
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $userByEmail = $stmt->fetch();
        
        if ($userByEmail) {
            // Tự động liên kết Email và Đăng nhập
            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $stmt->execute([$socialId, $userByEmail['id']]);
            
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userByEmail['id'];
            $_SESSION['username'] = $userByEmail['username'];
            $_SESSION['role'] = $userByEmail['role'];
            
            header("Location: ../dashboard.php");
            exit;
        }
    }
    
    // Chưa có tài khoản nào tồn tại -> Tự động đăng ký tài khoản mới (FREE)
    $usernameBase = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($fullName));
    if (empty($usernameBase)) {
        $usernameBase = 'user_' . substr(md5(uniqid()), 0, 8);
    }
    
    // Đảm bảo username là duy nhất trong hệ thống
    $username = $usernameBase;
    $suffix = 1;
    while (true) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() == 0) {
            break;
        }
        $username = $usernameBase . $suffix;
        $suffix++;
    }
    
    // Sinh mật khẩu ngẫu nhiên có tính an toàn cao (người dùng không cần dùng đến trừ khi đặt lại)
    $randomPassword = bin2hex(random_bytes(16));
    $hashedPassword = password_hash($randomPassword, PASSWORD_DEFAULT);
    
    // Tạo user mới
    $stmt = $db->prepare("INSERT INTO users (username, password, email, role, $column) VALUES (?, ?, ?, 'free', ?)");
    if ($stmt->execute([$username, $hashedPassword, $email ?: null, $socialId])) {
        $newUserId = $db->lastInsertId();
        
        session_regenerate_id(true);
        $_SESSION['user_id'] = $newUserId;
        $_SESSION['username'] = $username;
        $_SESSION['role'] = 'free';
        
        header("Location: ../dashboard.php");
        exit;
    } else {
        die("Lỗi hệ thống khi tự động tạo tài khoản.");
    }
}
?>
