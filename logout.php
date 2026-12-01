<?php
require_once __DIR__ . '/includes/auth.php';
forgetRememberToken($pdo);
$_SESSION = [];
session_destroy();
header('Location: ' . BASE_URL . 'index.php');
exit;
