<?php
// Cổng vào quản trị riêng; không hiển thị liên kết này trên trang khách hàng.
require_once dirname(__DIR__).'/config.php';
if(is_admin()) require dirname(__DIR__).'/admin.php';
else require dirname(__DIR__).'/login.php';
