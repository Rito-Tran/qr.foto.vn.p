<?php
// config/session.php
if (session_status() === PHP_SESSION_NONE) {
    // 1. Thiết lập thư mục lưu trữ session riêng biệt trong dự án để tránh GC của máy chủ xóa nhầm
    $sessionsDir = dirname(__DIR__) . '/sessions';
    
    // Tự động tạo thư mục nếu chưa tồn tại
    if (!is_dir($sessionsDir)) {
        @mkdir($sessionsDir, 0700, true);
    }
    
    // Bảo vệ thư mục sessions chống truy cập trực tiếp qua web
    if (is_dir($sessionsDir)) {
        $htaccessFile = $sessionsDir . '/.htaccess';
        if (!file_exists($htaccessFile)) {
            @file_put_contents($htaccessFile, "Deny from all\n");
        }
        
        // Sử dụng thư mục này để lưu trữ phiên làm việc
        session_save_path($sessionsDir);
    }

    // 2. Kéo dài thời gian tồn tại của Session (1 năm)
    $lifetime = 31536000; // 365 ngày tính bằng giây
    
    ini_set('session.gc_maxlifetime', $lifetime);
    ini_set('session.gc_probability', 1);
    ini_set('session.gc_divisor', 100); // 1% cơ hội chạy Garbage Collection dọn dẹp các session hết hạn thực sự của ta

    // 3. Thiết lập thông số Cookie dài hạn và bảo mật
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // 4. Khởi chạy Session
    session_start();
    
    // 5. Cấu hình hiển thị lỗi (Chỉ hiển thị cho Admin)
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        error_reporting(E_ALL);
        ini_set('display_errors', 1);
        ini_set('display_startup_errors', 1);
    } else {
        error_reporting(0);
        ini_set('display_errors', 0);
        ini_set('display_startup_errors', 0);
    }
}
?>
