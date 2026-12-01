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
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="emp-body">
<header class="emp-top">
  <div class="emp-top-inner">
    <div class="emp-brand"><i class="bi bi-person-workspace" aria-hidden="true"></i> Employee Space's</div>
    <nav class="emp-nav" aria-label="Menu pegawai">
      <a class="<?= ($activeMenu ?? '') === 'absensi' ? 'active' : '' ?>" href="<?= BASE_URL ?>employee/index.php"><i class="bi bi-calendar-check" aria-hidden="true"></i> Absensi</a>
      <a class="<?= ($activeMenu ?? '') === 'gaji' ? 'active' : '' ?>" href="<?= BASE_URL ?>employee/gaji.php"><i class="bi bi-cash-stack" aria-hidden="true"></i> Gaji</a>
    </nav>
    <div class="emp-user">
      <span class="emp-user-nama d-none d-sm-inline"><?= htmlspecialchars($user['nama']) ?></span>
      <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>logout.php" onclick="return confirm('Yakin ingin keluar?')"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Keluar</a>
    </div>
  </div>
</header>
<main class="emp-main">
