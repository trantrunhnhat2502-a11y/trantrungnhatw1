<?php
require_once __DIR__.'/config.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: '.base_url('admin.php')); exit; }
verify_csrf();
$allowed = ['Chờ xác nhận','Khách yêu cầu hủy','Đã xác nhận','Đang giao/cho thuê','Hoàn thành','Đã hủy'];
$allowedPay = ['Chưa thanh toán - COD','Chờ thanh toán/xác nhận','Đã thanh toán','Hoàn tiền'];
$id = (int)($_POST['id'] ?? 0);
$status = (string)($_POST['status'] ?? '');
$pay = (string)($_POST['payment_status'] ?? 'Chờ thanh toán/xác nhận');
$eta = trim($_POST['estimated_delivery'] ?? '');
$custom = trim($_POST['customer_message'] ?? '');
$archiveHours = (int)($_POST['archive_after_hours'] ?? 24);
if (!in_array($status, $allowed, true) || !in_array($pay, $allowedPay, true) || !in_array($archiveHours, [12,24,48,72], true)) {
    flash('Thông tin cập nhật không hợp lệ.', 'error'); header('Location: '.base_url('admin.php')); exit;
}
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
    $st->execute([$id]);
    $order = $st->fetch();
    if (!$order) throw new RuntimeException('Không tìm thấy đơn hàng.');
    $reserved = (int)($order['stock_reserved'] ?? 0);
    $lines = json_decode($order['items_json'], true) ?: [];

    // Nếu mở lại đơn đã hủy, giữ kho lại trước khi bỏ trạng thái hủy.
    if (($order['status'] ?? '') === 'Đã hủy' && $status !== 'Đã hủy' && !$reserved) {
        foreach ($lines as $line) {
            $qty = (int)($line['quantity'] ?? 0); $pid = (int)($line['product_id'] ?? 0);
            $lock = $pdo->prepare('SELECT stock FROM products WHERE id=? FOR UPDATE'); $lock->execute([$pid]); $product = $lock->fetch();
            if (!$product || (int)$product['stock'] < $qty) throw new RuntimeException('Không đủ hàng để khôi phục đơn này.');
            $pdo->prepare('UPDATE products SET stock=stock-? WHERE id=?')->execute([$qty,$pid]);
        }
        $reserved = 1;
    }
    // Chỉ hoàn lại kho khi Admin chính thức xác nhận hủy.
    if ($status === 'Đã hủy' && $reserved) {
        foreach ($lines as $line) $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([(int)($line['quantity'] ?? 0),(int)($line['product_id'] ?? 0)]);
        $reserved = 0;
    } elseif ($status === 'Hoàn thành' && $reserved) {
        // Hàng thuê quay lại kho sau khi kết thúc hợp đồng; hàng đã bán không quay kho.
        foreach ($lines as $line) if (($line['type'] ?? '') === 'rent') $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([(int)($line['quantity'] ?? 0),(int)($line['product_id'] ?? 0)]);
        $reserved = 0;
    }

    $effectiveEta = $eta !== '' ? $eta : ($order['estimated_delivery'] ?? '');
    $effectiveMessage = $custom !== '' ? $custom : ($order['customer_message'] ?? '');
    $completedAt = null; $hideAfter = null;
    if ($status === 'Hoàn thành') {
        $completedAt = !empty($order['completed_at']) ? $order['completed_at'] : date('Y-m-d H:i:s');
        $hideAfter = date('Y-m-d H:i:s', strtotime($completedAt . ' +'.$archiveHours.' hours'));
    }
    $up = $pdo->prepare('UPDATE orders SET status=?,payment_status=?,stock_reserved=?,estimated_delivery=?,customer_message=?,completed_at=?,hide_after=? WHERE id=?');
    $up->execute([$status,$pay,$reserved,$effectiveEta,$effectiveMessage,$completedAt,$hideAfter,$id]);
    $event = $pdo->prepare('INSERT INTO order_events(order_id,event_type,message) VALUES(?,?,?)');
    if ($status !== ($order['status'] ?? '')) {
        $message = $status === 'Đã hủy' ? 'Cửa hàng đã xác nhận hủy đơn hàng.' : 'Trạng thái đơn hàng được cập nhật: '.$status.'.';
        $event->execute([$id,'status',$message]);
    }
    if ($pay !== ($order['payment_status'] ?? '')) $event->execute([$id,'payment',$pay === 'Đã thanh toán' ? 'Thanh toán cho đơn hàng đã được cửa hàng xác nhận thành công.' : 'Trạng thái thanh toán: '.$pay.'.']);
    if ($eta !== ($order['estimated_delivery'] ?? '') && $eta !== '') $event->execute([$id,'delivery','Thời gian giao/nhận dự kiến: '.$eta.'.']);
    if ($custom !== '' && $custom !== ($order['customer_message'] ?? '')) $event->execute([$id,'message',$custom]);
    if ($status === 'Hoàn thành') $event->execute([$id,'retention','Đơn hoàn thành sẽ được ẩn khỏi danh sách quản trị sau '.$archiveHours.' giờ; lịch sử vẫn được lưu.']);
    $pdo->commit();
    flash($status === 'Đã hủy' ? 'Đã xác nhận hủy đơn. Đơn được chuyển khỏi danh sách đang xử lý và lưu trong lịch sử.' : 'Đã cập nhật đơn hàng. Khách có thể xem thông báo ở trang Tra cứu đơn.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash($e->getMessage(), 'error');
}
header('Location: '.base_url('admin.php')); exit;
