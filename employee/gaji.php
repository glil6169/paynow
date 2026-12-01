<?php
require_once __DIR__ . '/../includes/auth.php';
$pegawaiId = requirePegawai();

$pageTitle  = 'Gaji';
$activeMenu = 'gaji';

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

$stmt = $pdo->prepare("SELECT g.*, j.nama_jabatan FROM penggajian g
    LEFT JOIN jabatan j ON j.id = g.jabatan_id
    WHERE g.pegawai_id = :p ORDER BY g.periode_tahun DESC, g.periode_bulan DESC");
$stmt->execute(['p' => $pegawaiId]);
$slip = $stmt->fetchAll();

require_once __DIR__ . '/../includes/employee_header.php';
?>

<h1 class="h4 mb-3">Slip Gaji</h1>

<?php if (!$slip): ?>
  <div class="emp-card text-center text-muted py-5">
    <i class="bi bi-receipt fs-1" aria-hidden="true"></i>
    <p class="mb-0 mt-2">Belum ada slip gaji. Slip muncul setelah admin memproses gaji Anda.</p>
  </div>
<?php else: ?>
  <div class="accordion" id="daftarSlip">
  <?php foreach ($slip as $i => $g):
    $pendapatan = $g['gaji_pokok'] + $g['tunjangan_jabatan'] + $g['tunjangan_makan'] + $g['tunjangan_transport'] + $g['tambahan_lembur'];
    $potongan   = $g['potongan_absen'] + $g['potongan_telat'] + $g['potongan_bpjs'] + $g['potongan_pajak'];
    $idItem = 'slip' . (int)$g['id']; ?>
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse"
          data-bs-target="#<?= $idItem ?>" aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="<?= $idItem ?>">
          <span class="fw-semibold me-auto"><?= $namaBulan[(int)$g['periode_bulan']] ?> <?= (int)$g['periode_tahun'] ?></span>
          <span class="fw-bold text-success ms-3"><?= formatRupiah($g['total_gaji']) ?></span>
        </button>
      </h2>
      <div id="<?= $idItem ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#daftarSlip">
        <div class="accordion-body">
          <div class="row g-4">
            <div class="col-md-6">
              <h3 class="h6 text-uppercase text-muted">Pendapatan</h3>
              <table class="table table-sm mb-0">
                <tr><td>Gaji Pokok</td><td class="text-end"><?= formatRupiah($g['gaji_pokok']) ?></td></tr>
                <tr><td>Tunjangan Jabatan</td><td class="text-end"><?= formatRupiah($g['tunjangan_jabatan']) ?></td></tr>
                <tr><td>Tunjangan Makan</td><td class="text-end"><?= formatRupiah($g['tunjangan_makan']) ?></td></tr>
                <tr><td>Tunjangan Transport</td><td class="text-end"><?= formatRupiah($g['tunjangan_transport']) ?></td></tr>
                <tr><td>Lembur <span class="text-muted small">(<?= formatJamMenit((int)$g['lembur_menit']) ?>)</span></td><td class="text-end"><?= formatRupiah($g['tambahan_lembur']) ?></td></tr>
                <tr class="fw-semibold"><td>Jumlah Pendapatan</td><td class="text-end"><?= formatRupiah($pendapatan) ?></td></tr>
              </table>
            </div>
            <div class="col-md-6">
              <h3 class="h6 text-uppercase text-muted">Potongan</h3>
              <table class="table table-sm mb-0">
                <tr><td>Tidak Masuk</td><td class="text-end"><?= formatRupiah($g['potongan_absen']) ?></td></tr>
                <tr><td>Telat <span class="text-muted small">(<?= formatJamMenit((int)$g['telat_menit']) ?>)</span></td><td class="text-end"><?= formatRupiah($g['potongan_telat']) ?></td></tr>
                <tr><td>BPJS</td><td class="text-end"><?= formatRupiah($g['potongan_bpjs']) ?></td></tr>
                <tr><td>Pajak</td><td class="text-end"><?= formatRupiah($g['potongan_pajak']) ?></td></tr>
                <tr class="fw-semibold"><td>Jumlah Potongan</td><td class="text-end text-danger"><?= formatRupiah($potongan) ?></td></tr>
              </table>
            </div>
          </div>
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
            <div class="small text-muted">
              Ditransfer ke SeaBank <span class="font-monospace"><?= htmlspecialchars(formatRekening($g['no_rekening'] ?? '')) ?></span>
            </div>
            <a class="btn btn-outline-success btn-sm" href="<?= BASE_URL ?>penggajian/slip.php?id=<?= (int)$g['id'] ?>" target="_blank" rel="noopener">
              <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Unduh slip PDF
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/employee_footer.php'; ?>
