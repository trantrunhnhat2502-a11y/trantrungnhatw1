<?php
require_once __DIR__.'/config.php';
if (is_customer()) {
    $next = safe_customer_next((string)($_GET['next'] ?? $_SESSION['customer_after_login'] ?? 'index.php'));
    header('Location: '.base_url($next)); exit;
}
$error = '';
$next = safe_customer_next((string)($_GET['next'] ?? $_POST['next'] ?? $_SESSION['customer_after_login'] ?? 'index.php'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $phone = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[0-9+(). -]{8,20}$/', $phone)) {
        $error = 'Số điện thoại chưa đúng định dạng.';
    } else {
        try {
            $stmt = db()->prepare('SELECT id,full_name,phone,password_hash,address FROM customers WHERE phone=? LIMIT 1');
            $stmt->execute([$phone]);
            $customer = $stmt->fetch();
            if ($customer && password_verify($password, $customer['password_hash'])) {
                if (password_needs_rehash($customer['password_hash'], PASSWORD_DEFAULT)) {
                    $rehash = db()->prepare('UPDATE customers SET password_hash=? WHERE id=?');
                    $rehash->execute([password_hash($password, PASSWORD_DEFAULT), $customer['id']]);
                }
                session_regenerate_id(true);
                $_SESSION['customer_id'] = (int)$customer['id'];
                $_SESSION['customer_name'] = $customer['full_name'];
                $_SESSION['customer_phone'] = $customer['phone'];
                $_SESSION['customer_address'] = $customer['address'];
                unset($_SESSION['customer_after_login']);
                flash('Đăng nhập tài khoản khách hàng thành công.');
                header('Location: '.base_url($next)); exit;
            }
            $error = 'Số điện thoại hoặc mật khẩu không đúng.';
        } catch (Throwable $e) {
            $error = 'Chưa kết nối được cơ sở dữ liệu. Hãy kiểm tra cấu hình và chạy setup.php.';
        }
    }
}
$pageTitle='Đăng nhập khách hàng | Vườn Xanh'; require __DIR__.'/includes/header.php';
?>
<main class="login-wrap"><form method="post" class="login-card customer-auth-card">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="next" value="<?=e($next)?>">
<div class="login-logo">🌿</div><div class="eyebrow">TÀI KHOẢN KHÁCH HÀNG</div><h1>Đăng nhập</h1><p>Đăng nhập để tiếp tục thanh toán và theo dõi đơn hàng.</p>
<?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?>
<label>Số điện thoại<input name="phone" type="tel" inputmode="tel" autocomplete="username" maxlength="20" required value="<?=e($_POST['phone']??'')?>" placeholder="Nhập số điện thoại"></label>
<label>Mật khẩu<input name="password" type="password" autocomplete="current-password" required placeholder="Nhập mật khẩu"></label>
<button class="btn btn-wide" type="submit">Đăng nhập</button>
<p class="auth-switch">Chưa có tài khoản? <a href="<?=e(base_url('customer_register.php?next='.rawurlencode($next)))?>">Đăng ký ngay</a></p>
<a class="back-link centered" href="<?=e(base_url('index.php'))?>">← Về cửa hàng</a>
</form></main>
<?php require __DIR__.'/includes/footer.php'; ?>
