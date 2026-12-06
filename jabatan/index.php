<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

$pageTitle  = 'Data Jabatan';
$activeMenu = 'jabatan';

$editData = null;

// ---- SIMPAN (tambah / edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'simpan') {
    $id                = $_POST['id'] ?? '';
    $nama_jabatan      = trim($_POST['nama_jabatan']);
    $gaji_pokok        = str_replace(['.', ','], '', $_POST['gaji_pokok']); // buang format ribuan
    $tunjangan_jabatan = str_replace(['.', ','], '', $_POST['tunjangan_jabatan']); // hasil autofill 30% dari gaji pokok
    $keterangan        = trim($_POST['keterangan']);

    if ($nama_jabatan === '' || $gaji_pokok === '') {
        $_SESSION['flash_error'] = 'Nama jabatan dan gaji pokok wajib diisi.';
    } else {
        // Cek nama jabatan duplikat (tidak peka huruf besar/kecil), kecualikan diri sendiri saat edit
        $cekNama = $pdo->prepare("SELECT id FROM jabatan WHERE LOWER(nama_jabatan) = LOWER(:n)" . ($id ? " AND id != :id" : ""));
        $paramsCek = ['n' => $nama_jabatan];
        if ($id) $paramsCek['id'] = $id;
        $cekNama->execute($paramsCek);

        if ($cekNama->fetch()) {
            $_SESSION['flash_error'] = "Jabatan '$nama_jabatan' sudah ada di database. Gunakan nama yang berbeda.";
        } elseif ($id) {
            $stmt = $pdo->prepare("UPDATE jabatan SET nama_jabatan=:n, gaji_pokok=:g, tunjangan_jabatan=:tj, keterangan=:k WHERE id=:id");
            $stmt->execute(['n' => $nama_jabatan, 'g' => $gaji_pokok, 'tj' => $tunjangan_jabatan, 'k' => $keterangan, 'id' => $id]);
            logActivity($pdo, 'edit', 'jabatan', "Mengubah jabatan '$nama_jabatan' (ID: $id)");
            $_SESSION['flash_success'] = 'Jabatan berhasil diperbarui.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO jabatan (nama_jabatan, gaji_pokok, tunjangan_jabatan, keterangan) VALUES (:n,:g,:tj,:k)");
            $stmt->execute(['n' => $nama_jabatan, 'g' => $gaji_pokok, 'tj' => $tunjangan_jabatan, 'k' => $keterangan]);
            logActivity($pdo, 'tambah', 'jabatan', "Menambahkan jabatan baru '$nama_jabatan'");
            $_SESSION['flash_success'] = 'Jabatan berhasil ditambahkan.';
        }
    }
    header('Location: index.php');
    exit;
}

// ---- HAPUS ----
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $row = $pdo->prepare("SELECT nama_jabatan FROM jabatan WHERE id=:id");
    $row->execute(['id' => $id]);
    $nama = $row->fetch()['nama_jabatan'] ?? '';

    try {
        $stmt = $pdo->prepare("DELETE FROM jabatan WHERE id=:id");
        $stmt->execute(['id' => $id]);
        logActivity($pdo, 'hapus', 'jabatan', "Menghapus jabatan '$nama' (ID: $id)");
        $_SESSION['flash_success'] = 'Jabatan berhasil dihapus.';
    } catch (PDOException $e) {
        $_SESSION['flash_error'] = 'Tidak bisa menghapus, jabatan masih dipakai oleh pegawai/penggajian.';
    }
    header('Location: index.php');
    exit;
}

$dataJabatan = $pdo->query("SELECT * FROM jabatan ORDER BY nama_jabatan ASC")->fetchAll();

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
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0">Daftar Jabatan</h5>
      <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalJabatan" onclick="bukaTambah()">
        <i class="bi bi-plus-lg"></i> Tambah Jabatan
      </button>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr><th>#</th><th>Nama Jabatan</th><th>Gaji Pokok</th><th>Tunjangan Jabatan (30%)</th><th>Keterangan</th><th class="text-end">Aksi</th></tr>
        </thead>
        <tbody>
        <?php if (empty($dataJabatan)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data jabatan.</td></tr>
        <?php endif; ?>
        <?php foreach ($dataJabatan as $i => $j): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($j['nama_jabatan']) ?></td>
            <td><?= formatRupiah($j['gaji_pokok']) ?></td>
            <td><?= formatRupiah($j['tunjangan_jabatan']) ?></td>
            <td><?= htmlspecialchars($j['keterangan'] ?? '-') ?></td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-warning"
                onclick='bukaEdit(<?= json_encode($j) ?>)'
                data-bs-toggle="modal" data-bs-target="#modalJabatan">
                <i class="bi bi-pencil"></i>
              </button>
              <a class="btn btn-sm btn-outline-danger" href="index.php?hapus=<?= $j['id'] ?>"
                 data-konfirmasi="Jabatan ini akan dihapus:" data-nama="<?= htmlspecialchars($j['nama_jabatan']) ?>" data-judul="Hapus jabatan?" data-tipe="bahaya" data-ok="Ya, hapus" data-batal="Batal" data-memuat="Menghapus..." data-detail="Pegawai dengan jabatan ini menjadi tanpa jabatan|Tindakan ini tidak bisa dibatalkan">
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
<div class="modal fade" id="modalJabatan" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" method="post">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="f_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalJabatanTitle">Tambah Jabatan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Nama Jabatan</label>
          <input type="text" class="form-control" name="nama_jabatan" id="f_nama" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Gaji Pokok</label>
          <input type="text" class="form-control" name="gaji_pokok" id="f_gaji_pokok" required
                 oninput="formatGajiPokok(); hitungTunjanganJabatan();">
        </div>
        <div class="mb-3">
          <label class="form-label">Tunjangan Jabatan <span class="text-muted small">(otomatis 30% dari Gaji Pokok)</span></label>
          <input type="text" class="form-control bg-light" name="tunjangan_jabatan" id="f_tunj_jabatan" readonly>
        </div>
        <div class="mb-3">
          <label class="form-label">Keterangan (opsional)</label>
          <textarea class="form-control" name="keterangan" id="f_ket" rows="2"></textarea>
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
function formatGajiPokok() {
  const el = document.getElementById('f_gaji_pokok');
  el.value = new Intl.NumberFormat('id-ID').format(el.value.toString().replace(/\D/g,'') || 0);
}

// Tunjangan Jabatan otomatis = 30% dari Gaji Pokok yang diinput
function hitungTunjanganJabatan() {
  const gajiPokok = parseFloat(document.getElementById('f_gaji_pokok').value.toString().replace(/\D/g,'')) || 0;
  const tunjangan = Math.round(gajiPokok * 0.30);
  document.getElementById('f_tunj_jabatan').value = new Intl.NumberFormat('id-ID').format(tunjangan);
}

function bukaTambah() {
  document.getElementById('modalJabatanTitle').innerText = 'Tambah Jabatan';
  document.getElementById('f_id').value = '';
  document.getElementById('f_nama').value = '';
  document.getElementById('f_gaji_pokok').value = '';
  document.getElementById('f_tunj_jabatan').value = '0';
  document.getElementById('f_ket').value = '';
}
function bukaEdit(data) {
  document.getElementById('modalJabatanTitle').innerText = 'Edit Jabatan';
  document.getElementById('f_id').value = data.id;
  document.getElementById('f_nama').value = data.nama_jabatan;
  document.getElementById('f_gaji_pokok').value = new Intl.NumberFormat('id-ID').format(data.gaji_pokok);
  document.getElementById('f_tunj_jabatan').value = new Intl.NumberFormat('id-ID').format(data.tunjangan_jabatan);
  document.getElementById('f_ket').value = data.keterangan ?? '';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
