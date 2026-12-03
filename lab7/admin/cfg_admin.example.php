<?php
$host = '';
$port = 3306;
$dbname = '';

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
$user = '';
$password = '';

$admin_login = '';
$admin_skrot_hasla = '';

$pdo_admin = new PDO($dsn, $user, $password);

$pdo_admin->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo_admin->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
?>