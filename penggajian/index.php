<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

$pageTitle  = 'Penggajian Pegawai';
$activeMenu = 'penggajian';

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

// Daftar bank penerima gaji yang bisa dipilih (kode => [nama, warna badge, inisial])
$daftarBank = [
    'bca'      => ['nama' => 'BCA',                 'warna' => '#00529C', 'inisial' => 'BCA'],
    'mandiri'  => ['nama' => 'Bank Mandiri',         'warna' => '#003D79', 'inisial' => 'MDR'],
    'bri'      => ['nama' => 'BRI',                  'warna' => '#00529C', 'inisial' => 'BRI'],
    'bni'      => ['nama' => 'BNI',                  'warna' => '#F37021', 'inisial' => 'BNI'],
    'bsi'      => ['nama' => 'BSI',                  'warna' => '#00A651', 'inisial' => 'BSI'],
    'cimb'     => ['nama' => 'CIMB Niaga',           'warna' => '#7A1E1E', 'inisial' => 'CIMB'],
    'permata'  => ['nama' => 'Bank Permata',         'warna' => '#8DC63F', 'inisial' => 'PRM'],
    'danamon'  => ['nama' => 'Bank Danamon',         'warna' => '#DA1F26', 'inisial' => 'DNM'],
    'ocbc'     => ['nama' => 'OCBC NISP',            'warna' => '#E4032E', 'inisial' => 'NISP'],
    'seabank'  => ['nama' => 'SeaBank',              'warna' => '#EE4D2D', 'inisial' => 'SEA'],
    'jago'     => ['nama' => 'Bank Jago',            'warna' => '#FFB800', 'inisial' => 'JAGO'],
    'jenius'   => ['nama' => 'Jenius (BTPN)',        'warna' => '#00A19A', 'inisial' => 'JNS'],
];

// ---- SIMPAN (tambah / edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'simpan') {
    $id                  = $_POST['id'] ?? '';
    $pegawai_id          = $_POST['pegawai_id'];
    $periode_bulan       = (int)$_POST['periode_bulan'];
    $periode_tahun       = (int)$_POST['periode_tahun'];

    // SEMUA kolom terintegrasi dihitung di server dari data pegawai, jabatan, dan absensi (nilai kiriman form diabaikan)
    $stmtPeg = $pdo->prepare("SELECT p.jabatan_id, j.gaji_pokok, j.tunjangan_jabatan
        FROM pegawai p LEFT JOIN jabatan j ON j.id = p.jabatan_id WHERE p.id = :id");
    $stmtPeg->execute(['id' => (int)$pegawai_id]);
    $dataPeg = $stmtPeg->fetch();
    $jabatan_id          = $dataPeg['jabatan_id'] ?? null;
    $gaji_pokok          = (float)($dataPeg['gaji_pokok'] ?? 0);
    $tunjangan_jabatan   = (float)($dataPeg['tunjangan_jabatan'] ?? 0);
    $tunjangan_makan     = round($gaji_pokok * TARIF_TUNJ_MAKAN);
    $tunjangan_transport = round($gaji_pokok * TARIF_TUNJ_TRANSPORT);
    $ringAbsen           = ringkasanAbsensi($pdo, (int)$pegawai_id, $periode_bulan, $periode_tahun);
    $potongan_absen      = hitungPotonganTidakMasuk($gaji_pokok, $ringAbsen['tidak_masuk']);
    $potongan_telat      = hitungPotonganTelat($gaji_pokok, $ringAbsen['telat_menit']);
    $tambahan_lembur     = hitungTambahanLembur($gaji_pokok, $ringAbsen['lembur_menit']);
    $telat_menit         = $ringAbsen['telat_menit'];
    $lembur_menit        = $ringAbsen['lembur_menit'];
    // BPJS (2,7%) dan pajak (10%) selalu dihitung ulang di server dari gaji pokok; nilai kiriman form diabaikan
    $potongan_bpjs       = hitungBpjs($gaji_pokok);
    $potongan_pajak      = hitungPajak($gaji_pokok);
    $keterangan          = trim($_POST['keterangan']);

    $total = $gaji_pokok + $tunjangan_jabatan + $tunjangan_makan + $tunjangan_transport + $tambahan_lembur
           - $potongan_absen - $potongan_telat - $potongan_bpjs - $potongan_pajak;
    $total = max(0, $total); // gaji tidak boleh minus, batas bawah 0

    if (!$pegawai_id || !$periode_bulan || !$periode_tahun) {
        $_SESSION['flash_error'] = 'Pegawai dan periode wajib diisi.';
        header('Location: index.php'); exit;
    }

    // Gaji selalu ditransfer ke rekening SeaBank pegawai (dari Data Pegawai); salinannya disimpan di slip
    $stmtRek = $pdo->prepare("SELECT nama, no_rekening FROM pegawai WHERE id = :id");
    $stmtRek->execute(['id' => $pegawai_id]);
    $pegRek = $stmtRek->fetch();
    if (!$pegRek) {
        $_SESSION['flash_error'] = 'Pegawai tidak ditemukan.';
        header('Location: index.php'); exit;
    }
    if (!$dataPeg || !$dataPeg['jabatan_id']) {
        $_SESSION['flash_error'] = "Pegawai {$pegRek['nama']} belum punya jabatan, sehingga gaji pokok belum bisa dihitung. Lengkapi di Data Pegawai.";
        header('Location: index.php'); exit;
    }
    $no_rekening = (string)$pegRek['no_rekening'];
    if (validasiRekeningSeabank($no_rekening) !== null) {
        $_SESSION['flash_error'] = "Pegawai {$pegRek['nama']} belum punya rekening SeaBank yang valid. Lengkapi dulu di menu Data Pegawai.";
        header('Location: index.php'); exit;
    }
    $bank_penerima = 'seabank';

    try {
        if ($id) {
            $stmt = $pdo->prepare("UPDATE penggajian SET pegawai_id=:p, jabatan_id=:j, periode_bulan=:pb, periode_tahun=:pt,
                gaji_pokok=:gp, tunjangan_jabatan=:tj, tunjangan_makan=:tm, tunjangan_transport=:tt, tambahan_lembur=:tl,
                potongan_absen=:pa, potongan_telat=:ptl, potongan_bpjs=:pbj, potongan_pajak=:ppj,
                telat_menit=:tmn, lembur_menit=:lmn,
                total_gaji=:total, bank_penerima=:bank, no_rekening=:rek, keterangan=:ket WHERE id=:id");
            $stmt->execute(['p'=>$pegawai_id,'j'=>$jabatan_id,'pb'=>$periode_bulan,'pt'=>$periode_tahun,
                'gp'=>$gaji_pokok,'tj'=>$tunjangan_jabatan,'tm'=>$tunjangan_makan,'tt'=>$tunjangan_transport,
                'pa'=>$potongan_absen,'ptl'=>$potongan_telat,'pbj'=>$potongan_bpjs,'ppj'=>$potongan_pajak,'tl'=>$tambahan_lembur,'tmn'=>$telat_menit,'lmn'=>$lembur_menit,
                'total'=>$total,'bank'=>$bank_penerima,'rek'=>$no_rekening,'ket'=>$keterangan,'id'=>$id]);
            logActivity($pdo, 'edit', 'penggajian', "Mengubah data penggajian ID $id periode $periode_bulan/$periode_tahun");
            $_SESSION['flash_success'] = 'Data penggajian berhasil diperbarui.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO penggajian (pegawai_id, jabatan_id, periode_bulan, periode_tahun,
                gaji_pokok, tunjangan_jabatan, tunjangan_makan, tunjangan_transport, tambahan_lembur, potongan_absen, potongan_telat,
                potongan_bpjs, potongan_pajak, telat_menit, lembur_menit, total_gaji, bank_penerima, no_rekening, keterangan, dibuat_oleh)
                VALUES (:p,:j,:pb,:pt,:gp,:tj,:tm,:tt,:tl,:pa,:ptl,:pbj,:ppj,:tmn,:lmn,:total,:bank,:rek,:ket,:oleh)");
            $stmt->execute(['p'=>$pegawai_id,'j'=>$jabatan_id,'pb'=>$periode_bulan,'pt'=>$periode_tahun,
                'gp'=>$gaji_pokok,'tj'=>$tunjangan_jabatan,'tm'=>$tunjangan_makan,'tt'=>$tunjangan_transport,
                'pa'=>$potongan_absen,'ptl'=>$potongan_telat,'pbj'=>$potongan_bpjs,'ppj'=>$potongan_pajak,'tl'=>$tambahan_lembur,'tmn'=>$telat_menit,'lmn'=>$lembur_menit,
                'total'=>$total,'bank'=>$bank_penerima,'rek'=>$no_rekening,'ket'=>$keterangan,'oleh'=>$_SESSION['user_id']]);
            logActivity($pdo, 'tambah', 'penggajian', "Menambahkan data penggajian periode $periode_bulan/$periode_tahun");
            $_SESSION['flash_success'] = 'Data penggajian berhasil ditambahkan.';
        }
    } catch (PDOException $e) {
        $_SESSION['flash_error'] = 'Gagal menyimpan: pegawai ini sudah punya slip gaji di periode tersebut.';
    }
    header('Location: index.php');
    exit;
}

// ---- HAPUS ----
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM penggajian WHERE id=:id");
    $stmt->execute(['id' => $id]);
    logActivity($pdo, 'hapus', 'penggajian', "Menghapus data penggajian ID $id");
    $_SESSION['flash_success'] = 'Data penggajian berhasil dihapus.';
    header('Location: index.php');
    exit;
}

$daftarPegawai = $pdo->query("SELECT p.id, p.nama, p.nik, p.no_rekening, p.jabatan_id, j.nama_jabatan, j.gaji_pokok, j.tunjangan_jabatan
    FROM pegawai p LEFT JOIN jabatan j ON j.id=p.jabatan_id WHERE p.status='aktif' ORDER BY p.nama")->fetchAll();

$filterBulan = (int)($_GET['bulan'] ?? date('n'));
$filterTahun = (int)($_GET['tahun'] ?? date('Y'));

$stmt = $pdo->prepare("SELECT g.*, p.nama AS nama_pegawai, p.nik, j.nama_jabatan
    FROM penggajian g
    JOIN pegawai p ON p.id = g.pegawai_id
    LEFT JOIN jabatan j ON j.id = g.jabatan_id
    WHERE g.periode_bulan=:b AND g.periode_tahun=:t
    ORDER BY p.nama ASC");
$stmt->execute(['b' => $filterBulan, 't' => $filterTahun]);
$dataPenggajian = $stmt->fetchAll();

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
      <h5 class="mb-0">Data Penggajian</h5>
      <div class="d-flex gap-2">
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
        <button class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#modalGaji" onclick="bukaTambah()">
          <i class="bi bi-plus-lg"></i> Tambah Penggajian
        </button>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>Pegawai</th><th>Jabatan</th><th>Gaji Pokok</th><th>Tunj. Jabatan</th><th>Tunj. Makan</th><th>Tunj. Transport</th><th>Lembur</th>
            <th>Potongan</th><th>Total Gaji</th><th>Bank</th><th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($dataPenggajian)): ?>
          <tr><td colspan="11" class="text-center text-muted py-4">Belum ada data penggajian periode ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($dataPenggajian as $g):
          $totalPotongan = $g['potongan_absen']+$g['potongan_telat']+$g['potongan_bpjs']+$g['potongan_pajak'];
          $bankInfo = $daftarBank[$g['bank_penerima']] ?? null; ?>
          <tr>
            <td class="fw-semibold"><?= htmlspecialchars($g['nama_pegawai']) ?><div class="small text-muted"><?= htmlspecialchars($g['nik']) ?></div></td>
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
              <?php if ($bankInfo): ?>
                <?php $isSea = $g['bank_penerima'] === 'seabank'; ?>
                <span class="badge-bank-kecil <?= $isSea ? 'badge-seabank' : '' ?>" <?= $isSea ? '' : 'style="background:' . $bankInfo['warna'] . '"' ?>><?= htmlspecialchars($bankInfo['inisial']) ?></span>
                <?php if (!empty($g['no_rekening'])): ?>
                  <span class="small d-block font-monospace text-muted"><?= htmlspecialchars(formatRekening($g['no_rekening'])) ?></span>
                <?php else: ?>
                  <span class="small d-block text-muted"><?= htmlspecialchars($bankInfo['nama']) ?></span>
                <?php endif; ?>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <button type="button" class="btn btn-sm btn-outline-success" title="Lihat Slip Gaji (PDF)" aria-label="Lihat slip gaji <?= htmlspecialchars($g['nama_pegawai']) ?>"
                onclick="lihatSlip(<?= $g['id'] ?>, '<?= htmlspecialchars(addslashes($g['nama_pegawai']), ENT_QUOTES) ?>')"
                data-bs-toggle="modal" data-bs-target="#modalSlip">
                <i class="bi bi-file-earmark-pdf"></i>
              </button>
              <button class="btn btn-sm btn-outline-warning" onclick='bukaEdit(<?= json_encode($g) ?>)'
                data-bs-toggle="modal" data-bs-target="#modalGaji">
                <i class="bi bi-pencil"></i>
              </button>
              <a class="btn btn-sm btn-outline-danger" href="index.php?hapus=<?= $g['id'] ?>&bulan=<?= $filterBulan ?>&tahun=<?= $filterTahun ?>"
                 data-konfirmasi="Data penggajian ini akan dihapus:" data-nama="<?= htmlspecialchars($g['nama_pegawai']) ?>" data-judul="Hapus data penggajian?" data-tipe="bahaya" data-ok="Ya, hapus" data-batal="Batal" data-memuat="Menghapus..." data-detail="Slip gaji periode ini ikut hilang|Tindakan ini tidak bisa dibatalkan">
                <i class="bi bi-trash"></i>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Preview Slip Gaji (PDF ditampilkan di dalam halaman, bukan langsung download) -->
<div class="modal fade" id="modalSlip" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content" style="height:88vh;">
      <div class="modal-header py-2">
        <h6 class="modal-title mb-0" id="modalSlipTitle">Slip Gaji</h6>
        <div class="ms-auto d-flex align-items-center gap-2">
          <a id="linkBukaTabBaru" href="#" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-box-arrow-up-right"></i> Buka di Tab Baru
          </a>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>
      <div class="modal-body p-0">
        <iframe id="iframeSlip" src="" style="width:100%; height:100%; border:0;" title="Slip Gaji"></iframe>
      </div>
    </div>
  </div>
</div>

<!-- Modal Tambah/Edit -->
<div class="modal fade" id="modalGaji" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" method="post" id="formGaji">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="f_id">
      <input type="hidden" name="jabatan_id" id="f_jabatan_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalGajiTitle">Tambah Penggajian</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="stepData">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Nama Pegawai</label>
            <select class="form-select" id="f_pegawai" name="pegawai_id" onchange="autofillJabatan()" required>
              <option value="">- Pilih Pegawai -</option>
              <?php foreach ($daftarPegawai as $p): ?>
                <option value="<?= $p['id'] ?>"
                  data-jabatan-id="<?= $p['jabatan_id'] ?>"
                  data-jabatan-nama="<?= htmlspecialchars($p['nama_jabatan'] ?? '-') ?>"
                  data-nama="<?= htmlspecialchars($p['nama']) ?>"
                  data-rekening="<?= htmlspecialchars($p['no_rekening'] ?? '') ?>"
                  data-gaji-pokok="<?= $p['gaji_pokok'] ?? 0 ?>"
                  data-tunjangan-jabatan="<?= $p['tunjangan_jabatan'] ?? 0 ?>">
                  <?= htmlspecialchars($p['nama']) ?> (<?= htmlspecialchars($p['nik']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Jabatan</label>
            <input type="text" class="form-control" id="f_jabatan_nama" readonly placeholder="Otomatis terisi">
          </div>

          <div class="col-md-3">
            <label class="form-label">Periode Bulan</label>
            <select class="form-select" name="periode_bulan" id="f_bulan" onchange="muatAbsensi()">
              <?php foreach ($namaBulan as $no => $nm): ?>
                <option value="<?= $no ?>" <?= $no==$filterBulan?'selected':'' ?>><?= $nm ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Periode Tahun</label>
            <input type="number" class="form-control" name="periode_tahun" id="f_tahun" value="<?= $filterTahun ?>" onchange="muatAbsensi()">
          </div>
          <div class="col-md-3">
            <label class="form-label">Gaji Pokok <span class="text-muted small">(otomatis)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="gaji_pokok" id="f_gaji_pokok" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label">Tunjangan Jabatan <span class="text-muted small">(otomatis)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="tunjangan_jabatan" id="f_tunj_jabatan" readonly>
          </div>
          <div class="col-12">
            <div class="rekap-absen" id="boxAbsensi" aria-live="polite">
              <div class="d-flex flex-wrap align-items-center gap-2">
                <strong class="small me-1">Absensi periode ini (otomatis)</strong>
                <span class="badge bg-success">Hadir <span id="abHadir">-</span></span>
                <span class="badge bg-warning text-dark">Sakit <span id="abSakit">-</span></span>
                <span class="badge bg-danger">Tidak masuk <span id="abTidak">-</span></span>
                <span class="badge bg-primary">Cuti <span id="abCuti">-</span></span>
                <span class="badge bg-secondary">Telat <span id="abTelat">-</span></span>
                <span class="badge bg-info text-dark">Lembur <span id="abLembur">-</span></span>
              </div>
              <div class="small text-muted mt-1" id="abKet">Pilih pegawai untuk melihat absensinya.</div>
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Tunjangan Makan <span class="text-muted small">(otomatis 20%)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="tunjangan_makan" id="f_tunj_makan" readonly>
          </div>

          <div class="col-md-4">
            <label class="form-label">Tunjangan Transport <span class="text-muted small">(otomatis 15%)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="tunjangan_transport" id="f_tunj_transport" readonly>
          </div>
          <div class="col-md-4">
            <label class="form-label">Tambahan Lembur <span class="text-muted small">(otomatis)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="tambahan_lembur" id="f_lembur" value="0" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label">Potongan Tidak Masuk <span class="text-muted small">(otomatis)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="potongan_absen" id="f_pot_absen" value="0" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label">Potongan Telat <span class="text-muted small">(otomatis)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="potongan_telat" id="f_pot_telat" value="0" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label">Potongan BPJS <span class="text-muted small">(otomatis 2,7%)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="potongan_bpjs" id="f_pot_bpjs" value="0" readonly>
          </div>

          <div class="col-md-3">
            <label class="form-label">Potongan Pajak <span class="text-muted small">(otomatis 10%)</span></label>
            <input type="text" class="form-control bg-light angka-readonly" name="potongan_pajak" id="f_pot_pajak" value="0" readonly>
          </div>
          <div class="col-12">
            <label class="form-label">Keterangan</label>
            <input type="text" class="form-control" name="keterangan" id="f_ket">
          </div>
          <div class="col-12">
            <div class="alert alert-info mb-0 d-flex justify-content-between">
              <span>Estimasi Total Gaji</span>
              <strong id="totalPreview">Rp 0</strong>
            </div>
          </div>
        </div>
        </div>
        <!-- ===== STEP 2: Rekening tujuan (SeaBank pegawai) ===== -->
        <div id="stepBank" style="display:none;">
          <p class="text-muted small mb-3">Gaji ditransfer ke rekening SeaBank pegawai. Nomornya diambil dari Data Pegawai.</p>
          <div id="kartuRekening"></div>
        </div>
      </div>
      <div class="modal-footer d-flex justify-content-between">
        <button type="button" class="btn btn-light" id="btnBatal" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-light" id="btnKembali" style="display:none;" onclick="keStepData()"><i class="bi bi-arrow-left"></i> Kembali</button>
        <button type="button" class="btn btn-primary" id="btnSelanjutnya" onclick="keStepBank()">Selanjutnya <i class="bi bi-arrow-right"></i></button>
        <button type="submit" class="btn btn-success" id="btnSimpanGaji" style="display:none;" disabled>Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
const TARIF_PAJAK = <?= TARIF_PAJAK ?>;   // 10% dari gaji pokok
const TARIF_BPJS  = <?= TARIF_BPJS ?>;    // 2,7% dari gaji pokok
const HARI_KERJA  = <?= HARI_KERJA_BULANAN ?>;
const JAM_KERJA   = <?= JAM_KERJA_HARIAN ?>;
const TARIF_TUNJ_MAKAN     = <?= TARIF_TUNJ_MAKAN ?>;
const TARIF_TUNJ_TRANSPORT = <?= TARIF_TUNJ_TRANSPORT ?>;
const FAKTOR_LEMBUR = <?= FAKTOR_LEMBUR ?>;
let modeEdit = false;

function formatAngka(el) {
  el.value = el.value.toString().replace(/\D/g,'') === '' ? '0' : new Intl.NumberFormat('id-ID').format(el.value.toString().replace(/\D/g,''));
}
document.querySelectorAll('.angka').forEach(el => {
  el.addEventListener('input', () => formatAngka(el));
});

function angkaMurni(id) {
  return parseFloat((document.getElementById(id).value || '0').toString().replace(/\D/g,'')) || 0;
}

// Ambil Gaji Pokok & Tunjangan Jabatan dari Data Jabatan (via pegawai yang dipilih),
// lalu otomatis hitung Tunjangan Makan (20%), Tunjangan Transport (15%), BPJS (2,7%) dan Pajak (10%) dari Gaji Pokok.
function autofillJabatan() {
  const sel = document.getElementById('f_pegawai');
  const opt = sel.options[sel.selectedIndex];
  document.getElementById('f_jabatan_id').value = opt.dataset.jabatanId || '';
  document.getElementById('f_jabatan_nama').value = opt.dataset.jabatanNama || '-';
  document.getElementById('f_gaji_pokok').value = new Intl.NumberFormat('id-ID').format(opt.dataset.gajiPokok || 0);
  document.getElementById('f_tunj_jabatan').value = new Intl.NumberFormat('id-ID').format(opt.dataset.tunjanganJabatan || 0);
  hitungTunjanganOtomatis();
  muatAbsensi();
}

function hitungPotonganOtomatis() {
  const gajiPokok = angkaMurni('f_gaji_pokok');
  document.getElementById('f_pot_bpjs').value  = new Intl.NumberFormat('id-ID').format(Math.round(gajiPokok * TARIF_BPJS));
  document.getElementById('f_pot_pajak').value = new Intl.NumberFormat('id-ID').format(Math.round(gajiPokok * TARIF_PAJAK));
}

function hitungTunjanganOtomatis() {
  const gajiPokok = angkaMurni('f_gaji_pokok');
  const tunjMakan = Math.round(gajiPokok * TARIF_TUNJ_MAKAN);
  const tunjTransport = Math.round(gajiPokok * TARIF_TUNJ_TRANSPORT);
  document.getElementById('f_tunj_makan').value = new Intl.NumberFormat('id-ID').format(tunjMakan);
  document.getElementById('f_tunj_transport').value = new Intl.NumberFormat('id-ID').format(tunjTransport);
  hitungPotonganOtomatis();
  hitungTotal();
}

function hitungTotal() {
  let total = angkaMurni('f_gaji_pokok') + angkaMurni('f_tunj_jabatan') + angkaMurni('f_tunj_makan') + angkaMurni('f_tunj_transport') + angkaMurni('f_lembur')
    - angkaMurni('f_pot_absen') - angkaMurni('f_pot_telat') - angkaMurni('f_pot_bpjs') - angkaMurni('f_pot_pajak');
  if (total < 0) total = 0; // gaji tidak boleh minus
  document.getElementById('totalPreview').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(total);
}

// ===== Absensi pegawai pada periode yang dipilih: mengisi potongan tidak masuk, potongan telat, dan tambahan lembur otomatis =====
const fmtJamMenit = m => Math.floor(m / 60) + ':' + String(m % 60).padStart(2, '0');

function tulisAbsensi(h, s, t, tl, lb, c) {
  document.getElementById('abCuti').textContent = c === undefined ? '-' : c;
  document.getElementById('abHadir').textContent = h;
  document.getElementById('abSakit').textContent = s;
  document.getElementById('abTidak').textContent = t;
  document.getElementById('abTelat').textContent = tl;
  document.getElementById('abLembur').textContent = lb;
}

function setNilaiAbsensi(tidakMasuk, telatMenit, lemburMenit) {
  const gajiPokok = angkaMurni('f_gaji_pokok');
  const upahMenit = gajiPokok / HARI_KERJA / JAM_KERJA / 60;
  const nf = new Intl.NumberFormat('id-ID');
  document.getElementById('f_pot_absen').value = nf.format(Math.round(gajiPokok / HARI_KERJA * tidakMasuk));
  document.getElementById('f_pot_telat').value = nf.format(Math.round(upahMenit * telatMenit));
  document.getElementById('f_lembur').value    = nf.format(Math.round(upahMenit * lemburMenit * FAKTOR_LEMBUR));
  hitungTotal();
}

async function muatAbsensi() {
  const peg   = document.getElementById('f_pegawai').value;
  const bulan = document.getElementById('f_bulan').value;
  const tahun = document.getElementById('f_tahun').value;
  const ket   = document.getElementById('abKet');
  if (!peg || !bulan || !tahun) {
    tulisAbsensi('-', '-', '-', '-', '-');
    setNilaiAbsensi(0, 0, 0);
    ket.textContent = 'Pilih pegawai untuk melihat absensinya.';
    return;
  }
  ket.textContent = 'Memuat absensi...';
  try {
    const url = 'absensi_ringkas.php?pegawai_id=' + encodeURIComponent(peg) + '&bulan=' + encodeURIComponent(bulan) + '&tahun=' + encodeURIComponent(tahun);
    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
    if (!res.ok) throw new Error('gagal');
    const d = await res.json();
    // Abaikan jawaban usang kalau pilihan sudah berubah selagi menunggu
    if (document.getElementById('f_pegawai').value !== peg || document.getElementById('f_bulan').value !== bulan || document.getElementById('f_tahun').value !== tahun) return;
    tulisAbsensi(d.hadir, d.sakit, d.tidak_masuk, fmtJamMenit(d.telat_menit), fmtJamMenit(d.lembur_menit), d.cuti);
    setNilaiAbsensi(d.tidak_masuk, d.telat_menit, d.lembur_menit);
    const kosong = d.hadir + d.sakit + d.tidak_masuk + (d.cuti || 0) + d.telat_menit + d.lembur_menit === 0;
    ket.textContent = 'Upah per jam = gaji pokok / ' + HARI_KERJA + ' hari / ' + JAM_KERJA + ' jam. Tidak masuk: gaji pokok / ' + HARI_KERJA + ' x hari. Telat dipotong sesuai menit telat; lembur dibayar x' + FAKTOR_LEMBUR + '. Sakit tidak dipotong.'
      + (kosong ? ' Belum ada absensi tercatat pada periode ini.' : '');
  } catch (err) {
    tulisAbsensi('-', '-', '-', '-', '-');
    ket.textContent = 'Absensi tidak bisa dimuat di layar ini, tetapi semua potongan dan lembur tetap dihitung otomatis dari absensi saat disimpan.';
  }
}

// ===== Navigasi wizard 2 langkah: Data Gaji -> Rekening Tujuan =====
function keStepBank() {
  const pegawai = document.getElementById('f_pegawai').value;
  if (!pegawai) { PS.info({ judul: 'Pegawai belum dipilih', pesan: 'Pilih pegawai dulu sebelum lanjut ke rekening tujuan.', ikon: 'bi-person-exclamation' }).then(function () { document.getElementById('f_pegawai').focus(); }); return; }
  tampilkanRekening();
  document.getElementById('stepData').style.display = 'none';
  document.getElementById('stepBank').style.display = 'block';
  document.getElementById('btnBatal').style.display = 'none';
  document.getElementById('btnSelanjutnya').style.display = 'none';
  document.getElementById('btnKembali').style.display = 'inline-block';
  document.getElementById('btnSimpanGaji').style.display = 'inline-block';
}

function keStepData() {
  document.getElementById('stepBank').style.display = 'none';
  document.getElementById('stepData').style.display = 'block';
  document.getElementById('btnKembali').style.display = 'none';
  document.getElementById('btnSimpanGaji').style.display = 'none';
  document.getElementById('btnBatal').style.display = 'inline-block';
  document.getElementById('btnSelanjutnya').style.display = 'inline-block';
}

// Tampilkan rekening SeaBank pegawai terpilih; tombol Simpan mati kalau rekening belum ada
function tampilkanRekening() {
  const sel  = document.getElementById('f_pegawai');
  const opt  = sel.options[sel.selectedIndex];
  const rek  = (opt && opt.dataset.rekening) || '';
  const nama = (opt && opt.dataset.nama) || '';
  const box  = document.getElementById('kartuRekening');
  box.replaceChildren();
  if (rek) {
    const kartu = document.createElement('div');
    kartu.className = 'rekening-kartu';
    const badge = document.createElement('span');
    badge.className = 'badge-bank-kecil badge-seabank';
    badge.textContent = 'SEA';
    const isi = document.createElement('div');
    const judul = document.createElement('div');
    judul.className = 'small text-muted';
    judul.textContent = 'SeaBank a.n. ' + nama;
    const nomor = document.createElement('div');
    nomor.className = 'rekening-nomor font-monospace';
    nomor.textContent = rek.replace(/(.{4})/g, '$1 ').trim();
    isi.append(judul, nomor);
    kartu.append(badge, isi);
    box.append(kartu);
  } else {
    const al = document.createElement('div');
    al.className = 'alert alert-warning mb-0';
    al.append('Pegawai ini belum punya rekening SeaBank, jadi gaji belum bisa disimpan. Lengkapi dulu di ');
    const a = document.createElement('a');
    a.href = '../pegawai/index.php';
    a.textContent = 'Data Pegawai';
    al.append(a, '.');
    box.append(al);
  }
  document.getElementById('btnSimpanGaji').disabled = !rek;
}

function bukaTambah() {
  modeEdit = false;
  document.getElementById('modalGajiTitle').innerText = 'Tambah Penggajian';
  document.getElementById('formGaji').reset();
  document.getElementById('f_id').value = '';
  document.getElementById('f_jabatan_id').value = '';
  document.getElementById('f_jabatan_nama').value = '';
  ['f_gaji_pokok','f_tunj_jabatan','f_tunj_makan','f_tunj_transport','f_lembur','f_pot_absen','f_pot_telat','f_pot_bpjs','f_pot_pajak'].forEach(id => document.getElementById(id).value = '0');
  keStepData();
  hitungTotal();
  muatAbsensi();
}

function lihatSlip(id, nama) {
  const url = 'slip.php?id=' + id;
  document.getElementById('modalSlipTitle').innerText = 'Slip Gaji - ' + nama;
  document.getElementById('iframeSlip').src = url;
  document.getElementById('linkBukaTabBaru').href = url;
}

// Hentikan iframe (stop request PDF) saat modal preview ditutup
document.getElementById('modalSlip').addEventListener('hidden.bs.modal', function () {
  document.getElementById('iframeSlip').src = '';
});

function bukaEdit(data) {
  modeEdit = true;
  document.getElementById('modalGajiTitle').innerText = 'Edit Penggajian';
  keStepData();
  document.getElementById('f_id').value = data.id;
  document.getElementById('f_pegawai').value = data.pegawai_id;
  document.getElementById('f_jabatan_id').value = data.jabatan_id ?? '';
  document.getElementById('f_jabatan_nama').value = data.nama_jabatan ?? '-';
  document.getElementById('f_bulan').value = data.periode_bulan;
  document.getElementById('f_tahun').value = data.periode_tahun;
  document.getElementById('f_gaji_pokok').value = new Intl.NumberFormat('id-ID').format(data.gaji_pokok);
  document.getElementById('f_tunj_jabatan').value = new Intl.NumberFormat('id-ID').format(data.tunjangan_jabatan);
  document.getElementById('f_tunj_makan').value = new Intl.NumberFormat('id-ID').format(data.tunjangan_makan);
  document.getElementById('f_tunj_transport').value = new Intl.NumberFormat('id-ID').format(data.tunjangan_transport);
  document.getElementById('f_lembur').value = new Intl.NumberFormat('id-ID').format(data.tambahan_lembur ?? 0);
  document.getElementById('f_pot_absen').value = new Intl.NumberFormat('id-ID').format(data.potongan_absen);
  document.getElementById('f_pot_telat').value = new Intl.NumberFormat('id-ID').format(data.potongan_telat);
  document.getElementById('f_ket').value = data.keterangan ?? '';
  hitungPotonganOtomatis();   // BPJS & pajak selalu mengikuti aturan terbaru saat disimpan
  hitungTotal();
  muatAbsensi();         // tampilkan rekap absensi, potongan tersimpan tidak ditimpa
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
