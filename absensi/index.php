<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

$pageTitle  = 'Absensi';
$activeMenu = 'absensi';

$uploadDir = __DIR__ . '/../assets/uploads/absensi/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

const ABSENSI_MAKS_UKURAN     = 25 * 1024 * 1024; // 25 MB per file
const ABSENSI_MAKS_LAMPIRAN   = 5;                // maksimal file per absensi
const ABSENSI_MAKS_KETERANGAN = 1000;             // maksimal karakter keterangan

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$hariSingkat = [1=>'Sn','Sl','Rb','Km','Jm','Sb','Mg']; // date('N'): 1=Senin ... 7=Minggu

$statusInfo = [
    'hadir'       => ['label' => 'Hadir',       'ikon' => 'bi-check-circle-fill', 'kode' => 'H'],
    'sakit'       => ['label' => 'Sakit',       'ikon' => 'bi-thermometer-half',  'kode' => 'S'],
    'tidak_masuk' => ['label' => 'Tidak Masuk', 'ikon' => 'bi-x-circle-fill',     'kode' => 'TM'],
    'cuti'        => ['label' => 'Cuti',        'ikon' => 'bi-calendar2-heart',   'kode' => 'C'],
];

// Format lampiran yang diterima. 'cek' = daftar MIME yang boleh menurut isi file (null = hanya cek ekstensi)
$tipeLampiran = [
    'jpg'  => ['mime' => 'image/jpeg',      'cek' => ['image/jpeg']],
    'jpeg' => ['mime' => 'image/jpeg',      'cek' => ['image/jpeg']],
    'png'  => ['mime' => 'image/png',       'cek' => ['image/png']],
    'webp' => ['mime' => 'image/webp',      'cek' => ['image/webp']],
    'gif'  => ['mime' => 'image/gif',       'cek' => ['image/gif']],
    'mp4'  => ['mime' => 'video/mp4',       'cek' => ['video/mp4', 'video/x-m4v']],
    'mov'  => ['mime' => 'video/quicktime', 'cek' => ['video/quicktime', 'video/mp4']],
    'webm' => ['mime' => 'video/webm',      'cek' => ['video/webm']],
    'pdf'  => ['mime' => 'application/pdf', 'cek' => ['application/pdf']],
    'doc'  => ['mime' => 'application/msword', 'cek' => null],
    'docx' => ['mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'cek' => null],
];
$accept = '.' . implode(',.', array_keys($tipeLampiran));

if (!function_exists('e')) {
    function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

function tanggalValid(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

function tanggalIndo(string $t): string
{
    global $namaBulan;
    $ts = strtotime($t);
    return date('j', $ts) . ' ' . $namaBulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

/** Alamat halaman untuk bulan dari sebuah tanggal (dipakai setelah simpan) */
function urlBulanDari(string $tanggal): string
{
    $ts = strtotime($tanggal);
    return 'index.php?bulan=' . (int)date('n', $ts) . '&tahun=' . (int)date('Y', $ts);
}

/** Baca $_FILES['lampiran'] (multi-file), validasi, kembalikan daftar file yang lolos. Pesan masalah masuk ke $errors. */
function kumpulkanFileUpload($berkas, array $tipe, array &$errors): array
{
    $hasil = [];
    if (!$berkas || !isset($berkas['name'])) {
        return $hasil;
    }
    foreach ((array)$berkas['name'] as $i => $nama) {
        $err = $berkas['error'][$i];
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = "File '$nama' melebihi batas upload server (naikkan upload_max_filesize dan post_max_size di php.ini).";
            continue;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $errors[] = "File '$nama' gagal diunggah (kode $err).";
            continue;
        }
        $tmp    = $berkas['tmp_name'][$i];
        $ukuran = (int)$berkas['size'][$i];
        $ext    = strtolower(pathinfo($nama, PATHINFO_EXTENSION));

        if (!isset($tipe[$ext])) {
            $errors[] = "File '$nama': format tidak didukung (boleh: foto, video MP4/MOV/WEBM, PDF, DOC/DOCX).";
            continue;
        }
        if ($ukuran > ABSENSI_MAKS_UKURAN) {
            $errors[] = "File '$nama' lebih dari 25 MB.";
            continue;
        }
        if ($tipe[$ext]['cek'] !== null && class_exists('finfo')) {
            $mimeAsli = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!in_array($mimeAsli, $tipe[$ext]['cek'], true)) {
                $errors[] = "File '$nama': isi file tidak sesuai dengan ekstensinya.";
                continue;
            }
        }
        $hasil[] = ['tmp' => $tmp, 'asli' => $nama, 'ext' => $ext, 'mime' => $tipe[$ext]['mime'], 'ukuran' => $ukuran];
    }
    return $hasil;
}

$hariIni = date('Y-m-d');

// ================= AKSI POST =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Total upload melebihi post_max_size -> PHP mengosongkan $_POST dan $_FILES
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $_SESSION['flash_error'] = 'Total ukuran file melebihi batas server. Kurangi jumlah/ukuran lampiran, atau naikkan post_max_size di php.ini.';
        header('Location: index.php'); exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    // ---- Isi semua hari kerja (Senin-Jumat) yang masih kosong sampai hari ini sebagai HADIR ----
    if ($aksi === 'hadir_bulan') {
        $bulan = min(12, max(1, (int)($_POST['bulan'] ?? 0)));
        $tahun = (int)($_POST['tahun'] ?? 0);
        if ($tahun < 2000 || $tahun > 2100) {
            $_SESSION['flash_error'] = 'Periode tidak valid.';
            header('Location: index.php'); exit;
        }
        $kembali = "index.php?bulan=$bulan&tahun=$tahun";
        $awalBulan = sprintf('%04d-%02d-01', $tahun, $bulan);
        $jumlahHari = (int)date('t', strtotime($awalBulan));
        $pegs = $pdo->query("SELECT id, tanggal_masuk FROM pegawai WHERE status = 'aktif'")->fetchAll();

        $baris = [];
        for ($d = 1; $d <= $jumlahHari; $d++) {
            $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);
            if ($tgl > $hariIni) break;
            if ((int)date('N', strtotime($tgl)) >= 6) continue; // lewati Sabtu & Minggu
            foreach ($pegs as $pg) {
                if (!empty($pg['tanggal_masuk']) && $pg['tanggal_masuk'] > $tgl) continue;
                $baris[] = [$pg['id'], $tgl];
            }
        }

        $jumlah = 0;
        try {
            $pdo->beginTransaction();
            foreach (array_chunk($baris, 300) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), "(?, ?, 'hadir', ?)"));
                $nilai = [];
                foreach ($chunk as [$pid, $tgl]) {
                    $nilai[] = $pid; $nilai[] = $tgl; $nilai[] = $_SESSION['user_id'];
                }
                $st = $pdo->prepare("INSERT IGNORE INTO absensi (pegawai_id, tanggal, status, dicatat_oleh) VALUES $ph");
                $st->execute($nilai);
                $jumlah += $st->rowCount();
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash_error'] = 'Gagal mengisi absensi otomatis. Tidak ada data yang berubah.';
            header("Location: $kembali"); exit;
        }

        if ($jumlah > 0) {
            logActivity($pdo, 'tambah', 'absensi', "Mengisi $jumlah absensi hadir (hari kerja kosong) periode $bulan/$tahun");
            $_SESSION['flash_success'] = "$jumlah sel kosong pada hari kerja diisi Hadir.";
        } else {
            $_SESSION['flash_success'] = 'Tidak ada hari kerja yang kosong, semua sudah terisi.';
        }
        header("Location: $kembali"); exit;
    }

    // ---- Simpan / update absensi SAKIT (dengan keterangan & bukti) atau status lain dari form ----
    if ($aksi === 'simpan') {
        $tanggal = $_POST['tanggal'] ?? '';
        if (!tanggalValid($tanggal) || $tanggal > $hariIni) {
            $_SESSION['flash_error'] = 'Tanggal tidak valid. Absensi tidak bisa diisi untuk tanggal yang belum terjadi.';
            header('Location: index.php'); exit;
        }
        $kembali = urlBulanDari($tanggal);

        $pegawaiId  = (int)($_POST['pegawai_id'] ?? 0);
        $status     = $_POST['status'] ?? '';
        $keterangan = trim($_POST['keterangan'] ?? '');
        $hapusIds   = array_map('intval', (array)($_POST['hapus_lampiran'] ?? []));

        $stmt = $pdo->prepare("SELECT id, nama FROM pegawai WHERE id = :id AND status = 'aktif'");
        $stmt->execute(['id' => $pegawaiId]);
        $pegawai = $stmt->fetch();
        if (!$pegawai) {
            $_SESSION['flash_error'] = 'Pegawai tidak ditemukan atau sudah nonaktif.';
            header("Location: $kembali"); exit;
        }
        if (!isset($statusInfo[$status])) {
            $_SESSION['flash_error'] = 'Pilih status kehadiran: hadir, sakit, atau tidak masuk.';
            header("Location: $kembali"); exit;
        }

        // Absensi & lampiran yang sudah ada (jika ini update)
        $stmt = $pdo->prepare("SELECT id, status FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
        $stmt->execute(['p' => $pegawaiId, 't' => $tanggal]);
        $absenLama = $stmt->fetch();
        $lampiranLama = [];
        if ($absenLama) {
            $stmt = $pdo->prepare("SELECT id, nama_file FROM absensi_lampiran WHERE absensi_id = :a");
            $stmt->execute(['a' => $absenLama['id']]);
            $lampiranLama = $stmt->fetchAll();
        }
        $idLampiranLama = array_map('intval', array_column($lampiranLama, 'id'));

        // Validasi khusus SAKIT: wajib ada keterangan atau bukti
        $fileBaru = [];
        $errors   = [];
        if ($status === 'sakit') {
            if (mb_strlen($keterangan) > ABSENSI_MAKS_KETERANGAN) {
                $errors[] = 'Keterangan maksimal ' . ABSENSI_MAKS_KETERANGAN . ' karakter.';
            }
            $fileBaru = kumpulkanFileUpload($_FILES['lampiran'] ?? null, $tipeLampiran, $errors);
            $sisaLama = count(array_diff($idLampiranLama, $hapusIds));
            $totalLampiran = $sisaLama + count($fileBaru);
            if ($totalLampiran > ABSENSI_MAKS_LAMPIRAN) {
                $errors[] = 'Maksimal ' . ABSENSI_MAKS_LAMPIRAN . ' lampiran per absensi.';
            }
            if (!$errors && $keterangan === '' && $totalLampiran === 0) {
                $errors[] = 'Untuk absen sakit, isi keterangan atau lampirkan minimal satu bukti (foto, video, atau file).';
            }
        }
        if ($errors) {
            $_SESSION['flash_error'] = implode(' ', $errors);
            header("Location: $kembali"); exit;
        }

        $ketSimpan   = ($status === 'sakit' && $keterangan !== '') ? $keterangan : null;
        $fileDihapus = [];
        $fileMasuk   = [];
        try {
            $pdo->beginTransaction();

            if ($absenLama) {
                $absensiId = (int)$absenLama['id'];
                // Status berubah (mis. Hadir -> Sakit): jam masuk/pulang, telat, dan lembur hari itu dikosongkan
                $hapusWaktu = $absenLama['status'] !== $status ? ', jam_masuk = NULL, jam_pulang = NULL, telat_menit = 0, lembur_menit = 0' : '';
                $pdo->prepare("UPDATE absensi SET status = :s, keterangan = :k, dicatat_oleh = :u$hapusWaktu WHERE id = :id")
                    ->execute(['s' => $status, 'k' => $ketSimpan, 'u' => $_SESSION['user_id'], 'id' => $absensiId]);
            } else {
                $pdo->prepare("INSERT INTO absensi (pegawai_id, tanggal, status, keterangan, dicatat_oleh) VALUES (:p, :t, :s, :k, :u)")
                    ->execute(['p' => $pegawaiId, 't' => $tanggal, 's' => $status, 'k' => $ketSimpan, 'u' => $_SESSION['user_id']]);
                $absensiId = (int)$pdo->lastInsertId();
            }

            if ($status !== 'sakit') {
                // Bukan sakit: bukti & keterangan sakit lama dibuang
                foreach ($lampiranLama as $l) {
                    $fileDihapus[] = $l['nama_file'];
                }
                $pdo->prepare("DELETE FROM absensi_lampiran WHERE absensi_id = :a")->execute(['a' => $absensiId]);
            } else {
                $del = $pdo->prepare("DELETE FROM absensi_lampiran WHERE id = :id AND absensi_id = :a");
                foreach ($lampiranLama as $l) {
                    if (in_array((int)$l['id'], $hapusIds, true)) {
                        $del->execute(['id' => $l['id'], 'a' => $absensiId]);
                        $fileDihapus[] = $l['nama_file'];
                    }
                }
                $ins = $pdo->prepare("INSERT INTO absensi_lampiran (absensi_id, nama_asli, nama_file, mime, ukuran) VALUES (:a, :asli, :nf, :mime, :uk)");
                foreach ($fileBaru as $f) {
                    $namaFile = bin2hex(random_bytes(16)) . '.' . $f['ext'];
                    if (!move_uploaded_file($f['tmp'], $uploadDir . $namaFile)) {
                        throw new RuntimeException('Gagal menyimpan file ' . $f['asli']);
                    }
                    $fileMasuk[] = $namaFile;
                    $ins->execute(['a' => $absensiId, 'asli' => mb_substr($f['asli'], 0, 255), 'nf' => $namaFile, 'mime' => $f['mime'], 'uk' => $f['ukuran']]);
                }
            }

            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($fileMasuk as $nf) {
                @unlink($uploadDir . basename($nf));
            }
            $_SESSION['flash_error'] = 'Gagal menyimpan absensi. Pastikan folder assets/uploads/absensi bisa ditulis, lalu coba lagi.';
            header("Location: $kembali"); exit;
        }

        foreach ($fileDihapus as $nf) {
            @unlink($uploadDir . basename($nf));
        }

        $ringkas = $statusInfo[$status]['label'] . ($fileBaru ? ', ' . count($fileBaru) . ' lampiran baru' : '');
        logActivity($pdo, $absenLama ? 'edit' : 'tambah', 'absensi',
            "Absensi {$pegawai['nama']} tanggal " . tanggalIndo($tanggal) . ": $ringkas");
        $_SESSION['flash_success'] = "Absensi {$pegawai['nama']} tanggal " . tanggalIndo($tanggal) . " berhasil disimpan ({$statusInfo[$status]['label']}).";
        header("Location: $kembali"); exit;
    }

    header('Location: index.php'); exit;
}

// ================= DATA TABEL BULANAN =================
$filterBulan = min(12, max(1, (int)($_GET['bulan'] ?? date('n'))));
$filterTahun = (int)($_GET['tahun'] ?? date('Y'));
if ($filterTahun < 2000 || $filterTahun > 2100) {
    $filterTahun = (int)date('Y');
}
$awalBulan  = sprintf('%04d-%02d-01', $filterTahun, $filterBulan);
$akhirBulan = date('Y-m-d', strtotime($awalBulan . ' +1 month'));
$jumlahHari = (int)date('t', strtotime($awalBulan));
$hariTerakhir = sprintf('%04d-%02d-%02d', $filterTahun, $filterBulan, $jumlahHari);
$bulanBelumTerjadi = sprintf('%04d-%02d', $filterTahun, $filterBulan) > date('Y-m');

$stmt = $pdo->prepare("SELECT p.id, p.nik, p.nama, p.tanggal_masuk, j.nama_jabatan
    FROM pegawai p LEFT JOIN jabatan j ON j.id = p.jabatan_id
    WHERE p.status = 'aktif' AND (p.tanggal_masuk IS NULL OR p.tanggal_masuk <= :akhir)
    ORDER BY p.nama ASC");
$stmt->execute(['akhir' => $hariTerakhir]);
$pegawaiList = $stmt->fetchAll();

// grid[pegawai_id][YYYY-MM-DD] = status
$grid = [];
$idSakit = []; // absensi_id => [pegawai_id, tanggal]
$stmt = $pdo->prepare("SELECT id, pegawai_id, tanggal, status, keterangan, jam_masuk, jam_pulang, telat_menit, lembur_menit
    FROM absensi WHERE tanggal >= :a AND tanggal < :b");
$stmt->execute(['a' => $awalBulan, 'b' => $akhirBulan]);
$sakitData = []; // sakitData[pegawai_id][tanggal] = ['keterangan' => ..., 'lampiran' => [...]]
$waktuData = []; // waktuData[pegawai_id][tanggal] = jam masuk/pulang + menit telat/lembur (hanya status hadir)
foreach ($stmt->fetchAll() as $a) {
    $grid[$a['pegawai_id']][$a['tanggal']] = $a['status'];
    if ($a['status'] === 'hadir') {
        $waktuData[$a['pegawai_id']][$a['tanggal']] = [
            'masuk'  => menitDariWaktu($a['jam_masuk'])  === null ? '' : substr($a['jam_masuk'], 0, 5),
            'pulang' => menitDariWaktu($a['jam_pulang']) === null ? '' : substr($a['jam_pulang'], 0, 5),
            'telat'  => (int)$a['telat_menit'],
            'lembur' => (int)$a['lembur_menit'],
        ];
    }
    if ($a['status'] === 'sakit') {
        $idSakit[$a['id']] = [$a['pegawai_id'], $a['tanggal']];
        $sakitData[$a['pegawai_id']][$a['tanggal']] = ['keterangan' => $a['keterangan'] ?? '', 'lampiran' => []];
    }
}
if ($idSakit) {
    $in = implode(',', array_fill(0, count($idSakit), '?'));
    $q = $pdo->prepare("SELECT id, absensi_id, nama_asli, mime, ukuran FROM absensi_lampiran WHERE absensi_id IN ($in) ORDER BY id");
    $q->execute(array_keys($idSakit));
    foreach ($q->fetchAll() as $l) {
        [$pid, $tgl] = $idSakit[$l['absensi_id']];
        $sakitData[$pid][$tgl]['lampiran'][] = ['id' => (int)$l['id'], 'nama' => $l['nama_asli'], 'mime' => $l['mime'], 'ukuran' => (int)$l['ukuran']];
    }
}

// Potongan HTML <option> per status terpilih (dibuat sekali, dipakai ribuan sel)
$opsiStatus = [];
// Opsi C dibuat terpisah: dimatikan untuk pegawai yang jatah cutinya bulan ini sudah dipakai di tanggal lain
foreach (['' => '', 'hadir' => '', 'sakit' => '', 'tidak_masuk' => '', 'cuti' => ''] as $dipilih => $_) {
    foreach ([false, true] as $cutiHabis) {
        $h = '<option value=""' . ($dipilih === '' ? ' selected' : '') . '>&ndash;</option>';
        foreach ($statusInfo as $kode => $si) {
            $mati = ($kode === 'cuti' && $cutiHabis && $dipilih !== 'cuti') ? ' disabled' : '';
            $h .= '<option value="' . $kode . '"' . ($dipilih === $kode ? ' selected' : '') . $mati . '>' . $si['kode'] . '</option>';
        }
        $opsiStatus[$dipilih . '|' . ($cutiHabis ? 1 : 0)] = $h;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="alert alert-success alert-dismissible fade show" role="status"><?= e($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert"><?= e($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <div>
        <h5 class="mb-0">Absensi Pegawai</h5>
        <div class="text-muted small">Klik sel untuk mengubah status. Perubahan tersimpan otomatis.</div>
      </div>
      <div class="d-flex gap-2 flex-wrap align-items-center">
        <form class="d-flex gap-2" method="get" aria-label="Pilih bulan dan tahun">
          <label class="visually-hidden" for="pilihBulan">Bulan</label>
          <select class="form-select btn-touch" id="pilihBulan" name="bulan" onchange="this.form.submit()">
            <?php foreach ($namaBulan as $no => $nm): ?>
              <option value="<?= $no ?>" <?= $no == $filterBulan ? 'selected' : '' ?>><?= $nm ?></option>
            <?php endforeach; ?>
          </select>
          <label class="visually-hidden" for="pilihTahun">Tahun</label>
          <select class="form-select btn-touch" id="pilihTahun" name="tahun" onchange="this.form.submit()">
            <?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 4; $y--): ?>
              <option value="<?= $y ?>" <?= $y == $filterTahun ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>
        </form>
        <?php if (!$bulanBelumTerjadi): ?>
          <form method="post" data-konfirmasi="Semua sel kosong pada hari kerja (Senin sampai Jumat) sampai hari ini diisi HADIR untuk <?= e($namaBulan[$filterBulan]) ?> <?= $filterTahun ?>." data-judul="Isi hari kerja kosong?" data-tipe="peringatan" data-ikon="bi-check2-all" data-ok="Ya, isi Hadir" data-batal="Batal" data-memuat="Mengisi..." data-detail="Sel yang sudah terisi tidak diubah">
            <input type="hidden" name="aksi" value="hadir_bulan">
            <input type="hidden" name="bulan" value="<?= $filterBulan ?>">
            <input type="hidden" name="tahun" value="<?= $filterTahun ?>">
            <button type="submit" class="btn btn-success btn-touch text-nowrap"><i class="bi bi-check2-all" aria-hidden="true"></i> Isi hari kerja kosong = Hadir</button>
          </form>
        <?php endif; ?>
        <a class="btn btn-outline-success btn-touch text-nowrap" href="export.php?mode=bulanan&bulan=<?= $filterBulan ?>&tahun=<?= $filterTahun ?>"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Export Excel</a>
        <button type="button" class="btn btn-outline-primary btn-touch text-nowrap" data-bs-toggle="modal" data-bs-target="#modalImport"><i class="bi bi-file-earmark-arrow-up" aria-hidden="true"></i> Import Excel</button>
      </div>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div class="legend-abs" aria-label="Keterangan warna">
        <span><b class="lg-h">H</b> Hadir</span>
        <span><b class="lg-s">S</b> Sakit</span>
        <span><b class="lg-tm">TM</b> Tidak Masuk</span>
        <span><b class="lg-c">C</b> Cuti (1x/bulan)</span>
        <span class="text-muted">Akhir pekan berlatar abu-abu. Telat dan lembur dihitung otomatis dari jam absen pegawai (masuk 07.30, pulang 17.00).</span>
      </div>
      <div class="simpan-status" id="statusSimpan" role="status" aria-live="polite"></div>
    </div>

    <div class="mb-3" style="max-width:320px;">
      <label class="visually-hidden" for="cariPegawai">Cari pegawai</label>
      <input type="search" class="form-control" id="cariPegawai" placeholder="Cari nama atau NIK..." autocomplete="off">
    </div>

    <div class="abs-wrap">
      <table class="abs-grid" id="tabelAbsensi">
        <thead>
          <tr>
            <th class="col-nama" scope="col">Pegawai</th>
            <?php for ($d = 1; $d <= $jumlahHari; $d++):
              $tgl = sprintf('%04d-%02d-%02d', $filterTahun, $filterBulan, $d);
              $n = (int)date('N', strtotime($tgl)); ?>
              <th scope="col" class="<?= $n >= 6 ? 'wk' : '' ?>"><?= $d ?><small><?= $hariSingkat[$n] ?></small></th>
            <?php endfor; ?>
            <th scope="col" class="sum" title="Jumlah hari hadir">H</th>
            <th scope="col" class="sum" title="Jumlah hari sakit">S</th>
            <th scope="col" class="sum" title="Jumlah hari tidak masuk">TM</th>
            <th scope="col" class="sum" title="Jumlah hari cuti">C</th>
            <th scope="col" class="sum" style="min-width:64px;" title="Total telat sebulan (jam:menit)">Telat<small>j:mm</small></th>
            <th scope="col" class="sum" style="min-width:64px;" title="Total lembur sebulan (jam:menit)">Lembur<small>j:mm</small></th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($pegawaiList)): ?>
          <tr><td colspan="<?= $jumlahHari + 7 ?>" class="text-center text-muted py-4">Belum ada pegawai aktif pada bulan ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($pegawaiList as $p):
          $hitung = ['hadir' => 0, 'sakit' => 0, 'tidak_masuk' => 0, 'cuti' => 0];
          foreach (($grid[$p['id']] ?? []) as $st) { $hitung[$st]++; }
          $totTelat = 0; $totLembur = 0;
          foreach (($waktuData[$p['id']] ?? []) as $w) { $totTelat += $w['telat']; $totLembur += $w['lembur']; } ?>
          <tr data-pid="<?= (int)$p['id'] ?>" data-nama="<?= e($p['nama']) ?>" data-nik="<?= e($p['nik']) ?>" data-cari="<?= e(mb_strtolower($p['nama'] . ' ' . $p['nik'])) ?>">
            <th scope="row" class="col-nama">
              <div class="fw-semibold"><?= e($p['nama']) ?></div>
              <div class="small text-muted fw-normal"><?= e($p['nik']) ?> &middot; <?= e($p['nama_jabatan'] ?? '-') ?></div>
            </th>
            <?php for ($d = 1; $d <= $jumlahHari; $d++):
              $tgl = sprintf('%04d-%02d-%02d', $filterTahun, $filterBulan, $d);
              $n = (int)date('N', strtotime($tgl));
              $st = $grid[$p['id']][$tgl] ?? '';
              $nonaktif = $tgl > $hariIni || (!empty($p['tanggal_masuk']) && $p['tanggal_masuk'] > $tgl); ?>
              <td class="c <?= $n >= 6 ? 'wk' : '' ?>">
                <div class="cw">
                  <select class="sel s-<?= $st !== '' ? $st : 'kosong' ?>" data-pid="<?= (int)$p['id'] ?>" data-tgl="<?= $tgl ?>" data-prev="<?= $st ?>"
                    aria-label="Status <?= e($p['nama']) ?> tanggal <?= $d ?>" <?= $st !== '' ? 'title="' . e($statusInfo[$st]['label']) . '"' : '' ?> <?= $nonaktif ? 'disabled' : '' ?>><?= $opsiStatus[$st . '|' . ($hitung['cuti'] > 0 ? 1 : 0)] ?></select>
                  <?php if ($st === 'sakit'): ?>
                    <button type="button" class="cell-detail cell-sakit" data-pid="<?= (int)$p['id'] ?>" data-tgl="<?= $tgl ?>" title="Lihat keterangan dan bukti sakit" aria-label="Keterangan sakit <?= e($p['nama']) ?> tanggal <?= $d ?>"><i class="bi bi-paperclip" aria-hidden="true"></i></button>
                  <?php elseif ($st === 'hadir'): $w = $waktuData[$p['id']][$tgl] ?? ['masuk'=>'','pulang'=>'','telat'=>0,'lembur'=>0]; ?>
                    <button type="button" class="cell-detail cell-waktu" data-pid="<?= (int)$p['id'] ?>" data-tgl="<?= $tgl ?>"
                      title="Masuk <?= $w['masuk'] ?: '-' ?> &middot; Pulang <?= $w['pulang'] ?: '-' ?> &middot; Telat <?= formatJamMenit($w['telat']) ?> &middot; Lembur <?= formatJamMenit($w['lembur']) ?>"
                      aria-label="Jam kerja <?= e($p['nama']) ?> tanggal <?= $d ?>"><i class="bi bi-clock" aria-hidden="true"></i></button>
                  <?php endif; ?>
                </div>
              </td>
            <?php endfor; ?>
            <td class="sum sum-h"><?= $hitung['hadir'] ?></td>
            <td class="sum sum-s"><?= $hitung['sakit'] ?></td>
            <td class="sum sum-tm"><?= $hitung['tidak_masuk'] ?></td>
            <td class="sum sum-c"><?= $hitung['cuti'] ?></td>
            <td class="sum sum-telat"><?= formatJamMenit($totTelat) ?></td>
            <td class="sum sum-lembur"><?= formatJamMenit($totLembur) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr id="barisKosongCari" hidden><td colspan="<?= $jumlahHari + 7 ?>" class="text-center text-muted py-4">Tidak ada pegawai yang cocok.</td></tr>
        </tbody>
      </table>
    </div>
    <div class="small text-muted mt-2">Memilih <strong>S</strong> membuka form keterangan sakit (wajib isi keterangan atau lampirkan bukti). Ikon klip di sel sakit membuka kembali keterangan dan bukti.</div>
  </div>
</div>

<!-- ===== Modal keterangan sakit ===== -->
<div class="modal fade" id="modalAbsen" tabindex="-1" aria-labelledby="modalAbsenTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" method="post" enctype="multipart/form-data" id="formAbsen" novalidate>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="tanggal" id="f_tanggal">
      <input type="hidden" name="pegawai_id" id="f_pegawai_id">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="modalAbsenTitle">Update Absensi</h5>
          <div class="small text-muted"><span id="f_nama_label"></span> &middot; <span id="f_tanggal_label"></span></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <fieldset class="mb-3">
          <legend class="form-label fs-6 fw-semibold">Status kehadiran</legend>
          <div class="row g-2">
            <?php foreach ($statusInfo as $kode => $si): ?>
              <div class="col-12 col-sm-4">
                <label class="status-radio status-<?= $kode ?>">
                  <input type="radio" name="status" value="<?= $kode ?>" class="visually-hidden" required>
                  <span class="status-card">
                    <i class="bi <?= $si['ikon'] ?>" aria-hidden="true"></i>
                    <span><?= $si['label'] ?></span>
                    <i class="bi bi-check-lg status-tick" aria-hidden="true"></i>
                  </span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <div id="peringatanHapus" class="alert alert-warning small py-2" hidden>
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
          Keterangan dan lampiran bukti sakit yang tersimpan akan dihapus jika status diganti.
        </div>

        <!-- Keterangan sakit: tampilan seperti menulis email dengan lampiran -->
        <div id="panelSakit" hidden>
          <div class="mail-compose" id="mailCompose">
            <div class="mail-row">
              <span class="mail-label">Perihal</span>
              <span class="mail-value text-truncate" id="mailPerihal"></span>
            </div>
            <label class="visually-hidden" for="f_keterangan">Keterangan sakit</label>
            <textarea class="mail-body" name="keterangan" id="f_keterangan" rows="5" maxlength="<?= ABSENSI_MAKS_KETERANGAN ?>"
              placeholder="Tulis keterangan sakit: keluhan atau diagnosis singkat, lama istirahat, nama dokter atau klinik..."></textarea>
            <div id="daftarLampiran" class="mail-attachments" aria-live="polite"></div>
            <div id="hapusContainer"></div>
            <div class="mail-toolbar">
              <button type="button" class="btn btn-light btn-touch" id="btnLampir"><i class="bi bi-paperclip" aria-hidden="true"></i> Lampirkan file</button>
              <span class="small text-muted">Foto, video (MP4/MOV/WEBM), PDF, DOC/DOCX. Maks 25 MB per file, 5 file.</span>
              <span class="ms-auto small text-muted" id="hitungKarakter" aria-hidden="true">0/<?= ABSENSI_MAKS_KETERANGAN ?></span>
            </div>
            <input type="file" class="d-none" id="inputLampiran" name="lampiran[]" multiple accept="<?= e($accept) ?>">
          </div>
          <div id="errSakit" class="text-danger small mt-2" role="alert" hidden></div>
          <div class="form-text">Seret file ke kotak di atas, atau pakai tombol Lampirkan file. Isi keterangan, lampirkan bukti, atau keduanya.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i> Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal jam kerja (masuk, pulang, telat, lembur) ===== -->
<div class="modal fade" id="modalWaktu" tabindex="-1" aria-labelledby="modalWaktuTitle" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="formWaktu" novalidate>
      <input type="hidden" id="w_pegawai_id">
      <input type="hidden" id="w_tanggal">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="modalWaktuTitle">Jam Kerja</h5>
          <div class="small text-muted"><span id="w_nama_label"></span> &middot; <span id="w_tanggal_label"></span></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small" id="w_kunci" hidden>
          Jam kerja hari ini baru bisa diubah mulai besok. Untuk sekarang hanya bisa dilihat.
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label" for="w_masuk">Jam masuk</label>
            <input type="time" class="form-control" id="w_masuk">
          </div>
          <div class="col-6">
            <label class="form-label" for="w_pulang">Jam pulang</label>
            <input type="time" class="form-control" id="w_pulang">
          </div>
          <div class="col-6">
            <label class="form-label" for="w_telat">Telat <span class="text-muted small">(jam:menit)</span></label>
            <input type="text" class="form-control font-monospace" id="w_telat" inputmode="numeric" placeholder="0:00" maxlength="6">
          </div>
          <div class="col-6">
            <label class="form-label" for="w_lembur">Lembur <span class="text-muted small">(jam:menit)</span></label>
            <input type="text" class="form-control font-monospace" id="w_lembur" inputmode="numeric" placeholder="0:00" maxlength="6">
          </div>
        </div>
        <div class="form-text mt-2">
          Telat dan lembur terhitung otomatis dari jam masuk dan pulang: telat jika masuk setelah 07.30, lembur untuk waktu
          sebelum 07.30 dan sesudah 17.00. Angkanya boleh diubah manual bila perlu.
        </div>
        <div id="w_err" class="text-danger small mt-2" role="alert" hidden></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
        <button type="submit" class="btn btn-primary" id="w_simpan"><i class="bi bi-check-lg" aria-hidden="true"></i> Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal import Excel ===== -->
<div class="modal fade" id="modalImport" tabindex="-1" aria-labelledby="modalImportTitle" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="import.php" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title" id="modalImportTitle">Import Absensi dari Excel</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-2">
          Cara paling mudah: klik <strong>Export Excel</strong>, ubah kolom <strong>Status</strong>
          (Hadir / Sakit / Tidak Masuk) di sheet Absensi, simpan, lalu import file itu di sini.
        </p>
        <ul class="small text-muted ps-3">
          <li>Kolom yang dibaca: NIK, Tanggal (YYYY-MM-DD), Status, Keterangan.</li>
          <li>Baris dengan Status kosong dilewati. Data di tanggal yang sama diperbarui.</li>
          <li>Status Sakit wajib punya Keterangan. Foto atau video bukti diunggah lewat ikon klip atau pilihan S di tabel.</li>
          <li>Mengganti Sakit menjadi status lain menghapus lampiran bukti yang sudah tersimpan.</li>
          <li>Jam telat tidak ikut diimport, ubah langsung di tabel.</li>
        </ul>
        <label class="form-label" for="fileExcelAbsensi">File Excel (.xlsx)</label>
        <input type="file" class="form-control" id="fileExcelAbsensi" name="file_excel" accept=".xlsx" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Import</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const MAKS_UKURAN = <?= ABSENSI_MAKS_UKURAN ?>;
  const MAKS_JUMLAH = <?= ABSENSI_MAKS_LAMPIRAN ?>;
  const EXT_BOLEH   = <?= json_encode(array_keys($tipeLampiran)) ?>;
  const STD_MASUK = <?= JAM_MASUK_STANDAR_MENIT ?>, STD_PULANG = <?= JAM_PULANG_STANDAR_MENIT ?>;
  const HARI_INI = <?= json_encode($hariIni) ?>;
  const DATA_WAKTU = <?= json_encode((object)$waktuData) ?>;
  const DATA_SAKIT = <?= json_encode((object)$sakitData, JSON_UNESCAPED_UNICODE) ?>;
  const NAMA_STATUS = { hadir: 'Hadir', sakit: 'Sakit', tidak_masuk: 'Tidak Masuk', cuti: 'Cuti' };

  const live = document.getElementById('statusSimpan');
  function pesan(teks, jenis) { live.textContent = teks; live.className = 'simpan-status ' + (jenis || ''); }

  // ---------- Simpan sel lewat api.php ----------
  async function kirim(data) {
    pesan('Menyimpan...', '');
    try {
      const res = await fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
        body: new URLSearchParams(data)
      });
      const j = await res.json().catch(() => null);
      if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || 'Gagal menyimpan. Muat ulang halaman lalu coba lagi.');
      pesan('Tersimpan', 'ok');
      return j;
    } catch (e) {
      pesan(e.message || 'Gagal menyimpan.', 'err');
      return null;
    }
  }

  function warna(sel) {
    sel.className = 'sel s-' + (sel.value || 'kosong');
    sel.title = sel.value ? NAMA_STATUS[sel.value] : '';
  }

  function hitungBaris(tr) {
    const hitung = { hadir: 0, sakit: 0, tidak_masuk: 0, cuti: 0 };
    tr.querySelectorAll('.sel').forEach(s => { if (s.value) hitung[s.value]++; });
    tr.querySelector('.sum-h').textContent = hitung.hadir;
    tr.querySelector('.sum-s').textContent = hitung.sakit;
    tr.querySelector('.sum-tm').textContent = hitung.tidak_masuk;
    tr.querySelector('.sum-c').textContent = hitung.cuti;
    // Jatah cuti 1x/bulan: matikan opsi C di sel lain bila sudah ada cuti
    tr.querySelectorAll('.sel').forEach(s => {
      const o = s.querySelector('option[value="cuti"]');
      if (o) o.disabled = hitung.cuti > 0 && s.value !== 'cuti';
    });
    let telat = 0, lembur = 0;
    Object.values(DATA_WAKTU[tr.dataset.pid] || {}).forEach(w => { telat += w.telat; lembur += w.lembur; });
    tr.querySelector('.sum-telat').textContent = fmtMenit(telat);
    tr.querySelector('.sum-lembur').textContent = fmtMenit(lembur);
  }

  function fmtMenit(m) { return Math.floor(m / 60) + ':' + String(m % 60).padStart(2, '0'); }
  function adaDataWaktu(pid, tgl) {
    const w = (DATA_WAKTU[pid] || {})[tgl];
    return !!w && (w.masuk !== '' || w.pulang !== '');
  }
  function judulWaktu(w) {
    return 'Masuk ' + (w.masuk || '-') + ' · Pulang ' + (w.pulang || '-') + ' · Telat ' + fmtMenit(w.telat) + ' · Lembur ' + fmtMenit(w.lembur);
  }
  function pasangTombolWaktu(sel) {
    const wrap = sel.parentElement;
    if (wrap.querySelector('.cell-waktu')) return;
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'cell-detail cell-waktu';
    b.dataset.pid = sel.dataset.pid; b.dataset.tgl = sel.dataset.tgl;
    b.setAttribute('aria-label', 'Jam kerja tanggal ' + parseInt(sel.dataset.tgl.slice(8), 10));
    b.title = judulWaktu({ masuk: '', pulang: '', telat: 0, lembur: 0 });
    const ic = document.createElement('i'); ic.className = 'bi bi-clock'; ic.setAttribute('aria-hidden', 'true');
    b.append(ic);
    b.addEventListener('click', () => bukaModalWaktu(sel));
    wrap.append(b);
  }

  function adaDataSakit(pid, tgl) {
    const d = (DATA_SAKIT[pid] || {})[tgl];
    return !!d && ((d.keterangan || '').trim() !== '' || (d.lampiran || []).length > 0);
  }

  async function saatStatusBerubah(e) {
    const sel = e.target, prev = sel.dataset.prev, baru = sel.value, pid = sel.dataset.pid, tgl = sel.dataset.tgl;
    if (baru === prev) return;

    if (baru === 'sakit') { bukaModalSakit(sel); return; }

    if (prev === 'sakit' && adaDataSakit(pid, tgl) &&
        !(await PS.konfirmasi({ judul: 'Ubah status Sakit?', pesan: 'Keterangan dan lampiran bukti sakit pada tanggal ini akan dihapus.', tipe: 'peringatan', ok: 'Ya, lanjutkan', batal: 'Batal' }))) {
      sel.value = prev; warna(sel); return;
    }
    if (prev === 'hadir' && adaDataWaktu(pid, tgl) &&
        !(await PS.konfirmasi({ judul: 'Ubah status Hadir?', pesan: 'Jam masuk, jam pulang, telat, dan lembur pada tanggal ini akan dihapus.', tipe: 'peringatan', ok: 'Ya, lanjutkan', batal: 'Batal' }))) {
      sel.value = prev; warna(sel); return;
    }
    const j = await kirim({ aksi: 'set_status', pegawai_id: pid, tanggal: tgl, status: baru });
    if (!j) { sel.value = prev; warna(sel); return; }
    sel.dataset.prev = baru;
    warna(sel);
    sel.parentElement.querySelectorAll('.cell-detail').forEach(t => t.remove());
    if (prev === 'sakit' && DATA_SAKIT[pid]) delete DATA_SAKIT[pid][tgl];
    if (prev === 'hadir' && DATA_WAKTU[pid]) delete DATA_WAKTU[pid][tgl];
    if (baru === 'hadir') {
      DATA_WAKTU[pid] = DATA_WAKTU[pid] || {};
      DATA_WAKTU[pid][tgl] = { masuk: '', pulang: '', telat: 0, lembur: 0 };
      pasangTombolWaktu(sel);
    }
    hitungBaris(sel.closest('tr'));
  }

  document.querySelectorAll('.sel').forEach(sel => sel.addEventListener('change', saatStatusBerubah));

  document.querySelectorAll('.cell-sakit').forEach(btn => btn.addEventListener('click', () => {
    bukaModalSakit(btn.parentElement.querySelector('.sel'));
  }));
  document.querySelectorAll('.cell-waktu').forEach(btn => btn.addEventListener('click', () => {
    bukaModalWaktu(btn.parentElement.querySelector('.sel'));
  }));

  // ---------- Modal keterangan sakit (gaya email + lampiran) ----------
  const modalEl = document.getElementById('modalAbsen');
  const form    = document.getElementById('formAbsen');
  const input   = document.getElementById('inputLampiran');
  const daftar  = document.getElementById('daftarLampiran');
  const hapusBox= document.getElementById('hapusContainer');
  const panel   = document.getElementById('panelSakit');
  const errBox  = document.getElementById('errSakit');
  const ket     = document.getElementById('f_keterangan');
  const compose = document.getElementById('mailCompose');
  const radios  = form.querySelectorAll('input[name="status"]');

  let fileBaru = [], lama = [], hapus = new Set(), urlSementara = [];
  let statusAwal = '', ketAwal = '', namaPegawai = '', tglLabel = '', modalSel = null, sedangKirim = false;

  const fmtUkuran = b => b < 1024 ? b + ' B' : (b < 1048576 ? Math.round(b / 1024) + ' KB' : (b / 1048576).toFixed(1) + ' MB');
  const statusDipilih = () => { const r = form.querySelector('input[name="status"]:checked'); return r ? r.value : ''; };
  const jumlahTotal = () => lama.filter(l => !hapus.has(l.id)).length + fileBaru.length;

  function ikonFile(nama, mime) {
    mime = mime || '';
    const ext = (nama.split('.').pop() || '').toLowerCase();
    if (mime.startsWith('video/') || ['mp4', 'mov', 'webm'].includes(ext)) return 'bi-camera-video';
    if (mime.startsWith('image/') || ['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext)) return 'bi-image';
    if (ext === 'pdf') return 'bi-file-earmark-pdf';
    return 'bi-file-earmark-text';
  }

  function tampilError(teks) { errBox.textContent = teks || ''; errBox.hidden = !teks; }

  function sinkronInput() {
    const dt = new DataTransfer();
    fileBaru.forEach(f => dt.items.add(f));
    input.files = dt.files;
  }

  function buatChip(o) {
    const el = document.createElement('div');
    el.className = 'mail-chip' + (o.dihapus ? ' is-removed' : '');
    let depan;
    if (o.thumb) {
      depan = document.createElement('img');
      depan.src = o.thumb; depan.alt = ''; depan.className = 'mail-chip-thumb';
    } else {
      depan = document.createElement('i');
      depan.className = 'bi ' + o.ikon + ' mail-chip-icon';
      depan.setAttribute('aria-hidden', 'true');
    }
    const teks = document.createElement('div');
    teks.className = 'mail-chip-text';
    const nama = document.createElement('span');
    nama.className = 'mail-chip-name'; nama.textContent = o.nama; nama.title = o.nama;
    const info = document.createElement('span');
    info.className = 'mail-chip-size'; info.textContent = o.info;
    teks.append(nama, info);
    el.append(depan, teks);
    if (o.href) {
      const a = document.createElement('a');
      a.href = o.href; a.target = '_blank'; a.rel = 'noopener';
      a.className = 'mail-chip-open'; a.textContent = 'Buka';
      a.setAttribute('aria-label', 'Buka ' + o.nama);
      el.append(a);
    }
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'mail-chip-remove';
    b.title = o.aksiLabel; b.setAttribute('aria-label', o.aksiLabel + ': ' + o.nama);
    const ic = document.createElement('i');
    ic.className = 'bi ' + o.aksiIkon; ic.setAttribute('aria-hidden', 'true');
    b.append(ic);
    b.addEventListener('click', o.aksi);
    el.append(b);
    return el;
  }

  function render() {
    urlSementara.forEach(u => URL.revokeObjectURL(u));
    urlSementara = [];
    daftar.replaceChildren();
    hapusBox.replaceChildren();

    lama.forEach(l => {
      const dihapus = hapus.has(l.id);
      const url = 'lampiran.php?id=' + l.id;
      daftar.append(buatChip({
        nama: l.nama, info: dihapus ? 'Akan dihapus saat disimpan' : fmtUkuran(l.ukuran) + ' · tersimpan',
        ikon: ikonFile(l.nama, l.mime), thumb: (!dihapus && l.mime.startsWith('image/')) ? url : null,
        href: dihapus ? null : url, dihapus: dihapus,
        aksiLabel: dihapus ? 'Batalkan hapus' : 'Hapus lampiran', aksiIkon: dihapus ? 'bi-arrow-counterclockwise' : 'bi-x-lg',
        aksi: () => { dihapus ? hapus.delete(l.id) : hapus.add(l.id); tampilError(''); render(); }
      }));
      if (dihapus) {
        const h = document.createElement('input');
        h.type = 'hidden'; h.name = 'hapus_lampiran[]'; h.value = l.id;
        hapusBox.append(h);
      }
    });

    fileBaru.forEach((f, i) => {
      let thumb = null;
      if (f.type.startsWith('image/')) {
        thumb = URL.createObjectURL(f);
        urlSementara.push(thumb);
      }
      daftar.append(buatChip({
        nama: f.name, info: fmtUkuran(f.size) + ' · baru', ikon: ikonFile(f.name, f.type), thumb: thumb, href: null, dihapus: false,
        aksiLabel: 'Buang lampiran', aksiIkon: 'bi-x-lg',
        aksi: () => { fileBaru.splice(i, 1); sinkronInput(); tampilError(''); render(); }
      }));
    });

    document.getElementById('btnLampir').disabled = jumlahTotal() >= MAKS_JUMLAH;
  }

  function tambahFile(daftarFile) {
    const teks = [];
    for (const f of daftarFile) {
      const ext = (f.name.split('.').pop() || '').toLowerCase();
      if (!EXT_BOLEH.includes(ext)) { teks.push('"' + f.name + '": format tidak didukung.'); continue; }
      if (f.size > MAKS_UKURAN)     { teks.push('"' + f.name + '": lebih dari 25 MB.'); continue; }
      if (fileBaru.some(x => x.name === f.name && x.size === f.size)) continue;
      if (jumlahTotal() >= MAKS_JUMLAH) { teks.push('Maksimal ' + MAKS_JUMLAH + ' lampiran.'); break; }
      fileBaru.push(f);
    }
    sinkronInput();
    render();
    tampilError(teks.join(' '));
  }

  function perbaruiPanel() {
    const st = statusDipilih();
    panel.hidden = st !== 'sakit';
    const adaDataLama = statusAwal === 'sakit' && (lama.length > 0 || ketAwal !== '');
    document.getElementById('peringatanHapus').hidden = !(adaDataLama && st && st !== 'sakit');
    document.getElementById('mailPerihal').textContent = 'Keterangan sakit: ' + namaPegawai + ', ' + tglLabel;
    if (st !== 'sakit') tampilError('');
  }

  radios.forEach(r => r.addEventListener('change', perbaruiPanel));
  ket.addEventListener('input', () => {
    document.getElementById('hitungKarakter').textContent = ket.value.length + '/' + ket.maxLength;
  });
  document.getElementById('btnLampir').addEventListener('click', () => input.click());
  input.addEventListener('change', () => {
    // Pilihan baru dari dialog file ditambahkan ke daftar yang sudah ada
    const dipilih = Array.from(input.files);
    input.value = '';
    tambahFile(dipilih);
  });

  ['dragenter', 'dragover'].forEach(ev => compose.addEventListener(ev, e => { e.preventDefault(); compose.classList.add('dragover'); }));
  ['dragleave', 'drop'].forEach(ev => compose.addEventListener(ev, e => { e.preventDefault(); compose.classList.remove('dragover'); }));
  compose.addEventListener('drop', e => { if (e.dataTransfer && e.dataTransfer.files.length) tambahFile(Array.from(e.dataTransfer.files)); });

  form.addEventListener('submit', e => {
    const st = statusDipilih();
    if (!st) {
      e.preventDefault();
      form.reportValidity();
      return;
    }
    if (st === 'sakit' && ket.value.trim() === '' && jumlahTotal() === 0) {
      e.preventDefault();
      tampilError('Untuk absen sakit, isi keterangan atau lampirkan minimal satu bukti (foto, video, atau file).');
      ket.focus();
      return;
    }
    sedangKirim = true;
  });

  function bukaModalSakit(sel) {
    const tr = sel.closest('tr'), pid = sel.dataset.pid, tgl = sel.dataset.tgl;
    const d = (DATA_SAKIT[pid] || {})[tgl] || { keterangan: '', lampiran: [] };
    modalSel = sel; sedangKirim = false;
    namaPegawai = tr.dataset.nama;
    tglLabel = new Date(tgl + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    statusAwal = sel.dataset.prev;
    ketAwal = (d.keterangan || '').trim();
    document.getElementById('f_pegawai_id').value = pid;
    document.getElementById('f_tanggal').value = tgl;
    document.getElementById('f_nama_label').textContent = namaPegawai + ' (' + tr.dataset.nik + ')';
    document.getElementById('f_tanggal_label').textContent = tglLabel;
    radios.forEach(r => { r.checked = (r.value === 'sakit'); });
    ket.value = d.keterangan || '';
    ket.dispatchEvent(new Event('input'));
    lama = (d.lampiran || []).slice();
    hapus = new Set();
    fileBaru = [];
    sinkronInput();
    render();
    tampilError('');
    perbaruiPanel();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }

  modalEl.addEventListener('hidden.bs.modal', () => {
    urlSementara.forEach(u => URL.revokeObjectURL(u));
    urlSementara = [];
    // Ditutup tanpa simpan: kembalikan pilihan di tabel
    if (!sedangKirim && modalSel) { modalSel.value = modalSel.dataset.prev; warna(modalSel); }
    modalSel = null;
  });

  // ---------- Modal jam kerja ----------
  const modalWaktuEl = document.getElementById('modalWaktu');
  const wMasuk = document.getElementById('w_masuk'), wPulang = document.getElementById('w_pulang');
  const wTelat = document.getElementById('w_telat'), wLembur = document.getElementById('w_lembur');
  const wErr = document.getElementById('w_err'), wSimpan = document.getElementById('w_simpan'), wKunci = document.getElementById('w_kunci');
  let waktuSel = null;

  const keMenit = v => { const m = /^(\d{1,2}):(\d{2})$/.exec(v || ''); return m ? parseInt(m[1], 10) * 60 + parseInt(m[2], 10) : null; };
  function hitungWaktuOtomatis() {
    const m = keMenit(wMasuk.value), p = keMenit(wPulang.value);
    let telat = 0, lembur = 0;
    if (m !== null) { telat = Math.max(0, m - STD_MASUK); lembur += Math.max(0, STD_MASUK - m); }
    if (p !== null) lembur += Math.max(0, p - STD_PULANG);
    wTelat.value = fmtMenit(telat);
    wLembur.value = fmtMenit(lembur);
  }
  wMasuk.addEventListener('input', hitungWaktuOtomatis);
  wPulang.addEventListener('input', hitungWaktuOtomatis);

  function bukaModalWaktu(sel) {
    waktuSel = sel;
    const pid = sel.dataset.pid, tgl = sel.dataset.tgl, tr = sel.closest('tr');
    const w = (DATA_WAKTU[pid] || {})[tgl] || { masuk: '', pulang: '', telat: 0, lembur: 0 };
    document.getElementById('w_pegawai_id').value = pid;
    document.getElementById('w_tanggal').value = tgl;
    document.getElementById('w_nama_label').textContent = tr.dataset.nama + ' (' + tr.dataset.nik + ')';
    document.getElementById('w_tanggal_label').textContent = new Date(tgl + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    wMasuk.value = w.masuk; wPulang.value = w.pulang;
    wTelat.value = fmtMenit(w.telat); wLembur.value = fmtMenit(w.lembur);
    const terkunci = tgl >= HARI_INI; // admin baru bisa mengubah mulai hari berikutnya
    [wMasuk, wPulang, wTelat, wLembur].forEach(i => { i.disabled = terkunci; });
    wSimpan.hidden = terkunci;
    wKunci.hidden = !terkunci;
    wErr.hidden = true;
    bootstrap.Modal.getOrCreateInstance(modalWaktuEl).show();
  }

  document.getElementById('formWaktu').addEventListener('submit', async e => {
    e.preventDefault();
    if (!waktuSel) return;
    const pid = document.getElementById('w_pegawai_id').value, tgl = document.getElementById('w_tanggal').value;
    const j = await kirim({ aksi: 'set_waktu', pegawai_id: pid, tanggal: tgl,
      jam_masuk: wMasuk.value, jam_pulang: wPulang.value, telat: wTelat.value, lembur: wLembur.value });
    if (!j) { wErr.textContent = live.textContent; wErr.hidden = false; return; }
    const w = { masuk: j.masuk, pulang: j.pulang, telat: j.telat, lembur: j.lembur };
    DATA_WAKTU[pid] = DATA_WAKTU[pid] || {};
    DATA_WAKTU[pid][tgl] = w;
    const tombol = waktuSel.parentElement.querySelector('.cell-waktu');
    if (tombol) tombol.title = judulWaktu(w);
    hitungBaris(waktuSel.closest('tr'));
    bootstrap.Modal.getOrCreateInstance(modalWaktuEl).hide();
  });

  // ---------- Pencarian cepat ----------
  const cari = document.getElementById('cariPegawai');
  const barisKosong = document.getElementById('barisKosongCari');
  cari.addEventListener('input', () => {
    const kata = cari.value.trim().toLowerCase();
    let tampil = 0;
    document.querySelectorAll('#tabelAbsensi tbody tr[data-cari]').forEach(tr => {
      const cocok = tr.dataset.cari.includes(kata);
      tr.hidden = !cocok;
      if (cocok) tampil++;
    });
    barisKosong.hidden = tampil > 0 || kata === '';
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
