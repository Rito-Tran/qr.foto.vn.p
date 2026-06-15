<?php
// Bảo vệ: Chỉ cho phép chạy khi chưa có bất kỳ user nào trong hệ thống.
// Nếu đã có user, script sẽ tự xóa và từ chối.
require 'config/database.php';
$db = getDB();

// Kiểm tra xem đã có user nào chưa
$count = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($count > 0) {
    @unlink(__FILE__); // Tự xóa
    die("<h1>⛔ Truy cập bị từ chối</h1><p>Hệ thống đã có tài khoản Admin. File này đã bị vô hiệu hóa.</p>");
}

$password = '123456';
$hash = password_hash($password, PASSWORD_DEFAULT);

$db->prepare("INSERT INTO users (username, password, role) VALUES ('admin', ?, 'admin')")->execute([$hash]);
echo "<h1>✅ Đã tạo tài khoản Admin thành công!</h1>";
echo "<p>Tài khoản: <b>admin</b></p>";
echo "<p>Mật khẩu: <b>123456</b></p>";
echo "<p><strong style='color:red;'>⚠️ Hãy đổi mật khẩu ngay sau khi đăng nhập!</strong></p>";
echo "<p><a href='index.php'>Quay lại Trang chủ để Đăng nhập</a></p>";

// Tự động xóa file sau khi chạy xong
@unlink(__FILE__);
?>
