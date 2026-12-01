<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . homeUrl());
    exit;
}

$error = '';

// Tombol "Masuk sebagai ..." di landing page mengisi form otomatis (akun demo sudah tampil publik di landing page)
$demoAkun = [
    'pegawai'    => ['2025004505', '01-06-2025'],
    'admin'      => ['demo_admin', 'Demo@2026'],
    'superadmin' => ['demo_superadmin', 'Demo@2026'],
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
        $error = 'NIP/username dan kata sandi wajib diisi.';
    } else {
        $stmt = $pdo->prepare("SELECT u.*, p.status AS status_pegawai
            FROM users u LEFT JOIN pegawai p ON p.id = u.pegawai_id
            WHERE u.username = :u LIMIT 1");
        $stmt->execute(['u' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['role'] === 'user' && $user['status_pegawai'] !== 'aktif') {
                $error = 'Akun pegawai ini tidak aktif. Hubungi super admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']      = $user['id'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['role']         = $user['role'];
                $_SESSION['pegawai_id']   = $user['pegawai_id'];

                if (!empty($_POST['ingat_saya'])) {
                    createRememberToken($pdo, $user['id']);
                }

                logActivity($pdo, 'login', 'auth', 'Login ke sistem');

                header('Location: ' . homeUrl());
                exit;
            }
        } else {
            $error = 'NIP/username atau kata sandi salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - Employee Space's</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-wrapper">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-icon"><i class="bi bi-person-workspace" aria-hidden="true"></i></div>
        <h4 class="mt-2 mb-0">Employee Space's</h4>
        <p class="text-muted mb-0">Masuk dengan NIP atau username</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2" role="alert"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="mb-3">
          <label class="form-label" for="username">NIP / Username</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
            <input type="text" id="username" name="username" class="form-control" required autofocus
                   value="<?= htmlspecialchars($isiUsername) ?>">
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label" for="password">Kata sandi</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock" aria-hidden="true"></i></span>
            <input type="password" id="password" name="password" class="form-control" required value="<?= htmlspecialchars($isiPassword) ?>">
          </div>
        </div>
        <div class="mb-3 text-end">
          <a href="lupa_password.php" class="small">Lupa kata sandi?</a>
        </div>
        <div class="mb-3 form-check">
          <input type="checkbox" class="form-check-input" name="ingat_saya" id="ingatSaya" value="1">
          <label class="form-check-label" for="ingatSaya">Ingatkan saya di perangkat ini</label>
        </div>
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Masuk
        </button>
      </form>
      <div class="text-center mt-3"><a href="index.php" class="small"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke beranda</a></div>
    </div>
  </div>
</body>
</html>
