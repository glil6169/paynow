<?php
/**
 * Layout Employee Space's (khusus pegawai). Set $pageTitle & $activeMenu sebelum include.
 * Butuh requirePegawai() sudah dipanggil.
 */
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'Beranda') ?> - Employee Space's</title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>assets/img/employee-space-favicon.png">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>assets/img/employee-space-apple-touch.png">
<meta name="theme-color" content="#6d2fe0">
<?= tabGuardScript() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="emp-body">
<header class="emp-top">
  <div class="emp-top-inner">
    <div class="emp-brand"><img class="brand-logo" src="<?= BASE_URL ?>assets/img/employee-space-64.png" width="38" height="38" alt="" aria-hidden="true"> Employee Space's</div>
    <nav class="emp-nav" aria-label="Menu pegawai">
      <a class="<?= ($activeMenu ?? '') === 'absensi' ? 'active' : '' ?>" href="<?= BASE_URL ?>employee/index.php"><i class="bi bi-calendar-check" aria-hidden="true"></i> Absensi</a>
      <a class="<?= ($activeMenu ?? '') === 'gaji' ? 'active' : '' ?>" href="<?= BASE_URL ?>employee/gaji.php"><i class="bi bi-cash-stack" aria-hidden="true"></i> Gaji</a>
    </nav>
    <div class="emp-user">
      <span class="emp-user-nama d-none d-sm-inline"><?= htmlspecialchars($user['nama']) ?></span>
      <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>ganti_sandi.php" title="Ganti kata sandi" aria-label="Ganti kata sandi"><i class="bi bi-key" aria-hidden="true"></i></a>
      <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>logout.php" data-konfirmasi="Sesi Anda akan ditutup. Untuk masuk lagi, Anda perlu login ulang." data-judul="Keluar dari akun?" data-tipe="info" data-ikon="bi-box-arrow-right" data-ok="Ya, keluar" data-batal="Tetap di sini" data-memuat="Keluar..."><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Keluar</a>
    </div>
  </div>
</header>
<main class="emp-main">
