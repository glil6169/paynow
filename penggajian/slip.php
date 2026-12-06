<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin', 'user']); // pegawai (user) hanya boleh membuka slip miliknya sendiri
require_once __DIR__ . '/../vendor/fpdf/fpdf.php';

$namaBulan = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$namaBank = [
    'bca' => 'BCA',
    'mandiri' => 'Bank Mandiri',
    'bri' => 'BRI',
    'bni' => 'BNI',
    'bsi' => 'BSI',
    'cimb' => 'CIMB Niaga',
    'permata' => 'Bank Permata',
    'danamon' => 'Bank Danamon',
    'ocbc' => 'OCBC NISP',
    'seabank' => 'SeaBank',
    'jago' => 'Bank Jago',
    'jenius' => 'Jenius (BTPN)',
];

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(400);
    die('ID penggajian tidak valid.');
}

$stmt = $pdo->prepare("SELECT g.*, p.nama AS nama_pegawai, p.nik, p.jenis_kelamin,
        j.nama_jabatan, u.nama_lengkap AS dibuat_oleh_nama
    FROM penggajian g
    JOIN pegawai p ON p.id = g.pegawai_id
    LEFT JOIN jabatan j ON j.id = g.jabatan_id
    LEFT JOIN users u ON u.id = g.dibuat_oleh
    WHERE g.id = :id LIMIT 1");
$stmt->execute(['id' => $id]);
$g = $stmt->fetch();

if (!$g) {
    http_response_code(404);
    die('Data penggajian tidak ditemukan.');
}

if (($_SESSION['role'] ?? '') === 'user' && (int)$g['pegawai_id'] !== (int)($_SESSION['pegawai_id'] ?? 0)) {
    http_response_code(403);
    die('Anda tidak berhak membuka slip ini.');
}

if (($_SESSION['role'] ?? '') !== 'user') {
logActivity($pdo, 'cetak', 'penggajian', "Mencetak slip gaji {$g['nama_pegawai']} periode {$namaBulan[(int)$g['periode_bulan']]}/{$g['periode_tahun']}");
}

/** Latin-1 core fonts di FPDF tidak mendukung UTF-8, jadi semua teks dinamis dikonversi dulu */
function t($s): string
{
    $s = (string)($s ?? '');
    $conv = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
    return $conv !== false ? $conv : $s;
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

$totalTunjangan = $g['gaji_pokok'] + $g['tunjangan_jabatan'] + $g['tunjangan_makan'] + $g['tunjangan_transport'] + $g['tambahan_lembur'];
$totalPotongan  = $g['potongan_absen'] + $g['potongan_telat'] + $g['potongan_bpjs'] + $g['potongan_pajak'];

class SlipPDF extends FPDF
{
    public $namaPegawai = '';
    public $periode = '';

    function Footer()
    {
        $this->SetY(-16);
        $this->SetDrawColor(220, 220, 220);
        $this->Line(15, $this->GetY(), 195, $this->GetY());
        $this->SetY(-13);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(150, 150, 150);
        $this->Cell(0, 5, t('Dokumen ini dibuat otomatis oleh sistem PayNow dan sah tanpa tanda tangan basah.'), 0, 0, 'L');
        $this->Cell(0, 5, 'Halaman ' . $this->PageNo(), 0, 0, 'R');
    }
}

$pdf = new SlipPDF('P', 'mm', 'A4');
$pdf->namaPegawai = $g['nama_pegawai'];
$pdf->periode = $namaBulan[(int)$g['periode_bulan']] . ' ' . $g['periode_tahun'];
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 20);
$pdf->AddPage();
$pdf->SetTextColor(30, 30, 30);

// ===== Header minimalis =====
$pdf->SetFont('Helvetica', 'B', 15);
$pdf->Cell(120, 7, t('PAYNOW'), 0, 0, 'L');
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell(65, 7, t('Slip Gaji Karyawan'), 0, 1, 'R');

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell(120, 5, t('Sistem Informasi Penggajian Pegawai'), 0, 0, 'L');
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(65, 5, t('Periode ' . $pdf->periode), 0, 1, 'R');

$pdf->Ln(3);
$pdf->SetDrawColor(30, 30, 30);
$pdf->SetLineWidth(0.5);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(6);

// ===== Info karyawan =====
$labelW = 32;

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Nama Karyawan'), 0, 0);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(63, 6, ': ' . t($g['nama_pegawai']), 0, 0);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('No. Slip'), 0, 0);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 6, ': SG-' . str_pad((string)$g['id'], 5, '0', STR_PAD_LEFT) . '-' . $g['periode_bulan'] . $g['periode_tahun'], 0, 1);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('NIK'), 0, 0);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(63, 6, ': ' . t($g['nik']), 0, 0);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Periode'), 0, 0);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 6, ': ' . t($pdf->periode), 0, 1);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Jabatan'), 0, 0);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(63, 6, ': ' . t($g['nama_jabatan'] ?? '-'), 0, 0);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Tgl Cetak'), 0, 0);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 6, ': ' . date('d/m/Y H:i'), 0, 1);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Bank Penerima'), 0, 0);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(63, 6, ': ' . t($namaBank[$g['bank_penerima']] ?? '-'), 0, 0);

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('No. Rekening'), 0, 0);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 6, ': ' . t(formatRekening($g['no_rekening'] ?? '')), 0, 1);

// Rekap absensi periode slip (dari menu Absensi)
$abs = ringkasanAbsensi($pdo, (int)$g['pegawai_id'], (int)$g['periode_bulan'], (int)$g['periode_tahun']);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell($labelW, 6, t('Kehadiran'), 0, 0);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 6, ': ' . t("Hadir {$abs['hadir']} hari   |   Sakit {$abs['sakit']} hari   |   Tidak masuk {$abs['tidak_masuk']} hari   |   Cuti {$abs['cuti']} hari   |   Telat " . formatJamMenit((int)$g['telat_menit']) . "   |   Lembur " . formatJamMenit((int)$g['lembur_menit'])), 0, 1);

$pdf->Ln(6);

// ===== Helper untuk baris rincian (label kiri, nominal kanan) =====
function baris($pdf, $label, $nilai, $bold = false, $warna = [30, 30, 30])
{
    $pdf->SetFont('Helvetica', $bold ? 'B' : '', 9.5);
    $pdf->SetTextColor($warna[0], $warna[1], $warna[2]);
    $pdf->Cell(140, 7, t($label), 0, 0, 'L');
    $pdf->Cell(40, 7, rupiah($nilai), 0, 1, 'R');
}

// ===== Pendapatan =====
$pdf->SetFillColor(245, 245, 245);
$pdf->SetFont('Helvetica', 'B', 9.5);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(180, 7, t('PENDAPATAN'), 0, 1, 'L', true);
$pdf->Ln(1);

baris($pdf, 'Gaji Pokok', $g['gaji_pokok']);
baris($pdf, 'Tunjangan Jabatan', $g['tunjangan_jabatan']);
baris($pdf, 'Tunjangan Makan', $g['tunjangan_makan']);
baris($pdf, 'Tunjangan Transport', $g['tunjangan_transport']);
baris($pdf, 'Lembur (' . formatJamMenit((int)$g['lembur_menit']) . ' jam)', $g['tambahan_lembur']);
$pdf->SetDrawColor(220, 220, 220);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
baris($pdf, 'Jumlah Pendapatan', $totalTunjangan, true);

$pdf->Ln(3);

// ===== Potongan =====
$pdf->SetFillColor(245, 245, 245);
$pdf->SetFont('Helvetica', 'B', 9.5);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(180, 7, t('POTONGAN'), 0, 1, 'L', true);
$pdf->Ln(1);

baris($pdf, 'Potongan Tidak Masuk', $g['potongan_absen']);
baris($pdf, 'Potongan Keterlambatan (' . formatJamMenit((int)$g['telat_menit']) . ' jam)', $g['potongan_telat']);
baris($pdf, 'Potongan BPJS', $g['potongan_bpjs']);
baris($pdf, 'Potongan Pajak (PPh)', $g['potongan_pajak']);
$pdf->SetDrawColor(220, 220, 220);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
baris($pdf, 'Jumlah Potongan', $totalPotongan, true);

$pdf->Ln(4);

// ===== Total Gaji Diterima =====
$pdf->SetFillColor(30, 30, 30);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->Cell(140, 10, '  ' . t('TOTAL GAJI DITERIMA'), 0, 0, 'L', true);
$pdf->Cell(40, 10, rupiah($g['total_gaji']) . '  ', 0, 1, 'R', true);
$pdf->SetTextColor(30, 30, 30);

$pdf->Ln(6);

// ===== Keterangan (jika ada) =====
if (trim((string)$g['keterangan']) !== '') {
    $pdf->SetFont('Helvetica', '', 8.5);
    $pdf->SetTextColor(120, 120, 120);
    $pdf->Cell(0, 5, t('Keterangan:'), 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(30, 30, 30);
    $pdf->MultiCell(0, 5, t($g['keterangan']));
    $pdf->Ln(3);
}

// ===== Info tambahan =====
$pdf->SetFont('Helvetica', '', 7.5);
$pdf->SetTextColor(150, 150, 150);
$pdf->Cell(0, 5, t('Dibuat oleh: ' . ($g['dibuat_oleh_nama'] ?? '-') . '   |   Dibuat pada: ' . date('d/m/Y H:i', strtotime($g['created_at']))), 0, 1);

$filename = 'Slip_Gaji_' . preg_replace('/[^A-Za-z0-9]+/', '_', $g['nama_pegawai']) . '_' . $g['periode_bulan'] . '_' . $g['periode_tahun'] . '.pdf';
$pdf->Output('I', $filename);
