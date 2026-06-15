<?php
// api/migrate.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/utils.php';

// Chỉ Admin mới được chạy migration.
if (!isLoggedIn() || getCurrentUserRole() !== 'admin') {
    http_response_code(403);
    die("Access Denied");
}

try {
    $db = getDB();
    
    // Add email
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS email VARCHAR(255) NULL AFTER password");
    echo "Column 'email' added or already exists.\n";
    
    // Add phone
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(20) NULL AFTER email");
    echo "Column 'phone' added or already exists.\n";
    
    // Add created_at
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER role");
    echo "Column 'created_at' added or already exists.\n";
    
    // Add google_id safely
    try {
        $db->exec("ALTER TABLE users ADD COLUMN google_id VARCHAR(100) NULL AFTER phone");
        echo "Column 'google_id' added successfully.\n";
    } catch (Exception $e) {
        // Muted if already exists
    }

    // Add facebook_id safely
    try {
        $db->exec("ALTER TABLE users ADD COLUMN facebook_id VARCHAR(100) NULL AFTER google_id");
        echo "Column 'facebook_id' added successfully.\n";
    } catch (Exception $e) {
        // Muted if already exists
    }

    echo "Migration completed successfully.\n";
} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>
