<?php
require_once __DIR__ . '/includes/auth.php';
forgetRememberToken($pdo);
$_SESSION = [];
session_destroy();
header('Location: ' . BASE_URL . (isset($_GET['otomatis']) ? 'login.php?sesi=berakhir' : 'index.php'));
exit;
