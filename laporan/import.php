<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['super_admin']);
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['file_excel']['tmp_name'])) {
    header('Location: index.php');
    exit;
}

$ext = strtolower(pathinfo($_FILES['file_excel']['name'], PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    $_SESSION['flash_error'] = 'File harus berformat .xlsx';
    header('Location: index.php');
    exit;
}

try {
    $spreadsheet = IOFactory::load($_FILES['file_excel']['tmp_name']);
    $sheet = $spreadsheet->getActiveSheet();
    $rows = $sheet->toArray(null, true, true, false);

    // Baris 0-3 adalah judul & header (lihat format export.php), data mulai baris index 4
    $berhasil = 0;
    $gagal = 0;
    $tanpaRekening = 0;

    for ($i = 4; $i < count($rows); $i++) {
        $r = $rows[$i];
        $nikRaw = $r[1] ?? '';
        // Antisipasi jika NIK di file Excel sempat tersimpan sebagai angka
        // (misalnya notasi ilmiah seperti 3.20101E+15) akibat diedit manual.
        if (is_numeric($nikRaw)) {
            $nik = number_format((float)$nikRaw, 0, '', '');
        } else {
            $nik = trim((string)$nikRaw);
        }
        if ($nik === '' || strtoupper($nik) === 'TOTAL') {
            continue; // lewati baris kosong / baris total
        }

        $gajiPokok     = (float)str_replace(['.', ','], '', (string)($r[4] ?? 0));
        $tunjJabatan   = (float)str_replace(['.', ','], '', (string)($r[5] ?? 0));
        $tunjMakan     = (float)str_replace(['.', ','], '', (string)($r[6] ?? 0));
        $tunjTransport = (float)str_replace(['.', ','], '', (string)($r[7] ?? 0));
        $potAbsen      = (float)str_replace(['.', ','], '', (string)($r[8] ?? 0));
        $potTelat      = (float)str_replace(['.', ','], '', (string)($r[9] ?? 0));
        // BPJS (2,7%) dan pajak (10%) dihitung ulang dari gaji pokok; nilai di file Excel diabaikan
        $potBpjs       = hitungBpjs($gajiPokok);
        $potPajak      = hitungPajak($gajiPokok);
        $bulan         = (int)($r[14] ?? date('n'));
        $tahun         = (int)($r[15] ?? date('Y'));

        // Cari pegawai berdasarkan NIK
        $stmt = $pdo->prepare("SELECT id, jabatan_id, no_rekening FROM pegawai WHERE nik = :nik LIMIT 1");
        $stmt->execute(['nik' => $nik]);
        $pegawai = $stmt->fetch();

        if (!$pegawai) {
            $gagal++;
            continue;
        }

        // Rekening tujuan selalu rekening SeaBank pegawai di Data Pegawai
        $noRek = (string)($pegawai['no_rekening'] ?? '');
        if (validasiRekeningSeabank($noRek) !== null) {
            $noRek = '';
            $tanpaRekening++;
        }

        // Lembur dihitung otomatis dari absensi pegawai pada periode itu (kolom file Excel tidak memuat lembur)
        $ringAbsen = ringkasanAbsensi($pdo, (int)$pegawai['id'], $bulan, $tahun);
        $telatMenit    = $ringAbsen['telat_menit'];
        $lemburMenit   = $ringAbsen['lembur_menit'];
        $tambahanLembur = hitungTambahanLembur($gajiPokok, $lemburMenit);

        $total = $gajiPokok + $tunjJabatan + $tunjMakan + $tunjTransport + $tambahanLembur - $potAbsen - $potTelat - $potBpjs - $potPajak;
        $total = max(0, $total); // gaji tidak boleh minus, batas bawah 0

        // Cek apakah data periode ini sudah ada untuk pegawai tsb -> update, jika belum -> insert
        $cek = $pdo->prepare("SELECT id FROM penggajian WHERE pegawai_id=:p AND periode_bulan=:b AND periode_tahun=:t");
        $cek->execute(['p' => $pegawai['id'], 'b' => $bulan, 't' => $tahun]);
        $existing = $cek->fetch();

        if ($existing) {
            $upd = $pdo->prepare("UPDATE penggajian SET jabatan_id=:j, gaji_pokok=:gp, tunjangan_jabatan=:tj, tunjangan_makan=:tm,
                tunjangan_transport=:tt, tambahan_lembur=:tl, potongan_absen=:pa, potongan_telat=:pt, potongan_bpjs=:pb,
                potongan_pajak=:pp, telat_menit=:tmn, lembur_menit=:lmn, total_gaji=:total, bank_penerima=:bank, no_rekening=:rek WHERE id=:id");
            $upd->execute(['j'=>$pegawai['jabatan_id'],'gp'=>$gajiPokok,'tj'=>$tunjJabatan,'tm'=>$tunjMakan,'tt'=>$tunjTransport,
                'tl'=>$tambahanLembur,'tmn'=>$telatMenit,'lmn'=>$lemburMenit,
                'pa'=>$potAbsen,'pt'=>$potTelat,'pb'=>$potBpjs,'pp'=>$potPajak,'total'=>$total,'bank'=>'seabank','rek'=>($noRek !== '' ? $noRek : null),'id'=>$existing['id']]);
        } else {
            $ins = $pdo->prepare("INSERT INTO penggajian (pegawai_id, jabatan_id, periode_bulan, periode_tahun,
                gaji_pokok, tunjangan_jabatan, tunjangan_makan, tunjangan_transport, tambahan_lembur, potongan_absen, potongan_telat,
                potongan_bpjs, potongan_pajak, telat_menit, lembur_menit, total_gaji, bank_penerima, no_rekening, dibuat_oleh)
                VALUES (:p,:j,:b,:t,:gp,:tj,:tm,:tt,:tl,:pa,:pt,:pb,:pp,:tmn,:lmn,:total,:bank,:rek,:oleh)");
            $ins->execute(['p'=>$pegawai['id'],'j'=>$pegawai['jabatan_id'],'b'=>$bulan,'t'=>$tahun,
                'gp'=>$gajiPokok,'tj'=>$tunjJabatan,'tm'=>$tunjMakan,'tt'=>$tunjTransport,'tl'=>$tambahanLembur,'tmn'=>$telatMenit,'lmn'=>$lemburMenit,'pa'=>$potAbsen,'pt'=>$potTelat,
                'pb'=>$potBpjs,'pp'=>$potPajak,'total'=>$total,'bank'=>'seabank','rek'=>($noRek !== '' ? $noRek : null),'oleh'=>$_SESSION['user_id']]);
        }
        $berhasil++;
    }

    logActivity($pdo, 'import', 'penggajian', "Import Excel: $berhasil baris berhasil, $gagal baris gagal (NIK tidak ditemukan)");
    $_SESSION['flash_success'] = "Import selesai. $berhasil data berhasil diproses" . ($gagal > 0 ? ", $gagal data gagal (NIK tidak ditemukan)." : '.')
        . ($tanpaRekening > 0 ? " Perhatian: $tanpaRekening data diimpor tanpa rekening karena pegawainya belum punya rekening SeaBank." : '');

} catch (Exception $e) {
    $_SESSION['flash_error'] = 'Gagal membaca file Excel: ' . $e->getMessage();
}

header('Location: index.php');
exit;
