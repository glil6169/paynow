<?php
/**
 * Fungsi keamanan: kebijakan kata sandi, pembatas percobaan login (cooldown dan lockdown),
 * token CSRF, dan penanda captcha puzzle yang sudah lolos.
 * Dipanggil dari includes/auth.php.
 */

const LOGIN_MAKS_GAGAL    = 5;      // percobaan salah sebelum cooldown
const LOGIN_COOLDOWN_S    = 60;     // lama cooldown
const LOGIN_MAKS_COOLDOWN = 3;      // cooldown ke-3 = akun terkunci (lockdown)
const LOGIN_RESET_S       = 86400;  // hitungan gagal dibersihkan bila 24 jam tanpa percobaan baru
const CAPTCHA_BERLAKU_S   = 180;    // puzzle yang lolos berlaku untuk satu kali login, maksimal 3 menit
const PASSWORD_MIN        = 8;

/** Buat tabel/kolom keamanan bila belum ada (sekali per sesi), supaya database lama tetap jalan. */
function pastikanSkemaKeamanan(PDO $pdo): void
{
    if (($_SESSION['skema_keamanan'] ?? 0) >= 2) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_kunci (
            username VARCHAR(50) NOT NULL PRIMARY KEY,
            gagal INT NOT NULL DEFAULT 0,
            jumlah_cooldown INT NOT NULL DEFAULT 0,
            kunci_sampai INT UNSIGNED NOT NULL DEFAULT 0,
            terkunci TINYINT(1) NOT NULL DEFAULT 0,
            diperbarui INT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB");
        $ada = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'wajib_ganti_sandi'")->fetchColumn();
        if (!$ada) {
            $pdo->exec("ALTER TABLE users ADD COLUMN wajib_ganti_sandi TINYINT(1) NOT NULL DEFAULT 0");
        }
        // Status cuti pada tabel absensi
        $tipe = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absensi' AND COLUMN_NAME = 'status'")->fetchColumn();
        if ($tipe !== '' && stripos($tipe, "'cuti'") === false) {
            $pdo->exec("ALTER TABLE absensi MODIFY status ENUM('hadir','sakit','tidak_masuk','cuti') NOT NULL");
        }
        $_SESSION['skema_keamanan'] = 2;
    } catch (Throwable $e) {
        // Tidak fatal: pemeriksaan diulang pada permintaan berikutnya
    }
}

// ---------------------------------------------------------------- Kata sandi

/** Mengembalikan pesan galat bila kata sandi tidak memenuhi aturan, atau null bila lolos. */
function validasiPassword(string $p): ?string
{
    if (strlen($p) < PASSWORD_MIN) {
        return 'Kata sandi minimal ' . PASSWORD_MIN . ' karakter.';
    }
    $kurang = [];
    if (!preg_match('/[a-z]/', $p))        $kurang[] = 'huruf kecil';
    if (!preg_match('/[A-Z]/', $p))        $kurang[] = 'huruf besar';
    if (!preg_match('/[0-9]/', $p))        $kurang[] = 'angka';
    if (!preg_match('/[^A-Za-z0-9]/', $p)) $kurang[] = 'simbol';
    if ($kurang) {
        return 'Kata sandi harus memuat ' . implode(', ', $kurang) . '.';
    }
    return null;
}

const PASSWORD_ATURAN = 'Minimal 8 karakter, memuat huruf besar, huruf kecil, angka, dan simbol.';

// ---------------------------------------------------------------- CSRF

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrfToken()) . '">';
}

/** True bila token pada POST cocok dengan token sesi. */
function csrfCek(): bool
{
    $t = $_POST['csrf'] ?? '';
    return is_string($t) && $t !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

// ---------------------------------------------------------------- Pembatas login

/** Ambil status kunci untuk satu NIP. status: ok | cooldown | terkunci. */
function kunciLoginStatus(PDO $pdo, string $username): array
{
    $now = time();
    $st = $pdo->prepare("SELECT * FROM login_kunci WHERE username = :u");
    $st->execute(['u' => $username]);
    $r = $st->fetch();
    if (!$r) {
        return ['status' => 'ok', 'sisa' => 0, 'gagal' => 0, 'cooldown' => 0];
    }
    if ((int)$r['terkunci'] === 1) {
        return ['status' => 'terkunci', 'sisa' => 0, 'gagal' => (int)$r['gagal'], 'cooldown' => (int)$r['jumlah_cooldown']];
    }
    if ((int)$r['kunci_sampai'] > $now) {
        return ['status' => 'cooldown', 'sisa' => (int)$r['kunci_sampai'] - $now, 'gagal' => (int)$r['gagal'], 'cooldown' => (int)$r['jumlah_cooldown']];
    }
    if ($now - (int)$r['diperbarui'] > LOGIN_RESET_S) {   // sudah lama tanpa percobaan: mulai dari nol
        $pdo->prepare("DELETE FROM login_kunci WHERE username = :u AND terkunci = 0")->execute(['u' => $username]);
        return ['status' => 'ok', 'sisa' => 0, 'gagal' => 0, 'cooldown' => 0];
    }
    return ['status' => 'ok', 'sisa' => 0, 'gagal' => (int)$r['gagal'], 'cooldown' => (int)$r['jumlah_cooldown']];
}

/** Catat satu percobaan gagal. Mengembalikan status terbaru plus sisa percobaan sebelum cooldown. */
function kunciLoginGagal(PDO $pdo, string $username): array
{
    $now = time();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM login_kunci WHERE username = :u FOR UPDATE");
        $st->execute(['u' => $username]);
        $r = $st->fetch();
        $gagal = $r ? (int)$r['gagal'] : 0;
        $cool  = $r ? (int)$r['jumlah_cooldown'] : 0;
        $gagal++;
        $kunciSampai = 0;
        $terkunci = 0;
        if ($gagal >= LOGIN_MAKS_GAGAL) {
            $gagal = 0;
            $cool++;
            if ($cool >= LOGIN_MAKS_COOLDOWN) {
                $terkunci = 1;
            } else {
                $kunciSampai = $now + LOGIN_COOLDOWN_S;
            }
        }
        $pdo->prepare("INSERT INTO login_kunci (username, gagal, jumlah_cooldown, kunci_sampai, terkunci, diperbarui)
                       VALUES (:u, :g, :c, :k, :t, :n)
                       ON DUPLICATE KEY UPDATE gagal = :g2, jumlah_cooldown = :c2, kunci_sampai = :k2, terkunci = :t2, diperbarui = :n2")
            ->execute(['u' => $username, 'g' => $gagal, 'c' => $cool, 'k' => $kunciSampai, 't' => $terkunci, 'n' => $now,
                       'g2' => $gagal, 'c2' => $cool, 'k2' => $kunciSampai, 't2' => $terkunci, 'n2' => $now]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    if (mt_rand(1, 50) === 1) {   // bersihkan catatan lama yang tidak terkunci
        $pdo->prepare("DELETE FROM login_kunci WHERE terkunci = 0 AND diperbarui < :t")->execute(['t' => $now - LOGIN_RESET_S]);
        // NIP yang tidak pernah ada tidak perlu dikunci selamanya
        $pdo->exec("DELETE FROM login_kunci WHERE terkunci = 1 AND username NOT IN (SELECT username FROM users)");
    }
    if ($terkunci) {
        return ['status' => 'terkunci', 'sisa' => 0, 'tersisa_percobaan' => 0];
    }
    if ($kunciSampai) {
        return ['status' => 'cooldown', 'sisa' => LOGIN_COOLDOWN_S, 'tersisa_percobaan' => 0];
    }
    return ['status' => 'ok', 'sisa' => 0, 'tersisa_percobaan' => LOGIN_MAKS_GAGAL - $gagal];
}

function kunciLoginReset(PDO $pdo, string $username): void
{
    $pdo->prepare("DELETE FROM login_kunci WHERE username = :u")->execute(['u' => $username]);
}

// ---------------------------------------------------------------- Captcha

/** Satu kali pakai: true bila puzzle baru saja diselesaikan. Penanda langsung dihapus. */
function captchaLolos(): bool
{
    $t = (int)($_SESSION['captcha_ok'] ?? 0);
    unset($_SESSION['captcha_ok']);
    return $t > 0 && (time() - $t) <= CAPTCHA_BERLAKU_S;
}
