<?php
require_once __DIR__.'/config.php';
unset($_SESSION['customer_id'],$_SESSION['customer_name'],$_SESSION['customer_phone'],$_SESSION['customer_address'],$_SESSION['customer_after_login']);
session_regenerate_id(true);
flash('Bạn đã đăng xuất tài khoản khách hàng.');
header('Location: '.base_url('index.php')); exit;
