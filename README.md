# Hệ Thống Quản Lý CDKTKT

Hệ thống quản lý Chi đoàn Khoa Công nghệ Kỹ thuật (CDKTKT) - Một ứng dụng web PHP để quản lý sinh viên, hoạt động đoàn, điểm rèn luyện, và các chức năng liên quan.

## Yêu Cầu Hệ Thống

- PHP >= 7.4
- MySQL/MariaDB
- Composer
- Apache/Nginx với mod_rewrite
- Extension PHP cần thiết:
  - PDO
  - mysqli
  - mbstring
  - fileinfo
  - openssl
  - curl

## Cài Đặt

### 1. Clone hoặc tải project về

```bash
git clone <repository-url>
cd <project-folder>
```

### 2. Cài đặt dependencies

```bash
composer install
```

### 3. Cấu hình môi trường

Tạo file `.env` từ template và cập nhật thông tin:

```env
# Database
DB_HOST=localhost
DB_NAME=cdktkt_cdktkt
DB_USER=cdktkt_cdktkt
DB_PASS=your_password
DB_CHARSET=utf8mb4

# Application
BASE_URL=http://localhost
TIMEZONE=Asia/Ho_Chi_Minh
SESSION_LIFETIME=7200

# Upload
MAX_UPLOAD_SIZE=10485760

# Push Notification (Expo)
EXPO_PUSH_ACCESS_TOKEN=your_expo_token

# Email (PHPMailer)
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your_email@gmail.com
MAIL_PASSWORD=your_app_password
MAIL_FROM_ADDRESS=your_email@gmail.com
MAIL_FROM_NAME=CDKTKT System
```

### 4. Khởi tạo database

Chạy script khởi tạo database:

```bash
php init_database.php
```

Hoặc import file SQL nếu có.

### 5. Cấu hình web server

#### Apache

File `.htaccess` đã được cấu hình sẵn. Đảm bảo `mod_rewrite` được bật:

```bash
a2enmod rewrite
systemctl restart apache2
```

#### Nginx

Thêm cấu hình vào server block:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}

location ~ \.php$ {
    fastcgi_pass unix:/var/run/php/php7.4-fpm.sock;
    fastcgi_index index.php;
    include fastcgi_params;
}
```

### 6. Phân quyền thư mục

```bash
chmod -R 755 storage/
chmod -R 755 public/uploads/
chmod -R 755 admin/uploads/
```

## Cấu Trúc Thư Mục

```
├── admin/              # Khu vực quản trị
│   ├── api/           # API endpoints cho admin
│   ├── controllers/   # Controllers
│   ├── models/        # Models
│   ├── views/         # Views
│   └── uploads/       # Upload files admin
├── config/            # File cấu hình
├── core/              # Core framework classes
├── public/            # Khu vực người dùng
│   ├── api/          # API endpoints công khai
│   ├── views/        # Views người dùng
│   └── uploads/      # Upload files người dùng
├── storage/           # Lưu trữ logs, cache, sessions
│   ├── cache/
│   ├── chatbot/
│   ├── logs/
│   └── sessions/
├── vendor/            # Composer dependencies
└── .env              # File cấu hình môi trường
```

## Tính Năng Chính

### Khu vực Admin (`/admin`)

- Quản lý sinh viên (thêm, sửa, xóa, import Excel)
- Quản lý lớp, khoa
- Quản lý hoạt động đoàn
- Quản lý điểm rèn luyện
- Quản lý đoàn phí
- Quản lý khen thưởng
- Quản lý tài liệu
- Quản lý tin tức
- Gửi email hàng loạt
- Chatbot training
- Báo cáo và thống kê

### Khu vực Người dùng (`/public`)

- Đăng nhập/Đăng xuất
- Xem thông tin cá nhân
- Xem điểm rèn luyện
- Xem đoàn phí
- Xem khen thưởng
- Đăng ký hoạt động
- Xem tài liệu
- Xem tin tức
- Chatbot hỗ trợ

### API (`/public/api/v1`)

RESTful API cho mobile app với các endpoints:

- `/auth` - Xác thực
- `/students` - Thông tin sinh viên
- `/activities` - Hoạt động
- `/training-scores` - Điểm rèn luyện
- `/membership-fees` - Đoàn phí
- `/rewards` - Khen thưởng
- `/documents` - Tài liệu
- `/news` - Tin tức
- `/chatbot` - Chatbot
- `/notifications` - Thông báo

## Sử Dụng

### Đăng nhập Admin

Truy cập: `http://your-domain/admin`

Tài khoản mặc định (nếu có):
- Username: admin
- Password: (xem trong database hoặc tạo mới)

### Đăng nhập Người dùng

Truy cập: `http://your-domain/public`

Sinh viên đăng nhập bằng mã sinh viên và mật khẩu.

### Import dữ liệu từ Excel

1. Vào Admin > Import Excel
2. Chọn loại dữ liệu (sinh viên, điểm, đoàn phí, v.v.)
3. Upload file Excel theo template
4. Xem kết quả import

### Gửi Email

1. Vào Admin > Gửi Email
2. Chọn người nhận (theo lớp, khoa, hoặc tất cả)
3. Soạn nội dung email
4. Gửi

## API Documentation

### Authentication

Tất cả API requests cần header:

```
Authorization: Bearer {session_token}
```

Hoặc:

```
X-Session-Token: {session_token}
```

### Example Request

```bash
curl -X GET "http://your-domain/public/api/v1/students/profile" \
  -H "Authorization: Bearer your-session-token"
```

### Response Format

```json
{
  "success": true,
  "data": {},
  "message": "Success"
}
```

## Chatbot

Hệ thống tích hợp chatbot AI sử dụng Google Gemini API để hỗ trợ sinh viên.

### Cấu hình Chatbot

1. Thêm API key vào `.env`:
```env
GEMINI_API_KEY=your_gemini_api_key
```

2. Training chatbot tại Admin > Chatbot Training

3. File training: `storage/chatbot/training.json`

## Troubleshooting

### Lỗi kết nối database

- Kiểm tra thông tin trong file `.env`
- Đảm bảo MySQL service đang chạy
- Kiểm tra user có quyền truy cập database

### Lỗi upload file

- Kiểm tra quyền thư mục `storage/` và `uploads/`
- Kiểm tra `MAX_UPLOAD_SIZE` trong `.env`
- Kiểm tra `upload_max_filesize` và `post_max_size` trong `php.ini`

### Lỗi session

- Kiểm tra quyền thư mục `storage/sessions/`
- Xóa các file session cũ trong `storage/sessions/`

### Lỗi 404 Not Found

- Kiểm tra file `.htaccess`
- Đảm bảo `mod_rewrite` được bật
- Kiểm tra `BASE_URL` trong `.env`

## Bảo Mật

- Đổi mật khẩu admin mặc định ngay sau khi cài đặt
- Không commit file `.env` vào git
- Cập nhật dependencies thường xuyên
- Sử dụng HTTPS trong production
- Backup database định kỳ

## Logs

Các file log được lưu trong `storage/logs/`:

- `php_errors.log` - Lỗi PHP
- `api-debug.log` - Debug API
- `chatbot-debug.log` - Debug chatbot
- `import_users.log` - Log import dữ liệu
- `push.log` - Log push notification

## Backup

### Backup Database

```bash
mysqldump -u username -p database_name > backup.sql
```

### Backup Files

```bash
tar -czf backup.tar.gz public/uploads/ admin/uploads/ storage/
```

## Hỗ Trợ

Nếu gặp vấn đề, vui lòng:

1. Kiểm tra logs trong `storage/logs/`
2. Xem phần Troubleshooting
3. Liên hệ team phát triển

## License

[Thêm thông tin license của bạn]

## Contributors

[Thêm thông tin contributors]
