<?php
require_once __DIR__.'/config.php';
$cart=$_SESSION['cart']??[];
if(!$cart){flash('Giỏ hàng đang trống.','error');header('Location: '.base_url('cart.php'));exit;}
require_customer('checkout.php');
$pdo=db();
$customerStmt=$pdo->prepare('SELECT id,full_name,phone,address FROM customers WHERE id=? LIMIT 1');
$customerStmt->execute([(int)$_SESSION['customer_id']]);
$customer=$customerStmt->fetch();
if(!$customer){unset($_SESSION['customer_id'],$_SESSION['customer_name'],$_SESSION['customer_phone'],$_SESSION['customer_address']);flash('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.','error');header('Location: '.base_url('customer_login.php?next=checkout.php'));exit;}
$items=[];$subtotal=0;
$ids=array_values(array_unique(array_map(fn($i)=>(int)$i['product_id'],$cart)));
$ph=implode(',',array_fill(0,count($ids),'?'));
$st=$pdo->prepare("SELECT * FROM products WHERE id IN ($ph)");$st->execute($ids);
$products=[];foreach($st->fetchAll() as $p)$products[(int)$p['id']]=$p;
foreach($cart as $key=>$ci){
    $p=$products[(int)$ci['product_id']]??null;if(!$p)continue;
    $type=$ci['type'];$qty=max(1,(int)$ci['quantity']);$days=$type==='rent'?max(1,(int)$ci['days']):1;
    $unit=(float)($type==='rent'?$p['rent_price']:$p['sale_price']);$lineTotal=$qty*$days*$unit;$subtotal+=$lineTotal;
    $items[]=['key'=>$key,'product'=>$p,'type'=>$type,'quantity'=>$qty,'days'=>$days,'unit'=>$unit,'subtotal'=>$lineTotal];
}
if(!$items){flash('Giỏ hàng không còn sản phẩm hợp lệ.','error');header('Location: '.base_url('cart.php'));exit;}
$hasRental=(bool)array_filter($items,fn($i)=>$i['type']==='rent');
$shippingFee=(float)STORE_SHIPPING_FEE;$grandTotal=$subtotal+$shippingFee;$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $name=trim((string)($_POST['customer_name']??''));
    $phone=(string)$customer['phone']; // So dien thoai duoc lay tu tai khoan, khong tin gia tri POST.
    $address=trim((string)($_POST['address']??$customer['address']));
    $method=(string)($_POST['payment_method']??'cod');
    if($name==='')$error='Vui lòng nhập họ và tên người nhận.';
    elseif($address==='')$error='Vui lòng nhập địa chỉ nhận hàng.';
    elseif(!in_array($method,['cod','qr_transfer'],true))$error='Chỉ hỗ trợ COD hoặc chuyển khoản qua mã QR.';
    elseif($hasRental&&!isset($_POST['rental_agreement']))$error='Bạn cần đọc và đồng ý chính sách thuê cây trước khi đặt.';
    else{
        try{
            $pdo->beginTransaction();$finalItems=[];$finalSubtotal=0;$types=[];
            foreach($cart as $ci){
                $pid=(int)$ci['product_id'];$type=$ci['type'];$qty=max(1,(int)$ci['quantity']);$days=$type==='rent'?max(1,(int)$ci['days']):1;
                $lock=$pdo->prepare('SELECT * FROM products WHERE id=? FOR UPDATE');$lock->execute([$pid]);$product=$lock->fetch();
                if(!$product||!in_array($type,['sale','rent'],true)||($type==='sale'&&!$product['sale_enabled'])||($type==='rent'&&!$product['rent_enabled']))throw new RuntimeException('Một sản phẩm trong giỏ hàng không còn khả dụng. Hãy quay lại giỏ hàng.');
                if((int)$product['stock']<$qty)throw new RuntimeException('Số lượng '.$product['name'].' hiện không đủ. Vui lòng điều chỉnh giỏ hàng.');
                $unit=(float)($type==='sale'?$product['sale_price']:$product['rent_price']);$lineTotal=$unit*$qty*$days;$finalSubtotal+=$lineTotal;$types[$type]=true;
                $finalItems[]=['product_id'=>$pid,'name'=>$product['name'],'category'=>$product['category'],'type'=>$type,'quantity'=>$qty,'days'=>$days,'unit_price'=>$unit,'subtotal'=>$lineTotal];
                $dec=$pdo->prepare('UPDATE products SET stock=stock-? WHERE id=?');$dec->execute([$qty,$pid]);
            }
            $shippingFee=(float)STORE_SHIPPING_FEE;$grandTotal=$finalSubtotal+$shippingFee;
            $orderType=count($types)>1?'mixed':(isset($types['rent'])?'rent':'sale');
            $paymentStatus=$method==='cod'?'Chưa thanh toán - COD':'Chờ thanh toán/xác nhận';
            $updateCustomer=$pdo->prepare('UPDATE customers SET full_name=?,address=? WHERE id=?');
            $updateCustomer->execute([$name,$address,(int)$customer['id']]);
            $ins=$pdo->prepare('INSERT INTO orders(customer_id,customer_name,phone,address,order_type,items_json,subtotal,shipping_fee,total,status,payment_method,payment_status,stock_reserved,rental_agreement) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,1,?)');
            $ins->execute([(int)$customer['id'],$name,$phone,$address,$orderType,json_encode($finalItems,JSON_UNESCAPED_UNICODE),$finalSubtotal,$shippingFee,$grandTotal,'Chờ xác nhận',$method,$paymentStatus,$hasRental?1:0]);
            $orderId=(int)$pdo->lastInsertId();
            $ev=$pdo->prepare('INSERT INTO order_events(order_id,event_type,message) VALUES(?,?,?)');
            $ev->execute([$orderId,'created','Đơn hàng đã được ghi nhận. Tiền hàng: '.money($finalSubtotal).'; phí vận chuyển: '.money($shippingFee).'. Cửa hàng sẽ kiểm tra và liên hệ xác nhận.']);
            $pdo->commit();
            $_SESSION['customer_name']=$name;$_SESSION['customer_address']=$address;
            $_SESSION['cart']=[];$_SESSION['last_order_id']=$orderId;
            header('Location: '.base_url('order_success.php?id='.$orderId));exit;
        }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex->getMessage();}
    }
}
$pageTitle='Thanh toán | Vườn Xanh';require __DIR__.'/includes/header.php';
?>
<main class="container section"><a class="back-link" href="<?=e(base_url('cart.php'))?>">← Quay lại giỏ hàng</a><div class="eyebrow">HOÀN TẤT ĐẶT HÀNG</div><h1 class="page-title">Thông tin giao hàng và thanh toán</h1>
<div class="checkout-layout checkout-cart-layout">
<form method="post" class="form-card"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><h2>Thông tin khách hàng</h2>
<?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?>
<div class="account-checkout-note">Bạn đang đăng nhập bằng tài khoản <b><?=e($customer['phone'])?></b>. Số điện thoại được lấy từ tài khoản để tra cứu đơn hàng.</div>
<label>Họ và tên người nhận *<input required name="customer_name" maxlength="150" autocomplete="name" value="<?=e($_POST['customer_name']??$customer['full_name'])?>"></label>
<label>Số điện thoại<input type="tel" value="<?=e($customer['phone'])?>" readonly></label>
<label>Địa chỉ nhận hàng *<textarea required name="address" rows="3" maxlength="255" autocomplete="street-address"><?=e($_POST['address']??$customer['address'])?></textarea></label>
<?php if($hasRental):?><div class="rental-acceptance"><h3>Điều khoản thuê cây</h3><p>Khách có trách nhiệm bảo quản cây, chậu và phụ kiện. Hao mòn tự nhiên không tính là hư hỏng. Nếu mất hoặc hư hại do lỗi bảo quản/tác động của khách, cửa hàng sẽ ghi nhận bằng hình ảnh và thống nhất chi phí sửa chữa hoặc thay thế theo thiệt hại thực tế.</p><label class="agreement-check"><input type="checkbox" name="rental_agreement" value="1" <?=isset($_POST['rental_agreement'])?'checked':''?>><span>Tôi đã đọc và đồng ý <a href="<?=e(base_url('policies.php#thue-cay'))?>" target="_blank" rel="noopener">chính sách thuê cây</a>.</span></label></div><?php endif;?>
<h2 class="payment-heading">Phương thức thanh toán</h2><div class="payment-options">
<label class="payment-option"><input type="radio" name="payment_method" value="cod" <?=($_POST['payment_method']??'cod')==='cod'?'checked':''?>><span><b>Thanh toán khi nhận hàng (COD)</b><small>Thanh toán cho nhân viên khi nhận cây.</small></span></label>
<label class="payment-option"><input type="radio" name="payment_method" value="qr_transfer" <?=($_POST['payment_method']??'')==='qr_transfer'?'checked':''?>><span><b>Chuyển khoản qua mã QR</b><small>Quét mã QR của cửa hàng và nhập đúng tổng tiền cùng mã đơn sau khi tạo đơn.</small></span></label>
</div>
<div id="paymentQrPreview" class="payment-preview" hidden><b>QR nhận tiền Vườn Xanh</b><img src="<?=e(base_url(STORE_PAYMENT_QR))?>" alt="QR nhận tiền do cửa hàng cung cấp"><small><b>Người nhận:</b> <?=e(STORE_PAYMENT_RECIPIENT)?> · <b>Số tài khoản/điện thoại:</b> <?=e(STORE_PAYMENT_ACCOUNT)?> · <b>Kênh:</b> <?=e(STORE_PAYMENT_CHANNEL)?></small><small>Đây là QR tĩnh. Sau khi tạo đơn, nhập số tiền cần chuyển là <b><?=money($grandTotal)?></b> và nội dung <b>VUONXANH DON [mã đơn]</b>. Giữ lại biên nhận để cửa hàng đối chiếu.</small></div>
<p class="muted">Cửa hàng chỉ xác nhận đã thanh toán sau khi kiểm tra tiền thực nhận. QR trong website là mã tĩnh, chưa tự động xác thực giao dịch.</p>
<button class="btn btn-wide" type="submit">Xác nhận đặt hàng</button>
</form>
<aside class="cart-summary checkout-summary"><h2>Đơn hàng của bạn</h2>
<?php foreach($items as $it):?><div class="checkout-item"><div><b><?=e($it['product']['name'])?></b><small><?=$it['type']==='sale'?'Mua':'Thuê · '.$it['days'].' ngày'?> × <?=$it['quantity']?></small></div><strong><?=money($it['subtotal'])?></strong></div><?php endforeach;?>
<div class="summary-line"><span>Tạm tính tiền hàng</span><b><?=money($subtotal)?></b></div>
<div class="summary-line"><span>Phí vận chuyển</span><b><?=money($shippingFee)?></b></div>
<div class="summary-total"><span>Tổng thanh toán</span><strong><?=money($grandTotal)?></strong></div>
<p class="muted">Phí vận chuyển hiện áp dụng mức cố định <?=money(STORE_SHIPPING_FEE)?>/đơn. Cửa hàng sẽ liên hệ nếu địa chỉ cần thỏa thuận giao nhận riêng.</p>
</aside></div></main>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const preview=document.getElementById('paymentQrPreview');
 const radios=document.querySelectorAll('input[name="payment_method"]');
 function sync(){const selected=document.querySelector('input[name="payment_method"]:checked');preview.hidden=!selected||selected.value!=='qr_transfer';}
 radios.forEach(r=>r.addEventListener('change',sync));sync();
});
</script>
<?php require __DIR__.'/includes/footer.php';?>
