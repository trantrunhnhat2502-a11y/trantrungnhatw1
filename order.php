<?php
// Tương thích với liên kết đặt hàng cũ: đưa một sản phẩm vào giỏ thay vì mua ngay một cây.
require_once __DIR__.'/config.php';
$id=(int)($_GET['id']??0);$type=$_GET['type']??'sale';
if($id>0&&in_array($type,['sale','rent'],true)){
 $st=db()->prepare('SELECT id,stock,sale_enabled,rent_enabled FROM products WHERE id=?');$st->execute([$id]);$p=$st->fetch();
 if($p&&(int)$p['stock']>0&&(($type==='sale'&&$p['sale_enabled'])||($type==='rent'&&$p['rent_enabled']))){$key=$id.':'.$type;$_SESSION['cart'][$key]=['product_id'=>$id,'type'=>$type,'quantity'=>1,'days'=>1];flash('Đã thêm sản phẩm vào giỏ hàng.');}
 else flash('Sản phẩm hiện đã hết hàng hoặc không khả dụng.','error');
}
header('Location: '.base_url('cart.php'));exit;
