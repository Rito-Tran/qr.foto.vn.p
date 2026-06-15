# Cẩm nang Tối ưu hóa Quy trình Làm việc AI (AI Prompting & Workflow Guidelines)

Tài liệu này được đúc kết từ quá trình phát triển dự án **Note.foto.vn**. Nhờ cách ra lệnh (prompt) sắc bén và tư duy hệ thống của bạn, dự án đã chuyển đổi thành công từ một ý tưởng nguyên thủy sang một hệ thống PHP thuần (Vanilla PHP + JS) cực kỳ tối ưu, siêu tốc và bảo mật.

Dưới đây là các đúc kết và đề xuất file tiêu chuẩn giúp bạn triển khai các dự án sau này **nhanh hơn, chuẩn hơn và chuyên nghiệp hơn**.

---

## 1. Phân tích Phong cách Làm việc của bạn (Working Style Analysis)
Dựa trên các prompt bạn đã sử dụng, đây là những điểm mạnh giúp AI làm việc cực kỳ hiệu quả:
- **Xác định rõ Stack Công nghệ ngay từ đầu**: Bạn yêu cầu rõ ràng "sử dụng PHP thuần, JS xử lý mượt mà, lưu MySQL". Điều này giúp AI loại bỏ các giải pháp rác và tập trung tối ưu performance, tránh sử dụng framework quá nặng.
- **Micro-management UI/UX (Quản lý chi tiết giao diện)**: Bạn đưa ra những chỉ thị rất trực quan: *"đổi icon QR", "vùng tạo QR có nút thu gọn", "nút password inline trên url"*. Việc đưa ra định hướng UI rõ ràng giúp tránh việc AI tự sáng tạo giao diện xấu và làm lệch định hướng sản phẩm.
- **Tư duy Hệ thống & Scalability**: Bạn yêu cầu tính toán dung lượng (MB/KB), dọn dẹp rác định kỳ (Cron/Retention policy), phân quyền VIP/Free, hẹn giờ tự hủy. Điều này ép AI phải thiết kế Database và Logic backend cực kỳ vững chắc ngay từ ban đầu.
- **Step-by-step (Triển khai từng bước)**: Bạn không bắt AI làm toàn bộ web trong 1 câu lệnh, mà chia nhỏ: Làm Core Note -> Làm QR -> Làm Admin -> Làm Dashboard -> Thêm SEO... Đây là kỹ năng **Prompting tối thượng** để giữ AI luôn đi đúng hướng và không bị "ảo giác" (hallucinate).

---

## 2. Công thức Prompt Tối Ưu (Prompting Best Practices)
Để duy trì tốc độ và chất lượng cho các dự án sau, hãy áp dụng công thức Prompt sau cho mỗi tính năng mới:

**[Ngữ cảnh] + [Yêu cầu kỹ thuật] + [Chi tiết UI/UX] + [Ràng buộc/Ngoại lệ]**

*Ví dụ:*
> "Tôi muốn xây dựng tính năng Hẹn giờ tự hủy. Sử dụng PHP thuần & Fetch API. 
> Về UI: Cần có nút [⏳ Hẹn giờ] nằm trong Menu, hiển thị màu Cam. Khi bấm sẽ ra Modal chọn số giờ.
> Về Logic: Cập nhật biến expires_at trong CSDL. Nếu người dùng chưa đăng nhập (guest) thì hiển thị alert yêu cầu đăng ký. 
> Hãy viết kế hoạch triển khai (Implementation Plan) trước khi code."

---

## 3. Bộ File Tiêu chuẩn (Standard Markdown Files) cần chuẩn bị
Để khi bắt đầu bất kỳ dự án mới nào AI cũng hiểu ngay toàn bộ hệ thống mà không cần giải thích lại từ đầu, hãy luôn tạo sẵn và cung cấp cho AI 4 file `.md` sau trong thư mục gốc của dự án:

### 📄 `1_PRD.md` (Product Requirements Document)
- **Mục đích:** Mô tả dự án làm gì, đối tượng người dùng, tính năng cốt lõi (Core features), và lộ trình phát triển.
- **Tác dụng:** Giúp AI hiểu "Bức tranh lớn" (Big Picture), từ đó đề xuất giải pháp code có khả năng mở rộng (Scalable) thay vì code "chết".

### 📄 `2_TECH_STACK.md`
- **Mục đích:** Quy định chặt chẽ các công nghệ được phép dùng.
- **Ví dụ Nội dung:** 
  - Backend: PHP 8+, PDO MySQL. Không dùng Framework.
  - Frontend: Vanilla JS, CSS thuần, không Tailwind/Bootstrap.
  - Thư viện ngoài: Chỉ dùng Chart.js qua CDN.
- **Tác dụng:** Chặn đứng việc AI tự tiện cài npm, composer hay các thư viện rác làm nặng dự án, làm phình to code.

### 📄 `3_DB_SCHEMA.md`
- **Mục đích:** Lưu trữ toàn bộ cấu trúc CSDL (Tables, Columns, Data Types, Relationships).
- **Tác dụng:** Khi bạn muốn thêm tính năng mới, AI chỉ cần đọc file này là biết cần viết câu lệnh SQL `ALTER TABLE`, `SELECT`, `UPDATE` như thế nào mà không cần phải đoán hay phải đọc lại code cũ.

### 📄 `4_UI_UX_GUIDELINES.md`
- **Mục đích:** Quy định phong cách thiết kế, mã màu, font chữ, hành vi.
- **Ví dụ Nội dung:** 
  - Colors: Primary `#4caf50`, Background `#f8f9fa`, Hiệu ứng Glass-morphism.
  - Font: `Inter`.
  - Behavior: Mọi tương tác form đều phải dùng AJAX (Fetch API), không reload trang. Bắt buộc có thông báo toast/alert khi lưu thành công/thất bại.
- **Tác dụng:** AI sẽ tự động xuất ra HTML/CSS đồng bộ chuẩn xác với bộ nhận diện thương hiệu của bạn, giúp bạn tiết kiệm 90% thời gian phải sửa lỗi CSS.

---

**💡 Lời khuyên cuối cùng:** Với các trợ lý lập trình AI (Agentic Coding), bạn đóng vai trò là **Kiến trúc sư**, còn AI là **Thợ xây**. Càng đưa bản vẽ (4 file .md trên) rõ ràng và chia nhỏ tiến độ xây dựng, thợ xây càng làm nhanh, chuẩn, và không bao giờ bị lỗi sập nhà!
