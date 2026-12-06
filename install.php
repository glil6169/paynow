<?php
/**
 * INSTALL.PHP
 * Jalankan file ini SEKALI lewat browser setelah database diimport,
 * untuk membuat akun login pertama (admin & super admin).
 * Setelah akun berhasil dibuat, file ini otomatis terkunci.
 */
require_once __DIR__ . '/config/database.php';

$stmt = $pdo->query("SELECT COUNT(*) AS jumlah FROM users");
$jumlahUser = (int)$stmt->fetch()['jumlah'];

$pesan = '';
$sukses = false;

if ($jumlahUser === 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminUser = trim($_POST['admin_username']);
    $adminPass = $_POST['admin_password'];
    $adminNama = trim($_POST['admin_nama']);

    $superUser = trim($_POST['super_username']);
    $superPass = $_POST['super_password'];
    $superNama = trim($_POST['super_nama']);

    if (!preg_match('/^[0-9]{4,20}$/', $adminUser) || !preg_match('/^[0-9]{4,20}$/', $superUser)) {
        $pesan = 'NIP admin dan super admin harus berupa angka (4 sampai 20 digit).';
    } elseif ($adminUser === $superUser) {
        $pesan = 'NIP admin dan super admin tidak boleh sama.';
    } elseif ($adminUser && $adminPass && $adminNama && $superUser && $superPass && $superNama) {
        $insert = $pdo->prepare(
            "INSERT INTO users (username, password, nama_lengkap, role) VALUES (:u, :p, :n, :r)"
        );
        $insert->execute([
            'u' => $adminUser,
            'p' => password_hash($adminPass, PASSWORD_DEFAULT),
            'n' => $adminNama,
            'r' => 'admin',
        ]);
        $insert->execute([
            'u' => $superUser,
            'p' => password_hash($superPass, PASSWORD_DEFAULT),
            'n' => $superNama,
            'r' => 'super_admin',
        ]);
        $sukses = true;
        $jumlahUser = 2;
    } else {
        $pesan = 'Semua field wajib diisi.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Setup Awal - PayNow</title>
<link rel="icon" type="image/png" href="assets/img/paynow-favicon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:600px;">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <h4 class="mb-3">Setup Awal PayNow</h4>

      <?php if ($jumlahUser > 0): ?>
        <div class="alert alert-success">
          Akun sudah tersedia di database (<?= $jumlahUser ?> akun).
          Setup ini sudah tidak aktif demi keamanan.
        </div>
        <a href="login.php" class="btn btn-primary">Ke Halaman Login</a>
        <p class="text-muted small mt-3">
          Untuk menambah akun baru selanjutnya, login sebagai Super Admin lalu buka menu
          <strong>Kelola Akun</strong> — tidak perlu membuka file ini lagi.
        </p>
      <?php else: ?>
        <?php if ($pesan): ?><div class="alert alert-danger"><?= htmlspecialchars($pesan) ?></div><?php endif; ?>
        <form method="post">
          <h6 class="text-primary">Akun Admin</h6>
          <div class="mb-2"><input class="form-control" name="admin_nama" placeholder="Nama Lengkap" required></div>
          <div class="mb-2"><input class="form-control" name="admin_username" placeholder="NIP (angka)" inputmode="numeric" pattern="[0-9]{4,20}" maxlength="20" required></div>
          <div class="mb-3"><input class="form-control" type="password" name="admin_password" placeholder="Password" required></div>

          <h6 class="text-primary">Akun Super Admin</h6>
          <div class="mb-2"><input class="form-control" name="super_nama" placeholder="Nama Lengkap" required></div>
          <div class="mb-2"><input class="form-control" name="super_username" placeholder="NIP (angka)" inputmode="numeric" pattern="[0-9]{4,20}" maxlength="20" required></div>
          <div class="mb-3"><input class="form-control" type="password" name="super_password" placeholder="Password" required></div>

          <button class="btn btn-primary w-100" type="submit">Buat Akun</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
