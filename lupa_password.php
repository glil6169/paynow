<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . homeUrl());
    exit;
}

$error = '';
$terkirim = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nip = trim($_POST['nip'] ?? '');
    if ($nip === '') {
        $error = 'NIP wajib diisi.';
    } else {
        // Hanya akun pegawai (role user). Hasilnya sama untuk NIP yang ada maupun tidak, supaya NIP tidak bisa ditebak.
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :u AND role = 'user' LIMIT 1");
        $stmt->execute(['u' => $nip]);
        $akun = $stmt->fetch();
        if ($akun) {
            $cek = $pdo->prepare("SELECT id FROM password_requests WHERE user_id = :u AND status = 'menunggu' LIMIT 1");
            $cek->execute(['u' => $akun['id']]);
            if (!$cek->fetch()) {
                $pdo->prepare("INSERT INTO password_requests (user_id) VALUES (:u)")->execute(['u' => $akun['id']]);
            }
        }
        $terkirim = true;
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
<title>Lupa Kata Sandi - PayNow</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-wrapper">
    <div class="login-card">
      <div class="login-brand">
        <a class="login-logos" href="index.php" title="Kembali ke beranda" aria-label="Kembali ke beranda">
          <img src="<?= BASE_URL ?>assets/img/paynow-192.png" width="84" height="84" alt="Logo PayNow">
        </a>
        <h4 class="mt-2 mb-0">PayNow</h4>
        <p class="text-muted mb-0">Lupa kata sandi</p>
      </div>

      <?php if ($terkirim): ?>
        <div class="alert alert-success" role="status">
          Permintaan diterima. Jika NIP terdaftar, super admin akan mengatur kata sandi baru untuk Anda.
          Hubungi super admin untuk mengambil kata sandi barunya.
        </div>
        <a href="login.php" class="btn btn-primary w-100">Kembali ke halaman masuk</a>
      <?php else: ?>
        <p class="small text-muted">Masukkan NIP Anda. Permintaan akan dikirim ke super admin, dan hanya super admin yang bisa mengatur kata sandi baru.</p>
        <?php if ($error): ?>
          <div class="alert alert-danger py-2" role="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
          <div class="mb-3">
            <label class="form-label" for="nip">NIP</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
              <input type="text" id="nip" name="nip" class="form-control" required autofocus>
            </div>
          </div>
          <button type="submit" class="btn btn-primary w-100 mb-2">Kirim permintaan</button>
          <a href="login.php" class="btn btn-light w-100">Kembali</a>
        </form>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
