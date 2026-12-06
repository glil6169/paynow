<?php
/**
 * Export absensi ke Excel.
 *   ?mode=harian&tanggal=YYYY-MM-DD  -> semua pegawai aktif pada tanggal itu (status kosong = belum diisi), bisa diisi lalu di-import lagi
 *   ?mode=bulanan&bulan=N&tahun=YYYY -> semua absensi tercatat sebulan (sheet "Absensi") + rekap per pegawai (sheet "Rekap")
 */
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$labelStatus = ['hadir' => 'Hadir', 'sakit' => 'Sakit', 'tidak_masuk' => 'Tidak Masuk', 'cuti' => 'Cuti'];

$mode = (($_GET['mode'] ?? 'harian') === 'bulanan') ? 'bulanan' : 'harian';
$hariIni = date('Y-m-d');

if ($mode === 'harian') {
    $tanggal = $_GET['tanggal'] ?? $hariIni;
    $d = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$d || $d->format('Y-m-d') !== $tanggal) $tanggal = $hariIni;
    $stmt = $pdo->prepare("SELECT p.id AS pegawai_id, p.nik, p.nama, j.nama_jabatan, a.tanggal, a.status, a.keterangan, a.jam_masuk, a.jam_pulang, a.telat_menit, a.lembur_menit,
            (SELECT COUNT(*) FROM absensi_lampiran l WHERE l.absensi_id = a.id) AS jml_lampiran
        FROM pegawai p
        LEFT JOIN jabatan j ON j.id = p.jabatan_id
        LEFT JOIN absensi a ON a.pegawai_id = p.id AND a.tanggal = :t
        WHERE p.status = 'aktif' AND (p.tanggal_masuk IS NULL OR p.tanggal_masuk <= :t2)
        ORDER BY p.nama ASC");
    $stmt->execute(['t' => $tanggal, 't2' => $tanggal]);
    $judul   = 'ABSENSI PEGAWAI';
    $periode = 'Tanggal: ' . $tanggal;
    $namaFile = 'Absensi_' . $tanggal . '.xlsx';
} else {
    $bulan = min(12, max(1, (int)($_GET['bulan'] ?? date('n'))));
    $tahun = (int)($_GET['tahun'] ?? date('Y'));
    $awal  = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-d', strtotime($awal . ' +1 month'));
    $stmt = $pdo->prepare("SELECT p.id AS pegawai_id, p.nik, p.nama, j.nama_jabatan, a.tanggal, a.status, a.keterangan, a.jam_masuk, a.jam_pulang, a.telat_menit, a.lembur_menit,
            (SELECT COUNT(*) FROM absensi_lampiran l WHERE l.absensi_id = a.id) AS jml_lampiran
        FROM absensi a
        JOIN pegawai p ON p.id = a.pegawai_id
        LEFT JOIN jabatan j ON j.id = p.jabatan_id
        WHERE a.tanggal >= :a AND a.tanggal < :b
        ORDER BY p.nama ASC, a.tanggal ASC");
    $stmt->execute(['a' => $awal, 'b' => $akhir]);
    $judul   = 'ABSENSI PEGAWAI';
    $periode = 'Periode: ' . $namaBulan[$bulan] . ' ' . $tahun;
    $namaFile = 'Absensi_' . $namaBulan[$bulan] . '_' . $tahun . '.xlsx';
}
$data = $stmt->fetchAll();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Absensi');

$sheet->setCellValue('A1', $judul);
$sheet->mergeCells('A1:L1');
$sheet->setCellValue('A2', $periode);
$sheet->mergeCells('A2:L2');
$sheet->setCellValue('A3', 'Kolom Status diisi: Hadir / Sakit / Tidak Masuk / Cuti (maksimal 1 kali per pegawai per bulan). Tanggal format YYYY-MM-DD. Sakit wajib diisi Keterangan. Baris dengan Status kosong dilewati saat import.');
$sheet->mergeCells('A3:L3');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
$sheet->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
$sheet->getStyle('A1:A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// NIK dan Tanggal selalu teks supaya Excel tidak mengubahnya
$sheet->getStyle('B5:B100000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
$sheet->getStyle('E5:E100000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

$headers = ['No', 'NIK', 'Nama Pegawai', 'Jabatan', 'Tanggal', 'Status', 'Keterangan', 'Jumlah Lampiran', 'Jam Masuk', 'Jam Pulang', 'Telat (j:mm)', 'Lembur (j:mm)'];
$col = 'A';
foreach ($headers as $h) { $sheet->setCellValue($col++ . '4', $h); }
$sheet->getStyle('A4:L4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle('A4:L4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6D2FE0');

$row = 5;
$no = 1;
foreach ($data as $d) {
    $tgl = $d['tanggal'] ?? ($mode === 'harian' ? $tanggal : '');
    $sheet->setCellValue('A' . $row, $no++);
    $sheet->setCellValueExplicit('B' . $row, (string)$d['nik'], DataType::TYPE_STRING);
    $sheet->setCellValue('C' . $row, $d['nama']);
    $sheet->setCellValue('D' . $row, $d['nama_jabatan'] ?? '-');
    $sheet->setCellValueExplicit('E' . $row, (string)$tgl, DataType::TYPE_STRING);
    $sheet->setCellValue('F' . $row, $labelStatus[$d['status'] ?? ''] ?? '');
    $sheet->setCellValue('G' . $row, $d['keterangan'] ?? '');
    $sheet->setCellValue('H' . $row, (int)$d['jml_lampiran']);
    $sheet->setCellValueExplicit('I' . $row, $d['jam_masuk'] ? formatWaktu($d['jam_masuk']) : '', DataType::TYPE_STRING);
    $sheet->setCellValueExplicit('J' . $row, $d['jam_pulang'] ? formatWaktu($d['jam_pulang']) : '', DataType::TYPE_STRING);
    $sheet->setCellValueExplicit('K' . $row, formatJamMenit((int)($d['telat_menit'] ?? 0)), DataType::TYPE_STRING);
    $sheet->setCellValueExplicit('L' . $row, formatJamMenit((int)($d['lembur_menit'] ?? 0)), DataType::TYPE_STRING);
    $row++;
}

// Dropdown pilihan status
$akhirValidasi = max($row + 200, 300);
for ($r = 5; $r <= $akhirValidasi; $r++) {
    $v = $sheet->getCell('F' . $r)->getDataValidation();
    $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(false)
      ->setShowErrorMessage(true)->setErrorTitle('Status tidak valid')->setError('Pilih Hadir, Sakit, Tidak Masuk, atau Cuti.')
      ->setFormula1('"Hadir,Sakit,Tidak Masuk,Cuti"');
}

foreach (range('A', 'L') as $c) { $sheet->getColumnDimension($c)->setAutoSize(true); }
$sheet->getColumnDimension('G')->setAutoSize(false)->setWidth(50);
$sheet->getStyle('G5:G' . max(5, $row - 1))->getAlignment()->setWrapText(true);

// ---- Sheet rekap (hanya export bulanan) ----
if ($mode === 'bulanan') {
    $rk = $spreadsheet->createSheet();
    $rk->setTitle('Rekap');
    $rk->setCellValue('A1', 'REKAP ABSENSI ' . strtoupper($namaBulan[$bulan]) . ' ' . $tahun);
    $rk->mergeCells('A1:I1');
    $rk->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $rk->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    foreach (['No', 'NIK', 'Nama Pegawai', 'Hadir', 'Sakit', 'Tidak Masuk', 'Cuti', 'Telat (j:mm)', 'Lembur (j:mm)'] as $i => $h) {
        $rk->setCellValue(chr(65 + $i) . '3', $h);
    }
    $rk->getStyle('A3:I3')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $rk->getStyle('A3:I3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6D2FE0');
    $rk->getStyle('B4:B100000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

    $q = $pdo->query("SELECT id, nik, nama FROM pegawai WHERE status = 'aktif' ORDER BY nama ASC");
    $ringkas = ringkasanAbsensiPeriode($pdo, $bulan, $tahun);
    $r = 4; $n = 1;
    foreach ($q->fetchAll() as $p) {
        $a = $ringkas[$p['id']] ?? ringkasanKosong();
        $rk->setCellValue('A' . $r, $n++);
        $rk->setCellValueExplicit('B' . $r, (string)$p['nik'], DataType::TYPE_STRING);
        $rk->setCellValue('C' . $r, $p['nama']);
        $rk->setCellValue('D' . $r, $a['hadir']);
        $rk->setCellValue('E' . $r, $a['sakit']);
        $rk->setCellValue('F' . $r, $a['tidak_masuk']);
        $rk->setCellValue('G' . $r, $a['cuti']);
        $rk->setCellValue('H' . $r, formatJamMenit($a['telat_menit']));
        $rk->setCellValue('I' . $r, formatJamMenit($a['lembur_menit']));
        $r++;
    }
    foreach (range('A', 'I') as $c) { $rk->getColumnDimension($c)->setAutoSize(true); }
    $spreadsheet->setActiveSheetIndex(0);
}

logActivity($pdo, 'cetak', 'absensi', 'Export Excel absensi: ' . $periode);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $namaFile . '"');
header('Cache-Control: max-age=0');
(new Xlsx($spreadsheet))->save('php://output');
exit;
