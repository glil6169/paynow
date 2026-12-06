<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

$pageTitle  = 'Data Pegawai';
$activeMenu = 'pegawai';

$uploadDir = __DIR__ . '/../assets/uploads/pegawai/';

/** Di mode demo, pegawai demo (pemilik akun login demo) tidak boleh diubah atau dihapus */
const NIK_PEGAWAI_DEMO = '3201010101950004';
function pegawaiDemoTerkunci(PDO $pdo, $id): bool
{
    if (!DEMO_MODE || !$id) return false;
    $st = $pdo->prepare("SELECT 1 FROM pegawai WHERE id = :id AND nik = :nik");
    $st->execute(['id' => (int)$id, 'nik' => NIK_PEGAWAI_DEMO]);
    return (bool)$st->fetchColumn();
}

// ---- SIMPAN (tambah / edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'simpan') {
    $id            = $_POST['id'] ?? '';
    $nik           = trim($_POST['nik']);
    $nama          = trim($_POST['nama']);
    $tempat_lahir  = trim($_POST['tempat_lahir']);
    $tanggal_lahir = $_POST['tanggal_lahir'] ?: null;
    $tanggal_masuk = $_POST['tanggal_masuk'] ?: date('Y-m-d');
    $jenis_kelamin = $_POST['jenis_kelamin'];
    $alamat        = trim($_POST['alamat']);
    $no_telepon    = trim($_POST['no_telepon']);
    $jabatan_id    = $_POST['jabatan_id'] ?: null;
    $status        = $_POST['status'];
    $no_rekening   = bersihkanRekening($_POST['no_rekening'] ?? '');

    if (pegawaiDemoTerkunci($pdo, $id) || (DEMO_MODE && $nik === NIK_PEGAWAI_DEMO)) {
        $_SESSION['flash_error'] = 'Pegawai demo dikunci dan tidak bisa diubah.';
        header('Location: index.php'); exit;
    }
    if ($nik === '' || $nama === '') {
        $_SESSION['flash_error'] = 'NIK dan Nama wajib diisi.';
        header('Location: index.php'); exit;
    }

    // No. rekening wajib SeaBank (angka, diawali 90)
    $errRekening = validasiRekeningSeabank($no_rekening);
    if ($errRekening) {
        $_SESSION['flash_error'] = $errRekening;
        header('Location: index.php'); exit;
    }

    // Satu rekening tidak boleh dipakai dua pegawai (mencegah gaji salah tujuan)
    $cekRek = $pdo->prepare("SELECT nama FROM pegawai WHERE no_rekening = :rek" . ($id ? " AND id != :id" : ""));
    $paramsRek = ['rek' => $no_rekening];
    if ($id) $paramsRek['id'] = $id;
    $cekRek->execute($paramsRek);
    $pemilikRek = $cekRek->fetch();
    if ($pemilikRek) {
        $_SESSION['flash_error'] = "No. rekening $no_rekening sudah terdaftar atas nama pegawai lain (" . $pemilikRek['nama'] . ").";
        header('Location: index.php'); exit;
    }

    // Cek NIK duplikat lebih dulu supaya errornya rapi (bukan fatal error dari constraint DB)
    $cekNik = $pdo->prepare("SELECT id, nama FROM pegawai WHERE nik = :nik" . ($id ? " AND id != :id" : ""));
    $paramsCek = ['nik' => $nik];
    if ($id) $paramsCek['id'] = $id;
    $cekNik->execute($paramsCek);
    $existingNik = $cekNik->fetch();
    if ($existingNik) {
        $_SESSION['flash_error'] = "NIK '$nik' sudah dipakai oleh pegawai lain (" . $existingNik['nama'] . "). Silakan gunakan NIK yang berbeda.";
        header('Location: index.php'); exit;
    }

    $nip = generateNip($tanggal_masuk, $nik);

    // Upload foto (opsional)
    $namaFoto = null;
    if (!empty($_FILES['foto']['name'])) {
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png'])) {
            $_SESSION['flash_error'] = 'Foto harus berformat JPG atau PNG.';
            header('Location: index.php'); exit;
        }
        $namaFoto = 'pegawai_' . time() . '_' . rand(100,999) . '.' . $ext;
        if (!@move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $namaFoto)) {
            // Hosting serverless (Vercel) tidak menyimpan file upload secara permanen
            $_SESSION['flash_error'] = 'Foto tidak bisa disimpan di server ini. Data pegawai tidak disimpan, ulangi tanpa foto.';
            header('Location: index.php'); exit;
        }
    }

    try {
        $pdo->beginTransaction();
        if ($id) {
            if ($namaFoto) {
                $stmt = $pdo->prepare("UPDATE pegawai SET nik=:nik, nip=:nip, nama=:nama, tempat_lahir=:tl, tanggal_lahir=:tgl, tanggal_masuk=:tgm,
                    jenis_kelamin=:jk, alamat=:al, no_telepon=:tp, no_rekening=:rek, jabatan_id=:jab, status=:st, foto=:foto WHERE id=:id");
                $stmt->execute(['nik'=>$nik,'nip'=>$nip,'nama'=>$nama,'tl'=>$tempat_lahir,'tgl'=>$tanggal_lahir,'tgm'=>$tanggal_masuk,'jk'=>$jenis_kelamin,
                    'al'=>$alamat,'tp'=>$no_telepon,'rek'=>$no_rekening,'jab'=>$jabatan_id,'st'=>$status,'foto'=>$namaFoto,'id'=>$id]);
            } else {
                $stmt = $pdo->prepare("UPDATE pegawai SET nik=:nik, nip=:nip, nama=:nama, tempat_lahir=:tl, tanggal_lahir=:tgl, tanggal_masuk=:tgm,
                    jenis_kelamin=:jk, alamat=:al, no_telepon=:tp, no_rekening=:rek, jabatan_id=:jab, status=:st WHERE id=:id");
                $stmt->execute(['nik'=>$nik,'nip'=>$nip,'nama'=>$nama,'tl'=>$tempat_lahir,'tgl'=>$tanggal_lahir,'tgm'=>$tanggal_masuk,'jk'=>$jenis_kelamin,
                    'al'=>$alamat,'tp'=>$no_telepon,'rek'=>$no_rekening,'jab'=>$jabatan_id,'st'=>$status,'id'=>$id]);
            }
            // Jaga akun login tetap sinkron: username = NIP, nama = nama pegawai (kata sandi tidak diubah)
            $pdo->prepare("UPDATE users SET username=:u, nama_lengkap=:n WHERE pegawai_id=:pg")
                ->execute(['u'=>$nip,'n'=>$nama,'pg'=>$id]);
            logActivity($pdo, 'edit', 'pegawai', "Mengubah data pegawai '$nama' (NIK: $nik)");
            $_SESSION['flash_success'] = 'Data pegawai berhasil diperbarui.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO pegawai (nik, nip, nama, tempat_lahir, tanggal_lahir, tanggal_masuk, jenis_kelamin, alamat, no_telepon, no_rekening, jabatan_id, status, foto)
                VALUES (:nik,:nip,:nama,:tl,:tgl,:tgm,:jk,:al,:tp,:rek,:jab,:st,:foto)");
            $stmt->execute(['nik'=>$nik,'nip'=>$nip,'nama'=>$nama,'tl'=>$tempat_lahir,'tgl'=>$tanggal_lahir,'tgm'=>$tanggal_masuk,'jk'=>$jenis_kelamin,
                'al'=>$alamat,'tp'=>$no_telepon,'rek'=>$no_rekening,'jab'=>$jabatan_id,'st'=>$status,'foto'=>$namaFoto]);
            $pegawaiBaruId = (int)$pdo->lastInsertId();

            // Akun login pegawai dibuat otomatis: username = NIP,
            // kata sandi awal = tanggal masuk format bulan-hari-tahun (mis. 03-15-2026)
            $sandiAwal = date('m-d-Y', strtotime($tanggal_masuk));
            $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, pegawai_id, wajib_ganti_sandi) VALUES (:u,:p,:n,'user',:pg,1)")
                ->execute(['u'=>$nip,'p'=>password_hash($sandiAwal, PASSWORD_DEFAULT),'n'=>$nama,'pg'=>$pegawaiBaruId]);

            logActivity($pdo, 'tambah', 'pegawai', "Menambahkan pegawai baru '$nama' (NIK: $nik) beserta akun login (NIP: $nip)");
            $_SESSION['flash_success'] = "Pegawai berhasil ditambahkan. Login: NIP $nip, kata sandi awal $sandiAwal (bulan-hari-tahun masuk). Pegawai wajib menggantinya saat login pertama.";
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // Jaring pengaman kalau ada constraint DB lain yang bentrok (mis. NIK/NIP duplikat karena race condition)
        if ($e->getCode() === '23000') {
            $_SESSION['flash_error'] = 'Gagal menyimpan: NIK atau NIP sudah terdaftar di data pegawai lain.';
        } else {
            $_SESSION['flash_error'] = 'Gagal menyimpan data pegawai. Silakan coba lagi.';
        }
        header('Location: index.php'); exit;
    }
    header('Location: index.php');
    exit;
}

// ---- HAPUS ----
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    if (pegawaiDemoTerkunci($pdo, $id)) {
        $_SESSION['flash_error'] = 'Pegawai demo dikunci dan tidak bisa dihapus.';
        header('Location: index.php'); exit;
    }
    $row = $pdo->prepare("SELECT nama, nik, foto FROM pegawai WHERE id=:id");
    $row->execute(['id' => $id]);
    $data = $row->fetch();

    if ($data) {
        // Catat dulu file bukti sakit pegawai ini; barisnya ikut terhapus oleh DB (ON DELETE CASCADE), filenya kita hapus manual
        $fileBukti = $pdo->prepare("SELECT l.nama_file FROM absensi_lampiran l JOIN absensi a ON a.id = l.absensi_id WHERE a.pegawai_id = :id");
        $fileBukti->execute(['id' => $id]);
        $daftarFileBukti = $fileBukti->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $pdo->prepare("DELETE FROM pegawai WHERE id=:id");
        $stmt->execute(['id' => $id]);
        $dirBukti = __DIR__ . '/../assets/uploads/absensi/';
        foreach ($daftarFileBukti as $fb) {
            @unlink($dirBukti . basename($fb));
        }
        if (!empty($data['foto']) && file_exists($uploadDir . $data['foto'])) {
            @unlink($uploadDir . $data['foto']);
        }
        logActivity($pdo, 'hapus', 'pegawai', "Menghapus pegawai '{$data['nama']}' (NIK: {$data['nik']})");
        $_SESSION['flash_success'] = 'Data pegawai berhasil dihapus.';
    }
    header('Location: index.php');
    exit;
}

$daftarJabatan = $pdo->query("SELECT * FROM jabatan ORDER BY nama_jabatan")->fetchAll();

$keyword = trim($_GET['q'] ?? '');
if ($keyword !== '') {
    $stmt = $pdo->prepare("SELECT p.*, j.nama_jabatan FROM pegawai p LEFT JOIN jabatan j ON j.id=p.jabatan_id
        WHERE p.nama LIKE :kw OR p.nik LIKE :kw ORDER BY p.nama ASC");
    $stmt->execute(['kw' => "%$keyword%"]);
} else {
    $stmt = $pdo->query("SELECT p.*, j.nama_jabatan FROM pegawai p LEFT JOIN jabatan j ON j.id=p.jabatan_id ORDER BY p.nama ASC");
}
$dataPegawai = $stmt->fetchAll();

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
      <h5 class="mb-0">Daftar Pegawai</h5>
      <div class="d-flex gap-2">
        <form class="d-flex" method="get">
          <input type="text" class="form-control form-control-sm" name="q" placeholder="Cari nama/NIK..." value="<?= htmlspecialchars($keyword) ?>">
        </form>
        <button class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#modalPegawai" onclick="bukaTambah()">
          <i class="bi bi-plus-lg"></i> Tambah Pegawai
        </button>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr><th>Foto</th><th>NIP</th><th>NIK</th><th>Nama</th><th>TTL</th><th>Jabatan</th><th>Rekening SeaBank</th><th>Status</th><th class="text-end">Aksi</th></tr>
        </thead>
        <tbody>
        <?php if (empty($dataPegawai)): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data pegawai.</td></tr>
        <?php endif; ?>
        <?php foreach ($dataPegawai as $p): ?>
          <tr>
            <td>
              <?php if (!empty($p['foto'])): ?>
                <img src="../assets/uploads/pegawai/<?= htmlspecialchars($p['foto']) ?>" class="avatar-sm">
              <?php else: ?>
                <div class="avatar-sm bg-secondary d-flex align-items-center justify-content-center text-white">
                  <i class="bi bi-person"></i>
                </div>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($p['nip'] ?? '-') ?></td>
            <td><?= htmlspecialchars($p['nik']) ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($p['nama']) ?></td>
            <td><?= htmlspecialchars($p['tempat_lahir']) ?><?= $p['tanggal_lahir'] ? ', '.date('d M Y', strtotime($p['tanggal_lahir'])) : '' ?></td>
            <td><?= htmlspecialchars($p['nama_jabatan'] ?? '-') ?></td>
            <td>
              <?php if (!empty($p['no_rekening'])): ?>
                <span class="badge-bank-kecil badge-seabank">SEA</span>
                <span class="font-monospace small"><?= htmlspecialchars(formatRekening($p['no_rekening'])) ?></span>
              <?php else: ?>
                <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> Belum diisi</span>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= $p['status']==='aktif' ? 'bg-success' : 'bg-secondary' ?>"><?= ucfirst($p['status']) ?></span></td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-warning"
                onclick='bukaEdit(<?= json_encode($p) ?>)'
                data-bs-toggle="modal" data-bs-target="#modalPegawai" title="Edit pegawai" aria-label="Edit pegawai <?= htmlspecialchars($p['nama']) ?>">
                <i class="bi bi-pencil"></i>
              </button>
              <a class="btn btn-sm btn-outline-danger" href="index.php?hapus=<?= $p['id'] ?>"
                 data-konfirmasi="Pegawai ini akan dihapus permanen:" data-nama="<?= htmlspecialchars($p['nama']) ?>" data-judul="Hapus pegawai?" data-tipe="bahaya" data-ok="Hapus permanen" data-batal="Batal" data-memuat="Menghapus..." data-ketik="HAPUS" data-detail="Akun login pegawai ikut terhapus|Absensi dan bukti sakit ikut terhapus|Riwayat penggajian ikut terhapus|Tindakan ini tidak bisa dibatalkan" title="Hapus pegawai" aria-label="Hapus pegawai <?= htmlspecialchars($p['nama']) ?>">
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

<!-- Modal Tambah/Edit -->
<div class="modal fade" id="modalPegawai" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" method="post" enctype="multipart/form-data">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="f_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalPegawaiTitle">Tambah Pegawai</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">NIK</label>
            <input type="text" class="form-control" name="nik" id="f_nik" required oninput="pratinjauNip()">
          </div>
          <div class="col-md-6">
            <label class="form-label">Nama Lengkap</label>
            <input type="text" class="form-control" name="nama" id="f_nama" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Tempat Lahir</label>
            <input type="text" class="form-control" name="tempat_lahir" id="f_tempat">
          </div>
          <div class="col-md-6">
            <label class="form-label">Tanggal Lahir</label>
            <input type="date" class="form-control" name="tanggal_lahir" id="f_tanggal">
          </div>
          <div class="col-md-6">
            <label class="form-label">Tanggal Masuk</label>
            <input type="date" class="form-control" name="tanggal_masuk" id="f_tanggal_masuk" required oninput="pratinjauNip()">
          </div>
          <div class="col-md-6">
            <label class="form-label">NIP <span class="text-muted small">(otomatis: tahun masuk + 3 digit akhir NIK + 505)</span></label>
            <input type="text" class="form-control bg-light" id="f_nip_preview" readonly placeholder="Terisi otomatis">
          </div>
          <div class="col-md-4">
            <label class="form-label">Jenis Kelamin</label>
            <select class="form-select" name="jenis_kelamin" id="f_jk">
              <option value="L">Laki-laki</option>
              <option value="P">Perempuan</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Jabatan</label>
            <select class="form-select" name="jabatan_id" id="f_jabatan">
              <option value="">- Pilih Jabatan -</option>
              <?php foreach ($daftarJabatan as $j): ?>
                <option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['nama_jabatan']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Status</label>
            <select class="form-select" name="status" id="f_status">
              <option value="aktif">Aktif</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">No. Telepon</label>
            <input type="text" class="form-control" name="no_telepon" id="f_telp">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="f_rekening">No. Rekening SeaBank</label>
            <input type="text" class="form-control font-monospace" name="no_rekening" id="f_rekening"
                   inputmode="numeric" autocomplete="off" maxlength="15" required
                   pattern="90[0-9]{8,13}" title="Nomor rekening SeaBank: angka saja, diawali 90, 10-15 digit"
                   placeholder="isikan rekening seabank" aria-describedby="f_rekening_help"
                   oninput="cekRekening(this)">
            <div class="form-text" id="f_rekening_help">Hanya angka, diawali 90. Nomor dari bank lain tidak diterima.</div>
          </div>
          <div class="col-12">
            <label class="form-label">Foto <span class="text-muted small">(JPG/PNG, kosongkan jika tidak diubah)</span></label>
            <input type="file" class="form-control" name="foto" accept=".jpg,.jpeg,.png">
          </div>
          <div class="col-12">
            <label class="form-label">Alamat</label>
            <textarea class="form-control" name="alamat" id="f_alamat" rows="2"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
function pratinjauNip() {
  const nik = document.getElementById('f_nik').value.replace(/\D/g, '');
  const tglMasuk = document.getElementById('f_tanggal_masuk').value;
  const preview = document.getElementById('f_nip_preview');
  if (nik.length >= 1 && tglMasuk) {
    const tahun = tglMasuk.substring(0, 4);
    const tiga = nik.slice(-3).padStart(3, '0');
    preview.value = tahun + tiga + '505';
  } else {
    preview.value = '';
  }
}

// Rekening SeaBank: buang karakter non-angka saat mengetik, lalu cek awalan 90 + panjang
function cekRekening(el) {
  el.value = el.value.replace(/\D/g, '');
  const bantuan = document.getElementById('f_rekening_help');
  let pesan = '';
  if (el.value !== '' && !/^90/.test(el.value)) {
    pesan = 'Rekening SeaBank diawali angka 90.';
  } else if (el.value !== '' && !/^90\d{8,13}$/.test(el.value)) {
    pesan = 'Panjang nomor harus 10-15 digit (sekarang ' + el.value.length + ').';
  }
  el.setCustomValidity(pesan);
  bantuan.textContent = pesan || 'Hanya angka, diawali 90. Nomor dari bank lain tidak diterima.';
  bantuan.classList.toggle('text-danger', pesan !== '');
}

function bukaTambah() {
  document.getElementById('modalPegawaiTitle').innerText = 'Tambah Pegawai';
  ['f_id','f_nik','f_nama','f_tempat','f_tanggal','f_tanggal_masuk','f_telp','f_rekening','f_alamat'].forEach(id => document.getElementById(id).value = '');
  cekRekening(document.getElementById('f_rekening'));
  document.getElementById('f_jk').value = 'L';
  document.getElementById('f_jabatan').value = '';
  document.getElementById('f_status').value = 'aktif';
  document.getElementById('f_nip_preview').value = '';
}
function bukaEdit(data) {
  document.getElementById('modalPegawaiTitle').innerText = 'Edit Pegawai';
  document.getElementById('f_id').value = data.id;
  document.getElementById('f_nik').value = data.nik;
  document.getElementById('f_nama').value = data.nama;
  document.getElementById('f_tempat').value = data.tempat_lahir ?? '';
  document.getElementById('f_tanggal').value = data.tanggal_lahir ?? '';
  document.getElementById('f_tanggal_masuk').value = data.tanggal_masuk ?? '';
  document.getElementById('f_telp').value = data.no_telepon ?? '';
  document.getElementById('f_rekening').value = data.no_rekening ?? '';
  cekRekening(document.getElementById('f_rekening'));
  document.getElementById('f_alamat').value = data.alamat ?? '';
  document.getElementById('f_jk').value = data.jenis_kelamin;
  document.getElementById('f_jabatan').value = data.jabatan_id ?? '';
  document.getElementById('f_status').value = data.status;
  document.getElementById('f_nip_preview').value = data.nip ?? '';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
