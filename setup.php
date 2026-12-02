<?php
require_once __DIR__.'/config.php';
$error=''; $done=false; $seeded=0; $updated=0;
function has_column(PDO $pdo,string $table,string $column): bool {
    // SHOW COLUMNS không hỗ trợ placeholder (?) trên một số phiên bản MariaDB.
    // INFORMATION_SCHEMA hỗ trợ prepared statement ổn định hơn.
    $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE()
                           AND TABLE_NAME = ?
                           AND COLUMN_NAME = ?");
    $st->execute([$table, $column]);
    return (int)$st->fetchColumn() > 0;
}
function add_column_if_missing(PDO $pdo,string $table,string $column,string $definition): void {
    if (!has_column($pdo,$table,$column)) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
}
try {
    // Ưu tiên kết nối trực tiếp tới database đã được tạo trong hosting/phpMyAdmin.
    // Chỉ tạo database tự động khi chạy local và MySQL báo database chưa tồn tại.
    try {
        $pdo = db();
    } catch (PDOException $connectError) {
        $driverCode = (int)($connectError->errorInfo[1] ?? 0);
        if ($driverCode !== 1049) {
            throw $connectError;
        }
        $serverPdo = db(true);
        $dbNameSafe = str_replace('`', '``', DB_NAME);
        $serverPdo->exec('CREATE DATABASE IF NOT EXISTS `'.$dbNameSafe.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = db();
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(150) NOT NULL,
        phone VARCHAR(30) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        address VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL,
        category VARCHAR(100) NOT NULL DEFAULT 'Cây trong nhà', description TEXT,
        benefits TEXT NULL, care_guide TEXT NULL, image_url VARCHAR(700),
        sale_price DECIMAL(12,2) NOT NULL DEFAULT 0, rent_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        stock INT NOT NULL DEFAULT 0, sale_enabled TINYINT(1) NOT NULL DEFAULT 1,
        rent_enabled TINYINT(1) NOT NULL DEFAULT 1, is_featured TINYINT(1) NOT NULL DEFAULT 0,
        views INT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY, customer_id INT NULL,
        customer_name VARCHAR(150) NOT NULL, phone VARCHAR(30) NOT NULL, address VARCHAR(255) NOT NULL,
        order_type VARCHAR(20) NOT NULL DEFAULT 'sale', items_json LONGTEXT NOT NULL,
        subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
        total DECIMAL(12,2) NOT NULL DEFAULT 0, status VARCHAR(40) NOT NULL DEFAULT 'Chờ xác nhận',
        payment_method VARCHAR(40) NOT NULL DEFAULT 'cod',
        payment_status VARCHAR(60) NOT NULL DEFAULT 'Chưa thanh toán - COD',
        stock_reserved TINYINT(1) NOT NULL DEFAULT 0, rental_agreement TINYINT(1) NOT NULL DEFAULT 0,
        estimated_delivery VARCHAR(160) NULL, customer_message TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    // Database upgrade is additive: existing products and orders are retained.
    foreach ([
        ['products','benefits','TEXT NULL'], ['products','care_guide','TEXT NULL'],
        ['products','is_featured','TINYINT(1) NOT NULL DEFAULT 0'], ['products','views','INT NOT NULL DEFAULT 0'],
        ['products','updated_at','TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        ['orders','customer_id','INT NULL'], ['orders','subtotal','DECIMAL(12,2) NOT NULL DEFAULT 0'],
        ['orders','shipping_fee','DECIMAL(12,2) NOT NULL DEFAULT 0'],
        ['orders','payment_method',"VARCHAR(40) NOT NULL DEFAULT 'cod'"],
        ['orders','payment_status',"VARCHAR(60) NOT NULL DEFAULT 'Chưa thanh toán - COD'"],
        ['orders','stock_reserved','TINYINT(1) NOT NULL DEFAULT 0'],
        ['orders','rental_agreement','TINYINT(1) NOT NULL DEFAULT 0'],
        ['orders','estimated_delivery','VARCHAR(160) NULL'], ['orders','customer_message','TEXT NULL'],
        ['orders','updated_at','TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        ['orders','cancel_reason','TEXT NULL'], ['orders','completed_at','DATETIME NULL'], ['orders','hide_after','DATETIME NULL']
    ] as $col) add_column_if_missing($pdo,$col[0],$col[1],$col[2]);
    $pdo->exec("ALTER TABLE orders MODIFY order_type VARCHAR(20) NOT NULL DEFAULT 'sale'");
    // Don hang cu chua co subtotal: giu nguyen tong tien cu va dat phi van chuyen bang 0.
    $pdo->exec('UPDATE orders SET subtotal=total WHERE subtotal=0 AND total>0 AND shipping_fee=0');
    // Chuan hoa ma thanh toan cu ve hai lua chon hien hanh; chi chuyen cac ma QR/MoMo sang QR.
    $pdo->exec("UPDATE orders SET payment_method='qr_transfer' WHERE payment_method IN ('bank','qr','momo')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_events (
        id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL,
        event_type VARCHAR(40) NOT NULL DEFAULT 'update', message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_order_events_order (order_id),
        CONSTRAINT fk_order_events_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $check=$pdo->prepare('SELECT id FROM admins WHERE username=? LIMIT 1'); $check->execute(['admin']);
    if (!$check->fetch()) { $st=$pdo->prepare('INSERT INTO admins(username,password_hash) VALUES(?,?)'); $st->execute(['admin',password_hash('Admin@123',PASSWORD_DEFAULT)]); }

    $catalog=require __DIR__.'/catalog_seed.php';
    $find=$pdo->prepare('SELECT id FROM products WHERE name=? LIMIT 1');
    $insert=$pdo->prepare('INSERT INTO products(name,category,description,benefits,care_guide,image_url,sale_price,rent_price,stock,sale_enabled,rent_enabled,is_featured) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
    $update=$pdo->prepare("UPDATE products SET category=?,description=IF(description IS NULL OR description='',?,description),benefits=IF(benefits IS NULL OR benefits='',?,benefits),care_guide=IF(care_guide IS NULL OR care_guide='',?,care_guide),image_url=IF(image_url IS NULL OR image_url='',?,image_url),is_featured=GREATEST(is_featured,?) WHERE id=?");
    foreach ($catalog as $item) {
        [$cat,$name,$description,$benefits,$care,$image,$sale,$rent,$stock,$saleEnabled,$rentEnabled,$featured]=$item;
        $find->execute([$name]); $existing=$find->fetch();
        if ($existing) { $update->execute([$cat,$description,$benefits,$care,$image,$featured,$existing['id']]); $updated++; }
        else { $insert->execute([$name,$cat,$description,$benefits,$care,$image,$sale,$rent,$stock,$saleEnabled,$rentEnabled,$featured]); $seeded++; }
    }
    $done=true;
} catch (Throwable $e) { $error=$e->getMessage(); }
$pageTitle='Cài đặt / cập nhật Vườn Xanh'; require __DIR__.'/includes/header.php';
?>
<main class="setup-page"><section class="setup-card"><div class="eyebrow">CÀI ĐẶT CỬA HÀNG</div><h1>🌿 Cập nhật Vườn Xanh</h1>
<?php if($done): ?>
<div class="notice success">Cập nhật cơ sở dữ liệu thành công. Đã bổ sung tài khoản khách hàng và phí vận chuyển; không xóa dữ liệu cũ.</div>
<p><b>Sản phẩm mẫu mới được thêm:</b> <?= (int)$seeded ?> sản phẩm<br><b>Sản phẩm đã được bổ sung mô tả:</b> <?= (int)$updated ?> sản phẩm</p>
<p>Danh mục mẫu gồm 130 sản phẩm thuộc 9 nhóm: cây phong thủy, cây văn phòng, cây trong nhà, cây để bàn, cây nội thất, cây ngoài trời, chậu, phụ kiện, đất và phân bón. Nếu tên sản phẩm đã tồn tại, hệ thống cập nhật mô tả và danh mục, giữ nguyên giá và số lượng kho hiện tại.</p>
<p><b>Tài khoản Admin mặc định chỉ khi chưa tồn tại:</b> admin / Admin@123.</p><p>Khách hàng có thể tự đăng ký bằng họ tên, số điện thoại, mật khẩu và địa chỉ. Mật khẩu được băm trước khi lưu.</p>
<a class="btn" href="index.php">Mở website</a> <a class="btn btn-dark" href="quantri-vuonxanh/">Vào quản trị</a>
<p class="muted">Sau khi cập nhật, đổi mật khẩu quản trị và xóa hoặc đổi tên setup.php.</p>
<?php else: ?><div class="notice error">Không thể cập nhật: <?=e($error)?></div><p>Kiểm tra MySQL trong XAMPP và DB_USER / DB_PASS tại config.php.</p><a href="setup.php">Thử lại</a><?php endif; ?>
</section></main><?php require __DIR__.'/includes/footer.php'; ?>
