<?php
require_once __DIR__ . '/../includes/auth.php';
$pegawaiId = requirePegawai();

$pageTitle  = 'Absensi';
$activeMenu = 'absensi';

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$namaHari  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
$statusInfo = [
    'hadir'       => ['label' => 'Hadir',       'badge' => 'bg-success'],
    'sakit'       => ['label' => 'Sakit',       'badge' => 'bg-warning text-dark'],
    'tidak_masuk' => ['label' => 'Tidak Masuk', 'badge' => 'bg-danger'],
    'cuti'        => ['label' => 'Cuti',        'badge' => 'bg-primary'],
];

$hariIni = date('Y-m-d');

// ================= ABSEN MASUK / PULANG =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $kembali = 'index.php';

    if (!in_array($aksi, ['masuk', 'pulang', 'cuti'], true)) {
        header("Location: $kembali"); exit;
    }
    // Cuti: 1 kali per bulan, untuk hari ini, selama belum ada absensi hari ini
    if ($aksi === 'cuti') {
        try {
            $stmt = $pdo->prepare("SELECT id FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
            $stmt->execute(['p' => $pegawaiId, 't' => $hariIni]);
            if ($stmt->fetch()) {
                $_SESSION['flash_error'] = 'Absensi hari ini sudah tercatat, jadi cuti tidak bisa diajukan.';
            } elseif (($sudah = cutiBulanIni($pdo, $pegawaiId, $hariIni)) !== null) {
                $_SESSION['flash_error'] = 'Jatah cuti bulan ini sudah dipakai pada ' . date('d-m-Y', strtotime($sudah)) . '.';
            } else {
                $pdo->prepare("INSERT INTO absensi (pegawai_id, tanggal, status, dicatat_oleh) VALUES (:p, :t, 'cuti', :u)")
                    ->execute(['p' => $pegawaiId, 't' => $hariIni, 'u' => $_SESSION['user_id']]);
                logActivity($pdo, 'tambah', 'absensi', 'Pengajuan cuti tanggal ' . $hariIni);
                $_SESSION['flash_success'] = 'Cuti hari ini tercatat. Jatah cuti bulan ini sudah terpakai.';
            }
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = 'Cuti gagal disimpan. Coba lagi.';
        }
        header("Location: $kembali"); exit;
    }
    // Aturan utama: absen hanya bisa 05.00 sampai 20.00 (dicek di server, bukan hanya di layar)
    if (!dalamJamAbsen()) {
        $_SESSION['flash_error'] = 'Absen hanya bisa dilakukan pukul 05.00 sampai 20.00.';
        header("Location: $kembali"); exit;
    }

    $sekarang = date('H:i:s');
    $stmt = $pdo->prepare("SELECT id, status, jam_masuk, jam_pulang FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
    $stmt->execute(['p' => $pegawaiId, 't' => $hariIni]);
    $row = $stmt->fetch();

    try {
        if ($aksi === 'masuk') {
            $telat  = hitungTelatMenit($sekarang);
            $lembur = hitungLemburMenit($sekarang, null); // sisi pagi saja; sisi sore dihitung saat pulang
            if ($row) {
                if ($row['jam_masuk'] !== null) {
                    $_SESSION['flash_error'] = 'Anda sudah absen masuk pukul ' . formatWaktu($row['jam_masuk']) . '.';
                    header("Location: $kembali"); exit;
                }
                if ($row['status'] !== 'hadir') {
                    $_SESSION['flash_error'] = 'Absensi hari ini sudah ditandai ' . $statusInfo[$row['status']]['label'] . ' oleh admin.';
                    header("Location: $kembali"); exit;
                }
                $pdo->prepare("UPDATE absensi SET jam_masuk = :j, telat_menit = :t, lembur_menit = :l, dicatat_oleh = :u WHERE id = :id AND jam_masuk IS NULL")
                    ->execute(['j' => $sekarang, 't' => $telat, 'l' => $lembur, 'u' => $_SESSION['user_id'], 'id' => $row['id']]);
            } else {
                $pdo->prepare("INSERT INTO absensi (pegawai_id, tanggal, status, jam_masuk, telat_menit, lembur_menit, dicatat_oleh)
                    VALUES (:p, :tgl, 'hadir', :j, :t, :l, :u)")
                    ->execute(['p' => $pegawaiId, 'tgl' => $hariIni, 'j' => $sekarang, 't' => $telat, 'l' => $lembur, 'u' => $_SESSION['user_id']]);
            }
            logActivity($pdo, 'tambah', 'absensi', 'Absen masuk pukul ' . formatWaktu($sekarang) . ($telat > 0 ? ', telat ' . formatJamMenit($telat) : ''));
            $_SESSION['flash_success'] = 'Absen masuk tercatat pukul ' . formatWaktu($sekarang) . '.'
                . ($telat > 0 ? ' Telat ' . formatJamMenit($telat) . '.' : '');
        } else {
            if (!$row || $row['jam_masuk'] === null || $row['status'] !== 'hadir') {
                $_SESSION['flash_error'] = 'Absen pulang hanya bisa setelah absen masuk.';
                header("Location: $kembali"); exit;
            }
            if ($row['jam_pulang'] !== null) {
                $_SESSION['flash_error'] = 'Anda sudah absen pulang pukul ' . formatWaktu($row['jam_pulang']) . '.';
                header("Location: $kembali"); exit;
            }
            // Absen pulang hanya 17.00 sampai 20.00 (dicek di server)
            if (!dalamJamPulang()) {
                $_SESSION['flash_error'] = 'Absen pulang hanya bisa dilakukan pukul 17.00 sampai 20.00.';
                header("Location: $kembali"); exit;
            }
            $lembur = hitungLemburMenit($row['jam_masuk'], $sekarang);
            $pdo->prepare("UPDATE absensi SET jam_pulang = :j, lembur_menit = :l WHERE id = :id AND jam_pulang IS NULL")
                ->execute(['j' => $sekarang, 'l' => $lembur, 'id' => $row['id']]);
            logActivity($pdo, 'edit', 'absensi', 'Absen pulang pukul ' . formatWaktu($sekarang) . ($lembur > 0 ? ', lembur ' . formatJamMenit($lembur) : ''));
            $_SESSION['flash_success'] = 'Absen pulang tercatat pukul ' . formatWaktu($sekarang) . '.'
                . ($lembur > 0 ? ' Lembur hari ini ' . formatJamMenit($lembur) . '.' : '');
        }
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Absen gagal disimpan. Coba lagi.';
    }
    header("Location: $kembali"); exit;
}

// ================= DATA TAMPILAN =================
$stmt = $pdo->prepare("SELECT p.nama, p.nip, j.nama_jabatan FROM pegawai p LEFT JOIN jabatan j ON j.id = p.jabatan_id WHERE p.id = :id");
$stmt->execute(['id' => $pegawaiId]);
$pegawai = $stmt->fetch();

$stmt = $pdo->prepare("SELECT status, jam_masuk, jam_pulang, telat_menit, lembur_menit FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
$stmt->execute(['p' => $pegawaiId, 't' => $hariIni]);
$hariIniRow = $stmt->fetch() ?: null;

$sudahMasuk  = $hariIniRow && $hariIniRow['jam_masuk'] !== null;
$sudahPulang = $hariIniRow && $hariIniRow['jam_pulang'] !== null;
$diblokir    = $hariIniRow && $hariIniRow['status'] !== 'hadir'; // admin menandai sakit / tidak masuk / cuti
$jamBuka     = dalamJamAbsen();
$cutiTerpakai = cutiBulanIni($pdo, $pegawaiId, $hariIni); // tanggal cuti bulan ini, atau null
$jamPulang   = dalamJamPulang();

$filterBulan = min(12, max(1, (int)($_GET['bulan'] ?? date('n'))));
$filterTahun = (int)($_GET['tahun'] ?? date('Y'));
if ($filterTahun < 2000 || $filterTahun > 2100) $filterTahun = (int)date('Y');
$awal  = sprintf('%04d-%02d-01', $filterTahun, $filterBulan);
$akhir = date('Y-m-d', strtotime($awal . ' +1 month'));

$stmt = $pdo->prepare("SELECT tanggal, status, jam_masuk, jam_pulang, telat_menit, lembur_menit
    FROM absensi WHERE pegawai_id = :p AND tanggal >= :a AND tanggal < :b ORDER BY tanggal DESC");
$stmt->execute(['p' => $pegawaiId, 'a' => $awal, 'b' => $akhir]);
$riwayat = $stmt->fetchAll();
$ring = ringkasanAbsensi($pdo, $pegawaiId, $filterBulan, $filterTahun);

$detikSekarang = (int)date('G') * 3600 + (int)date('i') * 60 + (int)date('s');
$tanggalLabel  = $namaHari[(int)date('w')] . ', ' . date('j') . ' ' . $namaBulan[(int)date('n')] . ' ' . date('Y');

require_once __DIR__ . '/../includes/employee_header.php';
?>

<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="alert alert-success alert-dismissible fade show" role="status"><?= htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert"><?= htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>

<div class="emp-hello">
  <div class="fw-semibold fs-5"><?= htmlspecialchars($pegawai['nama'] ?? $user['nama']) ?></div>
  <div class="text-muted small">NIP <?= htmlspecialchars($pegawai['nip'] ?? '-') ?> &middot; <?= htmlspecialchars($pegawai['nama_jabatan'] ?? '-') ?></div>
</div>

<section class="emp-card mb-4" aria-labelledby="judulAbsenHariIni">
  <h2 class="visually-hidden" id="judulAbsenHariIni">Absen hari ini</h2>
  <div class="text-center">
    <div class="text-muted"><?= htmlspecialchars($tanggalLabel) ?></div>
    <div class="emp-clock" id="jamSekarang" aria-live="off"><?= date('H:i:s') ?></div>
    <div class="emp-window" id="infoJam" role="status"></div>
  </div>

  <div class="emp-today">
    <div><span class="emp-today-label">Masuk</span><strong><?= $sudahMasuk ? formatWaktu($hariIniRow['jam_masuk']) : '-' ?></strong></div>
    <div><span class="emp-today-label">Pulang</span><strong><?= $sudahPulang ? formatWaktu($hariIniRow['jam_pulang']) : '-' ?></strong></div>
    <div><span class="emp-today-label">Telat</span><strong><?= $hariIniRow ? formatJamMenit((int)$hariIniRow['telat_menit']) : '0:00' ?></strong></div>
    <div><span class="emp-today-label">Lembur</span><strong><?= $hariIniRow ? formatJamMenit((int)$hariIniRow['lembur_menit']) : '0:00' ?></strong></div>
  </div>

  <?php if ($diblokir): ?>
    <div class="alert alert-warning mb-0" role="status">
      Absensi hari ini ditandai <strong><?= $statusInfo[$hariIniRow['status']]['label'] ?></strong> oleh admin, jadi absen masuk dan pulang ditutup.
    </div>
  <?php else: ?>
    <div class="row g-3">
      <div class="col-6">
        <form method="post">
          <input type="hidden" name="aksi" value="masuk">
          <button type="submit" id="btnMasuk" class="btn btn-success emp-btn w-100" <?= (!$jamBuka || $sudahMasuk) ? 'disabled' : '' ?>>
            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Absen Masuk</span>
          </button>
        </form>
      </div>
      <div class="col-6">
        <form method="post">
          <input type="hidden" name="aksi" value="pulang">
          <button type="submit" id="btnPulang" class="btn btn-primary emp-btn w-100" <?= (!$jamPulang || !$sudahMasuk || $sudahPulang) ? 'disabled' : '' ?>>
            <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Absen Pulang</span>
          </button>
        </form>
      </div>
    </div>
    <?php if (!$hariIniRow): ?>
      <div class="emp-cuti">
        <?php if ($cutiTerpakai === null): ?>
          <form method="post" data-konfirmasi="Hari ini dicatat sebagai cuti dan jatah cuti bulan ini habis. Cuti tidak memotong gaji." data-judul="Ajukan cuti hari ini?" data-tipe="info" data-ikon="bi-calendar2-heart" data-ok="Ya, ajukan cuti" data-batal="Batal" data-memuat="Menyimpan...">
            <input type="hidden" name="aksi" value="cuti">
            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-calendar2-heart" aria-hidden="true"></i> Ajukan cuti hari ini <small class="text-muted">(sisa 1 kali bulan ini)</small></button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> Jatah cuti bulan ini sudah dipakai pada <?= date('d-m-Y', strtotime($cutiTerpakai)) ?>. Jika tidak masuk lagi, admin mencatatnya sebagai Tidak Masuk.</p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <p class="emp-rule mb-0">
    Absen masuk dibuka pukul <strong>05.00 sampai 20.00</strong>. Absen pulang dibuka pukul <strong>17.00 sampai 20.00</strong> dan hanya setelah Anda absen masuk.
    Masuk setelah 07.30 dihitung telat. Datang sebelum 07.30 dan pulang setelah 17.00 dihitung lembur. Masuk pukul 07.30 dan pulang pukul 17.00 tidak mendapat lembur.
    Setiap pegawai mendapat 1 kali cuti per bulan. Jika lupa absen, hubungi admin: koreksi bisa dilakukan mulai hari berikutnya.
  </p>
</section>

<section class="emp-card" aria-labelledby="judulRiwayat">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h2 class="h5 mb-0" id="judulRiwayat">Riwayat Absensi</h2>
    <form method="get" class="d-flex gap-2">
      <label class="visually-hidden" for="bulan">Bulan</label>
      <select class="form-select" id="bulan" name="bulan" onchange="this.form.submit()">
        <?php foreach ($namaBulan as $no => $nm): ?>
          <option value="<?= $no ?>" <?= $no == $filterBulan ? 'selected' : '' ?>><?= $nm ?></option>
        <?php endforeach; ?>
      </select>
      <label class="visually-hidden" for="tahun">Tahun</label>
      <select class="form-select" id="tahun" name="tahun" onchange="this.form.submit()">
        <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 4; $y--): ?>
          <option value="<?= $y ?>" <?= $y == $filterTahun ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </form>
  </div>

  <div class="row g-2 mb-3">
    <div class="col-6 col-md"><div class="emp-stat"><span>Hadir</span><strong><?= $ring['hadir'] ?> hari</strong></div></div>
    <div class="col-6 col-md"><div class="emp-stat"><span>Sakit</span><strong><?= $ring['sakit'] ?> hari</strong></div></div>
    <div class="col-6 col-md"><div class="emp-stat"><span>Cuti</span><strong><?= $ring['cuti'] ?> hari</strong></div></div>
    <div class="col-6 col-md"><div class="emp-stat"><span>Tidak Masuk</span><strong><?= $ring['tidak_masuk'] ?> hari</strong></div></div>
    <div class="col-6 col-md"><div class="emp-stat"><span>Total Telat</span><strong><?= formatJamMenit($ring['telat_menit']) ?></strong></div></div>
    <div class="col-12 col-md"><div class="emp-stat"><span>Total Lembur</span><strong><?= formatJamMenit($ring['lembur_menit']) ?></strong></div></div>
  </div>

  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Tanggal</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Lembur</th></tr></thead>
      <tbody>
      <?php if (!$riwayat): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada absensi pada <?= $namaBulan[$filterBulan] ?> <?= $filterTahun ?>.</td></tr>
      <?php endif; ?>
      <?php foreach ($riwayat as $r): $ts = strtotime($r['tanggal']); ?>
        <tr>
          <td class="text-nowrap"><?= $namaHari[(int)date('w', $ts)] ?>, <?= date('j', $ts) ?> <?= $namaBulan[(int)date('n', $ts)] ?></td>
          <td><span class="badge <?= $statusInfo[$r['status']]['badge'] ?>"><?= $statusInfo[$r['status']]['label'] ?></span></td>
          <td><?= formatWaktu($r['jam_masuk']) ?></td>
          <td><?= formatWaktu($r['jam_pulang']) ?></td>
          <td class="<?= $r['telat_menit'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= formatJamMenit((int)$r['telat_menit']) ?></td>
          <td class="<?= $r['lembur_menit'] > 0 ? 'text-success fw-semibold' : 'text-muted' ?>"><?= formatJamMenit((int)$r['lembur_menit']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  // Jam mengikuti waktu server (WIB), bukan jam perangkat
  const mulai = <?= $detikSekarang ?>, t0 = performance.now();
  const BUKA = <?= ABSEN_BUKA_MENIT ?>, TUTUP = <?= ABSEN_TUTUP_MENIT ?>, PULANG = <?= ABSEN_PULANG_BUKA_MENIT ?>;
  const sudahMasuk = <?= $sudahMasuk ? 'true' : 'false' ?>, sudahPulang = <?= $sudahPulang ? 'true' : 'false' ?>;
  const btnMasuk = document.getElementById('btnMasuk'), btnPulang = document.getElementById('btnPulang');
  const jam = document.getElementById('jamSekarang'), info = document.getElementById('infoJam');
  const dua = n => String(n).padStart(2, '0');

  function tick() {
    const d = Math.floor(mulai + (performance.now() - t0) / 1000) % 86400;
    jam.textContent = dua(Math.floor(d / 3600)) + ':' + dua(Math.floor(d % 3600 / 60)) + ':' + dua(d % 60);
    const menit = Math.floor(d / 60);
    const buka = menit >= BUKA && menit <= TUTUP;
    if (btnMasuk)  btnMasuk.disabled  = !(buka && !sudahMasuk);
    const bukaPulang = menit >= PULANG && menit <= TUTUP;
    if (btnPulang) btnPulang.disabled = !(bukaPulang && sudahMasuk && !sudahPulang);
    let teks;
    if (menit < BUKA) teks = 'Absen belum dibuka. Dibuka pukul 05.00.';
    else if (menit > TUTUP) teks = 'Absen sudah ditutup (05.00 sampai 20.00).';
    else if (!sudahMasuk) teks = 'Absen masuk dibuka sampai 20.00';
    else if (sudahPulang) teks = 'Absen hari ini selesai.';
    else if (menit < PULANG) teks = 'Absen pulang dibuka pukul 17.00.';
    else teks = 'Absen pulang dibuka sampai 20.00';
    info.textContent = teks;
    info.className = 'emp-window ' + (((buka && !sudahMasuk) || (bukaPulang && sudahMasuk && !sudahPulang)) ? 'buka' : 'tutup');
  }
  tick();
  setInterval(tick, 1000);
})();
</script>

<?php require_once __DIR__ . '/../includes/employee_footer.php'; ?>
