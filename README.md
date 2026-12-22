# Nocturne Student Market

Web mua bán và diễn đàn dành cho sinh viên, làm bởi nhóm 5 sinh viên lớp 26CT111, Khoa Công nghệ thông tin, Trường Đại học Lạc Hồng.

- **Môn học:** Phần Mềm Mã Nguồn Mở
- **Giảng viên hướng dẫn:** Cô Thu Trang
- **Công nghệ:** PHP 8, MySQL (PDO), HTML, Tailwind CSS
- **Triển khai:** InfinityFree

## Tính năng

### Tài khoản
- [x] Đăng ký, đăng nhập, đăng xuất bằng session
- [x] Đổi mật khẩu trong trang cá nhân
- [x] Quên mật khẩu: gửi mã 6 số qua email (Brevo), hết hạn sau 10 phút, nhập sai tối đa 5 lần
- [x] Admin khóa / mở khóa / xóa tài khoản (không thao tác được trên tài khoản admin)
- [ ] Khóa đăng nhập tạm thời khi nhập sai nhiều lần

### Shop
- [x] Đăng bán sản phẩm kèm ảnh
- [x] Giỏ hàng, thanh toán các món đã chọn
- [x] Bấm vào tên người bán để nhắn tin riêng
- [ ] Tìm kiếm sản phẩm
- [ ] Mã giảm giá
- [ ] Phương thức thanh toán thứ hai

### Diễn đàn
- [x] Tạo chủ đề có ảnh, bình luận
- [x] Chủ đề và bình luận chỉ người tạo hoặc admin xóa được
- [x] Admin ghim và ẩn chủ đề
- [x] Tìm kiếm chủ đề theo từ khóa
- [ ] Blog và bài viết liên quan

### Nhắn tin và thông báo
- [x] Chat riêng giữa hai người dùng, lưu lại lịch sử
- [x] Thông báo khi có bình luận hoặc tin nhắn mới (cập nhật mỗi 30 giây)

### Chatbot AI
- [x] Hỏi đáp với AI (Gemini), giới hạn 20 câu hỏi mỗi phiên

### Khác
- [ ] Trang liên hệ
- [ ] Nút Zalo, Facebook
- [ ] Sitemap, robots.txt

## Cấu trúc thư mục

```
├── index.html        Giao diện chính (một trang, dùng chung)
├── auth.php          Đăng ký, đăng nhập, đổi và quên mật khẩu
├── shop.php          Sản phẩm, giỏ hàng, thanh toán
├── forum.php         Diễn đàn, chat riêng, thông báo
├── admin.php         Quản lý người dùng (chỉ admin)
├── bot.php           Chatbot AI
├── db.php            Kết nối cơ sở dữ liệu
├── config.example.php  Mẫu cấu hình (không chứa thông tin thật)
├── LICENSE           Giấy phép MIT cho mã nguồn của nhóm
└── THIRD_PARTY.md    Danh sách thư viện và tài nguyên bên thứ ba
```

## Cài đặt

Yêu cầu: PHP 8.x có cURL và PDO MySQL, MySQL 5.7 trở lên (hoặc MariaDB).

1. Clone repo:
   ```
   git clone https://github.com/Tran-Kien-Quoc/Nocturne_Student_Market.git
   ```
2. Đổi tên `config.example.php` thành `config.php` và điền:
   - Thông tin kết nối MySQL: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `AI_API_KEY`: khóa Gemini API
   - `BREVO_API_KEY`, `MAIL_FROM`, `MAIL_FROM_NAME`: để gửi email quên mật khẩu
3. Tạo các bảng trong MySQL: `users`, `products`, `cart_items`, `forum_topics`, `forum_comments`, `private_messages`, `notifications`, `password_resets`.
4. Đặt toàn bộ file vào thư mục web (ví dụ `htdocs/`) và mở `index.html` qua trình duyệt.

**Lưu ý:** `config.php` chứa mật khẩu và khóa API. File này đã nằm trong `.gitignore`, không được đưa lên GitHub.

## Thành viên và phân việc

| STT | Họ tên | GitHub | Phụ trách |
|---|---|---|---|
| 1 | Trần Kiến Quốc | @Tran-Kien-Quoc | Giao diện chính, gộp code, README, domain, hosting |
| 2 | Vũ Nguyễn Thiên Lâm | @(điền) | Đăng ký, đăng nhập, mật khẩu, sao lưu CSDL |
| 3 | Nguyễn Trần Gia Bảo | @(điền) | Shop, giỏ hàng, thanh toán, tìm kiếm |
| 4 | Đoàn Trúc Như | @(điền) | Diễn đàn, chat riêng, thông báo, blog |
| 5 | Nguyễn Vũ Minh Quân | @(điền) | Quản trị admin, chatbot AI, trang liên hệ |

## Giấy phép

- Mã nguồn do nhóm viết được phát hành theo giấy phép **MIT**, xem file [LICENSE](LICENSE).
- Thư viện, font và API của bên thứ ba được liệt kê và ghi nguồn trong [THIRD_PARTY.md](THIRD_PARTY.md), mỗi thứ theo giấy phép riêng của nó.
