<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin', 'super_admin']);
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$namaBank = [
    'bca' => 'BCA', 'mandiri' => 'Bank Mandiri', 'bri' => 'BRI', 'bni' => 'BNI',
    'bsi' => 'BSI', 'cimb' => 'CIMB Niaga', 'permata' => 'Bank Permata',
    'danamon' => 'Bank Danamon', 'ocbc' => 'OCBC NISP', 'seabank' => 'SeaBank',
    'jago' => 'Bank Jago', 'jenius' => 'Jenius (BTPN)',
];

$filterBulan = (int)($_GET['bulan'] ?? date('n'));
$filterTahun = (int)($_GET['tahun'] ?? date('Y'));

$stmt = $pdo->prepare("SELECT g.*, p.nama AS nama_pegawai, p.nik, j.nama_jabatan
    FROM penggajian g
    JOIN pegawai p ON p.id = g.pegawai_id
    LEFT JOIN jabatan j ON j.id = g.jabatan_id
    WHERE g.periode_bulan=:b AND g.periode_tahun=:t
    ORDER BY p.nama ASC");
$stmt->execute(['b' => $filterBulan, 't' => $filterTahun]);
$data = $stmt->fetchAll();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Laporan ' . $namaBulan[$filterBulan] . ' ' . $filterTahun); // ganti nama sheet, tidak lagi "Sheet1"

// Judul laporan
$sheet->setCellValue('A1', 'LAPORAN PENGGAJIAN PEGAWAI');
$sheet->mergeCells('A1:W1');
$sheet->setCellValue('A2', 'Periode: ' . $namaBulan[$filterBulan] . ' ' . $filterTahun);
$sheet->mergeCells('A2:W2');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
$sheet->getStyle('A1:A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Paksa kolom B (NIK) selalu bertipe TEKS, supaya Excel tidak membulatkan
// NIK (16 digit) menjadi angka dan menghilangkan digit terakhirnya.
$sheet->getStyle('B5:B100000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

// Rekening juga TEKS supaya angka depan tidak hilang
$sheet->getStyle('Q5:Q100000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
$absensiPeriode = ringkasanAbsensiPeriode($pdo, $filterBulan, $filterTahun);

// Header tabel
$headers = ['No','NIK','Nama Pegawai','Jabatan','Gaji Pokok','Tunjangan Jabatan','Tunjangan Makan','Tunjangan Transport',
    'Potongan Tidak Masuk','Potongan Telat','Potongan BPJS','Potongan Pajak','Total Gaji','Bank Penerima','Periode Bulan','Periode Tahun',
    // Kolom tambahan di sebelah kanan (tidak dibaca saat import)
    'No. Rekening','Hadir','Sakit','Tidak Masuk','Telat (j:mm)','Lembur (j:mm)','Tambahan Lembur'];
$col = 'A';
$headerRow = 4;
foreach ($headers as $h) {
    $sheet->setCellValue($col . $headerRow, $h);
    $col++;
}
$sheet->getStyle('A' . $headerRow . ':W' . $headerRow)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle('A' . $headerRow . ':W' . $headerRow)->getFill()
    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F46E5');

$row = $headerRow + 1;
$no = 1;
foreach ($data as $d) {
    $sheet->setCellValue('A' . $row, $no);
    $sheet->setCellValueExplicit('B' . $row, $d['nik'], DataType::TYPE_STRING);
    $sheet->setCellValue('C' . $row, $d['nama_pegawai']);
    $sheet->setCellValue('D' . $row, $d['nama_jabatan'] ?? '-');
    $sheet->setCellValue('E' . $row, (float)$d['gaji_pokok']);
    $sheet->setCellValue('F' . $row, (float)$d['tunjangan_jabatan']);
    $sheet->setCellValue('G' . $row, (float)$d['tunjangan_makan']);
    $sheet->setCellValue('H' . $row, (float)$d['tunjangan_transport']);
    $sheet->setCellValue('I' . $row, (float)$d['potongan_absen']);
    $sheet->setCellValue('J' . $row, (float)$d['potongan_telat']);
    $sheet->setCellValue('K' . $row, (float)$d['potongan_bpjs']);
    $sheet->setCellValue('L' . $row, (float)$d['potongan_pajak']);
    $sheet->setCellValue('M' . $row, (float)$d['total_gaji']);
    $sheet->setCellValue('N' . $row, $namaBank[$d['bank_penerima']] ?? '-');
    $sheet->setCellValue('O' . $row, (int)$d['periode_bulan']);
    $sheet->setCellValue('P' . $row, (int)$d['periode_tahun']);
    $ab = $absensiPeriode[$d['pegawai_id']] ?? ringkasanKosong();
    $sheet->setCellValueExplicit('Q' . $row, (string)($d['no_rekening'] ?? ''), DataType::TYPE_STRING);
    $sheet->setCellValue('R' . $row, $ab['hadir']);
    $sheet->setCellValue('S' . $row, $ab['sakit']);
    $sheet->setCellValue('T' . $row, $ab['tidak_masuk']);
    $sheet->setCellValueExplicit('U' . $row, formatJamMenit((int)$d['telat_menit']), DataType::TYPE_STRING);
    $sheet->setCellValueExplicit('V' . $row, formatJamMenit((int)$d['lembur_menit']), DataType::TYPE_STRING);
    $sheet->setCellValue('W' . $row, (float)$d['tambahan_lembur']);
    $row++;
    $no++;
}

// Format angka rupiah untuk kolom E..M
if (!empty($data)) {
    $sheet->getStyle('E' . ($headerRow+1) . ':M' . ($row-1))
        ->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle('W' . ($headerRow+1) . ':W' . ($row-1))
        ->getNumberFormat()->setFormatCode('#,##0');
}

// Baris total
$sheet->setCellValue('L' . $row, 'TOTAL');
$sheet->setCellValue('M' . $row, '=SUM(M' . ($headerRow+1) . ':M' . ($row-1) . ')');
$sheet->getStyle('L' . $row . ':M' . $row)->getFont()->setBold(true);
$sheet->getStyle('M' . $row)->getNumberFormat()->setFormatCode('#,##0');

foreach (range('A','W') as $c) {
    $sheet->getColumnDimension($c)->setAutoSize(true);
}

$namaFile = 'Laporan_Penggajian_' . $namaBulan[$filterBulan] . '_' . $filterTahun . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $namaFile . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
