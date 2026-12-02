<?php
require_once __DIR__.'/config.php';require_admin();if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: '.base_url('admin.php'));exit;}verify_csrf();$id=(int)($_POST['id']??0);
try{$st=db()->prepare('DELETE FROM products WHERE id=?');$st->execute([$id]);flash('Đã xóa sản phẩm.');}catch(Throwable $e){flash('Không thể xóa sản phẩm. Có thể sản phẩm đã xuất hiện trong đơn hàng.','error');}
header('Location: '.base_url('admin.php'));exit;
