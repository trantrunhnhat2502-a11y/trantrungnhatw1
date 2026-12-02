<?php
require_once __DIR__.'/config.php';
if (is_customer()) { header('Location: '.base_url('index.php')); exit; }
$error='';
$next=safe_customer_next((string)($_GET['next']??$_POST['next']??'index.php'));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim((string)($_POST['full_name']??''));
    $phone=trim((string)($_POST['phone']??''));
    $password=(string)($_POST['password']??'');
    $confirm=(string)($_POST['password_confirm']??'');
    $address=trim((string)($_POST['address']??''));
    $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : preg_match_all('/./us', $name);
    if ($name==='' || $nameLength===false || $nameLength>150) $error='Vui lòng nhập họ và tên hợp lệ (tối đa 150 ký tự).';
    elseif (!preg_match('/^[0-9+(). -]{8,20}$/',$phone)) $error='Số điện thoại chưa đúng định dạng.';
    elseif (strlen($password)<8) $error='Mật khẩu cần có ít nhất 8 ký tự.';
    elseif ($password!==$confirm) $error='Mật khẩu xác nhận không khớp.';
    elseif ($address==='') $error='Vui lòng nhập địa chỉ nhận hàng.';
    else {
        try {
            $hash=password_hash($password,PASSWORD_DEFAULT);
            $pdo=db();
            $stmt=$pdo->prepare('INSERT INTO customers(full_name,phone,password_hash,address) VALUES(?,?,?,?)');
            $stmt->execute([$name,$phone,$hash,$address]);
            $id=(int)$pdo->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['customer_id']=$id;
            $_SESSION['customer_name']=$name;
            $_SESSION['customer_phone']=$phone;
            $_SESSION['customer_address']=$address;
            flash('Đăng ký tài khoản thành công.');
            header('Location: '.base_url($next)); exit;
        } catch (PDOException $e) {
            if ($e->getCode()==='23000') $error='Số điện thoại này đã được đăng ký. Hãy đăng nhập hoặc dùng số khác.';
            else $error='Không thể tạo tài khoản lúc này. Vui lòng thử lại.';
        } catch (Throwable $e) { $error='Không thể tạo tài khoản lúc này. Vui lòng kiểm tra kết nối cơ sở dữ liệu.'; }
    }
}
$pageTitle='Đăng ký khách hàng | Vườn Xanh'; require __DIR__.'/includes/header.php';
?>
<main class="login-wrap"><form method="post" class="login-card customer-auth-card">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="next" value="<?=e($next)?>">
<div class="login-logo">🌿</div><div class="eyebrow">TẠO TÀI KHOẢN VƯỜN XANH</div><h1>Đăng ký</h1><p>Tài khoản giúp lưu thông tin giao hàng và quản lý đơn mua, thuê.</p>
<?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?>
<label>Họ và tên<input name="full_name" autocomplete="name" maxlength="150" required value="<?=e($_POST['full_name']??'')?>"></label>
<label>Số điện thoại<input name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" required value="<?=e($_POST['phone']??'')?>"></label>
<label>Mật khẩu<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
<label>Nhập lại mật khẩu<input name="password_confirm" type="password" autocomplete="new-password" minlength="8" required></label>
<label>Địa chỉ nhận hàng<input name="address" autocomplete="street-address" maxlength="255" required value="<?=e($_POST['address']??'')?>"></label>
<button class="btn btn-wide" type="submit">Tạo tài khoản</button>
<p class="auth-switch">Đã có tài khoản? <a href="<?=e(base_url('customer_login.php?next='.rawurlencode($next)))?>">Đăng nhập</a></p>
<a class="back-link centered" href="<?=e(base_url('index.php'))?>">← Về cửa hàng</a>
</form></main>
<?php require __DIR__.'/includes/footer.php'; ?>
