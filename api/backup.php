<?php
// d:\Code\note.foto\api\backup.php
require_once __DIR__ . '/../config/session.php';
set_time_limit(0);
ini_set('memory_limit', '512M');

require_once '../config/database.php';
require_once 'utils.php';

$db = getDB();

// Fetch settings
$stmt = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'backup_%'");
$settings = [];
while($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$cronToken = $settings['backup_cron_token'] ?? '';
$frequency = $settings['backup_frequency'] ?? 'manual';
$lastRun = (int)($settings['backup_last_run'] ?? 0);
$maxFiles = (int)($settings['backup_max_files'] ?? 3);

$isAdmin = (isset($_SESSION['user_id']) && getCurrentUserRole() === 'admin');
$providedToken = $_GET['token'] ?? '';
$isCron = (!empty($cronToken) && $providedToken === $cronToken);

// Authentication
if (!$isAdmin && !$isCron) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized Access.']));
}

// Check frequency if called via Cron
if ($isCron) {
    if ($frequency === 'manual') {
        die(json_encode(['success' => false, 'message' => 'Backup is set to manual.']));
    }
    
    $now = time();
    $diff = $now - $lastRun;
    
    $shouldRun = false;
    if ($frequency === 'daily' && $diff >= 86400) $shouldRun = true;
    if ($frequency === 'weekly' && $diff >= 604800) $shouldRun = true;
    if ($frequency === 'monthly' && $diff >= 2592000) $shouldRun = true;
    
    if (!$shouldRun && !isset($_GET['force'])) {
        die(json_encode(['success' => false, 'message' => 'Not time for backup yet.']));
    }
}

// Ensure backups directory exists
$backupDir = __DIR__ . '/../backups';
if (!file_exists($backupDir)) {
    @mkdir($backupDir, 0755, true);
    // Create .htaccess to protect backups
    file_put_contents($backupDir . '/.htaccess', "Order Deny,Allow\nDeny from all");
}

// 1. Generate Database Dump
$tables = [];
$stmt = $db->query('SHOW TABLES');
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    $tables[] = $row[0];
}
$sqlDump = "-- Note.foto Database Dump\n";
$sqlDump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
$sqlDump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    $stmt = $db->query("SHOW CREATE TABLE `$table`");
    $row = $stmt->fetch(PDO::FETCH_NUM);
    $sqlDump .= "DROP TABLE IF EXISTS `$table`;\n";
    $sqlDump .= $row[1] . ";\n\n";
    
    $stmt = $db->query("SELECT * FROM `$table`");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keys = array_keys($row);
        $vals = array_values($row);
        $vals = array_map(function($val) use ($db) {
            return $val === null ? 'NULL' : $db->quote($val);
        }, $vals);
        $sqlDump .= "INSERT INTO `$table` (`" . implode('`, `', $keys) . "`) VALUES (" . implode(", ", $vals) . ");\n";
    }
    $sqlDump .= "\n\n";
}

// 2. Create Zip Archive
if (!class_exists('ZipArchive')) {
    die(json_encode(['success' => false, 'message' => 'Lỗi máy chủ: Thiếu extension ZipArchive (Thường bị tắt trên localhost/XAMPP. Hãy vào php.ini bỏ dấu ; trước extension=zip).']));
}

$zip = new ZipArchive();
$domain = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^a-zA-Z0-9.-]/', '_', $_SERVER['HTTP_HOST']) : 'backup';
$filename = $domain . "_" . date('Ymd_His') . "_" . substr(bin2hex(random_bytes(4)), 0, 4) . ".zip";
$backupPath = $backupDir . '/' . $filename;

if ($zip->open($backupPath, ZipArchive::CREATE) !== TRUE) {
    die(json_encode(['success' => false, 'message' => 'Cannot create zip archive. Please check folder permissions.']));
}

// Add DB dump
$zip->addFromString("database.sql", $sqlDump);

// Add files
$rootPath = realpath(__DIR__ . '/..');
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($rootPath, RecursiveDirectoryIterator::SKIP_DOTS),
        function ($current, $key, $iterator) use ($rootPath) {
            // Skip the backups, sessions, and .git directories
            $path = $current->getPathname();
            if (strpos($path, $rootPath . DIRECTORY_SEPARATOR . 'backups') === 0) return false;
            if (strpos($path, $rootPath . DIRECTORY_SEPARATOR . 'sessions') === 0) return false;
            if (strpos($path, $rootPath . DIRECTORY_SEPARATOR . '.git') === 0) return false;
            return true;
        }
    )
);

foreach ($iterator as $file) {
    if ($file->isFile()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($rootPath) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);
        $zip->addFile($filePath, $relativePath);
    }
}
if (!$zip->close()) {
    die(json_encode(['success' => false, 'message' => 'Lỗi khi lưu file zip (Không thể đọc một số file do bị khóa).']));
}

// Update Last Run Time
$now = time();
$db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('backup_last_run', ?) ON DUPLICATE KEY UPDATE setting_value = ?")->execute([$now, $now]);

// 3. Cleanup Old Backups
$files = glob($backupDir . '/*.zip');
if (count($files) > $maxFiles) {
    usort($files, function($a, $b) {
        return filemtime($a) - filemtime($b);
    });
    // Delete oldest files
    $deleteCount = count($files) - $maxFiles;
    for ($i = 0; $i < $deleteCount; $i++) {
        @unlink($files[$i]);
    }
}

echo json_encode([
    'success' => true, 
    'message' => 'Backup created successfully!',
    'file' => $filename,
    'size' => filesize($backupPath)
]);
?>
