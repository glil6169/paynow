<?php
/** Mengembalikan rekap absensi 1 pegawai di 1 bulan (JSON) untuk form Penggajian. */
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

header('Content-Type: application/json; charset=utf-8');

$pegawaiId = (int)($_GET['pegawai_id'] ?? 0);
$bulan     = (int)($_GET['bulan'] ?? 0);
$tahun     = (int)($_GET['tahun'] ?? 0);

if ($pegawaiId < 1 || $bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) {
    http_response_code(400);
    echo json_encode(['error' => 'Parameter tidak valid']);
    exit;
}

echo json_encode(ringkasanAbsensi($pdo, $pegawaiId, $bulan, $tahun));
