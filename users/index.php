<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['super_admin']);

$pageTitle  = 'Kelola Akun';
$activeMenu = 'users';
$me = currentUser();

const MIN_PASSWORD = 6;

/** Di mode demo (DEMO_MODE=1) tiga akun demo dikunci supaya pengunjung lain tidak terkunci keluar */
function akunDemo(string $username): bool
{
    return DEMO_MODE && in_array($username, ['demo_superadmin', 'demo_admin', '2025004505'], true);
}
const PESAN_AKUN_DEMO = 'Akun demo dikunci dan tidak bisa diubah atau dihapus.';

// ---- SIMPAN (tambah / edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $id           = (int)($_POST['id'] ?? 0);
    $username     = trim($_POST['username'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $role         = $_POST['role'] ?? 'admin';
    $password     = $_POST['password'] ?? '';
    $pegawaiId    = (int)($_POST['pegawai_id'] ?? 0);

    try {
        if ($id) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $lama = $stmt->fetch();
            if (!$lama) {
                $_SESSION['flash_error'] = 'Akun tidak ditemukan.';
            } elseif (akunDemo($lama['username'])) {
                $_SESSION['flash_error'] = PESAN_AKUN_DEMO;
            } elseif ($lama['role'] === 'user') {
                // Akun pegawai: username (NIP) dan nama mengikuti data pegawai, hanya kata sandi yang boleh diubah
                if (strlen($password) < MIN_PASSWORD) {
                    $_SESSION['flash_error'] = 'Isi kata sandi baru minimal ' . MIN_PASSWORD . ' karakter.';
                } else {
                    $pdo->prepare("UPDATE users SET password = :p WHERE id = :id")
                        ->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
                    $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = :id")->execute(['id' => $id]);
                    logActivity($pdo, 'edit', 'akun', "Mengubah kata sandi akun pegawai '{$lama['username']}'");
                    $_SESSION['flash_success'] = 'Kata sandi pegawai berhasil diubah.';
                }
            } elseif (!in_array($role, ['admin', 'super_admin'], true)) {
                $_SESSION['flash_error'] = 'Akun pegawai dibuat lewat Tambah Akun dengan role Pegawai.';
            } elseif ($username === '' || $nama_lengkap === '') {
                $_SESSION['flash_error'] = 'Username dan nama wajib diisi.';
            } else {
                if ($password !== '') {
                    $pdo->prepare("UPDATE users SET username=:u, nama_lengkap=:n, role=:r, password=:p WHERE id=:id")
                        ->execute(['u'=>$username,'n'=>$nama_lengkap,'r'=>$role,'p'=>password_hash($password, PASSWORD_DEFAULT),'id'=>$id]);
                } else {
                    $pdo->prepare("UPDATE users SET username=:u, nama_lengkap=:n, role=:r WHERE id=:id")
                        ->execute(['u'=>$username,'n'=>$nama_lengkap,'r'=>$role,'id'=>$id]);
                }
                logActivity($pdo, 'edit', 'akun', "Mengubah akun '$username'");
                $_SESSION['flash_success'] = 'Akun berhasil diperbarui.';
            }
        } elseif ($role === 'user') {
            // Akun pegawai: username = NIP, nama = nama pegawai
            $stmt = $pdo->prepare("SELECT id, nama, nip FROM pegawai WHERE id = :id AND status = 'aktif'");
            $stmt->execute(['id' => $pegawaiId]);
            $peg = $stmt->fetch();
            if (!$peg) {
                $_SESSION['flash_error'] = 'Pilih pegawai aktif untuk akun ini.';
            } elseif (trim((string)$peg['nip']) === '') {
                $_SESSION['flash_error'] = "Pegawai {$peg['nama']} belum punya NIP. Isi NIP di Data Pegawai dulu.";
            } elseif (strlen($password) < MIN_PASSWORD) {
                $_SESSION['flash_error'] = 'Kata sandi minimal ' . MIN_PASSWORD . ' karakter.';
            } else {
                $ada = $pdo->prepare("SELECT id FROM users WHERE pegawai_id = :p");
                $ada->execute(['p' => $peg['id']]);
                if ($ada->fetch()) {
                    $_SESSION['flash_error'] = "Pegawai {$peg['nama']} sudah punya akun.";
                } else {
                    $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, pegawai_id) VALUES (:u,:p,:n,'user',:pg)")
                        ->execute(['u' => $peg['nip'], 'p' => password_hash($password, PASSWORD_DEFAULT), 'n' => $peg['nama'], 'pg' => $peg['id']]);
                    logActivity($pdo, 'tambah', 'akun', "Menambahkan akun pegawai '{$peg['nip']}' ({$peg['nama']})");
                    $_SESSION['flash_success'] = "Akun pegawai {$peg['nama']} dibuat. Login dengan NIP {$peg['nip']}.";
                }
            }
        } elseif (!in_array($role, ['admin', 'super_admin'], true) || $username === '' || $nama_lengkap === '' || $password === '') {
            $_SESSION['flash_error'] = 'Username, nama, dan password wajib diisi.';
        } else {
            $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role) VALUES (:u,:p,:n,:r)")
                ->execute(['u'=>$username,'p'=>password_hash($password, PASSWORD_DEFAULT),'n'=>$nama_lengkap,'r'=>$role]);
            logActivity($pdo, 'tambah', 'akun', "Menambahkan akun baru '$username' ($role)");
            $_SESSION['flash_success'] = 'Akun berhasil ditambahkan.';
        }
    } catch (PDOException $e) {
        $_SESSION['flash_error'] = 'Gagal menyimpan, kemungkinan username sudah dipakai.';
    }
    header('Location: index.php');
    exit;
}

// ---- PERMINTAAN GANTI KATA SANDI: atur kata sandi baru / abaikan ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['aksi'] ?? '', ['reset', 'abaikan'], true)) {
    $reqId = (int)($_POST['request_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT r.id, r.user_id, u.username, u.nama_lengkap
        FROM password_requests r JOIN users u ON u.id = r.user_id
        WHERE r.id = :id AND r.status = 'menunggu'");
    $stmt->execute(['id' => $reqId]);
    $req = $stmt->fetch();

    if (!$req) {
        $_SESSION['flash_error'] = 'Permintaan tidak ditemukan atau sudah diproses.';
    } elseif ($_POST['aksi'] === 'reset' && akunDemo($req['username'])) {
        $_SESSION['flash_error'] = PESAN_AKUN_DEMO;
    } elseif ($_POST['aksi'] === 'reset') {
        $baru = $_POST['password'] ?? '';
        if (strlen($baru) < MIN_PASSWORD) {
            $_SESSION['flash_error'] = 'Kata sandi baru minimal ' . MIN_PASSWORD . ' karakter.';
        } else {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE users SET password = :p WHERE id = :id")
                ->execute(['p' => password_hash($baru, PASSWORD_DEFAULT), 'id' => $req['user_id']]);
            $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = :id")->execute(['id' => $req['user_id']]);
            $pdo->prepare("UPDATE password_requests SET status = 'selesai', handled_at = NOW(), handled_by = :me WHERE id = :id")
                ->execute(['me' => $me['id'], 'id' => $req['id']]);
            $pdo->commit();
            logActivity($pdo, 'edit', 'akun', "Mengatur kata sandi baru '{$req['username']}' atas permintaan pegawai");
            $_SESSION['flash_success'] = "Kata sandi {$req['nama_lengkap']} sudah diatur. Sampaikan kata sandi barunya kepada pegawai.";
        }
    } else {
        $pdo->prepare("UPDATE password_requests SET status = 'ditolak', handled_at = NOW(), handled_by = :me WHERE id = :id")
            ->execute(['me' => $me['id'], 'id' => $req['id']]);
        logActivity($pdo, 'edit', 'akun', "Mengabaikan permintaan ganti kata sandi '{$req['username']}'");
        $_SESSION['flash_success'] = 'Permintaan diabaikan.';
    }
    header('Location: index.php');
    exit;
}

// ---- HAPUS ----
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $row = $pdo->prepare("SELECT username FROM users WHERE id=:id");
    $row->execute(['id' => $id]);
    $username = $row->fetch()['username'] ?? '';
    if ($id === (int)$me['id']) {
        $_SESSION['flash_error'] = 'Tidak bisa menghapus akun yang sedang Anda gunakan.';
    } elseif (akunDemo($username)) {
        $_SESSION['flash_error'] = PESAN_AKUN_DEMO;
    } else {
        $pdo->prepare("DELETE FROM users WHERE id=:id")->execute(['id' => $id]);
        logActivity($pdo, 'hapus', 'akun', "Menghapus akun '$username'");
        $_SESSION['flash_success'] = 'Akun berhasil dihapus.';
    }
    header('Location: index.php');
    exit;
}

$daftarUser = $pdo->query("SELECT u.*, p.nip FROM users u LEFT JOIN pegawai p ON p.id = u.pegawai_id
    ORDER BY FIELD(u.role,'super_admin','admin','user'), u.nama_lengkap ASC")->fetchAll();

$daftarRequest = $pdo->query("SELECT r.id, r.created_at, u.username, u.nama_lengkap
    FROM password_requests r JOIN users u ON u.id = r.user_id
    WHERE r.status = 'menunggu' ORDER BY r.created_at ASC")->fetchAll();

// Pegawai aktif yang punya NIP tetapi belum punya akun (untuk Tambah Akun role Pegawai)
$pegawaiTanpaAkun = $pdo->query("SELECT p.id, p.nama, p.nip FROM pegawai p
    WHERE p.status = 'aktif' AND p.nip IS NOT NULL AND p.nip <> ''
      AND NOT EXISTS (SELECT 1 FROM users u WHERE u.pegawai_id = p.id)
    ORDER BY p.nama ASC")->fetchAll();

$labelRole = ['super_admin' => ['Super Admin', 'bg-danger'], 'admin' => ['Admin', 'bg-primary'], 'user' => ['Pegawai', 'bg-success']];

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="alert alert-success alert-dismissible fade show" role="status"><?= htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert"><?= htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>

<?php if ($daftarRequest): ?>
<div class="card border-warning mb-4" id="permintaanSandi">
  <div class="card-body">
    <h5 class="mb-1"><i class="bi bi-bell-fill text-warning" aria-hidden="true"></i>
      Permintaan ganti kata sandi <span class="badge bg-warning text-dark"><?= count($daftarRequest) ?></span></h5>
    <p class="small text-muted mb-3">Pegawai berikut lupa kata sandi. Atur kata sandi baru, lalu sampaikan langsung kepada pegawainya.</p>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Pegawai</th><th>NIP</th><th>Diminta</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarRequest as $r): ?>
          <tr>
            <td class="fw-semibold"><?= htmlspecialchars($r['nama_lengkap']) ?></td>
            <td class="font-monospace"><?= htmlspecialchars($r['username']) ?></td>
            <td><?= date('d M Y H:i', strtotime($r['created_at'])) ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#modalReset"
                data-id="<?= (int)$r['id'] ?>" data-nama="<?= htmlspecialchars($r['nama_lengkap']) ?>" data-nip="<?= htmlspecialchars($r['username']) ?>">
                <i class="bi bi-key" aria-hidden="true"></i> Atur kata sandi
              </button>
              <form method="post" class="d-inline" onsubmit="return confirm('Abaikan permintaan ini?')">
                <input type="hidden" name="aksi" value="abaikan">
                <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Abaikan</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0">Kelola Akun</h5>
      <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalUser" onclick="bukaTambah()">
        <i class="bi bi-plus-lg"></i> Tambah Akun
      </button>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Nama</th><th>Username / NIP</th><th>Role</th><th>Dibuat</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarUser as $u): [$lbl, $kls] = $labelRole[$u['role']]; ?>
          <tr>
            <td class="fw-semibold"><?= htmlspecialchars($u['nama_lengkap']) ?><?= $u['id']==$me['id'] ? ' <span class="badge bg-light text-dark border">Anda</span>' : '' ?></td>
            <td><?= htmlspecialchars($u['username']) ?></td>
            <td><span class="badge <?= $kls ?>"><?= $lbl ?></span></td>
            <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-warning" onclick='bukaEdit(<?= json_encode(['id'=>$u['id'],'nama_lengkap'=>$u['nama_lengkap'],'username'=>$u['username'],'role'=>$u['role']], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                data-bs-toggle="modal" data-bs-target="#modalUser" title="<?= $u['role']==='user' ? 'Ubah kata sandi' : 'Edit akun' ?>" aria-label="Edit akun <?= htmlspecialchars($u['nama_lengkap']) ?>">
                <i class="bi bi-pencil"></i>
              </button>
              <?php if ($u['id'] != $me['id']): ?>
              <a class="btn btn-sm btn-outline-danger" href="index.php?hapus=<?= $u['id'] ?>"
                 onclick="return confirm('Hapus akun ini?')" title="Hapus akun" aria-label="Hapus akun <?= htmlspecialchars($u['nama_lengkap']) ?>">
                <i class="bi bi-trash"></i>
              </a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal tambah / edit akun -->
<div class="modal fade" id="modalUser" tabindex="-1" aria-labelledby="modalUserTitle" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" method="post">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="f_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalUserTitle">Tambah Akun</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3" id="grpRole">
          <label class="form-label" for="f_role">Role</label>
          <select class="form-select" name="role" id="f_role" onchange="ubahRole()">
            <option value="admin">Admin</option>
            <option value="super_admin">Super Admin</option>
            <option value="user">Pegawai (login pakai NIP)</option>
          </select>
        </div>
        <div class="mb-3" id="grpPegawai" hidden>
          <label class="form-label" for="f_pegawai">Pegawai</label>
          <select class="form-select" name="pegawai_id" id="f_pegawai">
            <option value="">- Pilih pegawai -</option>
            <?php foreach ($pegawaiTanpaAkun as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['nama']) ?> (NIP <?= htmlspecialchars($p['nip']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">
            <?= $pegawaiTanpaAkun ? 'Username akun otomatis memakai NIP pegawai.' : 'Tidak ada pegawai aktif yang belum punya akun (atau NIP-nya belum diisi di Data Pegawai).' ?>
          </div>
        </div>
        <div id="grpAdmin">
          <div class="mb-3">
            <label class="form-label" for="f_nama">Nama Lengkap</label>
            <input type="text" class="form-control" name="nama_lengkap" id="f_nama">
          </div>
          <div class="mb-3">
            <label class="form-label" for="f_username">Username</label>
            <input type="text" class="form-control" name="username" id="f_username">
          </div>
        </div>
        <div class="alert alert-light border small" id="infoPegawai" hidden></div>
        <div class="mb-3">
          <label class="form-label" for="f_password">Kata sandi <span class="text-muted small" id="passHint"></span></label>
          <input type="password" class="form-control" name="password" id="f_password" autocomplete="new-password">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal atur kata sandi dari permintaan pegawai -->
<div class="modal fade" id="modalReset" tabindex="-1" aria-labelledby="modalResetTitle" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" method="post">
      <input type="hidden" name="aksi" value="reset">
      <input type="hidden" name="request_id" id="r_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalResetTitle">Atur kata sandi baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3">Pegawai: <strong id="r_nama"></strong> (NIP <span id="r_nip" class="font-monospace"></span>)</p>
        <label class="form-label" for="r_password">Kata sandi baru</label>
        <input type="text" class="form-control" name="password" id="r_password" minlength="<?= MIN_PASSWORD ?>" required autocomplete="off">
        <div class="form-text">Minimal <?= MIN_PASSWORD ?> karakter. Sampaikan langsung kepada pegawai setelah disimpan.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning">Simpan kata sandi</button>
      </div>
    </form>
  </div>
</div>

<script>
function ubahRole() {
  const r = document.getElementById('f_role').value;
  const pegawai = r === 'user';
  document.getElementById('grpPegawai').hidden = !pegawai;
  document.getElementById('grpAdmin').hidden = pegawai;
  document.getElementById('f_pegawai').required = pegawai;
  document.getElementById('f_nama').required = !pegawai;
  document.getElementById('f_username').required = !pegawai;
}
function bukaTambah() {
  document.getElementById('modalUserTitle').innerText = 'Tambah Akun';
  document.getElementById('f_id').value = '';
  ['f_nama','f_username','f_password'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('f_pegawai').value = '';
  const role = document.getElementById('f_role');
  role.value = 'admin'; role.disabled = false;
  [...role.options].forEach(o => o.disabled = false);
  document.getElementById('grpRole').hidden = false;
  document.getElementById('infoPegawai').hidden = true;
  document.getElementById('f_password').required = true;
  document.getElementById('passHint').innerText = '';
  ubahRole();
}
function bukaEdit(data) {
  document.getElementById('modalUserTitle').innerText = 'Edit Akun';
  document.getElementById('f_id').value = data.id;
  document.getElementById('f_nama').value = data.nama_lengkap;
  document.getElementById('f_username').value = data.username;
  document.getElementById('f_password').value = '';
  const role = document.getElementById('f_role');
  const info = document.getElementById('infoPegawai');
  if (data.role === 'user') {
    // Akun pegawai: hanya kata sandi yang bisa diubah
    role.value = 'user';
    document.getElementById('grpRole').hidden = true;
    document.getElementById('grpPegawai').hidden = true;
    document.getElementById('grpAdmin').hidden = true;
    document.getElementById('f_pegawai').required = false;
    document.getElementById('f_nama').required = false;
    document.getElementById('f_username').required = false;
    info.textContent = data.nama_lengkap + ' (NIP ' + data.username + '). Nama dan NIP mengikuti Data Pegawai, di sini hanya kata sandi yang bisa diubah.';
    info.hidden = false;
    document.getElementById('f_password').required = true;
    document.getElementById('passHint').innerText = '(wajib diisi)';
  } else {
    role.value = data.role;
    [...role.options].forEach(o => o.disabled = (o.value === 'user'));
    document.getElementById('grpRole').hidden = false;
    info.hidden = true;
    document.getElementById('f_password').required = false;
    document.getElementById('passHint').innerText = '(kosongkan jika tidak ingin mengubah)';
    ubahRole();
  }
}
document.getElementById('modalReset').addEventListener('show.bs.modal', ev => {
  const b = ev.relatedTarget;
  document.getElementById('r_id').value = b.dataset.id;
  document.getElementById('r_nama').textContent = b.dataset.nama;
  document.getElementById('r_nip').textContent = b.dataset.nip;
  document.getElementById('r_password').value = '';
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
