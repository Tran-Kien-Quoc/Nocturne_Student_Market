# Nocturne Student Market

Web thử nghiệm của nhóm sinh viên lớp 26CT111 (5 thành viên).
Web mua bán nhỏ và diễn đàn, chạy trên InfinityFree bằng PHP và MySQL.

**Giảng viên hướng dẫn:** Cô Thu Trang
**Môn học:** Phần Mềm Mã Nguồn Mở

---

## 1. Lệnh nhắn cho AI (Stitch / ChatGPT / Claude...)

**Lệnh này là gì?** Đây là đoạn chữ copy rồi dán vào đầu cuộc trò chuyện với AI. Lệnh chứa quy định chung của nhóm (tên bảng, tên cột, cách trả về dữ liệu) để code của 5 người ghép lại được với nhau.

**Cách dùng:**
1. Copy toàn bộ khung "PHẦN CHUNG" bên dưới, dán vào AI.
2. Đính kèm `index.html` và `db.php` (lấy từ nhánh `main` trên GitHub).
3. Copy thêm đúng khung "PHẦN RIÊNG" của mình, thay dòng `File mình cần viết` và `Chức năng` bằng việc của mình.

```
=== PHẦN CHUNG ===
Mình đang làm một web sinh viên bằng PHP 8.4 và MySQL, chạy trên InfinityFree.

Quy tắc bắt buộc:
1. Giao diện đã có sẵn trong index.html. Không đổi layout, màu sắc, tên class CSS hay id. Không sửa index.html.
2. Chỉ viết đúng file mình được giao. Không sửa file của người khác.
3. Kết nối database bằng require_once __DIR__ . '/db.php' và hàm get_pdo(). Không viết mật khẩu hay thông tin DB trong code.
4. Dùng prepared statement (PDO) cho mọi câu SQL. Không nối chuỗi trực tiếp.
5. Không in lỗi PHP ra màn hình. Bắt exception và trả về thông báo chung.
6. Giao diện thông báo và comment viết bằng tiếng Việt.
7. Chỉ trả về một file hoàn chỉnh. Dòng đầu tiên là comment: // tên-file.php - Tên người phụ trách (nhánh)
8. Mọi file trả về dữ liệu dạng JSON, header Content-Type: application/json; charset=utf-8, theo mẫu: {"ok": true/false, "msg": "...", ...thêm trường riêng}.

Bảng dữ liệu (đã tạo sẵn trong MySQL, đúng tên cột):
- users: id, seq_code, email, display_name, password_hash, role ('student' hoặc 'admin'), created_at
- products: id, seller_code, name, price, image_data, created_at
- cart_items: id, user_code, product_id, created_at
- forum_topics: id, author_code, title, body, image_data, created_at
- forum_comments: id, topic_id, author_code, body, created_at
- private_messages: id, sender_code, receiver_code, body, created_at

=== PHẦN RIÊNG ===
File mình cần viết: (điền tên file)
Người phụ trách và nhánh: (điền tên và nhánh)
Các action (?action=...) cần có: (điền danh sách)
Chức năng của file này: (điền mô tả ngắn)
```

**Ví dụ phần riêng của thành viên 2 (Lâm, feature/auth):**
```
File mình cần viết: auth.php
Người phụ trách và nhánh: Vũ Nguyễn Thiên Lâm (feature/auth)
Các action (?action=...) cần có: csrf, register, login, logout, whoami
Chức năng của file này: đăng ký tài khoản mới (mã sinh viên 3 chữ số, mật khẩu băm bằng password_hash), đăng nhập và đăng xuất bằng session, kiểm tra CSRF token, và kiểm tra trạng thái đăng nhập để giao diện hiện đúng quyền.
```
## 2. Thành viên và nhiệm vụ

| STT | Họ tên | Tài khoản GitHub | Nhiệm vụ | Nhánh |
|---|---|---|---|---|
| 1 | Trần Kiến Quốc | @Tran-Kien-Quoc | Giao diện chính, gộp code, đưa web lên hosting | main |
| 2 | Vũ Nguyễn Thiên Lâm | (điền @github) | Đăng nhập, đăng ký, quản lý tài khoản | feature/auth |
| 3 | Nguyễn Trần Gia Bảo | (điền @github) | Shop, giỏ hàng, đăng bán sản phẩm | feature/shop |
| 4 | Đoàn Trúc Như | (điền @github) | Diễn đàn, bình luận, chat riêng | feature/forum |
| 5 | Nguyễn Vũ Minh Quân | (điền @github) | Chat bot AI | feature/bot |

---

## 3. Chi tiết cách làm từng nhiệm vụ

### (Quốc)
- Giữ file `index.html` làm giao diện gốc, không để ai sửa layout.
- Tạo file `db.php` (kết nối database) và `config.php` (mật khẩu thật, KHÔNG up lên GitHub).
- Tạo file `config.example.php` mẫu, có các dòng trống để người khác biết cần điền gì.
- Nhận Pull Request từ 4 người, kiểm tra, rồi bấm **Merge** vào `main`.
- Sau khi merge xong, tải code từ `main` và up lên InfinityFree.

### "Lâm" — Đăng nhập, đăng ký (file `auth.php`)
1. Chuyển nhánh: `git checkout feature/auth`
2. Viết trang đăng ký: nhập tên, mật khẩu, lưu vào bảng `users`.
3. Viết trang đăng nhập: kiểm tra mật khẩu trong database (không kiểm tra trong JavaScript).
4. Lưu đăng nhập bằng `session_start()`.
5. Viết chức năng đăng xuất: `session_destroy()`.
6. Xong việc: đẩy code lên nhánh và tạo Pull Request về `main`.

### "Bảo" — Shop và giỏ hàng (file `shop.php`)
1. Chuyển nhánh: `git checkout feature/shop`
2. Hiển thị danh sách sản phẩm lấy từ bảng `products`.
3. Viết form đăng bán sản phẩm: tên, giá, ảnh (lưu vào `image_data`).
4. Nút "Thêm vào giỏ" ghi một dòng vào bảng `cart_items`.
5. Trang giỏ hàng hiển thị các dòng trong `cart_items` của người đang đăng nhập.
6. Xong việc: đẩy code lên nhánh và tạo Pull Request về `main`.

### "Như" — Diễn đàn và chat riêng (file `forum.php`)
1. Chuyển nhánh: `git checkout feature/forum`
2. Hiển thị danh sách chủ đề từ bảng `forum_topics`.
3. Form tạo chủ đề mới: tiêu đề, nội dung, ảnh.
4. Bình luận lưu vào bảng `forum_comments`.
5. Chat riêng giữa hai người lưu vào bảng `private_messages`.
6. Xong việc: đẩy code lên nhánh và tạo Pull Request về `main`.

### "Quân" — Chat bot AI (file `bot.php`)
1. Chuyển nhánh: `git checkout feature/bot`
2. Lấy khóa API AI từ `config.php`, không ghi khóa trong code.
3. Viết hàm gửi câu hỏi từ người dùng tới API AI, rồi trả câu trả lời về trang.
4. Giới hạn số câu hỏi mỗi người để tránh tốn tiền API.
5. Xong việc: đẩy code lên nhánh và tạo Pull Request về `main`.

---

## 4. Cấu trúc file và bảng dữ liệu

**File:**
```
htdocs/
├── index.html      Giao diện chính (thành viên 1)
├── auth.php        Đăng nhập, đăng ký (thành viên 2)
├── shop.php        Shop, giỏ hàng (thành viên 3)
├── forum.php       Diễn đàn, chat riêng (thành viên 4)
├── bot.php         Chat bot AI (thành viên 5)
├── db.php          Kết nối database (thành viên 1)
└── config.php      Mật khẩu, khóa bí mật (KHÔNG up lên GitHub)
```

**Bảng dữ liệu:**
- users: id, seq_code, display_name, pin_code, muted_until, created_at
- products: id, seller_code, name, price, image_data, created_at
- cart_items: id, user_code, product_id, created_at
- forum_topics: id, author_code, title, body, image_data, created_at
- forum_comments: id, topic_id, author_code, body, created_at
- private_messages: id, sender_code, receiver_code, body, created_at

---

## 5. Quy tắc làm việc
1. Mỗi người làm trên nhánh riêng, không đẩy thẳng lên `main`.
2. Chỉ sửa file được giao.
3. Làm xong thì tạo Pull Request về `main`.
4. Không đưa mật khẩu hay khóa API lên GitHub.
5. Chỉ trưởng nhóm được đưa code lên hosting.
