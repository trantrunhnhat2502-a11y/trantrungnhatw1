<?php
require_once __DIR__ . '/config.php';
require_customer('customer_orders.php');

$pdo = db();
$customerId = (int)$_SESSION['customer_id'];
$customerStmt = $pdo->prepare('SELECT id, full_name, phone FROM customers WHERE id = ? LIMIT 1');
$customerStmt->execute([$customerId]);
$customer = $customerStmt->fetch();
if (!$customer) {
    unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_phone'], $_SESSION['customer_address']);
    flash('Không tìm thấy tài khoản khách hàng. Vui lòng đăng nhập lại.', 'error');
    header('Location: ' . base_url('customer_login.php'));
    exit;
}

// Chỉ truy vấn đơn gắn với ID tài khoản đang đăng nhập; không dùng số điện thoại/ID trên URL để phân quyền.
$orderStmt = $pdo->prepare('SELECT id, customer_name, order_type, items_json, subtotal, shipping_fee, total,
    status, payment_method, payment_status, estimated_delivery, customer_message, created_at, updated_at
    FROM orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
$orderStmt->execute([$customerId]);
$orders = $orderStmt->fetchAll();

$orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
$eventsByOrder = [];
if ($orderIds) {
    $marks = implode(',', array_fill(0, count($orderIds), '?'));
    $eventStmt = $pdo->prepare("SELECT order_id, event_type, message, created_at FROM order_events WHERE order_id IN ($marks) ORDER BY created_at DESC, id DESC");
    $eventStmt->execute($orderIds);
    foreach ($eventStmt->fetchAll() as $event) {
        $oid = (int)$event['order_id'];
        if (!isset($eventsByOrder[$oid])) $eventsByOrder[$oid] = [];
        // Chỉ hiển thị tối đa 5 cập nhật gần nhất cho mỗi đơn.
        if (count($eventsByOrder[$oid]) < 5) $eventsByOrder[$oid][] = $event;
    }
}

$purchaseCount = 0;
$rentalCount = 0;
foreach ($orders as $order) {
    $lines = json_decode((string)$order['items_json'], true);
    if (!is_array($lines)) continue;
    foreach ($lines as $line) {
        $qty = max(1, (int)($line['quantity'] ?? 1));
        $type = (string)($line['type'] ?? (($order['order_type'] ?? '') === 'rent' ? 'rent' : 'sale'));
        if ($type === 'rent') $rentalCount += $qty;
        else $purchaseCount += $qty;
    }
}

$pageTitle = 'Mặt hàng đã mua/thuê | Vườn Xanh';
require __DIR__ . '/includes/header.php';
?>
<main class="container section customer-orders-page">
    <div class="eyebrow">TÀI KHOẢN CỦA BẠN</div>
    <h1 class="page-title">Mặt hàng đã mua hoặc thuê</h1>
    <p class="customer-orders-intro">Xin chào <b><?= e($customer['full_name']) ?></b>. Đây là danh sách các đơn được đặt khi bạn đăng nhập tài khoản Vườn Xanh.</p>

    <div class="customer-order-stats">
        <div><small>Tổng số đơn</small><strong><?= count($orders) ?></strong></div>
        <div><small>Sản phẩm đã mua</small><strong><?= $purchaseCount ?></strong></div>
        <div><small>Sản phẩm đã thuê</small><strong><?= $rentalCount ?></strong></div>
    </div>

    <?php if (!$orders): ?>
        <section class="customer-orders-empty">
            <div class="empty-icon">🪴</div>
            <h2>Bạn chưa có đơn mua hoặc thuê nào</h2>
            <p>Khi bạn đặt hàng trong lúc đăng nhập, sản phẩm sẽ tự động xuất hiện tại đây để bạn tiện theo dõi.</p>
            <a class="btn" href="<?= e(base_url('index.php')) ?>">Khám phá cây cảnh</a>
        </section>
    <?php else: ?>
        <div class="customer-orders-list">
        <?php foreach ($orders as $order):
            $orderId = (int)$order['id'];
            $lines = json_decode((string)$order['items_json'], true);
            if (!is_array($lines)) $lines = [];
            $status = (string)$order['status'];
            $statusClass = $status === 'Hoàn thành' ? 'is-complete' : (in_array($status, ['Đã hủy', 'Khách yêu cầu hủy'], true) ? 'is-cancelled' : 'is-pending');
        ?>
            <article class="customer-order-card">
                <header class="customer-order-card-head">
                    <div>
                        <span class="eyebrow">MÃ ĐƠN #<?= $orderId ?></span>
                        <h2>Đơn hàng ngày <?= e(date('d/m/Y H:i', strtotime((string)$order['created_at']))) ?></h2>
                    </div>
                    <span class="customer-order-status <?= e($statusClass) ?>"><?= e($status) ?></span>
                </header>

                <div class="customer-order-lines">
                <?php foreach ($lines as $line):
                    $lineType = (string)($line['type'] ?? (($order['order_type'] ?? '') === 'rent' ? 'rent' : 'sale'));
                    $qty = max(1, (int)($line['quantity'] ?? 1));
                    $days = max(1, (int)($line['days'] ?? 1));
                    $lineSubtotal = (float)($line['subtotal'] ?? 0);
                ?>
                    <div class="customer-order-line">
                        <div class="customer-order-product-icon">🌿</div>
                        <div class="customer-order-product-info">
                            <b><?= e($line['name'] ?? 'Sản phẩm') ?></b>
                            <span class="customer-order-type <?= $lineType === 'rent' ? 'type-rent' : 'type-sale' ?>"><?= $lineType === 'rent' ? 'Đã thuê' : 'Đã mua' ?></span>
                            <small>Số lượng: <?= $qty ?><?= $lineType === 'rent' ? ' · Thời gian thuê: ' . $days . ' ngày' : '' ?></small>
                        </div>
                        <strong><?= money($lineSubtotal) ?></strong>
                    </div>
                <?php endforeach; ?>
                <?php if (!$lines): ?><p class="muted">Không đọc được chi tiết sản phẩm của đơn hàng này.</p><?php endif; ?>
                </div>

                <div class="customer-order-summary">
                    <div><span>Tiền hàng</span><b><?= money($order['subtotal'] ?? $order['total']) ?></b></div>
                    <div><span>Phí vận chuyển</span><b><?= money($order['shipping_fee'] ?? 0) ?></b></div>
                    <div class="customer-order-total"><span>Tổng thanh toán</span><strong><?= money($order['total']) ?></strong></div>
                </div>

                <div class="customer-order-meta">
                    <div><small>Phương thức thanh toán</small><b><?= e(payment_label((string)$order['payment_method'])) ?></b></div>
                    <div><small>Trạng thái thanh toán</small><b><?= e($order['payment_status']) ?></b></div>
                    <div><small>Dự kiến giao/nhận</small><b><?= e($order['estimated_delivery'] ?: 'Cửa hàng chưa cập nhật') ?></b></div>
                </div>

                <?php if (!empty($order['customer_message'])): ?>
                    <div class="customer-order-message"><b>Thông báo từ cửa hàng:</b> <?= e($order['customer_message']) ?></div>
                <?php endif; ?>

                <?php if (!empty($eventsByOrder[$orderId])): ?>
                    <details class="customer-order-history">
                        <summary>Xem cập nhật đơn hàng</summary>
                        <ol class="timeline">
                            <?php foreach ($eventsByOrder[$orderId] as $event): ?>
                                <li><b><?= e($event['message']) ?></b><small><?= e(date('d/m/Y H:i', strtotime((string)$event['created_at']))) ?></small></li>
                            <?php endforeach; ?>
                        </ol>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
        <p class="customer-orders-footnote">Trang này hiển thị tối đa 100 đơn gần nhất được liên kết với tài khoản hiện tại. Các đơn tạo trước khi website có chức năng tài khoản có thể chưa được liên kết tự động; bạn vẫn có thể tra cứu bằng mã đơn và số điện thoại tại mục “Tra cứu đơn”.</p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
