<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['super_admin']);

$pageTitle  = 'Log Aktivitas';
$activeMenu = 'log';

$filterModul = $_GET['modul'] ?? '';
$filterAksi  = $_GET['aksi'] ?? '';

$sql = "SELECT * FROM log_aktivitas WHERE 1=1";
$params = [];
if ($filterModul !== '') { $sql .= " AND modul = :modul"; $params['modul'] = $filterModul; }
if ($filterAksi !== '')  { $sql .= " AND aksi = :aksi"; $params['aksi'] = $filterAksi; }
$sql .= " ORDER BY created_at DESC LIMIT 300";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h5 class="mb-0">Log Aktivitas Admin</h5>
      <form class="d-flex gap-2" method="get">
        <select class="form-select form-select-sm" name="modul" onchange="this.form.submit()">
          <option value="">Semua Modul</option>
          <?php foreach (['pegawai','jabatan','penggajian','akun','auth'] as $m): ?>
            <option value="<?= $m ?>" <?= $filterModul===$m?'selected':'' ?>><?= ucfirst($m) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" name="aksi" onchange="this.form.submit()">
          <option value="">Semua Aksi</option>
          <?php foreach (['tambah','edit','hapus','import','login'] as $a): ?>
            <option value="<?= $a ?>" <?= $filterAksi===$a?'selected':'' ?>><?= ucfirst($a) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Waktu</th><th>User</th><th>Aksi</th><th>Modul</th><th>Keterangan</th></tr></thead>
        <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada aktivitas tercatat.</td></tr>
        <?php endif; ?>
        <?php foreach ($logs as $l):
          $warna = ['tambah'=>'bg-success','edit'=>'bg-warning text-dark','hapus'=>'bg-danger','import'=>'bg-info text-dark','login'=>'bg-secondary'][$l['aksi']] ?? 'bg-secondary'; ?>
          <tr>
            <td><?= date('d M Y H:i', strtotime($l['created_at'])) ?></td>
            <td><?= htmlspecialchars($l['nama_user']) ?></td>
            <td><span class="badge <?= $warna ?>"><?= htmlspecialchars(ucfirst($l['aksi'])) ?></span></td>
            <td><?= htmlspecialchars(ucfirst($l['modul'])) ?></td>
            <td><?= htmlspecialchars($l['keterangan']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
