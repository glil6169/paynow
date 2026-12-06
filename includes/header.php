<?php
/**
 * Wajib set $pageTitle & $activeMenu sebelum include file ini.
 * Butuh $pdo dan session dari auth.php (harus di-require duluan).
 */
$user = currentUser();

// Super admin: jumlah permintaan ganti kata sandi yang menunggu (badge di menu Kelola Akun)
$jumlahRequestSandi = 0;
if ($user['role'] === 'super_admin') {
    $jumlahRequestSandi = (int)$pdo->query("SELECT COUNT(*) FROM password_requests WHERE status = 'menunggu'")->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'PayNow') ?> - PayNow</title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>assets/img/paynow-favicon.png">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>assets/img/paynow-apple-touch.png">
<meta name="theme-color" content="#6d2fe0">
<?= tabGuardScript() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<aside class="app-sidebar" id="appSidebar">
  <div class="brand"><img class="brand-logo" src="<?= BASE_URL ?>assets/img/paynow-64.png" width="40" height="40" alt="" aria-hidden="true"> PayNow</div>
  <nav class="nav flex-column">
    <a class="nav-link <?= ($activeMenu ?? '') === 'beranda' ? 'active' : '' ?>" href="<?= BASE_URL ?>dashboard.php">
      <i class="bi bi-house-door"></i> Beranda
    </a>

    <?php if ($user['role'] === 'admin'): ?>
      <a class="nav-link <?= ($activeMenu ?? '') === 'pegawai' ? 'active' : '' ?>" href="<?= BASE_URL ?>pegawai/index.php">
        <i class="bi bi-people"></i> Data Pegawai
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'jabatan' ? 'active' : '' ?>" href="<?= BASE_URL ?>jabatan/index.php">
        <i class="bi bi-diagram-3"></i> Data Jabatan
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'absensi' ? 'active' : '' ?>" href="<?= BASE_URL ?>absensi/index.php">
        <i class="bi bi-calendar-check"></i> Absensi
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'penggajian' ? 'active' : '' ?>" href="<?= BASE_URL ?>penggajian/index.php">
        <i class="bi bi-cash-stack"></i> Penggajian
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'laporan' ? 'active' : '' ?>" href="<?= BASE_URL ?>laporan/index.php">
        <i class="bi bi-file-earmark-bar-graph"></i> Laporan
      </a>
    <?php else: ?>
      <a class="nav-link <?= ($activeMenu ?? '') === 'laporan' ? 'active' : '' ?>" href="<?= BASE_URL ?>laporan/index.php">
        <i class="bi bi-file-earmark-bar-graph"></i> Laporan Penggajian
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'log' ? 'active' : '' ?>" href="<?= BASE_URL ?>log/index.php">
        <i class="bi bi-clock-history"></i> Log Aktivitas
      </a>
      <a class="nav-link <?= ($activeMenu ?? '') === 'users' ? 'active' : '' ?>" href="<?= BASE_URL ?>users/index.php">
        <i class="bi bi-person-gear"></i> Kelola Akun
        <?php if ($jumlahRequestSandi > 0): ?>
          <span class="badge bg-warning text-dark ms-1" title="Permintaan ganti kata sandi"><?= $jumlahRequestSandi ?></span>
          <span class="visually-hidden">permintaan ganti kata sandi menunggu</span>
        <?php endif; ?>
      </a>
    <?php endif; ?>

    <a class="nav-link" href="<?= BASE_URL ?>ganti_sandi.php"><i class="bi bi-key" aria-hidden="true"></i> Ganti kata sandi</a>
    <a class="nav-link" href="<?= BASE_URL ?>logout.php" data-konfirmasi="Sesi Anda akan ditutup. Untuk masuk lagi, Anda perlu login ulang." data-judul="Keluar dari akun?" data-tipe="info" data-ikon="bi-box-arrow-right" data-ok="Ya, keluar" data-batal="Tetap di sini" data-memuat="Keluar...">
      <i class="bi bi-box-arrow-right"></i> Keluar
    </a>
  </nav>
</aside>

<div class="app-content">
  <div class="app-topbar">
    <button class="btn btn-sm btn-light d-lg-none" onclick="document.getElementById('appSidebar').classList.toggle('show')">
      <i class="bi bi-list fs-5"></i>
    </button>
    <h5 class="mb-0 d-none d-lg-block"><?= htmlspecialchars($pageTitle ?? '') ?></h5>
    <div class="d-flex align-items-center gap-2">
      <div class="text-end d-none d-sm-block">
        <div class="fw-semibold small"><?= htmlspecialchars($user['nama']) ?></div>
        <span class="badge badge-role <?= $user['role'] === 'super_admin' ? 'bg-danger' : 'bg-primary' ?>">
          <?= $user['role'] === 'super_admin' ? 'Super Admin' : 'Admin' ?>
        </span>
      </div>
      <div class="icon-box bg-grad-1 rounded-circle"><i class="bi bi-person-fill text-white"></i></div>
    </div>
  </div>
  <main class="app-main">
