<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . homeUrl());
    exit;
}

$error = '';
$sisaCooldown = 0;   // detik, untuk hitung mundur di halaman

// Tombol "Masuk sebagai ..." di landing page mengisi form otomatis (akun demo tampil publik di landing page)
$demoAkun = [
    'pegawai' => ['2025004505', 'Pegawai@2026'],
    'admin'   => ['2021000001', 'Admin@2026'],
];
$isiUsername = $_POST['username'] ?? '';
$isiPassword = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($demoAkun[$_GET['demo'] ?? ''])) {
    [$isiUsername, $isiPassword] = $demoAkun[$_GET['demo']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'NIP dan kata sandi wajib diisi.';
    } elseif (!preg_match('/^[0-9]{4,20}$/', $username)) {
        $error = 'NIP hanya boleh berisi angka.';
    } elseif (!captchaLolos()) {
        // Puzzle wajib diselesaikan untuk setiap percobaan. Ini tidak dihitung sebagai percobaan gagal.
        $error = 'Selesaikan puzzle verifikasi dulu, lalu tekan Masuk.';
    } else {
        $kunci = kunciLoginStatus($pdo, $username);
        if ($kunci['status'] === 'terkunci') {
            $error = 'Akun ini terkunci karena terlalu banyak percobaan gagal. Hubungi super admin untuk membukanya.';
        } elseif ($kunci['status'] === 'cooldown') {
            $sisaCooldown = $kunci['sisa'];
            $error = 'Terlalu banyak percobaan. Coba lagi dalam ' . $sisaCooldown . ' detik.';
        } else {
            $stmt = $pdo->prepare("SELECT u.*, p.status AS status_pegawai
                FROM users u LEFT JOIN pegawai p ON p.id = u.pegawai_id
                WHERE u.username = :u LIMIT 1");
            $stmt->execute(['u' => $username]);
            $user = $stmt->fetch();

            // Verifikasi tetap dijalankan untuk NIP yang tidak ada, supaya waktu respons tidak membocorkan NIP yang valid
            $hashPembanding = $user['password'] ?? '$2y$10$0.fUNhaSjZlCcAnrStigv.PPQR9qBpW9tAFcmIc0N4xrHF3YWAqXe';
            $cocok = password_verify($password, $hashPembanding) && $user;

            if ($cocok) {
                if ($user['role'] === 'user' && $user['status_pegawai'] !== 'aktif') {
                    $error = 'Akun pegawai ini tidak aktif. Hubungi super admin.';
                } else {
                    kunciLoginReset($pdo, $username);
                    session_regenerate_id(true);
                    $_SESSION['user_id']      = $user['id'];
                    $_SESSION['username']     = $user['username'];
                    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                    $_SESSION['role']         = $user['role'];
                    $_SESSION['pegawai_id']   = $user['pegawai_id'];
                    $_SESSION['wajib_ganti']  = (int)($user['wajib_ganti_sandi'] ?? 0);

                    forgetRememberToken($pdo); // buang token lama di perangkat ini agar pilihan sekarang yang berlaku
                    if (!empty($_POST['ingat_saya'])) {
                        // Tetap login (juga setelah tab atau browser ditutup) sampai pengguna menekan Keluar
                        createRememberToken($pdo, $user['id']);
                        $_SESSION['mode_sesi'] = 'ingat';
                    } else {
                        // Keluar otomatis saat tab ditutup
                        $_SESSION['mode_sesi'] = 'tab';
                        try { catatSinyalTab($pdo, session_id(), time()); } catch (Throwable $e) { /* tidak fatal */ }
                    }

                    logActivity($pdo, 'login', 'auth', 'Login ke sistem');

                    header('Location: ' . ($_SESSION['wajib_ganti'] ? BASE_URL . 'ganti_sandi.php' : homeUrl()));
                    exit;
                }
            } else {
                $hasil = kunciLoginGagal($pdo, $username);
                if ($hasil['status'] === 'terkunci') {
                    $error = 'Akun ini terkunci karena terlalu banyak percobaan gagal. Hubungi super admin untuk membukanya.';
                } elseif ($hasil['status'] === 'cooldown') {
                    $sisaCooldown = $hasil['sisa'];
                    $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . $sisaCooldown . ' detik.';
                } else {
                    $error = 'NIP atau kata sandi salah. Sisa percobaan sebelum jeda: ' . $hasil['tersisa_percobaan'] . '.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>assets/img/paynow-favicon.png">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>assets/img/paynow-apple-touch.png">
<meta name="theme-color" content="#6d2fe0">
<title>Masuk - PayNow</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-wrapper">
    <div class="login-card">
      <div class="login-brand">
        <a class="login-logos" href="index.php" title="Kembali ke beranda" aria-label="Kembali ke beranda">
          <img src="<?= BASE_URL ?>assets/img/paynow-192.png" width="64" height="64" alt="Logo PayNow">
        </a>
        <h1 class="login-judul">PayNow</h1>
        <p class="login-sub">Masuk dengan NIP Anda</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2" role="alert" id="pesanGalat"><?= htmlspecialchars($error) ?></div>
      <?php elseif (($_GET['sesi'] ?? '') === 'berakhir'): ?>
        <div class="alert alert-info py-2" role="status">Anda keluar otomatis karena tab ditutup. Masuk lagi, atau centang "Ingatkan saya" agar tetap masuk.</div>
      <?php endif; ?>

      <form method="post" autocomplete="off" id="formLogin" data-cooldown="<?= (int)$sisaCooldown ?>">
        <div class="mb-3">
          <label class="form-label" for="username">NIP</label>
          <input type="text" id="username" name="username" class="form-control" required autofocus
                 inputmode="numeric" pattern="[0-9]{4,20}" maxlength="20" autocomplete="off"
                 title="NIP terdiri dari angka" oninput="this.value=this.value.replace(/\D/g,'')"
                 value="<?= htmlspecialchars($isiUsername) ?>">
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-baseline">
            <label class="form-label" for="password">Kata sandi</label>
            <a href="lupa_password.php" class="small">Lupa kata sandi?</a>
          </div>
          <div class="input-group">
            <input type="password" id="password" name="password" class="form-control" required autocomplete="off"
                   value="<?= htmlspecialchars($isiPassword) ?>">
            <button type="button" class="btn btn-mata" id="lihatSandi" aria-pressed="false" aria-controls="password"
                    aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi. Selama tersembunyi, hasil salin berupa teks terenkripsi.">
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <div class="mb-3 form-check">
          <input type="checkbox" class="form-check-input" name="ingat_saya" id="ingatSaya" value="1">
          <label class="form-check-label" for="ingatSaya">Ingatkan saya di perangkat ini</label>
        </div>
        <div class="mb-3" id="captcha" data-url="<?= BASE_URL ?>captcha.php">
          <div class="cp-box">
            <div class="cp-head">
              <span>Seret untuk verifikasi</span>
              <button type="button" class="cp-refresh" aria-label="Ganti puzzle"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
            </div>
            <div class="cp-stage">
              <img class="cp-bg" alt="Gambar puzzle" draggable="false">
              <img class="cp-piece" alt="" draggable="false">
              <div class="cp-muat">Memuat puzzle...</div>
            </div>
            <div class="cp-track">
              <div class="cp-fill"></div>
              <span class="cp-hint">Geser kepingan ke lubang</span>
              <div class="cp-handle" role="slider" tabindex="0" aria-label="Geser kepingan puzzle ke lubang. Gunakan tombol panah kiri dan kanan, lalu Enter." aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i class="bi bi-arrow-right" aria-hidden="true"></i></div>
            </div>
            <div class="cp-status" role="status" aria-live="polite"></div>
          </div>
        </div>
        <button type="submit" class="btn btn-primary w-100" id="btnMasuk" disabled>Masuk</button>
      </form>
    </div>
  </div>
  <script src="<?= BASE_URL ?>assets/js/captcha.js"></script>
  <script src="<?= BASE_URL ?>assets/js/login.js"></script>
</body>
</html>
