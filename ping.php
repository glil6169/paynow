<?php
/**
 * Sinyal "tab masih terbuka" untuk login tanpa "Ingatkan saya".
 *   ?m=ping       : tab ini masih hidup
 *   ?m=bye        : tab ditutup
 */
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['ok' => false]);
    exit;
}

$sid  = session_id();
$aksi = $_GET['m'] ?? 'ping';
session_write_close(); // lepas kunci session supaya halaman lain tidak menunggu

try {
    if ($aksi === 'bye') {
        catatSinyalTab($pdo, $sid, 'bye');
        echo json_encode(['ok' => true]);
    } else {
        catatSinyalTab($pdo, $sid, 'ping');
        if (mt_rand(1, 100) === 1) {
            $pdo->prepare("DELETE FROM sesi_tab WHERE last_ping < :t AND bye_at < :t")->execute(['t' => time() - 86400]);
        }
        echo json_encode(['ok' => true]);
    }
} catch (Throwable $e) {
    // Gagal mencatat sinyal tidak boleh mengeluarkan pengguna
    echo json_encode(['ok' => true]);
}
