<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');
// PHP session cookie: no user-entered cookie code is required.
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

const DB_HOST = '127.0.0.1';
const DB_NAME = 'caycanh_store';
const DB_USER = 'root';
const DB_PASS = ''; // Sửa nếu MySQL trên máy bạn có mật khẩu.

// QR nhận tiền do chủ cửa hàng cung cấp. QR tĩnh: khách nhập tổng tiền và mã đơn trong ứng dụng thanh toán.
const STORE_PAYMENT_QR = 'assets/payment-qr.png';
const STORE_PAYMENT_RECIPIENT = 'TRẦN TRUNG NHẬT';
const STORE_PAYMENT_ACCOUNT = '0369428570';
const STORE_PAYMENT_CHANNEL = 'MoMo / VietQR';
const STORE_MOMO_PHONE = '0369428570';
const STORE_HOTLINE = '0988 123 456';
const STORE_EMAIL = 'vuonxanh@example.com';
// Phi van chuyen co dinh mac dinh cho moi don; co the thay doi theo chinh sach cua cua hang.
const STORE_SHIPPING_FEE = 30000;

const PRODUCT_CATEGORIES = [
    'Cây phong thủy', 'Cây văn phòng', 'Cây trong nhà', 'Cây để bàn', 'Cây nội thất',
    'Cây ngoài trời', 'Chậu', 'Phụ kiện', 'Đất và phân bón'
];

function db(bool $withoutDatabase = false): PDO {
    $dsn = 'mysql:host=' . DB_HOST . ';charset=utf8mb4';
    if (!$withoutDatabase) $dsn .= ';dbname=' . DB_NAME;
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
}
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money($value): string { return number_format((float)$value, 0, ',', '.') . ' đ'; }
function is_admin(): bool { return !empty($_SESSION['admin_id']); }
function is_customer(): bool { return !empty($_SESSION['customer_id']); }
function current_customer(): ?array {
    if (!is_customer()) return null;
    return [
        'id' => (int)$_SESSION['customer_id'],
        'full_name' => (string)($_SESSION['customer_name'] ?? ''),
        'phone' => (string)($_SESSION['customer_phone'] ?? ''),
        'address' => (string)($_SESSION['customer_address'] ?? '')
    ];
}
function require_customer(string $next = 'checkout.php'): void {
    if (!is_customer()) {
        $_SESSION['customer_after_login'] = $next;
        header('Location: ' . base_url('customer_login.php?next=' . rawurlencode($next)));
        exit;
    }
}
function safe_customer_next(string $candidate): string {
    // Chỉ cho phép chuyển hướng tới một số trang nội bộ, tránh open redirect.
    if ($candidate === '' || str_contains($candidate, '://') || str_starts_with($candidate, '//')) return 'index.php';
    $path = basename((string)(parse_url($candidate, PHP_URL_PATH) ?? ''));
    return in_array($path, ['checkout.php', 'cart.php', 'index.php', 'customer_orders.php'], true) ? $path : 'index.php';
}
function require_admin(): void {
    if (!is_admin()) { header('Location: ' . base_url('quantri-vuonxanh/')); exit; }
}
function base_url(string $path = ''): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $dir = rtrim(dirname($script), '/.');
    $suffix = '/quantri-vuonxanh';
    if (substr($dir, -strlen($suffix)) === $suffix) $dir = substr($dir, 0, -strlen($suffix));
    if ($dir === '/') $dir = '';
    return $dir . ($path !== '' ? '/' . ltrim($path, '/') : '');
}
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = ['message'=>$message, 'type'=>$type]; }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function verify_csrf(): void {
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) { http_response_code(400); exit('Phiên làm việc không hợp lệ. Hãy tải lại trang và thử lại.'); }
}
function cart_count(): int {
    $count = 0;
    foreach (($_SESSION['cart'] ?? []) as $item) $count += max(0, (int)($item['quantity'] ?? 0));
    return $count;
}
function is_qr_payment(string $method): bool {
    // Các mã bank/qr/momo là đơn cũ trước khi hợp nhất lựa chọn thanh toán.
    return in_array($method, ['qr_transfer', 'bank', 'qr', 'momo'], true);
}
function payment_label(string $method): string {
    if ($method === 'cod') return 'Thanh toán khi nhận hàng (COD)';
    if (is_qr_payment($method)) return 'Chuyển khoản qua mã QR';
    if ($method === 'vnpay') return 'VNPay (đơn cũ)';
    return 'Phương thức thanh toán khác';
}
function category_guide(string $category): array {
    $guides = [
        'Cây phong thủy'=>['title'=>'Cây phong thủy là gì?','text'=>'Đây là nhóm cây thường được lựa chọn theo ý nghĩa biểu trưng trong văn hóa Á Đông, chẳng hạn tài lộc, bình an hoặc sức sống. Ý nghĩa mang tính tham khảo văn hóa, không bảo đảm thay đổi vận may hay tài chính.','tips'=>'Chọn cây theo sở thích, điều kiện ánh sáng và khả năng chăm sóc; không nên chỉ chọn theo tên gọi.'],
        'Cây văn phòng'=>['title'=>'Cây văn phòng có lợi ích gì?','text'=>'Cây văn phòng thường có kích thước vừa hoặc nhỏ, giúp bàn làm việc, quầy lễ tân và phòng họp bớt đơn điệu, tạo cảm giác gần gũi thiên nhiên.','tips'=>'Ưu tiên cây chịu được điều kiện ánh sáng tại nơi đặt; tránh để cây ngay luồng điều hòa hoặc nơi cản lối đi.'],
        'Cây trong nhà'=>['title'=>'Chọn cây trồng trong nhà','text'=>'Nhóm cây phù hợp trang trí phòng khách, phòng đọc, hành lang hoặc các góc sinh hoạt. Mỗi loài có nhu cầu ánh sáng và nước khác nhau.','tips'=>'Đặt cây ở nơi có ánh sáng phù hợp, thông thoáng; kiểm tra độ ẩm đất trước khi tưới.'],
        'Cây để bàn'=>['title'=>'Cây để bàn phù hợp không gian nhỏ','text'=>'Cây để bàn thường nhỏ gọn, thích hợp bàn học, bàn làm việc, kệ sách hoặc quầy tiếp khách.','tips'=>'Chọn chậu gọn, có lỗ thoát nước; tránh tưới quá nhiều khi chậu nhỏ.'],
        'Cây nội thất'=>['title'=>'Cây nội thất dùng để làm gì?','text'=>'Cây nội thất được chọn vì hình dáng tán, màu lá và khả năng phối hợp với phong cách trang trí trong nhà hoặc sảnh.','tips'=>'Tìm hiểu mức sáng thích hợp của từng giống trước khi đặt cố định trong phòng.'],
        'Cây ngoài trời'=>['title'=>'Cây ngoài trời','text'=>'Nhóm cây dùng cho sân vườn, ban công hoặc khu vực có ánh sáng tự nhiên mạnh hơn.','tips'=>'Chọn cây phù hợp nắng, gió và khí hậu tại vị trí trồng; kiểm tra khả năng thoát nước.'],
        'Chậu'=>['title'=>'Chọn chậu cây như thế nào?','text'=>'Chậu vừa là vật dụng trồng cây vừa góp phần trang trí. Chất liệu, kích thước và lỗ thoát nước ảnh hưởng đến việc chăm sóc cây.','tips'=>'Chọn chậu rộng hơn bầu rễ một chút và có lỗ thoát nước phù hợp với cây.'],
        'Phụ kiện'=>['title'=>'Phụ kiện chăm sóc cây','text'=>'Bình tưới, kéo tỉa, que đo ẩm và dụng cụ làm vườn giúp thực hiện các công việc chăm sóc thường ngày thuận tiện hơn.','tips'=>'Dùng đúng chức năng, vệ sinh sau khi dùng và bảo quản nơi khô ráo.'],
        'Đất và phân bón'=>['title'=>'Đất trồng và phân bón','text'=>'Giá thể giúp giữ cây đứng vững, điều tiết nước và không khí quanh rễ; phân bón bổ sung dinh dưỡng theo nhu cầu từng loài.','tips'=>'Chọn theo loại cây, đọc kỹ liều lượng trên bao bì và tránh bón quá mức.']
    ];
    return $guides[$category] ?? ['title'=>'Thông tin danh mục','text'=>'Khám phá sản phẩm phù hợp với nhu cầu của bạn.','tips'=>'Đọc hướng dẫn và kiểm tra điều kiện chăm sóc trước khi sử dụng.'];
}
