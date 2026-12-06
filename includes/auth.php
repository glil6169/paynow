<?php
// Zona waktu aplikasi (WIB). Penting untuk absensi: "hari ini" harus mengikuti tanggal di Indonesia.
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/db_session.php';
if (session_status() === PHP_SESSION_NONE) {
    if (getenv('VERCEL') || getenv('SESSION_DB') === '1') {
        // Serverless: tiap request bisa jalan di mesin berbeda, jadi session disimpan di database
        session_set_save_handler(new DbSessionHandler($pdo), true);
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) || getenv('VERCEL')]);
    }
    session_start();
}
require_once __DIR__ . '/keamanan.php';
pastikanSkemaKeamanan($pdo);

const REMEMBER_COOKIE   = 'remember_token';
const REMEMBER_WINDOW_S = 365 * 86400; // "Ingatkan saya": tetap login sampai pengguna menekan Keluar (batas aman 1 tahun, diperpanjang tiap dipakai)
const SESI_TAB_TENGGANG_S = 60;        // tanpa "Ingatkan saya": tab terakhir ditutup, sesi dianggap berakhir

/** Opsi cookie yang sama untuk set dan hapus token "ingat saya" */
function opsiCookieIngat(int $kedaluwarsa): array
{
    return [
        'expires'  => $kedaluwarsa,
        'path'     => BASE_URL,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) || (bool)getenv('VERCEL'),
    ];
}

/**
 * Jika belum ada session tapi ada cookie "ingat saya" yang masih berlaku,
 * login-kan otomatis dan perpanjang masa berlakunya. Token baru dihapus saat pengguna menekan Keluar.
 */
if (empty($_SESSION['user_id']) && !empty($_COOKIE[REMEMBER_COOKIE])) {
    $tokenHash = hash('sha256', $_COOKIE[REMEMBER_COOKIE]);
    $stmt = $pdo->prepare(
        "SELECT rt.id, rt.expires_at, u.id AS user_id, u.username, u.nama_lengkap, u.role, u.pegawai_id, p.status AS status_pegawai
         FROM remember_tokens rt JOIN users u ON u.id = rt.user_id
         LEFT JOIN pegawai p ON p.id = u.pegawai_id
         WHERE rt.token = :t LIMIT 1"
    );
    $stmt->execute(['t' => $tokenHash]);
    $rt = $stmt->fetch();

    if ($rt && strtotime($rt['expires_at']) > time() && ($rt['role'] !== 'user' || $rt['status_pegawai'] === 'aktif')) {
        // Token masih berlaku -> login otomatis & geser jam kedaluwarsa
        session_regenerate_id(true);
        $_SESSION['user_id']      = $rt['user_id'];
        $_SESSION['username']     = $rt['username'];
        $_SESSION['nama_lengkap'] = $rt['nama_lengkap'];
        $_SESSION['role']         = $rt['role'];
        $_SESSION['pegawai_id']   = $rt['pegawai_id'];
        $_SESSION['mode_sesi']    = 'ingat';

        $newExpiry = date('Y-m-d H:i:s', time() + REMEMBER_WINDOW_S);
        $pdo->prepare("UPDATE remember_tokens SET expires_at = :e WHERE id = :id")
            ->execute(['e' => $newExpiry, 'id' => $rt['id']]);

        setcookie(REMEMBER_COOKIE, $_COOKIE[REMEMBER_COOKIE], opsiCookieIngat(time() + REMEMBER_WINDOW_S));
    } else {
        // Token sudah kedaluwarsa (atau tidak valid) -> bersihkan
        if ($rt) {
            $pdo->prepare("DELETE FROM remember_tokens WHERE id = :id")->execute(['id' => $rt['id']]);
        }
        setcookie(REMEMBER_COOKIE, '', opsiCookieIngat(time() - 3600));
    }
}

/** Buat token "ingat saya" baru untuk user yang baru login, simpan ke DB & cookie */
function createRememberToken(PDO $pdo, int $userId): void
{
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO remember_tokens (user_id, token, expires_at) VALUES (:u, :t, :e)")
        ->execute([
            'u' => $userId,
            't' => hash('sha256', $token),
            'e' => date('Y-m-d H:i:s', time() + REMEMBER_WINDOW_S),
        ]);
    setcookie(REMEMBER_COOKIE, $token, opsiCookieIngat(time() + REMEMBER_WINDOW_S));
}

/** Hapus token "ingat saya" milik device ini (dipanggil saat logout) */
function forgetRememberToken(PDO $pdo): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        $pdo->prepare("DELETE FROM remember_tokens WHERE token = :t")
            ->execute(['t' => hash('sha256', $_COOKIE[REMEMBER_COOKIE])]);
        setcookie(REMEMBER_COOKIE, '', opsiCookieIngat(time() - 3600));
    }
}

/** Toleransi setelah sebuah tab menutup dirinya: muat ulang (F5) 4 detik, perpindahan lain (Back/Forward) 2 detik */
const SESI_BYE_MUAT_ULANG_S = 4;
const SESI_BYE_LAIN_S       = 2;

function pastikanTabelSesiTab(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS sesi_tab (
        sid VARCHAR(128) NOT NULL PRIMARY KEY,
        last_ping INT UNSIGNED NOT NULL,
        bye_at INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB");
}

/**
 * Catat sinyal tab untuk sesi ini.
 *  'ping' : ada tab yang masih terbuka.
 *  'bye'  : sebuah tab ditutup. Sinyal hidup dihapus; tab lain yang masih terbuka memulihkannya
 *           pada ping berikutnya (maksimal 10 detik).
 */
function catatSinyalTab(PDO $pdo, string $sid, string $aksi = 'ping'): void
{
    pastikanTabelSesiTab($pdo);
    $now = time();
    $pdo->prepare("REPLACE INTO sesi_tab (sid, last_ping, bye_at) VALUES (:s, :p, :b)")
        ->execute(['s' => $sid, 'p' => $aksi === 'bye' ? 0 : $now, 'b' => $aksi === 'bye' ? $now : 0]);
}

/**
 * Apakah sesi tanpa "Ingatkan saya" masih punya tab yang hidup? Ya bila ada tab yang mengirim sinyal dalam
 * SESI_TAB_TENGGANG_S detik terakhir, atau sebuah tab baru saja menutup dirinya (toleransi $toleransiBye detik,
 * untuk muat ulang dan tombol Back).
 */
function sesiTabMasihHidup(PDO $pdo, string $sid, int $toleransiBye): bool
{
    try {
        $st = $pdo->prepare("SELECT last_ping, bye_at FROM sesi_tab WHERE sid = :s");
        $st->execute(['s' => $sid]);
    } catch (PDOException $e) {
        pastikanTabelSesiTab($pdo); // tabel belum ada (instalasi lama)
        return true;
    }
    $row = $st->fetch();
    if (!$row) return true; // belum ada catatan: sesi baru saja dibuat
    $now = time();
    return (int)$row['last_ping'] > $now - SESI_TAB_TENGGANG_S
        || (int)$row['bye_at'] > $now - $toleransiBye;
}

/**
 * Dipanggil di awal setiap halaman. Untuk login TANPA "Ingatkan saya", pengguna dikeluarkan bila tidak ada tab
 * yang hidup, misalnya tab yang baru dibuka atau dipulihkan lewat Ctrl+Shift+T setelah tab terakhir ditutup.
 * Keputusan dibuat di server, jadi data di browser (termasuk sessionStorage yang ikut dipulihkan Chrome) tidak berpengaruh.
 */
function cekSesiTab(PDO $pdo): void
{
    if (($_SESSION['mode_sesi'] ?? 'ingat') !== 'tab') {
        return;
    }
    $header = strtolower(($_SERVER['HTTP_CACHE_CONTROL'] ?? '') . ' ' . ($_SERVER['HTTP_PRAGMA'] ?? ''));
    $muatUlang = strpos($header, 'max-age=0') !== false || strpos($header, 'no-cache') !== false;
    try {
        $hidup = sesiTabMasihHidup($pdo, session_id(), $muatUlang ? SESI_BYE_MUAT_ULANG_S : SESI_BYE_LAIN_S);
    } catch (Throwable $e) {
        $hidup = true; // gagal mencatat tidak boleh mengeluarkan pengguna
    }
    if (!$hidup) {
        header('Location: ' . BASE_URL . 'logout.php?otomatis=1');
        exit;
    }
}

/**
 * Script penjaga sesi untuk login TANPA "Ingatkan saya": tiap tab mengirim sinyal ke ping.php selama
 * terbuka dan mengirim "bye" saat ditutup. Pengecekannya sendiri ada di cekSesiTab() (server).
 * Untuk login dengan "Ingatkan saya" fungsi ini tidak mengeluarkan apa pun.
 */
function tabGuardScript(): string
{
    if (($_SESSION['mode_sesi'] ?? 'ingat') !== 'tab') {
        return '';
    }
    $ping = BASE_URL . 'ping.php';
    return <<<HTML
<script>
(function () {
  var PING = '{$ping}', pindah = false;
  function ping() { fetch(PING + '?m=ping', { credentials: 'same-origin', cache: 'no-store' }).catch(function () {}); }
  ping();
  setInterval(ping, 10000);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') ping(); });

  // Klik atau form di dalam aplikasi berarti pindah halaman, bukan menutup tab
  function tandaiPindah() { pindah = true; setTimeout(function () { pindah = false; }, 2500); }
  document.addEventListener('click', function (e) {
    if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (a && a.target !== '_blank' && a.getAttribute('href').charAt(0) !== '#') tandaiPindah();
  }, true);
  document.addEventListener('submit', tandaiPindah, true);
  window.addEventListener('pageshow', function () { pindah = false; });
  window.addEventListener('pagehide', function (e) {
    // persisted = halaman disimpan untuk tombol Back, bukan ditutup
    if (!pindah && !e.persisted && navigator.sendBeacon) navigator.sendBeacon(PING + '?m=bye');
  });
})();
</script>
HTML;
}

/** Pastikan user sudah login, jika belum lempar ke halaman login */
function requireLogin(): void
{
    global $pdo;
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
    cekSesiTab($pdo);
    // Kata sandi awal (tanggal masuk) atau yang diatur orang lain harus diganti dulu sebelum memakai aplikasi
    if (!empty($_SESSION['wajib_ganti']) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'ganti_sandi.php') {
        header('Location: ' . BASE_URL . 'ganti_sandi.php');
        exit;
    }
}

/**
 * Batasi akses halaman hanya untuk role tertentu.
 * Contoh: requireRole(['admin']) atau requireRole(['admin','super_admin'])
 */
function requireRole(array $roles): void
{
    requireLogin();
    if (!in_array($_SESSION['role'], $roles, true)) {
        header('Location: ' . BASE_URL . '403.php');
        exit;
    }
}

/** Halaman utama sesuai peran: pegawai ke Employee Space's, admin & super admin ke PayNow */
function homeUrl(): string
{
    return BASE_URL . (($_SESSION['role'] ?? '') === 'user' ? 'employee/index.php' : 'dashboard.php');
}

/** Khusus halaman pegawai: harus login sebagai user dan akunnya terhubung ke data pegawai. Mengembalikan id pegawai. */
function requirePegawai(): int
{
    requireRole(['user']);
    $id = (int)($_SESSION['pegawai_id'] ?? 0);
    if ($id < 1) {
        http_response_code(403);
        die('Akun Anda belum terhubung ke data pegawai. Hubungi super admin.');
    }
    return $id;
}

function currentUser(): array
{
    return [
        'id'       => $_SESSION['user_id'] ?? null,
        'nama'     => $_SESSION['nama_lengkap'] ?? '',
        'role'     => $_SESSION['role'] ?? '',
        'username' => $_SESSION['username'] ?? '',
        'pegawai_id' => $_SESSION['pegawai_id'] ?? null,
    ];
}

function isSuperAdmin(): bool
{
    return ($_SESSION['role'] ?? '') === 'super_admin';
}

/** Catat aktivitas tambah/edit/hapus/import ke tabel log_aktivitas (dilihat super admin) */
function logActivity(PDO $pdo, string $aksi, string $modul, string $keterangan = ''): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO log_aktivitas (user_id, nama_user, aksi, modul, keterangan)
         VALUES (:user_id, :nama_user, :aksi, :modul, :keterangan)"
    );
    $stmt->execute([
        'user_id'     => $_SESSION['user_id'] ?? null,
        'nama_user'   => $_SESSION['nama_lengkap'] ?? 'system',
        'aksi'        => $aksi,
        'modul'       => $modul,
        'keterangan'  => $keterangan,
    ]);
}

function formatRupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

/**
 * Bikin NIP otomatis dengan format: tahun masuk + 3 digit terakhir NIK + "505"
 * Contoh: masuk tahun 2026, NIK berakhiran ...004 -> NIP "2026004505"
 */
function generateNip(string $tanggalMasuk, string $nik): string
{
    $tahun    = date('Y', strtotime($tanggalMasuk));
    $nikAngka = preg_replace('/\D/', '', $nik);
    $tiga     = str_pad(substr($nikAngka, -3), 3, '0', STR_PAD_LEFT);
    return $tahun . $tiga . '505';
}

/* =============================================================
 * ATURAN PENGGAJIAN, REKENING & ABSENSI
 * Semua angka tarif ada di sini supaya cukup diubah di satu tempat.
 * ============================================================= */
const TARIF_PAJAK        = 0.10;   // Potongan pajak: 10% dari gaji pokok
const TARIF_BPJS         = 0.027;  // Potongan BPJS : 2,7% dari gaji pokok
const HARI_KERJA_BULANAN = 26;     // Pembagi untuk potongan per hari tidak masuk
const JAM_KERJA_HARIAN   = 8;      // Pembagi untuk potongan per jam telat
const ABSEN_BUKA_MENIT   = 5 * 60;   // Pegawai bisa absen mulai 05.00
const ABSEN_TUTUP_MENIT  = 20 * 60;  // ... sampai 20.00
const ABSEN_PULANG_BUKA_MENIT = 17 * 60; // Absen pulang baru bisa mulai 17.00 (setelah absen masuk), sampai 20.00
const JAM_MASUK_STANDAR_MENIT  = 7 * 60 + 30; // Masuk standar 07.30 (setelahnya = telat, sebelumnya = lembur)
const JAM_PULANG_STANDAR_MENIT = 17 * 60;     // Pulang standar 17.00 (sesudahnya = lembur)
const FAKTOR_LEMBUR      = 1.5;      // Upah lembur per jam = upah per jam x 1,5
const TARIF_TUNJ_MAKAN     = 0.20; // Tunjangan makan: 20% gaji pokok
const TARIF_TUNJ_TRANSPORT = 0.15; // Tunjangan transport: 15% gaji pokok

function hitungPajak($gajiPokok): float
{
    return round((float)$gajiPokok * TARIF_PAJAK);
}

function hitungBpjs($gajiPokok): float
{
    return round((float)$gajiPokok * TARIF_BPJS);
}

/** Potongan tidak masuk = (gaji pokok / 26) x jumlah hari tidak masuk. Sakit tidak dipotong. */
function hitungPotonganTidakMasuk($gajiPokok, int $hari): float
{
    return round(((float)$gajiPokok / HARI_KERJA_BULANAN) * max(0, $hari));
}

/** Ambil angka saja dari input rekening (buang spasi, strip, dll) */
function bersihkanRekening(string $no): string
{
    return preg_replace('/\D/', '', $no);
}

/** Validasi rekening SeaBank: angka saja, diawali 90, panjang 10-15 digit. Return pesan error atau null jika valid. */
function validasiRekeningSeabank(string $no): ?string
{
    if ($no === '') {
        return 'No. rekening SeaBank wajib diisi.';
    }
    if (!preg_match('/^90\d{8,13}$/', $no)) {
        return 'No. rekening harus rekening SeaBank: hanya angka, diawali 90, panjang 10-15 digit.';
    }
    return null;
}

/** 901234567890 -> "9012 3456 7890" (hanya untuk tampilan) */
function formatRekening(?string $no): string
{
    $no = (string)$no;
    return $no === '' ? '-' : trim(chunk_split($no, 4, ' '));
}

/** "07:45" atau "07:45:12" -> menit sejak 00.00 (null jika kosong/tidak valid) */
function menitDariWaktu(?string $waktu): ?int
{
    if ($waktu === null || $waktu === '' || !preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $waktu, $m)) {
        return null;
    }
    $jam = (int)$m[1];
    $mnt = (int)$m[2];
    return ($jam > 23 || $mnt > 59) ? null : $jam * 60 + $mnt;
}

/** Telat = menit setelah jam masuk standar (07.30). Tidak ada batas. */
function hitungTelatMenit(?string $jamMasuk): int
{
    $m = menitDariWaktu($jamMasuk);
    return $m === null ? 0 : max(0, $m - JAM_MASUK_STANDAR_MENIT);
}

/** Lembur = menit sebelum 07.30 (datang lebih awal) + menit sesudah 17.00 (pulang lebih lambat) */
function hitungLemburMenit(?string $jamMasuk, ?string $jamPulang): int
{
    $masuk  = menitDariWaktu($jamMasuk);
    $pulang = menitDariWaktu($jamPulang);
    $total = 0;
    if ($masuk !== null)  $total += max(0, JAM_MASUK_STANDAR_MENIT - $masuk);
    if ($pulang !== null) $total += max(0, $pulang - JAM_PULANG_STANDAR_MENIT);
    return $total;
}

/** 150 -> "2:30" (jam:menit) */
function formatJamMenit(int $menit): string
{
    $menit = max(0, $menit);
    return sprintf('%d:%02d', intdiv($menit, 60), $menit % 60);
}

/** "2:30" atau "02:30" -> 150 menit (null jika format salah). Jam boleh lebih dari 23. */
function parseJamMenit(string $teks): ?int
{
    if (!preg_match('/^(\d{1,3}):([0-5]\d)$/', trim($teks), $m)) {
        return null;
    }
    return (int)$m[1] * 60 + (int)$m[2];
}

/** TIME dari database -> "07:45" untuk tampilan ("-" jika kosong) */
function formatWaktu(?string $waktu): string
{
    $m = menitDariWaktu($waktu);
    return $m === null ? '-' : sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

/** Apakah sekarang (WIB) dalam jam absen pulang, 17.00-20.00? */
function dalamJamPulang(): bool
{
    $m = (int)date('G') * 60 + (int)date('i');
    return $m >= ABSEN_PULANG_BUKA_MENIT && $m <= ABSEN_TUTUP_MENIT;
}

/** Apakah sekarang (WIB) dalam jam absen pegawai, 05.00-20.00? */
function dalamJamAbsen(): bool
{
    $m = (int)date('G') * 60 + (int)date('i');
    return $m >= ABSEN_BUKA_MENIT && $m <= ABSEN_TUTUP_MENIT;
}

/** Upah per menit = gaji pokok / 26 hari / 8 jam / 60 */
function upahPerMenit($gajiPokok): float
{
    return (float)$gajiPokok / HARI_KERJA_BULANAN / JAM_KERJA_HARIAN / 60;
}

/** Potongan telat = upah per menit x menit telat */
function hitungPotonganTelat($gajiPokok, int $menit): float
{
    return round(upahPerMenit($gajiPokok) * max(0, $menit));
}

/** Tambahan lembur = upah per menit x menit lembur x 1,5 */
function hitungTambahanLembur($gajiPokok, int $menit): float
{
    return round(upahPerMenit($gajiPokok) * max(0, $menit) * FAKTOR_LEMBUR);
}

function ringkasanKosong(): array
{
    return ['hadir' => 0, 'sakit' => 0, 'tidak_masuk' => 0, 'cuti' => 0, 'telat_menit' => 0, 'lembur_menit' => 0];
}

/**
 * Tanggal cuti pegawai pada bulan dari $tanggal (Y-m-d), atau null bila belum ada.
 * $kecuali = tanggal yang sedang diedit, tidak dihitung.
 */
function cutiBulanIni(PDO $pdo, int $pegawaiId, string $tanggal, ?string $kecuali = null): ?string
{
    $awal  = substr($tanggal, 0, 7) . '-01';
    $akhir = date('Y-m-d', strtotime($awal . ' +1 month'));
    $stmt = $pdo->prepare("SELECT tanggal FROM absensi WHERE pegawai_id = :p AND status = 'cuti' AND tanggal >= :a AND tanggal < :b ORDER BY tanggal LIMIT 5");
    $stmt->execute(['p' => $pegawaiId, 'a' => $awal, 'b' => $akhir]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if ($t !== $kecuali) return $t;
    }
    return null;
}

/** Rekap absensi 1 pegawai dalam 1 bulan: hari hadir/sakit/tidak_masuk + total menit telat & lembur */
function ringkasanAbsensi(PDO $pdo, int $pegawaiId, int $bulan, int $tahun): array
{
    $awal  = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-d', strtotime($awal . ' +1 month'));
    $stmt = $pdo->prepare("SELECT status, COUNT(*) c, COALESCE(SUM(telat_menit),0) t, COALESCE(SUM(lembur_menit),0) l
        FROM absensi WHERE pegawai_id = :p AND tanggal >= :a AND tanggal < :b GROUP BY status");
    $stmt->execute(['p' => $pegawaiId, 'a' => $awal, 'b' => $akhir]);
    $hasil = ringkasanKosong();
    foreach ($stmt->fetchAll() as $r) {
        $hasil[$r['status']] = (int)$r['c'];
        $hasil['telat_menit']  += (int)$r['t'];
        $hasil['lembur_menit'] += (int)$r['l'];
    }
    return $hasil;
}

/** Rekap absensi semua pegawai dalam 1 bulan: [pegawai_id => ringkasan] */
function ringkasanAbsensiPeriode(PDO $pdo, int $bulan, int $tahun): array
{
    $awal  = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-d', strtotime($awal . ' +1 month'));
    $hasil = [];
    $stmt = $pdo->prepare("SELECT pegawai_id, status, COUNT(*) c, COALESCE(SUM(telat_menit),0) t, COALESCE(SUM(lembur_menit),0) l
        FROM absensi WHERE tanggal >= :a AND tanggal < :b GROUP BY pegawai_id, status");
    $stmt->execute(['a' => $awal, 'b' => $akhir]);
    foreach ($stmt->fetchAll() as $r) {
        $hasil[$r['pegawai_id']] ??= ringkasanKosong();
        $hasil[$r['pegawai_id']][$r['status']] = (int)$r['c'];
        $hasil[$r['pegawai_id']]['telat_menit']  += (int)$r['t'];
        $hasil[$r['pegawai_id']]['lembur_menit'] += (int)$r['l'];
    }
    return $hasil;
}
