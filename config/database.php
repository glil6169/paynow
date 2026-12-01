<?php
/**
 * Konfigurasi koneksi database.
 * Sesuaikan DB_USER / DB_PASS jika MySQL Laragon Anda memakainya
 * (default Laragon: user root, password kosong).
 */
/**
 * Nilai di bawah dipakai di Laragon. Di hosting (mis. Vercel) isi Environment Variables
 * DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, dan DB_SSL=1 bila database mewajibkan TLS.
 */
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'payroll_db');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_SSL',  getenv('DB_SSL') === '1');
// Mode demo: akun demo tidak bisa diubah/dihapus lewat Kelola Akun (diaktifkan lewat DEMO_MODE=1)
define('DEMO_MODE', getenv('DEMO_MODE') === '1');

/**
 * BASE_URL = path folder aplikasi ini relatif terhadap domain. Dideteksi OTOMATIS dari lokasi folder
 * aplikasi terhadap document root web server, jadi cocok untuk semua cara akses:
 *   - http://localhost/payroll-app/            -> BASE_URL = /payroll-app/
 *   - http://payroll-app.test/                 -> BASE_URL = /          (virtual host Laragon, folder = document root)
 *   - http://payroll-app.test/payroll-app/     -> BASE_URL = /payroll-app/ (folder bersarang di dalam document root)
 * Bila ingin menetapkan manual, isi BASE_URL_MANUAL di bawah (mis. '/payroll-app/').
 */
define('BASE_URL_MANUAL', getenv('BASE_URL') ?: '');

function detectBaseUrl(): string
{
    if (BASE_URL_MANUAL !== '') return BASE_URL_MANUAL;
    $root = realpath(__DIR__ . '/..');
    $doc  = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($root && $doc) {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $doc  = rtrim(str_replace('\\', '/', $doc), '/');
        if (stripos($root, $doc) === 0) {
            $rel = substr($root, strlen($doc));          // '' bila folder aplikasi = document root
            return ($rel === '' ? '' : '/' . trim($rel, '/')) . '/';
        }
    }
    return '/payroll-app/';                              // cadangan bila document root tidak terbaca
}
define('BASE_URL', detectBaseUrl());

try {
    $opsiPdo = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (DB_SSL) {
        // TLS memakai bundel CA di config/cacert.pem (sudah memuat ISRG Root X1 milik TiDB Cloud)
        $opsiPdo[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . '/cacert.pem';
        $opsiPdo[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $opsiPdo
    );
} catch (PDOException $e) {
    http_response_code(500);
    die("Koneksi database gagal. Pastikan MySQL aktif dan database '" . htmlspecialchars(DB_NAME) . "' sudah diimport." .
        (getenv('VERCEL') ? '' : '<br>Detail: ' . htmlspecialchars($e->getMessage())));
}
