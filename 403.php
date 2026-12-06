<?php require_once __DIR__ . '/includes/auth.php'; requireLogin(); ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Akses Ditolak</title>
<link rel="icon" type="image/png" href="assets/img/paynow-favicon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center" style="height:100vh;background:#f6f2ff;">
  <div class="text-center">
    <h1 class="display-1 text-danger">403</h1>
    <p class="fs-5">Anda tidak memiliki akses ke halaman ini.</p>
    <a href="<?= htmlspecialchars(homeUrl()) ?>" class="btn btn-primary">Kembali</a>
  </div>
</body>
</html>
