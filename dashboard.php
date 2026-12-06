<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
if (($_SESSION['role'] ?? '') === 'user') {
    header('Location: ' . homeUrl());
    exit;
}

$pageTitle  = 'Beranda';
$activeMenu = 'beranda';
$user = currentUser();

$bulanIni = (int)date('n');
$tahunIni = (int)date('Y');
$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

if ($user['role'] === 'admin') {
    $totalPegawai   = $pdo->query("SELECT COUNT(*) c FROM pegawai WHERE status='aktif'")->fetch()['c'];
    $totalJabatan   = $pdo->query("SELECT COUNT(*) c FROM jabatan")->fetch()['c'];

    $stmt = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(total_gaji),0) total FROM penggajian WHERE periode_bulan=:b AND periode_tahun=:t");
    $stmt->execute(['b' => $bulanIni, 't' => $tahunIni]);
    $rowGaji = $stmt->fetch();

    // Absensi hari ini + pegawai yang rekening SeaBank-nya belum diisi
    $hariIni = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT status, COUNT(*) c FROM absensi WHERE tanggal = :t GROUP BY status");
    $stmt->execute(['t' => $hariIni]);
    $absenHariIni = ['hadir' => 0, 'sakit' => 0, 'tidak_masuk' => 0, 'cuti' => 0];
    foreach ($stmt->fetchAll() as $r) {
        $absenHariIni[$r['status']] = (int)$r['c'];
    }
    $absenBelum = max(0, (int)$totalPegawai - array_sum($absenHariIni));
    $tanpaRekening = (int)$pdo->query("SELECT COUNT(*) c FROM pegawai WHERE status='aktif' AND (no_rekening IS NULL OR no_rekening = '')")->fetch()['c'];

    $recentPegawai = $pdo->query("SELECT p.*, j.nama_jabatan FROM pegawai p LEFT JOIN jabatan j ON j.id=p.jabatan_id ORDER BY p.created_at DESC LIMIT 5")->fetchAll();
} else {
    $totalLaporan = $pdo->query("SELECT COUNT(*) c FROM penggajian")->fetch()['c'];
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_gaji),0) total FROM penggajian WHERE periode_bulan=:b AND periode_tahun=:t");
    $stmt->execute(['b' => $bulanIni, 't' => $tahunIni]);
    $totalGajiBulanIni = $stmt->fetch()['total'];

    $recentLog = $pdo->query("SELECT * FROM log_aktivitas ORDER BY created_at DESC LIMIT 8")->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>
<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="alert alert-success alert-dismissible fade show" role="status"><?= htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>

<div class="mb-4">
  <h4 class="mb-1">Selamat datang, <?= htmlspecialchars($user['nama']) ?> 👋</h4>
  <p class="text-muted mb-0">
    Berikut ringkasan data periode <?= $namaBulan[$bulanIni] ?> <?= $tahunIni ?>.
  </p>
</div>

<?php if ($user['role'] === 'admin'): ?>
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="stat-card bg-grad-1">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small opacity-75">Total Pegawai Aktif</div>
            <h3 class="mb-0"><?= (int)$totalPegawai ?></h3>
          </div>
          <div class="icon-box"><i class="bi bi-people"></i></div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card bg-grad-2">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small opacity-75">Total Jabatan</div>
            <h3 class="mb-0"><?= (int)$totalJabatan ?></h3>
          </div>
          <div class="icon-box"><i class="bi bi-diagram-3"></i></div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card bg-grad-3">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small opacity-75">Total Gaji Bulan Ini</div>
            <h5 class="mb-0"><?= formatRupiah($rowGaji['total']) ?></h5>
            <div class="small opacity-75"><?= (int)$rowGaji['c'] ?> slip digenerate</div>
          </div>
          <div class="icon-box"><i class="bi bi-cash-stack"></i></div>
        </div>
      </div>
    </div>
  </div>

  <?php if ($tanpaRekening > 0): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
      <span><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <strong><?= $tanpaRekening ?> pegawai aktif</strong> belum punya rekening SeaBank, jadi gajinya belum bisa diproses.</span>
      <a class="btn btn-sm btn-outline-dark" href="<?= BASE_URL ?>pegawai/index.php">Lengkapi di Data Pegawai</a>
    </div>
  <?php endif; ?>

  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h6 class="mb-0">Absensi Hari Ini <span class="text-muted fw-normal">(<?= date('d M Y') ?>)</span></h6>
        <a href="<?= BASE_URL ?>absensi/index.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-calendar-check" aria-hidden="true"></i> Kelola Absensi</a>
      </div>
      <div class="row g-3">
        <div class="col-6 col-lg"><div class="absensi-tile tile-hadir"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div><div class="absensi-tile-angka"><?= $absenHariIni['hadir'] ?></div><div class="absensi-tile-label">Hadir</div></div></div></div>
        <div class="col-6 col-lg"><div class="absensi-tile tile-sakit"><i class="bi bi-thermometer-half" aria-hidden="true"></i><div><div class="absensi-tile-angka"><?= $absenHariIni['sakit'] ?></div><div class="absensi-tile-label">Sakit</div></div></div></div>
        <div class="col-6 col-lg"><div class="absensi-tile tile-tidak"><i class="bi bi-x-circle-fill" aria-hidden="true"></i><div><div class="absensi-tile-angka"><?= $absenHariIni['tidak_masuk'] ?></div><div class="absensi-tile-label">Tidak Masuk</div></div></div></div>
        <div class="col-6 col-lg"><div class="absensi-tile tile-cuti"><i class="bi bi-calendar2-heart" aria-hidden="true"></i><div><div class="absensi-tile-angka"><?= $absenHariIni['cuti'] ?></div><div class="absensi-tile-label">Cuti</div></div></div></div>
        <div class="col-6 col-lg"><div class="absensi-tile tile-belum"><i class="bi bi-dash-circle" aria-hidden="true"></i><div><div class="absensi-tile-angka"><?= $absenBelum ?></div><div class="absensi-tile-label">Belum Diisi</div></div></div></div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <h6 class="mb-3">Pegawai Terbaru Ditambahkan</h6>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Nama</th><th>NIK</th><th>Jabatan</th><th>Ditambahkan</th></tr></thead>
          <tbody>
          <?php if (empty($recentPegawai)): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada data pegawai.</td></tr>
          <?php endif; ?>
          <?php foreach ($recentPegawai as $p): ?>
            <tr>
              <td><?= htmlspecialchars($p['nama']) ?></td>
              <td><?= htmlspecialchars($p['nik']) ?></td>
              <td><?= htmlspecialchars($p['nama_jabatan'] ?? '-') ?></td>
              <td><?= date('d M Y', strtotime($p['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-md-6">
      <div class="stat-card bg-grad-1">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small opacity-75">Total Data Penggajian</div>
            <h3 class="mb-0"><?= (int)$totalLaporan ?></h3>
          </div>
          <div class="icon-box"><i class="bi bi-file-earmark-bar-graph"></i></div>
        </div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="stat-card bg-grad-4">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small opacity-75">Total Gaji Bulan Ini</div>
            <h5 class="mb-0"><?= formatRupiah($totalGajiBulanIni) ?></h5>
          </div>
          <div class="icon-box"><i class="bi bi-cash-coin"></i></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0">Log Aktivitas Terbaru</h6>
        <a href="<?= BASE_URL ?>log/index.php" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
      </div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Waktu</th><th>User</th><th>Aksi</th><th>Modul</th><th>Keterangan</th></tr></thead>
          <tbody>
          <?php if (empty($recentLog)): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada aktivitas.</td></tr>
          <?php endif; ?>
          <?php foreach ($recentLog as $l): ?>
            <tr>
              <td><?= date('d M Y H:i', strtotime($l['created_at'])) ?></td>
              <td><?= htmlspecialchars($l['nama_user']) ?></td>
              <td><span class="badge bg-secondary"><?= htmlspecialchars($l['aksi']) ?></span></td>
              <td><?= htmlspecialchars($l['modul']) ?></td>
              <td><?= htmlspecialchars($l['keterangan']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
