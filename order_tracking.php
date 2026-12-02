<?php
require_once __DIR__.'/config.php';
$pdo = db();
$order = null; $events = []; $error = ''; $phone = ''; $orderId = trim($_GET['id'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'lookup';
    $orderId = trim($_POST['order_id'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if ($action === 'request_cancel') {
        verify_csrf();
        $reason = trim($_POST['cancel_reason'] ?? '');
        if (!ctype_digit($orderId) || $phone === '') $error = 'Thiếu mã đơn hàng hoặc số điện thoại.';
        else {
            $find = $pdo->prepare('SELECT * FROM orders WHERE id=? AND phone=? LIMIT 1');
            $find->execute([(int)$orderId,$phone]); $found = $find->fetch();
            if (!$found) $error = 'Không tìm thấy đơn hàng phù hợp.';
            elseif (!in_array($found['status'], ['Chờ xác nhận','Đã xác nhận'], true)) $error = 'Đơn này đã được xử lý hoặc đang giao nên không thể gửi yêu cầu hủy trực tuyến.';
            else {
                $reason = $reason !== '' ? $reason : 'Khách hàng không ghi lý do.';
                $up = $pdo->prepare("UPDATE orders SET status='Khách yêu cầu hủy',cancel_reason=? WHERE id=?");
                $up->execute([$reason,(int)$orderId]);
                $ev = $pdo->prepare("INSERT INTO order_events(order_id,event_type,message) VALUES(?,?,?)");
                $ev->execute([(int)$orderId,'cancel_request','Khách hàng đã gửi yêu cầu hủy đơn. Lý do: '.$reason]);
                flash('Đã gửi yêu cầu hủy đơn đến cửa hàng. Vui lòng chờ Admin xác nhận.');
            }
        }
    }
    if (ctype_digit($orderId) && $phone !== '') {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id=? AND phone=? LIMIT 1');
        $st->execute([(int)$orderId,$phone]); $order = $st->fetch();
        if (!$order && $error === '') $error = 'Không tìm thấy đơn hàng phù hợp. Hãy kiểm tra lại mã đơn và số điện thoại.';
    } elseif ($error === '') $error = 'Vui lòng nhập mã đơn và số điện thoại đã đặt hàng.';
}
$pageTitle='Tra cứu đơn hàng | Vườn Xanh';
require __DIR__.'/includes/header.php';
?>
<main class="container section tracking-page"><div class="eyebrow">THEO DÕI ĐƠN HÀNG</div><h1 class="page-title">Tra cứu đơn hàng</h1>
<form class="tracking-form" method="post"><input type="hidden" name="action" value="lookup"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><label>Mã đơn hàng<input name="order_id" value="<?=e($orderId)?>" placeholder="Ví dụ: 125" required></label><label>Số điện thoại đặt hàng<input name="phone" value="<?=e($phone)?>" placeholder="Số điện thoại đã dùng khi đặt" required></label><button class="btn" type="submit">Tra cứu</button></form>
<?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?>
<?php if($order):$lines=json_decode($order['items_json'],true)?:[];$eventsSt=$pdo->prepare('SELECT * FROM order_events WHERE order_id=? ORDER BY created_at ASC,id ASC');$eventsSt->execute([$order['id']]);$events=$eventsSt->fetchAll();?>
<section class="tracking-result"><div class="tracking-heading"><div><div class="eyebrow">ĐƠN #<?=$order['id']?></div><h2><?=e($order['customer_name'])?></h2></div><span class="status-pill"><?=e($order['status'])?></span></div>
<div class="tracking-facts"><div><small>Thanh toán</small><b><?=e($order['payment_status'])?></b></div><div><small>Tiền hàng</small><b><?=money($order['subtotal']??$order['total'])?></b></div><div><small>Phí vận chuyển</small><b><?=money($order['shipping_fee']??0)?></b></div><div><small>Tổng tiền</small><b><?=money($order['total'])?></b></div><div><small>Dự kiến giao/nhận</small><b><?=e($order['estimated_delivery']?:'Cửa hàng chưa cập nhật')?></b></div></div>
<?php if(($order['payment_status']??'')==='Đã thanh toán'):?><div class="notice success">✓ Thanh toán đã được cửa hàng xác nhận thành công.</div><?php elseif(is_qr_payment((string)$order['payment_method'])):?><div class="notice">Đơn đang chờ đối chiếu thanh toán. Không gửi lại tiền nếu bạn đã chuyển; hãy liên hệ cửa hàng kèm mã đơn và biên nhận.</div><?php endif;?>
<?php if($order['status']==='Khách yêu cầu hủy'):?><div class="notice">Đã nhận yêu cầu hủy của bạn. Cửa hàng đang xem xét và sẽ cập nhật kết quả tại đây.</div><?php elseif($order['status']==='Đã hủy'):?><div class="notice error">Đơn hàng đã được cửa hàng xác nhận hủy.</div><?php endif;?>
<h3>Sản phẩm trong đơn</h3><div class="tracking-items"><?php foreach($lines as $line):?><div><span><?=e($line['name']??'Sản phẩm')?> × <?= (int)($line['quantity']??1)?><?=($line['type']??'')==='rent'?' · thuê '.(int)($line['days']??1).' ngày':''?></span><b><?=money($line['subtotal']??0)?></b></div><?php endforeach;?></div>
<?php if(in_array($order['status'],['Chờ xác nhận','Đã xác nhận'],true)):?><form class="cancel-request-form" method="post" onsubmit="return confirm('Bạn chắc chắn muốn gửi yêu cầu hủy đơn này?')"><input type="hidden" name="action" value="request_cancel"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="order_id" value="<?=$order['id']?>"><input type="hidden" name="phone" value="<?=e($phone)?>"><label>Lý do muốn hủy đơn (không bắt buộc)<input name="cancel_reason" maxlength="500" placeholder="Ví dụ: Tôi muốn thay đổi sản phẩm hoặc địa chỉ giao hàng"></label><button class="btn btn-danger" type="submit">Gửi yêu cầu hủy đơn</button><small>Yêu cầu sẽ được gửi đến Admin; đơn chỉ được hủy sau khi cửa hàng xác nhận.</small></form><?php endif;?>
<h3>Cập nhật từ cửa hàng</h3><?php if($events):?><ol class="timeline"><?php foreach($events as $event):?><li><b><?=e($event['message'])?></b><small><?=e($event['created_at'])?></small></li><?php endforeach;?></ol><?php else:?><p class="muted">Chưa có cập nhật mới. Vui lòng kiểm tra lại sau.</p><?php endif;?></section><?php endif;?></main>
<?php require __DIR__.'/includes/footer.php'; ?>
