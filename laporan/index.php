<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin', 'super_admin']);

$pageTitle  = 'Laporan Penggajian';
$activeMenu = 'laporan';
$user = currentUser();

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$namaBank = [
    'bca' => 'BCA', 'mandiri' => 'Bank Mandiri', 'bri' => 'BRI', 'bni' => 'BNI',
    'bsi' => 'BSI', 'cimb' => 'CIMB Niaga', 'permata' => 'Bank Permata',
    'danamon' => 'Bank Danamon', 'ocbc' => 'OCBC NISP', 'seabank' => 'SeaBank',
    'jago' => 'Bank Jago', 'jenius' => 'Jenius (BTPN)',
];

$filterBulan = (int)($_GET['bulan'] ?? date('n'));
$filterTahun = (int)($_GET['tahun'] ?? date('Y'));

$stmt = $pdo->prepare("SELECT g.*, p.nama AS nama_pegawai, p.nik, j.nama_jabatan
    FROM penggajian g
    JOIN pegawai p ON p.id = g.pegawai_id
    LEFT JOIN jabatan j ON j.id = g.jabatan_id
    WHERE g.periode_bulan=:b AND g.periode_tahun=:t
    ORDER BY p.nama ASC");
$stmt->execute(['b' => $filterBulan, 't' => $filterTahun]);
$dataLaporan = $stmt->fetchAll();

$totalGajiPeriode = array_sum(array_column($dataLaporan, 'total_gaji'));
$absensiPeriode   = ringkasanAbsensiPeriode($pdo, $filterBulan, $filterTahun);

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
  <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h5 class="mb-0">Laporan Penggajian</h5>
      <div class="d-flex gap-2 flex-wrap">
        <form class="d-flex gap-2" method="get">
          <select class="form-select form-select-sm" name="bulan" onchange="this.form.submit()">
            <?php foreach ($namaBulan as $no => $nm): ?>
              <option value="<?= $no ?>" <?= $no==$filterBulan?'selected':'' ?>><?= $nm ?></option>
            <?php endforeach; ?>
          </select>
          <select class="form-select form-select-sm" name="tahun" onchange="this.form.submit()">
            <?php for ($y = date('Y')+1; $y >= date('Y')-3; $y--): ?>
              <option value="<?= $y ?>" <?= $y==$filterTahun?'selected':'' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>
        </form>
        <a href="export.php?bulan=<?= $filterBulan ?>&tahun=<?= $filterTahun ?>" class="btn btn-success btn-sm">
          <i class="bi bi-file-earmark-excel"></i> Export Excel
        </a>
        <?php if ($user['role'] === 'super_admin'): ?>
          <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImport">
            <i class="bi bi-file-earmark-arrow-up"></i> Import Excel
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>NIK</th><th>Nama Pegawai</th><th>Jabatan</th><th>Gaji Pokok</th><th>Tunj. Jabatan</th>
            <th>Tunj. Makan</th><th>Tunj. Transport</th><th>Lembur</th><th>Total Potongan</th><th>Total Gaji</th><th>Bank / Rekening</th><th>Kehadiran</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($dataLaporan)): ?>
          <tr><td colspan="12" class="text-center text-muted py-4">Tidak ada data penggajian pada periode ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($dataLaporan as $g):
          $totalPotongan = $g['potongan_absen']+$g['potongan_telat']+$g['potongan_bpjs']+$g['potongan_pajak'];
          $ab = $absensiPeriode[$g['pegawai_id']] ?? ringkasanKosong(); ?>
          <tr>
            <td><?= htmlspecialchars($g['nik']) ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($g['nama_pegawai']) ?></td>
            <td><?= htmlspecialchars($g['nama_jabatan'] ?? '-') ?></td>
            <td><?= formatRupiah($g['gaji_pokok']) ?></td>
            <td><?= formatRupiah($g['tunjangan_jabatan']) ?></td>
            <td><?= formatRupiah($g['tunjangan_makan']) ?></td>
            <td><?= formatRupiah($g['tunjangan_transport']) ?></td>
            <td class="text-success"><?= formatRupiah($g['tambahan_lembur']) ?>
              <div class="small text-muted"><?= formatJamMenit((int)$g['lembur_menit']) ?> jam</div>
            </td>
            <td class="text-danger"><?= formatRupiah($totalPotongan) ?>
              <div class="small text-muted">Pajak <?= formatRupiah($g['potongan_pajak']) ?> &middot; BPJS <?= formatRupiah($g['potongan_bpjs']) ?></div>
              <div class="small text-muted">Telat <?= formatJamMenit((int)$g['telat_menit']) ?> jam &middot; Tidak masuk <?= formatRupiah($g['potongan_absen']) ?></div>
            </td>
            <td class="fw-bold text-success"><?= formatRupiah($g['total_gaji']) ?></td>
            <td>
              <?= htmlspecialchars($namaBank[$g['bank_penerima']] ?? '-') ?>
              <?php if (!empty($g['no_rekening'])): ?>
                <div class="small font-monospace text-muted"><?= htmlspecialchars(formatRekening($g['no_rekening'])) ?></div>
              <?php endif; ?>
            </td>
            <td class="small text-nowrap">
              <span class="text-success fw-semibold"><?= $ab['hadir'] ?> H</span> &middot;
              <span class="text-warning-emphasis fw-semibold"><?= $ab['sakit'] ?> S</span> &middot;
              <span class="<?= $ab['tidak_masuk'] > 0 ? 'text-danger' : 'text-muted' ?> fw-semibold"><?= $ab['tidak_masuk'] ?> TM</span> &middot;
              <span class="<?= $ab['cuti'] > 0 ? 'text-primary' : 'text-muted' ?> fw-semibold"><?= $ab['cuti'] ?> C</span> &middot;
              <span class="<?= $ab['telat_menit'] > 0 ? 'text-warning-emphasis' : 'text-muted' ?> fw-semibold">Telat <?= formatJamMenit($ab['telat_menit']) ?></span> &middot;
              <span class="<?= $ab['lembur_menit'] > 0 ? 'text-success' : 'text-muted' ?> fw-semibold">Lembur <?= formatJamMenit($ab['lembur_menit']) ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <?php if (!empty($dataLaporan)): ?>
        <tfoot>
          <tr class="table-light fw-bold">
            <td colspan="9" class="text-end">Total Keseluruhan</td>
            <td class="text-success"><?= formatRupiah($totalGajiPeriode) ?></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>

<?php if ($user['role'] === 'super_admin'): ?>
<div class="modal fade" id="modalImport" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="import.php" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title">Import Laporan dari Excel</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">
          File Excel harus mengikuti format hasil export sistem ini (kolom NIK, Nama Pegawai, Jabatan,
          Gaji Pokok, Tunjangan Jabatan, Tunjangan Makan, Tunjangan Transport, Potongan Tidak Masuk, Potongan Telat,
          Potongan BPJS, Potongan Pajak, Bank Penerima, Periode Bulan, Periode Tahun).
        </p>
        <p class="small text-muted">
          Saat import, Potongan BPJS (2,7%) dan Potongan Pajak (10%) dihitung ulang otomatis dari Gaji Pokok, dan rekening
          tujuan memakai rekening SeaBank di Data Pegawai. Kolom lain di sebelah kanan (No. Rekening, Hadir, Sakit, Tidak Masuk) diabaikan.
        </p>
        <input type="file" class="form-control" name="file_excel" accept=".xlsx" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Import</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
