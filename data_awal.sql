-- =============================================================
-- DATA AWAL PayNow. Import SETELAH database.sql (struktur tabel).
-- Isi: 1 akun Super Admin, 1 akun Admin, dan 19 jabatan contoh. Belum ada pegawai.
--
-- Cara pakai (phpMyAdmin): pilih database payroll_db, tab Import, pilih file ini, Go.
--
-- AKUN AWAL (login memakai NIP). Kata sandi awal dikirim terpisah oleh pembuat aplikasi.
-- Kedua akun WAJIB mengganti kata sandi saat login pertama.
--   Super Admin : NIP 1000000001  (mengelola akun, buka lockdown, laporan, log)
--   Admin       : NIP 1000000002  (mengelola jabatan, pegawai, absensi, penggajian)
-- Ingin NIP lain? Ubah nilai username di bawah sebelum import (harus angka, 4 sampai 20 digit).
--
-- Aman diimport berulang kali: tabel jabatan dan akun dikosongkan lebih dulu.
-- JANGAN diimport pada database yang sudah berisi pegawai atau data penggajian asli.
-- =============================================================
SET NAMES utf8mb4;

DELETE FROM absensi_lampiran;
DELETE FROM absensi;
DELETE FROM penggajian;
DELETE FROM password_requests;
DELETE FROM remember_tokens;
DELETE FROM log_aktivitas;
DELETE FROM login_kunci;
DELETE FROM users;
DELETE FROM pegawai;
DELETE FROM jabatan;

INSERT INTO jabatan (id, nama_jabatan, gaji_pokok, tunjangan_jabatan, keterangan) VALUES
(1,'Chief Executive Officer (CEO)',35000000,10500000,'Pimpinan tertinggi perusahaan'),
(2,'Chief Technology Officer (CTO)',30000000,9000000,'Pimpinan bidang teknologi dan produk'),
(3,'Chief Financial Officer (CFO)',30000000,9000000,'Pimpinan bidang keuangan'),
(4,'Chief Operating Officer (COO)',30000000,9000000,'Pimpinan bidang operasional harian'),
(5,'Manager Keuangan',13500000,4050000,'Kepala divisi Keuangan dan Akuntansi'),
(6,'Manager SDM',12000000,3600000,'Kepala divisi Sumber Daya Manusia'),
(7,'Manager Pemasaran',12500000,3750000,'Kepala divisi Pemasaran dan Penjualan'),
(8,'Manager Operasional',13000000,3900000,'Kepala divisi Operasional'),
(9,'Manager Teknologi Informasi',14000000,4200000,'Kepala divisi Teknologi Informasi'),
(10,'Ketua Tim Keuangan',8500000,2550000,'Memimpin tim divisi Keuangan'),
(11,'Ketua Tim SDM',7500000,2250000,'Memimpin tim divisi SDM'),
(12,'Ketua Tim Pemasaran',8000000,2400000,'Memimpin tim divisi Pemasaran'),
(13,'Ketua Tim Operasional',7500000,2250000,'Memimpin tim divisi Operasional'),
(14,'Ketua Tim Teknologi Informasi',9000000,2700000,'Memimpin tim divisi Teknologi Informasi'),
(15,'Anggota Tim Keuangan',5500000,1650000,'Pelaksana di divisi Keuangan'),
(16,'Anggota Tim SDM',4800000,1440000,'Pelaksana di divisi SDM'),
(17,'Anggota Tim Pemasaran',5000000,1500000,'Pelaksana di divisi Pemasaran'),
(18,'Anggota Tim Operasional',4500000,1350000,'Pelaksana di divisi Operasional'),
(19,'Anggota Tim Teknologi Informasi',6000000,1800000,'Pelaksana di divisi Teknologi Informasi');

INSERT INTO users (id, username, password, nama_lengkap, role, pegawai_id, wajib_ganti_sandi) VALUES
(1,'1000000001','$2y$10$xjtV0cuzCfHiZUmq.vnOpejzn4nEGFLRkS5S0vFI/9n.NC/u6rIQq','Super Admin','super_admin',NULL,1),
(2,'1000000002','$2y$10$kE5Z3ZVexiZehUPYAdnFHebFtynO.NB5/yaXKFf.3ffalK4r2y0e6','Admin Utama','admin',NULL,1);
