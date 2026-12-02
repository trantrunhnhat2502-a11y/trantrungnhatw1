<?php
require_once __DIR__.'/config.php';require_admin();$error='';$success='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$current=$_POST['current_password']??'';$new=$_POST['new_password']??'';$confirm=$_POST['confirm_password']??'';
 $st=db()->prepare('SELECT password_hash FROM admins WHERE id=?');$st->execute([$_SESSION['admin_id']]);$row=$st->fetch();
 if(!$row||!password_verify($current,$row['password_hash']))$error='Mật khẩu hiện tại không chính xác.';
 elseif(strlen($new)<8)$error='Mật khẩu mới phải có ít nhất 8 ký tự.';
 elseif($new!==$confirm)$error='Mật khẩu xác nhận không khớp.';
 else{$up=db()->prepare('UPDATE admins SET password_hash=? WHERE id=?');$up->execute([password_hash($new,PASSWORD_DEFAULT),$_SESSION['admin_id']]);$success='Đã đổi mật khẩu thành công.';}
}
$pageTitle='Đổi mật khẩu Admin';require __DIR__.'/includes/header.php';
?>
<main class="container section"><a class="back-link" href="<?=e(base_url('admin.php'))?>">← Quay lại quản trị</a><form method="post" class="form-card product-edit"><div class="eyebrow">BẢO MẬT TÀI KHOẢN</div><h1>Đổi mật khẩu Admin</h1><?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?><?php if($success):?><div class="notice success"><?=e($success)?></div><?php endif;?><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><label>Mật khẩu hiện tại<input type="password" name="current_password" required autocomplete="current-password"></label><label>Mật khẩu mới<input type="password" name="new_password" required minlength="8" autocomplete="new-password"><small>Nên có ít nhất 8 ký tự, gồm chữ hoa, chữ thường, số và ký tự đặc biệt.</small></label><label>Nhập lại mật khẩu mới<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label><button class="btn" type="submit">Cập nhật mật khẩu</button></form></main>
<?php require __DIR__.'/includes/footer.php';?>
