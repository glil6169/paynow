<?php
/**
 * Puzzle geser untuk halaman login. Jawaban disimpan di sesi server dan tidak pernah dikirim ke browser.
 *   ?aksi=baru            : buat puzzle baru, balas JSON
 *   ?aksi=img&j=bg|piece  : gambar latar (berlubang) atau keping, hanya untuk puzzle yang sedang aktif
 *   ?aksi=cek (POST JSON) : cek posisi keping. Bila pas, sesi diberi penanda yang dipakai login.php satu kali
 */
require_once __DIR__ . '/includes/auth.php';

const CAPTCHA_LEBAR = 320, CAPTCHA_TINGGI = 160, CAPTCHA_TOLERANSI = 5, CAPTCHA_MAKS_SALAH = 3, CAPTCHA_UMUR_S = 170;

function jawab(array $d, int $kode = 200): void
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d);
    exit;
}

if (!empty($_SESSION['user_id'])) {
    jawab(['ok' => false], 403);
}
$bank = require __DIR__ . '/includes/captcha/bank.php';
$ukuran = json_decode(file_get_contents(__DIR__ . '/includes/captcha/ukuran.json'), true);
$aksi = $_GET['aksi'] ?? '';

if ($aksi === 'baru') {
    $idx = random_int(0, count($bank) - 1);
    if (isset($_SESSION['captcha']['i']) && $idx === $_SESSION['captcha']['i']) {
        $idx = ($idx + 1 + random_int(0, count($bank) - 2)) % count($bank);
    }
    $k = bin2hex(random_bytes(8));
    $_SESSION['captcha'] = ['i' => $idx, 'k' => $k, 't' => time(), 'salah' => 0];
    unset($_SESSION['captcha_ok']);
    session_write_close();
    jawab(['ok' => true, 'k' => $k, 'y' => $bank[$idx]['y'], 'w' => CAPTCHA_LEBAR, 'h' => CAPTCHA_TINGGI,
           'pw' => $ukuran['pw'], 'ph' => $ukuran['ph'], 'umur' => CAPTCHA_UMUR_S]);
}

if ($aksi === 'img') {
    $c = $_SESSION['captcha'] ?? null;
    session_write_close();
    $k = (string)($_GET['k'] ?? '');
    $j = $_GET['j'] ?? '';
    if (!$c || !hash_equals($c['k'], $k) || !in_array($j, ['bg', 'piece'], true)) {
        http_response_code(404);
        exit;
    }
    $berkas = __DIR__ . '/includes/captcha/' . basename($bank[$c['i']][$j]);
    if (!is_file($berkas)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . ($j === 'bg' ? 'image/jpeg' : 'image/png'));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($berkas);
    exit;
}

if ($aksi === 'cek' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Permintaan harus datang dari situs ini sendiri
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        jawab(['ok' => false], 403);
    }
    $c = $_SESSION['captcha'] ?? null;
    $in = json_decode(file_get_contents('php://input'), true);
    if (!$c || !is_array($in) || (time() - $c['t']) > CAPTCHA_UMUR_S) {
        unset($_SESSION['captcha']);
        jawab(['ok' => false, 'baru' => true]);
    }
    $x = $in['x'] ?? null;
    $jejak = $in['jejak'] ?? [];
    $lolos = false;
    if (is_numeric($x) && is_array($jejak) && count($jejak) >= 6 && count($jejak) <= 600) {
        $awal = (float)($jejak[0][0] ?? 0);
        $akhir = (float)($jejak[count($jejak) - 1][0] ?? 0);
        $durasi = $akhir - $awal;
        // Manusia butuh waktu: jejak minimal 0,3 detik, dan puzzle sudah tampil minimal 1 detik
        $lolos = abs((float)$x - $bank[$c['i']]['x']) <= CAPTCHA_TOLERANSI
              && $durasi >= 300 && $durasi <= 120000 && (time() - $c['t']) >= 1;
    }
    if ($lolos) {
        unset($_SESSION['captcha']);
        $_SESSION['captcha_ok'] = time();
        session_write_close();
        jawab(['ok' => true]);
    }
    $_SESSION['captcha']['salah'] = ($c['salah'] ?? 0) + 1;
    $baru = $_SESSION['captcha']['salah'] >= CAPTCHA_MAKS_SALAH;
    if ($baru) {
        unset($_SESSION['captcha']);
    }
    session_write_close();
    jawab(['ok' => false, 'baru' => $baru]);
}

jawab(['ok' => false], 400);
