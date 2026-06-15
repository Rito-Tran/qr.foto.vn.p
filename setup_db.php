<?php
// setup_db.php
// Run this file in browser to setup the database

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'qrfotovn');

try {
    // Connect without DB name to create it first
    $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create DB if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Database '" . DB_NAME . "' created or already exists.<br>";
    
    // Connect to the new DB
    $pdo->exec("USE `" . DB_NAME . "`");

    // Table: users
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('user', 'vip', 'admin') DEFAULT 'user',
        email VARCHAR(255) NULL,
        phone VARCHAR(20) NULL,
        google_id VARCHAR(100) NULL,
        facebook_id VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'users' created.<br>";

    // Table: notes
    $pdo->exec("CREATE TABLE IF NOT EXISTS notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        slug VARCHAR(100) NOT NULL UNIQUE,
        content LONGTEXT NULL,
        password VARCHAR(255) NULL,
        password_hint VARCHAR(255) NULL,
        is_readonly TINYINT(1) DEFAULT 0,
        content_type VARCHAR(50) DEFAULT 'markdown',
        views INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'notes' created.<br>";

    // Table: short_links (NEW)
    $pdo->exec("CREATE TABLE IF NOT EXISTS short_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        slug VARCHAR(100) NOT NULL UNIQUE,
        original_url TEXT NOT NULL,
        password VARCHAR(255) NULL,
        seo_title VARCHAR(255) NULL,
        seo_image VARCHAR(255) NULL,
        views INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'short_links' created.<br>";

    // Table: qr_codes (NEW)
    $pdo->exec("CREATE TABLE IF NOT EXISTS qr_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        qr_type VARCHAR(50) NOT NULL DEFAULT 'url',
        qr_data TEXT NOT NULL,
        qr_config TEXT NULL, -- JSON config (colors, logo etc)
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'qr_codes' created.<br>";

    // Table: pages
    $pdo->exec("CREATE TABLE IF NOT EXISTS pages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(100) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        content LONGTEXT NOT NULL,
        seo_title VARCHAR(255) NULL,
        seo_image VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'pages' created.<br>";

    // Table: images
    $pdo->exec("CREATE TABLE IF NOT EXISTS images (
        id INT AUTO_INCREMENT PRIMARY KEY,
        note_id INT NOT NULL,
        filename VARCHAR(255) NOT NULL,
        original_name VARCHAR(255) NULL,
        uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'images' created.<br>";

    // Table: password_lockouts
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_lockouts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        slug VARCHAR(100) NOT NULL,
        locked_until DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'password_lockouts' created.<br>";

    // Table: site_settings
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Table 'site_settings' created.<br>";
    
    // Insert default settings if not exist
    $defaultSettings = [
        ['site_title', 'QR.foto.vn - Rút gọn Link & Tạo QR'],
        ['site_tagline', 'Tạo ghi chú, rút gọn link và tạo mã QR siêu tốc'],
        ['site_favicon', ''],
        ['site_logo', ''],
        ['site_font', 'Inter'],
        ['site_editor_placeholder', 'Bắt đầu gõ nội dung hoặc paste hình ảnh vào đây...'],
        ['site_editor_hint', 'Hỗ trợ chia sẻ dễ dàng qua mã QR và mật khẩu bảo mật.'],
        ['site_footer', '<p>© 2026 QR.foto.vn</p>'],
        ['site_seo_header', ''],
        ['site_seo_body', ''],
        ['site_seo_view_track', '1']
    ];
    $stmt = $pdo->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaultSettings as $setting) {
        $stmt->execute($setting);
    }
    echo "Default settings inserted.<br>";

    echo "<br><b style='color:green'>SUCCESS! Database structure has been successfully created.</b><br>";
    echo "Please delete this setup_db.php file in production.";

} catch (PDOException $e) {
    die("<b style='color:red'>ERROR: " . $e->getMessage() . "</b>");
}
?>
