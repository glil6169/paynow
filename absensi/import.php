<?php
/**
 * Import absensi dari Excel (format sama dengan hasil export: NIK, Tanggal, Status, Keterangan).
 * Baris dengan Status kosong dilewati. Data yang sudah ada di tanggal yang sama diperbarui.
 */
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['file_excel']['tmp_name'])) {
    header('Location: index.php'); exit;
}
if (strtolower(pathinfo($_FILES['file_excel']['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
    $_SESSION['flash_error'] = 'File harus berformat .xlsx';
    header('Location: index.php'); exit;
}

function parseTanggalExcel($v): ?string
{
    if ($v === null || $v === '') return null;
    if (is_numeric($v)) {
        try { return XlDate::excelToDateTimeObject((float)$v)->format('Y-m-d'); } catch (Throwable $e) { return null; }
    }
    $v = trim((string)$v);
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y', 'j-n-Y'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $v);
        $err = DateTime::getLastErrors();
        if ($d && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

$petaStatus = ['hadir' => 'hadir', 'sakit' => 'sakit', 'tidak masuk' => 'tidak_masuk', 'tidakmasuk' => 'tidak_masuk', 'alpa' => 'tidak_masuk', 'alpha' => 'tidak_masuk', 'cuti' => 'cuti'];
$uploadDir  = __DIR__ . '/../assets/uploads/absensi/';
$hariIni    = date('Y-m-d');

$tambah = 0; $ubah = 0; $kosong = 0;
$masalah = [];
$fileDihapus = [];
$cachePegawai = [];

try {
    $sheet = IOFactory::load($_FILES['file_excel']['tmp_name'])->getSheet(0);
    $rows  = $sheet->toArray(null, true, true, false);

    $pdo->beginTransaction();
    $cariPeg = $pdo->prepare("SELECT id, tanggal_masuk FROM pegawai WHERE nik = :nik AND status = 'aktif' LIMIT 1");
    $cariAbs = $pdo->prepare("SELECT id, status, keterangan FROM absensi WHERE pegawai_id = :p AND tanggal = :t");
    $hitungLamp = $pdo->prepare("SELECT id, nama_file FROM absensi_lampiran WHERE absensi_id = :a");

    // Baris 0-3: judul & header, data mulai index 4 (sama dengan format export)
    for ($i = 4; $i < count($rows); $i++) {
        $r = $rows[$i];
        $baris = $i + 1;

        $nikRaw = $r[1] ?? '';
        $nik = is_numeric($nikRaw) ? number_format((float)$nikRaw, 0, '', '') : trim((string)$nikRaw);
        if ($nik === '') continue;

        $statusRaw = strtolower(trim((string)($r[5] ?? '')));
        $statusRaw = str_replace(['_', '-'], ' ', $statusRaw);
        if ($statusRaw === '') { $kosong++; continue; }
        if (!isset($petaStatus[$statusRaw])) { $masalah[] = "Baris $baris: status '{$r[5]}' tidak dikenal"; continue; }
        $status = $petaStatus[$statusRaw];

        $tanggal = parseTanggalExcel($r[4] ?? null);
        if (!$tanggal) { $masalah[] = "Baris $baris: tanggal tidak valid"; continue; }
        if ($tanggal > $hariIni) { $masalah[] = "Baris $baris: tanggal $tanggal belum terjadi"; continue; }

        if (!array_key_exists($nik, $cachePegawai)) {
            $cariPeg->execute(['nik' => $nik]);
            $cachePegawai[$nik] = $cariPeg->fetch() ?: null;
        }
        $peg = $cachePegawai[$nik];
        if (!$peg) { $masalah[] = "Baris $baris: NIK $nik tidak ditemukan atau pegawai nonaktif"; continue; }
        if (!empty($peg['tanggal_masuk']) && $peg['tanggal_masuk'] > $tanggal) { $masalah[] = "Baris $baris: tanggal $tanggal sebelum tanggal masuk pegawai"; continue; }

        if ($status === 'cuti') {
            // 1 kali per bulan: cek ke database (termasuk baris yang baru diimpor di transaksi ini)
            $cutiLain = cutiBulanIni($pdo, (int)$peg['id'], $tanggal, $tanggal);
            if ($cutiLain !== null) { $masalah[] = "Baris $baris: jatah cuti {$nik} bulan itu sudah dipakai pada $cutiLain"; continue; }
        }

        $ket = trim((string)($r[6] ?? ''));
        if (mb_strlen($ket) > 1000) { $masalah[] = "Baris $baris: keterangan lebih dari 1000 karakter"; continue; }

        $cariAbs->execute(['p' => $peg['id'], 't' => $tanggal]);
        $lama = $cariAbs->fetch();
        $lampiranLama = [];
        if ($lama) {
            $hitungLamp->execute(['a' => $lama['id']]);
            $lampiranLama = $hitungLamp->fetchAll();
        }

        if ($status === 'sakit') {
            $adaBuktiLama = $lama && $lama['status'] === 'sakit' && (trim((string)$lama['keterangan']) !== '' || $lampiranLama);
            if ($ket === '' && !$adaBuktiLama) {
                $masalah[] = "Baris $baris: status Sakit wajib diisi keterangan (bukti foto/video diunggah lewat halaman Absensi)";
                continue;
            }
            if ($ket === '' && $lama) $ket = (string)$lama['keterangan']; // kosong di file = pertahankan yang lama
            $ketSimpan = $ket !== '' ? $ket : null;
        } else {
            $ketSimpan = null;
        }

        if ($lama) {
            // Status berubah: jam masuk/pulang, telat, dan lembur hari itu dikosongkan
            $hapusWaktu = $lama['status'] !== $status ? ', jam_masuk = NULL, jam_pulang = NULL, telat_menit = 0, lembur_menit = 0' : '';
            $pdo->prepare("UPDATE absensi SET status = :s, keterangan = :k, dicatat_oleh = :u$hapusWaktu WHERE id = :id")
                ->execute(['s' => $status, 'k' => $ketSimpan, 'u' => $_SESSION['user_id'], 'id' => $lama['id']]);
            if ($status !== 'sakit' && $lampiranLama) {
                foreach ($lampiranLama as $l) $fileDihapus[] = $l['nama_file'];
                $pdo->prepare("DELETE FROM absensi_lampiran WHERE absensi_id = :a")->execute(['a' => $lama['id']]);
            }
            $ubah++;
        } else {
            $pdo->prepare("INSERT INTO absensi (pegawai_id, tanggal, status, keterangan, dicatat_oleh) VALUES (:p, :t, :s, :k, :u)")
                ->execute(['p' => $peg['id'], 't' => $tanggal, 's' => $status, 'k' => $ketSimpan, 'u' => $_SESSION['user_id']]);
            $tambah++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['flash_error'] = 'Gagal membaca atau menyimpan file Excel. Pastikan formatnya sama dengan hasil export. Tidak ada data yang berubah.';
    header('Location: index.php'); exit;
}

foreach ($fileDihapus as $nf) { @unlink($uploadDir . basename($nf)); }

if ($tambah + $ubah > 0) {
    logActivity($pdo, 'import', 'absensi', "Import Excel absensi: $tambah ditambah, $ubah diperbarui, " . count($masalah) . " baris gagal");
    $_SESSION['flash_success'] = "Import selesai: $tambah absensi ditambahkan, $ubah diperbarui" . ($kosong ? ", $kosong baris tanpa status dilewati" : '') . '.';
}
if ($masalah) {
    $tampil = array_slice($masalah, 0, 8);
    $sisa = count($masalah) - count($tampil);
    $_SESSION['flash_error'] = count($masalah) . ' baris gagal diimport. ' . implode('; ', $tampil) . ($sisa > 0 ? "; dan $sisa baris lainnya." : '.');
} elseif ($tambah + $ubah === 0) {
    $_SESSION['flash_error'] = 'Tidak ada baris yang diimport. Pastikan kolom Status terisi (Hadir / Sakit / Tidak Masuk).';
}
header('Location: index.php'); exit;
