<?php
/**
 * Menyajikan file bukti sakit. File disimpan di folder yang tidak bisa dibuka lewat URL langsung,
 * jadi semua akses harus lewat skrip ini dan hanya untuk admin yang sudah login.
 */
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);
session_write_close(); // lepas kunci session supaya streaming video tidak menahan halaman lain

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT nama_asli, nama_file, mime FROM absensi_lampiran WHERE id = :id");
$stmt->execute(['id' => $id]);
$l = $stmt->fetch();

$dir  = realpath(__DIR__ . '/../assets/uploads/absensi');
$path = $l ? realpath($dir . DIRECTORY_SEPARATOR . basename($l['nama_file'])) : false;
if (!$l || !$dir || !$path || strpos($path, $dir) !== 0 || !is_file($path)) {
    http_response_code(404);
    die('Lampiran tidak ditemukan.');
}

$ukuran = filesize($path);
$mime   = $l['mime'];
$bisaInline = (strpos($mime, 'image/') === 0 || strpos($mime, 'video/') === 0 || $mime === 'application/pdf') && !isset($_GET['unduh']);
$namaAman   = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $l['nama_asli']);
if ($namaAman === '' || $namaAman === null) {
    $namaAman = 'lampiran';
}

// Dukungan Range supaya video bisa di-seek
$awal = 0;
$akhir = $ukuran - 1;
$kode = 200;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') {                       // bytes=-500 -> 500 byte terakhir
        $awal = max(0, $ukuran - (int)$m[2]);
    } else {
        $awal = (int)$m[1];
        if ($m[2] !== '') {
            $akhir = min((int)$m[2], $ukuran - 1);
        }
    }
    if ($awal > $akhir || $awal >= $ukuran) {
        http_response_code(416);
        header("Content-Range: bytes */$ukuran");
        exit;
    }
    $kode = 206;
}

http_response_code($kode);
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: ' . ($bisaInline ? 'inline' : 'attachment') . '; filename="' . $namaAman . '"');
header('Content-Length: ' . ($akhir - $awal + 1));
if ($kode === 206) {
    header("Content-Range: bytes $awal-$akhir/$ukuran");
}

$fh = fopen($path, 'rb');
fseek($fh, $awal);
$sisa = $akhir - $awal + 1;
while ($sisa > 0 && !feof($fh)) {
    $potong = fread($fh, min(8192, $sisa));
    if ($potong === false) break;
    echo $potong;
    $sisa -= strlen($potong);
    flush();
}
fclose($fh);
