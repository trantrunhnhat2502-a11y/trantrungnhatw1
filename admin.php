<?php
require_once __DIR__.'/config.php';
require_admin();
$pdo = db();
$selectedCategory = trim($_GET['product_category'] ?? '');
$productSearch = trim($_GET['product_q'] ?? '');
$productSql = 'SELECT * FROM products WHERE 1=1';
$productArgs = [];
if ($selectedCategory !== '' && in_array($selectedCategory, PRODUCT_CATEGORIES, true)) {
    $productSql .= ' AND category = ?';
    $productArgs[] = $selectedCategory;
}
if ($productSearch !== '') {
    $productSql .= ' AND (name LIKE ? OR description LIKE ? OR category LIKE ?)';
    $like = '%'.$productSearch.'%';
    array_push($productArgs, $like, $like, $like);
}
$productSql .= ' ORDER BY id DESC';
$productStmt = $pdo->prepare($productSql);
$productStmt->execute($productArgs);
$products = $productStmt->fetchAll();
$categoryCounts = [];
foreach ($pdo->query('SELECT category, COUNT(*) AS total FROM products GROUP BY category')->fetchAll() as $row) $categoryCounts[$row['category']] = (int)$row['total'];
$orders = $pdo->query("SELECT * FROM orders WHERE status <> 'Đã hủy' AND (hide_after IS NULL OR hide_after > NOW()) ORDER BY created_at DESC LIMIT 150")->fetchAll();
$cancelledOrders = $pdo->query("SELECT * FROM orders WHERE status = 'Đã hủy' ORDER BY updated_at DESC, id DESC LIMIT 50")->fetchAll();
$pending = count(array_filter($orders, fn($o) => in_array($o['status'], ['Chờ xác nhận','Khách yêu cầu hủy'], true)));
$unpaid = count(array_filter($orders, fn($o) => ($o['payment_status'] ?? '') !== 'Đã thanh toán'));
$pageTitle = 'Quản trị | Vườn Xanh';
require __DIR__.'/includes/header.php';
?>
<main class="container section admin-main">
  <div class="admin-heading"><div><div class="eyebrow">KHU VỰC QUẢN TRỊ RIÊNG</div><h1>Xin chào, <?=e($_SESSION['admin_username'])?> 👋</h1><p>Quản lý sản phẩm theo danh mục và xử lý đơn hàng khách hàng.</p></div><div class="admin-heading-actions"><a class="btn btn-light" href="<?=e(base_url('change_password.php'))?>">Đổi mật khẩu</a><a class="btn" href="<?=e(base_url('product_form.php'))?>">＋ Thêm sản phẩm</a></div></div>
  <div class="stats"><div class="stat"><span>Tổng sản phẩm</span><strong><?=array_sum($categoryCounts)?></strong></div><div class="stat"><span>Đơn cần xử lý</span><strong><?=$pending?></strong></div><div class="stat"><span>Đơn chưa thanh toán</span><strong><?=$unpaid?></strong></div></div>

  <section class="admin-panel">
    <div class="panel-title"><h2>Quản lý sản phẩm</h2><span><?=count($products)?> sản phẩm đang hiển thị</span></div>
    <div class="admin-category-tabs"><a class="<?=$selectedCategory===''?'active':''?>" href="<?=e(base_url('admin.php'))?>">Tất cả <small><?=array_sum($categoryCounts)?></small></a><?php foreach(PRODUCT_CATEGORIES as $cat):?><a class="<?=$selectedCategory===$cat?'active':''?>" href="<?=e(base_url('admin.php?product_category='.rawurlencode($cat)))?>"><?=e($cat)?> <small><?=($categoryCounts[$cat]??0)?></small></a><?php endforeach;?></div>
    <form class="admin-product-search" method="get"><input type="hidden" name="product_category" value="<?=e($selectedCategory)?>"><input name="product_q" value="<?=e($productSearch)?>" placeholder="Tìm tên sản phẩm, mô tả..."><button class="btn btn-small" type="submit">Tìm kiếm</button><?php if($productSearch!==''):?><a class="btn btn-small btn-light" href="<?=e(base_url('admin.php'.($selectedCategory!==''?'?product_category='.rawurlencode($selectedCategory):'')))?>">Xóa tìm kiếm</a><?php endif;?></form>
    <div class="table-wrap"><table><thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Giá bán</th><th>Giá thuê/ngày</th><th>Tồn kho</th><th>Nổi bật</th><th>Thao tác</th></tr></thead><tbody>
    <?php foreach($products as $p):?><tr><td><div class="table-product"><img src="<?=e($p['image_url']?:base_url('assets/plant-placeholder.svg'))?>" onerror="this.onerror=null;this.src='<?=e(base_url('assets/plant-placeholder.svg'))?>'" alt=""><div><b><?=e($p['name'])?></b></div></div></td><td><?=e($p['category'])?></td><td><?=$p['sale_enabled']?money($p['sale_price']):'—'?></td><td><?=$p['rent_enabled']?money($p['rent_price']):'—'?></td><td><?= (int)$p['stock'] ?></td><td><?=$p['is_featured']?'⭐ Có':'—'?></td><td><div class="table-actions"><a class="btn btn-small btn-light" href="<?=e(base_url('product_form.php?id='.$p['id']))?>">Sửa</a><form method="post" action="<?=e(base_url('delete_product.php'))?>" onsubmit="return confirm('Bạn chắc chắn muốn xóa sản phẩm này?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="btn btn-small btn-danger" type="submit">Xóa</button></form></div></td></tr><?php endforeach;?>
    <?php if(!$products):?><tr><td colspan="7">Không có sản phẩm trong danh mục hoặc từ khóa này.</td></tr><?php endif;?>
    </tbody></table></div>
  </section>

  <section class="admin-panel">
    <div class="panel-title"><h2>Đơn mua và thuê đang xử lý</h2><span><?=$pending?> đơn cần chú ý</span></div>
    <div class="table-wrap"><table><thead><tr><th>Mã đơn / ngày</th><th>Khách hàng</th><th>Sản phẩm</th><th>Tổng tiền</th><th>Thanh toán</th><th>Trạng thái</th><th>Cập nhật / giao hàng</th></tr></thead><tbody>
    <?php foreach($orders as $o):$orderItems=json_decode($o['items_json'],true)?:[];$smsText='Vuon Xanh: Don #'.$o['id'].' - '.$o['status'].'. Thanh toan: '.($o['payment_status']??'').'. Du kien giao: '.($o['estimated_delivery']?:'se thong bao sau').'. '.($o['customer_message']??'');?><tr class="<?=$o['status']==='Khách yêu cầu hủy'?'cancel-request-row':''?>"><td><b>#<?=$o['id']?></b><small><?=e($o['created_at'])?></small></td><td><b><?=e($o['customer_name'])?></b><small><?=e($o['phone'])?></small><small><?=e($o['address'])?></small><?php if(!empty($o['cancel_reason'])):?><small class="cancel-reason">Lý do hủy: <?=e($o['cancel_reason'])?></small><?php endif;?></td><td class="order-items-cell"><?php foreach($orderItems as $oi):?><div><?=e($oi['name']??'Sản phẩm')?> × <?= (int)($oi['quantity']??1) ?><?=($oi['type']??'')==='rent'?' · '.(int)($oi['days']??1).' ngày':''?></div><?php endforeach;?></td><td><b><?=money($o['total'])?></b><small>Tiền hàng: <?=money($o['subtotal']??$o['total'])?></small><small>Vận chuyển: <?=money($o['shipping_fee']??0)?></small><small><?=$o['order_type']==='rent'?'Thuê':($o['order_type']==='mixed'?'Mua + thuê':'Mua')?></small></td><td><?=e(payment_label($o['payment_method']??'cod'))?><small><b><?=e($o['payment_status']??'Chưa thanh toán')?></b></small></td><td><span class="order-status-label"><?=e($o['status'])?></span></td><td><form method="post" action="<?=e(base_url('update_order.php'))?>" class="order-update-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=$o['id']?>"><label>Trạng thái đơn<select name="status"><option <?= $o['status']==='Chờ xác nhận'?'selected':'' ?>>Chờ xác nhận</option><option <?= $o['status']==='Khách yêu cầu hủy'?'selected':'' ?>>Khách yêu cầu hủy</option><option <?= $o['status']==='Đã xác nhận'?'selected':'' ?>>Đã xác nhận</option><option <?= $o['status']==='Đang giao/cho thuê'?'selected':'' ?>>Đang giao/cho thuê</option><option <?= $o['status']==='Hoàn thành'?'selected':'' ?>>Hoàn thành</option><option>Đã hủy</option></select></label><label>Thanh toán<select name="payment_status"><option <?=($o['payment_status']??'')==='Chưa thanh toán - COD'?'selected':''?>>Chưa thanh toán - COD</option><option <?=($o['payment_status']??'')==='Chờ thanh toán/xác nhận'?'selected':''?>>Chờ thanh toán/xác nhận</option><option <?=($o['payment_status']??'')==='Đã thanh toán'?'selected':''?>>Đã thanh toán</option><option <?=($o['payment_status']??'')==='Hoàn tiền'?'selected':''?>>Hoàn tiền</option></select></label><label>Dự kiến giao/nhận<input name="estimated_delivery" value="<?=e($o['estimated_delivery']??'')?>" placeholder="10/11/2026, 14h–17h"></label><label>Thông báo cho khách<input name="customer_message" value="<?=e($o['customer_message']??'')?>" placeholder="Nhân viên sẽ gọi trước khi giao..."></label><label class="archive-setting">Tự ẩn sau khi hoàn thành<select name="archive_after_hours"><option value="12">Sau 12 giờ</option><option value="24" selected>Sau 24 giờ (1 ngày)</option><option value="48">Sau 48 giờ (2 ngày)</option><option value="72">Sau 72 giờ (3 ngày)</option></select></label><button class="btn btn-small" type="submit">Lưu cập nhật</button></form><a class="sms-compose" href="sms:<?=e($o['phone'])?>?body=<?=rawurlencode($smsText)?>">Soạn SMS thủ công ↗</a><a class="tracking-admin-link" target="_blank" href="<?=e(base_url('order_tracking.php?id='.$o['id']))?>">Mở trang tra cứu →</a></td></tr><?php endforeach;?>
    <?php if(!$orders):?><tr><td colspan="7">Không có đơn hàng đang xử lý.</td></tr><?php endif;?>
    </tbody></table></div>
  </section>
  <section class="admin-panel archived-orders-panel"><div class="panel-title"><h2>Đơn đã hủy (lưu trong lịch sử)</h2><span><?=count($cancelledOrders)?> đơn gần nhất</span></div><p class="admin-archive-note">Đơn đã hủy được ẩn khỏi danh sách xử lý để giao diện gọn hơn. Dữ liệu vẫn được giữ trong lịch sử để đối chiếu khi cần.</p><div class="table-wrap"><table><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Ngày tạo</th><th>Tổng tiền</th><th>Thanh toán</th></tr></thead><tbody><?php foreach($cancelledOrders as $co):?><tr><td>#<?=$co['id']?></td><td><?=e($co['customer_name'])?><small><?=e($co['phone'])?></small></td><td><?=e($co['created_at'])?></td><td><?=money($co['total'])?></td><td><?=e($co['payment_status']??'')?></td></tr><?php endforeach;?><?php if(!$cancelledOrders):?><tr><td colspan="5">Chưa có đơn nào bị hủy.</td></tr><?php endif;?></tbody></table></div></section>
  <div class="admin-help-note"><b>Lưu ý quản lý đơn:</b> Khi khách gửi yêu cầu hủy, đơn sẽ hiển thị nổi bật ở danh sách xử lý. Admin xác nhận “Đã hủy” thì đơn chuyển sang lịch sử và hàng được hoàn kho. Khi chọn “Hoàn thành”, đơn mặc định tự ẩn khỏi danh sách sau 24 giờ; có thể đổi thành 12, 48 hoặc 72 giờ. Đơn không bị xóa vĩnh viễn.</div>
</main>
<?php require __DIR__.'/includes/footer.php'; ?>
