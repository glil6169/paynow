<?php
/**
 * Simpan perubahan satu sel di tabel absensi (dipanggil lewat fetch dari absensi/index.php).
 *   aksi=set_status : pegawai_id, tanggal, status ('' = kosongkan, 'hadir', 'tidak_masuk', 'cuti')
 *                     Status 'sakit' TIDAK lewat sini karena wajib keterangan/bukti (pakai form di halaman absensi).
 *   aksi=set_waktu  : pegawai_id, tanggal, jam_masuk, jam_pulang, telat (j:mm), lembur (j:mm). Hanya untuk tanggal sebelum hari ini.
 */
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);
header('Content-Type: application/json; charset=utf-8');

function keluar(bool $ok, array $data = [], int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode(['ok' => $ok] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    keluar(false, ['error' => 'Metode tidak diizinkan.'], 405);
}

$aksi      = $_POST['aksi'] ?? '';
$pegawaiId = (int)($_POST['pegawai_id'] ?? 0);
$hariIni   = date('Y-m-d');
$uploadDir = __DIR__ . '/../assets/uploads/absensi/';

$stmt = $pdo->prepare("SELECT id, nama, tanggal_masuk FROM pegawai WHERE id = :id AND status = 'aktif'");
$stmt->execute(['id' => $pegawaiId]);
$pegawai = $stmt->fetch();
if (!$pegawai) {
    keluar(false, ['error' => 'Pegawai tidak ditemukan atau sudah nonaktif.'], 404);
}

try {
    if ($aksi === 'set_status') {
        $tanggal = $_POST['tanggal'] ?? '';
        $status  = $_POST['status'] ?? '';
        $d = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$d || $d->format('Y-m-d') !== $tanggal || $tanggal > $hariIni) {
            keluar(false, ['error' => 'Tanggal tidak valid atau belum terjadi.'], 422);
        }
        if (!empty($pegawai['tanggal_masuk']) && $pegawai['tanggal_masuk'] > $tanggal) {
            keluar(false, ['error' => 'Tanggal ini sebelum tanggal masuk pegawai.'], 422);
        }
        if ($status === 'sakit') {
            keluar(false, ['error' => 'Status Sakit harus diisi lewat form keterangan.'], 422);
        }
        if (!in_array($status, ['', 'hadir', 'tidak_masuk', 'cuti'], true)) {
            keluar(false, ['error' => 'Status tidak valid.'], 422);
        }
        if ($status === 'cuti') {
            $sudah = cutiBulanIni($pdo, $pegawaiId, $tanggal, $tanggal);
            if ($sudah !== null) {
                keluar(false, ['error' => 'Jatah cuti bulan ini sudah dipakai pada tanggal ' . date('d-m-Y', strtotime($sudah)) . '.'], 422);
            }
        }

        $stmt = $pdo->prepare("SELECT id, status FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
        $stmt->execute(['p' => $pegawaiId, 't' => $tanggal]);
        $lama = $stmt->fetch();

        $fileHapus = [];
        if ($lama) {
            $q = $pdo->prepare("SELECT nama_file FROM absensi_lampiran WHERE absensi_id = :a");
            $q->execute(['a' => $lama['id']]);
            $fileHapus = $q->fetchAll(PDO::FETCH_COLUMN);
        }

        $pdo->beginTransaction();
        if ($status === '') {
            if ($lama) {
                $pdo->prepare("DELETE FROM absensi WHERE id = :id")->execute(['id' => $lama['id']]); // lampiran ikut terhapus (CASCADE)
            }
        } elseif ($lama) {
            // Status berubah: keterangan, bukti, dan jam kerja (masuk/pulang/telat/lembur) hari itu dikosongkan
            $hapusWaktu = $lama['status'] !== $status ? ', jam_masuk = NULL, jam_pulang = NULL, telat_menit = 0, lembur_menit = 0' : '';
            $pdo->prepare("UPDATE absensi SET status = :s, keterangan = NULL, dicatat_oleh = :u$hapusWaktu WHERE id = :id")
                ->execute(['s' => $status, 'u' => $_SESSION['user_id'], 'id' => $lama['id']]);
            $pdo->prepare("DELETE FROM absensi_lampiran WHERE absensi_id = :a")->execute(['a' => $lama['id']]);
        } else {
            $pdo->prepare("INSERT INTO absensi (pegawai_id, tanggal, status, dicatat_oleh) VALUES (:p, :t, :s, :u)")
                ->execute(['p' => $pegawaiId, 't' => $tanggal, 's' => $status, 'u' => $_SESSION['user_id']]);
        }
        $pdo->commit();

        foreach ($fileHapus as $nf) {
            @unlink($uploadDir . basename($nf));
        }
        $label = ['' => 'dikosongkan', 'hadir' => 'Hadir', 'tidak_masuk' => 'Tidak Masuk', 'cuti' => 'Cuti'][$status];
        logActivity($pdo, $status === '' ? 'hapus' : ($lama ? 'edit' : 'tambah'), 'absensi',
            "Absensi {$pegawai['nama']} tanggal $tanggal: $label");
        keluar(true, ['status' => $status]);
    }

    if ($aksi === 'set_waktu') {
        $tanggal = $_POST['tanggal'] ?? '';
        $d = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$d || $d->format('Y-m-d') !== $tanggal) {
            keluar(false, ['error' => 'Tanggal tidak valid.'], 422);
        }
        if ($tanggal >= $hariIni) {
            keluar(false, ['error' => 'Jam kerja baru bisa diubah mulai hari berikutnya.'], 422);
        }

        $stmt = $pdo->prepare("SELECT id, status FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
        $stmt->execute(['p' => $pegawaiId, 't' => $tanggal]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== 'hadir') {
            keluar(false, ['error' => 'Jam kerja hanya untuk tanggal berstatus Hadir.'], 422);
        }

        $masuk  = trim($_POST['jam_masuk'] ?? '');
        $pulang = trim($_POST['jam_pulang'] ?? '');
        $mMasuk  = $masuk === ''  ? null : menitDariWaktu($masuk);
        $mPulang = $pulang === '' ? null : menitDariWaktu($pulang);
        if (($masuk !== '' && $mMasuk === null) || ($pulang !== '' && $mPulang === null)) {
            keluar(false, ['error' => 'Format jam tidak valid.'], 422);
        }
        if ($mMasuk !== null && $mPulang !== null && $mPulang <= $mMasuk) {
            keluar(false, ['error' => 'Jam pulang harus setelah jam masuk.'], 422);
        }
        $tMasuk  = $mMasuk === null  ? null : sprintf('%02d:%02d:00', intdiv($mMasuk, 60), $mMasuk % 60);
        $tPulang = $mPulang === null ? null : sprintf('%02d:%02d:00', intdiv($mPulang, 60), $mPulang % 60);

        // Telat & lembur: pakai angka dari form (otomatis dari jam, boleh diedit admin); kosong = hitung otomatis
        $telatTeks  = trim($_POST['telat'] ?? '');
        $lemburTeks = trim($_POST['lembur'] ?? '');
        $telat  = $telatTeks === ''  ? hitungTelatMenit($tMasuk) : parseJamMenit($telatTeks);
        $lembur = $lemburTeks === '' ? hitungLemburMenit($tMasuk, $tPulang) : parseJamMenit($lemburTeks);
        if ($telat === null || $lembur === null) {
            keluar(false, ['error' => 'Telat dan lembur ditulis jam:menit, contoh 1:30.'], 422);
        }
        if ($telat > 24 * 60 || $lembur > 24 * 60) {
            keluar(false, ['error' => 'Telat atau lembur tidak boleh lebih dari 24 jam per hari.'], 422);
        }

        $pdo->prepare("UPDATE absensi SET jam_masuk = :m, jam_pulang = :p, telat_menit = :t, lembur_menit = :l, dicatat_oleh = :u WHERE id = :id")
            ->execute(['m' => $tMasuk, 'p' => $tPulang, 't' => $telat, 'l' => $lembur, 'u' => $_SESSION['user_id'], 'id' => $row['id']]);
        logActivity($pdo, 'edit', 'absensi', "Jam kerja {$pegawai['nama']} tanggal $tanggal: masuk " . ($masuk ?: '-') . ', pulang ' . ($pulang ?: '-')
            . ', telat ' . formatJamMenit($telat) . ', lembur ' . formatJamMenit($lembur));
        keluar(true, [
            'masuk'  => $mMasuk === null  ? '' : substr($tMasuk, 0, 5),
            'pulang' => $mPulang === null ? '' : substr($tPulang, 0, 5),
            'telat'  => $telat,
            'lembur' => $lembur,
        ]);
    }

    keluar(false, ['error' => 'Aksi tidak dikenal.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    keluar(false, ['error' => 'Gagal menyimpan. Coba lagi.'], 500);
}
