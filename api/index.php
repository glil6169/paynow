<?php
/**
 * Front controller untuk Vercel (runtime vercel-php).
 * Semua request masuk ke sini, lalu diteruskan ke file PHP aplikasi atau berkas statis di folder assets/.
 */
$root = dirname(__DIR__);
putenv('BASE_URL=/');            // aplikasi berjalan di root domain
$_ENV['BASE_URL'] = '/';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (substr($path, -1) === '/') {
    $path .= 'index.php';
}
if ($path === '' || $path === '/api/index.php') {
    $path = '/index.php';
}

$file = realpath($root . $path);

// Hanya berkas di dalam folder aplikasi. Folder internal tidak boleh dibuka langsung dari browser.
$dilarang = ['/vendor/', '/includes/', '/config/', '/api/', '/.git'];
$relatif  = $file ? str_replace('\\', '/', substr($file, strlen($root))) : '';
$aman = $file && strpos($file, $root . DIRECTORY_SEPARATOR) === 0 && is_file($file);
foreach ($dilarang as $d) {
    if ($aman && strpos($relatif . '/', $d) === 0) { $aman = false; }
}

if (!$aman) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 - Halaman tidak ditemukan.';
    exit;
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

if ($ext === 'php') {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME']     = $relatif;
    $_SERVER['PHP_SELF']        = $relatif;
    $_SERVER['DOCUMENT_ROOT']   = $root;
    // Bersihkan variabel milik router supaya tidak bentrok dengan variabel global di halaman aplikasi
    $__target = $file;
    unset($root, $path, $file, $dilarang, $relatif, $aman, $ext, $mime, $d);
    chdir(dirname($__target));
    require $__target;
    exit;
}

// Berkas statis: hanya dari assets/ dan hanya tipe yang aman. Bukti sakit (uploads/absensi) tetap tertutup.
$mime = [
    'css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml',
    'ico' => 'image/x-icon', 'webp' => 'image/webp', 'gif' => 'image/gif', 'woff2' => 'font/woff2',
];
if (strpos($relatif, '/assets/') === 0 && strpos($relatif, '/assets/uploads/absensi/') !== 0 && isset($mime[$ext])) {
    header('Content-Type: ' . $mime[$ext]);
    header('Cache-Control: public, max-age=3600');
    readfile($file);
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '404 - Halaman tidak ditemukan.';
