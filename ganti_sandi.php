<?php
/**
 * Ganti kata sandi untuk semua peran. Dipakai juga sebagai halaman wajib saat kata sandi
 * masih kata sandi awal (tanggal masuk) atau diatur oleh orang lain.
 */
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$wajib = !empty($_SESSION['wajib_ganti']);
$error = '';
$demoTerkunci = DEMO_MODE && in_array($_SESSION['username'] ?? '', ['2021000001', '2025004505'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lama    = $_POST['lama'] ?? '';
    $baru    = $_POST['baru'] ?? '';
    $ulangi  = $_POST['ulangi'] ?? '';

    $st = $pdo->prepare("SELECT password FROM users WHERE id = :id");
    $st->execute(['id' => $_SESSION['user_id']]);
    $hashLama = $st->fetchColumn();

    if (!csrfCek()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($demoTerkunci) {
        $error = 'Akun demo dikunci dan kata sandinya tidak bisa diubah.';
    } elseif (!$hashLama || !password_verify($lama, $hashLama)) {
        $error = 'Kata sandi saat ini salah.';
    } elseif ($e = validasiPassword($baru)) {
        $error = $e;
    } elseif ($baru === $lama) {
        $error = 'Kata sandi baru harus berbeda dari yang lama.';
    } elseif ($baru !== $ulangi) {
        $error = 'Ulangi kata sandi baru tidak sama.';
    } else {
        $pdo->prepare("UPDATE users SET password = :p, wajib_ganti_sandi = 0 WHERE id = :id")
            ->execute(['p' => password_hash($baru, PASSWORD_DEFAULT), 'id' => $_SESSION['user_id']]);
        // Perangkat lain yang memakai "Ingatkan saya" harus login ulang dengan kata sandi baru
        $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = :id")->execute(['id' => $_SESSION['user_id']]);
        if (($_SESSION['mode_sesi'] ?? '') === 'ingat') {
            createRememberToken($pdo, (int)$_SESSION['user_id']);
        }
        session_regenerate_id(true);
        $_SESSION['wajib_ganti'] = 0;
        logActivity($pdo, 'edit', 'akun', 'Mengganti kata sandi sendiri');
        $_SESSION['flash_success'] = 'Kata sandi berhasil diganti.';
        header('Location: ' . homeUrl());
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>assets/img/paynow-favicon.png">
<meta name="theme-color" content="#6d2fe0">
<title>Ganti Kata Sandi - PayNow</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-wrapper">
    <div class="login-card">
      <div class="login-brand">
        <img src="<?= BASE_URL ?>assets/img/paynow-192.png" width="72" height="72" alt="Logo PayNow">
        <h4 class="mt-2 mb-0">Ganti kata sandi</h4>
        <p class="text-muted mb-0">
          <?= $wajib ? 'Kata sandi awal Anda harus diganti sebelum memakai aplikasi.' : 'Pilih kata sandi baru yang sulit ditebak.' ?>
        </p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2" role="alert"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <?php if ($demoTerkunci): ?>
        <div class="alert alert-warning py-2" role="status">Ini akun demo. Kata sandinya dikunci dan tidak bisa diubah.</div>
      <?php endif; ?>

      <form method="post" autocomplete="off" id="formSandi">
        <?= csrfField() ?>
        <div class="mb-3">
          <label class="form-label" for="lama">Kata sandi saat ini</label>
          <input type="password" id="lama" name="lama" class="form-control" required autocomplete="current-password" autofocus>
        </div>
        <div class="mb-2">
          <label class="form-label" for="baru">Kata sandi baru</label>
          <div class="input-group">
            <input type="password" id="baru" name="baru" class="form-control" required minlength="8" autocomplete="new-password" aria-describedby="aturanSandi">
            <button class="btn btn-outline-secondary" type="button" id="lihat" aria-label="Tampilkan kata sandi" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
          </div>
        </div>
        <ul class="aturan-sandi list-unstyled small mb-3" id="aturanSandi" aria-live="polite">
          <li data-aturan="panjang"><i class="bi bi-circle" aria-hidden="true"></i> Minimal 8 karakter</li>
          <li data-aturan="kecil"><i class="bi bi-circle" aria-hidden="true"></i> Huruf kecil (a-z)</li>
          <li data-aturan="besar"><i class="bi bi-circle" aria-hidden="true"></i> Huruf besar (A-Z)</li>
          <li data-aturan="angka"><i class="bi bi-circle" aria-hidden="true"></i> Angka (0-9)</li>
          <li data-aturan="simbol"><i class="bi bi-circle" aria-hidden="true"></i> Simbol (contoh: ! @ # $ %)</li>
        </ul>
        <div class="mb-3">
          <label class="form-label" for="ulangi">Ulangi kata sandi baru</label>
          <input type="password" id="ulangi" name="ulangi" class="form-control" required autocomplete="new-password">
          <div class="form-text" id="cocok" aria-live="polite"></div>
        </div>
        <button type="submit" class="btn btn-primary w-100" id="btnSimpan" <?= $demoTerkunci ? 'disabled' : '' ?>>
          <i class="bi bi-check2-circle" aria-hidden="true"></i> Simpan kata sandi
        </button>
        <?php if (!$wajib): ?>
          <a class="btn btn-link w-100 mt-1" href="<?= htmlspecialchars(homeUrl()) ?>">Batal</a>
        <?php else: ?>
          <a class="btn btn-link w-100 mt-1" href="<?= BASE_URL ?>logout.php">Keluar</a>
        <?php endif; ?>
      </form>
    </div>
  </div>
<script>
(function () {
  var baru = document.getElementById('baru'), ulangi = document.getElementById('ulangi'), cocok = document.getElementById('cocok');
  var aturan = {
    panjang: function (v) { return v.length >= 8; },
    kecil:   function (v) { return /[a-z]/.test(v); },
    besar:   function (v) { return /[A-Z]/.test(v); },
    angka:   function (v) { return /[0-9]/.test(v); },
    simbol:  function (v) { return /[^A-Za-z0-9]/.test(v); }
  };
  function cek() {
    var semua = true;
    document.querySelectorAll('#aturanSandi li').forEach(function (li) {
      var ok = aturan[li.getAttribute('data-aturan')](baru.value);
      li.className = ok ? 'ok' : '';
      li.querySelector('i').className = 'bi ' + (ok ? 'bi-check-circle-fill' : 'bi-circle');
      if (!ok) semua = false;
    });
    if (ulangi.value) {
      var sama = ulangi.value === baru.value;
      cocok.textContent = sama ? 'Sama.' : 'Belum sama.'; cocok.style.color = sama ? '#15803d' : '#b91c1c';
    } else cocok.textContent = '';
    return semua;
  }
  baru.addEventListener('input', cek); ulangi.addEventListener('input', cek);
  document.getElementById('lihat').addEventListener('click', function () {
    var tampil = baru.type === 'password';
    baru.type = tampil ? 'text' : 'password'; ulangi.type = baru.type;
    this.setAttribute('aria-pressed', tampil); this.querySelector('i').className = 'bi ' + (tampil ? 'bi-eye-slash' : 'bi-eye');
  });
  document.getElementById('formSandi').addEventListener('submit', function (e) { if (!cek()) e.preventDefault(); });
})();
</script>
</body>
</html>
