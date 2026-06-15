# QR.foto.vn - Nền tảng Đa năng: Rút Gọn Link, QR Code, Tạo Page & Ghi Chú

![Version](https://img.shields.io/badge/Version-3.0.0-blue)
![Tech Stack](https://img.shields.io/badge/Tech-PHP%208%20%7C%20MySQL%20%7C%20JS%20Vanilla-green)
![Design](https://img.shields.io/badge/UI-Glassmorphism%20%7C%20Darkmode-purple)

**QR.foto.vn** là một hệ sinh thái All-in-One được nâng cấp mạnh mẽ từ nền tảng ghi chú cũ, mang đến giải pháp toàn diện cho việc **Quản lý Liên kết (Short Links)**, **Tạo mã QR Code**, **Xây dựng Landing Page nhanh** và **Lưu trữ Ghi chú (Notes)**. Dự án được thiết kế với giao diện hiện đại, tốc độ cực nhanh và hệ thống phân quyền chi tiết.

---

## 🌟 Tính Năng Nổi Bật (Key Features)

### 1. 🔗 Hệ thống Rút Gọn Link (Short Links)
- **Tùy chỉnh Slug:** Rút gọn link siêu tốc với đường dẫn tùy chọn (VD: `qr.foto.vn/ten-ban`).
- **Chuyển hướng linh hoạt:** Hỗ trợ Redirect 301 (Vĩnh viễn) và 302 (Tạm thời).
- **Bảo mật & Hạn sử dụng:** Đặt mật khẩu cho link hoặc thiết lập thời gian tự động hết hạn.
- **Tùy chỉnh SEO (Open Graph):** Dễ dàng thay đổi Tiêu đề và Ảnh Thumbnail khi chia sẻ link lên Facebook, Zalo, v.v.
- **Thống kê (Analytics):** Đếm lượt click (views) theo thời gian thực.

### 2. 🔳 Trình Tạo Mã QR (QR Code Generator)
- Hỗ trợ tạo mã QR đa dạng: URL, Văn bản, Số điện thoại, Email, WiFi, v.v.
- **Thiết kế chuyên sâu:** Tùy chỉnh màu sắc mã QR, màu nền và chèn Logo riêng vào giữa mã QR.
- Quản lý mã QR gắn liền với tài khoản và thống kê lượt quét.

### 3. 📄 Xây dựng Landing Page (Pages)
- Tích hợp trình soạn thảo WYSIWYG (TinyMCE) mạnh mẽ giúp tạo trang web cá nhân trong vài giây.
- Hỗ trợ chèn Header/Footer toàn cục (Global) từ Admin.
- Tính năng **Redirect Delay**: Hiển thị trang đếm ngược một khoảng thời gian trước khi tự động chuyển hướng.
- Tùy chỉnh SEO (Tiêu đề, Ảnh Banner) chuyên nghiệp.

### 4. 📝 Ghi chú Đám mây (Notes)
- **Truy cập nhanh:** Gõ `qr.foto.vn/ghichu` là có ngay một trang nháp để viết.
- **Copy/Paste Ảnh:** Dán ảnh trực tiếp từ Clipboard, hệ thống tự động lưu trữ và nén ảnh.
- Phân quyền đọc/ghi, cài đặt mật khẩu hoặc tạo ghi chú "Tự hủy" sau một khoảng thời gian.

### 5. 📊 Dashboard & Quản Lý
- **Giao diện Dashboard trực quan:** Biểu đồ (Chart.js) thống kê lượt truy cập theo tuần, quản lý toàn bộ dữ liệu ở một nơi.
- **Bulk Action:** Tính năng chọn nhiều (Check box) để xóa hàng loạt Notes, Links, Pages.
- **Theme Động:** Giao diện Dark/Light mode tự động đồng bộ siêu mượt mà không cần tải lại trang.

### 6. ⚙️ Admin Panel Quyền Lực
- **Quản lý Người Dùng:** Phân quyền hệ thống (Free, VIP, Admin). Cấp gói VIP có thời hạn.
- **Thiết lập Giới hạn (Limits):** Tùy chỉnh số lượng Link, Note, Dung lượng Upload cho từng nhóm người dùng.
- **Tùy biến Giao diện (Branding):** Thay đổi Logo, Font chữ toàn trang (Google Fonts), và nhúng mã CSS/JS tùy chỉnh ngay trên giao diện Admin.
- **Sao Lưu & Khôi Phục (Backup/Restore):** Backup toàn bộ Database (MySQL) và File Upload thành file `.zip` chỉ với 1 click. Cho phép Restore ngược lại hệ thống tự động.

---

## 🚀 Công Nghệ Sử Dụng (Tech Stack)

- **Back-end:** PHP 8.x (Native / Procedural + OOP cơ bản)
- **Database:** MySQL (Sử dụng PDO an toàn chống SQL Injection). Cấu trúc DB tự động cập nhật (Auto-migrate).
- **Front-end:** HTML5, Vanilla JavaScript, CSS3 (Glassmorphism & CSS Variables).
- **Thư viện tích hợp:** TinyMCE (Rich Text Editor), Chart.js (Biểu đồ thống kê), QR Code API.

---

## 🛡 Bảo Mật & Tối Ưu
- **Bảo mật:** CSRF Tokens bảo vệ các form gửi dữ liệu, mã hóa mật khẩu an toàn (`password_hash`), cơ chế chống Brute-force nhập sai mật khẩu (Khóa tạm thời).
- **Tối ưu SEO & Performance:** Cấu trúc URL thân thiện (Clean URL qua `.htaccess`), tự động điều hướng 404 trang chủ/tùy chỉnh, tối ưu nén ảnh.

---

## 🛠 Hướng dẫn Cài Đặt (Installation)

1. **Yêu cầu môi trường:** Server chạy PHP 8.0+ và MySQL/MariaDB. Bật `mod_rewrite` trên Apache.
2. **Cấu hình DB:**
   - Mở file `config/database.php`.
   - Cập nhật thông tin `$host`, `$dbname`, `$user`, `$pass` bằng thông tin Database của bạn.
3. **Triển khai:** Upload toàn bộ source code lên thư mục `public_html` hoặc `htdocs`.
4. **Khởi tạo Database:**
   - Chỉ cần truy cập trang chủ lần đầu, hệ thống sẽ **Tự động tạo các Bảng (Tables)** trong Database nhờ cơ chế Migration có sẵn trong `database.php`.
5. **Tạo tài khoản Admin:**
   - Đăng ký một tài khoản bất kỳ.
   - Truy cập vào Database (phpMyAdmin), tìm bảng `users`, đổi cột `role` của tài khoản đó thành `admin`.

---

*Hệ thống được thiết kế và phát triển với mục tiêu mang đến trải nghiệm Nhanh - Gọn - An toàn.*
