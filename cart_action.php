<?php
require_once __DIR__ . '/config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: '.base_url('cart.php')); exit; }
verify_csrf();
$action = $_POST['action'] ?? '';
$_SESSION['cart'] = $_SESSION['cart'] ?? [];
$key = (int)($_POST['product_id'] ?? 0) . ':' . ($_POST['type'] ?? 'sale');
if ($action === 'add') {
    $id=(int)($_POST['product_id']??0); $type=$_POST['type']??'sale';
    if ($id<1 || !in_array($type,['sale','rent'],true)) { flash('Sản phẩm hoặc hình thức không hợp lệ.','error'); }
    else {
        $st=db()->prepare('SELECT id,name,stock,sale_enabled,rent_enabled FROM products WHERE id=?'); $st->execute([$id]); $p=$st->fetch();
        if (!$p || (int)$p['stock']<=0 || ($type==='sale'&&!$p['sale_enabled']) || ($type==='rent'&&!$p['rent_enabled'])) flash('Sản phẩm hiện không khả dụng.','error');
        else {
            $key=$id.':'.$type; $old=(int)($_SESSION['cart'][$key]['quantity']??0);
            $_SESSION['cart'][$key]=['product_id'=>$id,'type'=>$type,'quantity'=>min((int)$p['stock'],$old+max(1,(int)($_POST['quantity']??1))),'days'=>max(1,min(365,(int)($_POST['days']??1)))];
            flash('Đã thêm '.$p['name'].' vào giỏ hàng.');
        }
    }
} elseif ($action==='update') {
    foreach (($_POST['quantity']??[]) as $k=>$qty) if (isset($_SESSION['cart'][$k])) $_SESSION['cart'][$k]['quantity']=max(1,min(99,(int)$qty));
    foreach (($_POST['days']??[]) as $k=>$days) if (isset($_SESSION['cart'][$k])) $_SESSION['cart'][$k]['days']=max(1,min(365,(int)$days));
    flash('Đã cập nhật giỏ hàng.');
} elseif ($action==='remove') { unset($_SESSION['cart'][$key]); flash('Đã xóa sản phẩm khỏi giỏ hàng.'); }
elseif ($action==='clear') { $_SESSION['cart']=[]; flash('Đã làm trống giỏ hàng.'); }
header('Location: '.base_url('cart.php')); exit;
