-- =============================================================
-- DATABASE PAYNOW (SATU FILE, INSTALASI BARU)
-- Sudah mencakup semua fitur: login + ingat saya, jabatan (gaji pokok + tunjangan),
-- pegawai (NIP, tanggal masuk, rekening SeaBank), absensi + bukti sakit,
-- penggajian (pajak 10%, BPJS 2,7%, rekening), dan log aktivitas.
-- File migration_*.sql TIDAK dipakai lagi.
--
-- PERINGATAN: file ini menghapus tabel lama (jika ada) lalu membuatnya ulang,
-- jadi SEMUA data di payroll_db akan hilang.
-- Urutan import: 1) database.sql (struktur)  2) data_awal.sql (super admin, admin, jabatan)
-- Untuk demo publik, import demo_data.sql sebagai pengganti data_awal.sql.
-- Cara import: lihat README.md
-- =============================================================

CREATE DATABASE IF NOT EXISTS payroll_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE payroll_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS login_kunci, sesi_tab, sesi_aktif, php_sessions, password_requests, absensi_lampiran, absensi, penggajian, log_aktivitas, remember_tokens, pegawai, jabatan, users;
SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================
-- TABEL USERS (Login: admin, super_admin, dan user = pegawai)
-- =============================================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    role ENUM('admin','super_admin','user') NOT NULL DEFAULT 'admin',
    pegawai_id INT DEFAULT NULL UNIQUE,   -- hanya untuk akun pegawai (role user), username = NIP
    wajib_ganti_sandi TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = harus mengganti kata sandi saat login berikutnya
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Akun login diisi lewat data_awal.sql (atau demo_data.sql untuk demo).

-- =============================================================
-- TABEL REMEMBER TOKENS ("Ingatkan Saya" - sliding 4 jam per device)
-- =============================================================
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =============================================================
-- TABEL JABATAN
-- =============================================================
CREATE TABLE IF NOT EXISTS jabatan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_jabatan VARCHAR(100) NOT NULL,
    gaji_pokok DECIMAL(15,2) NOT NULL DEFAULT 0,
    tunjangan_jabatan DECIMAL(15,2) NOT NULL DEFAULT 0,
    keterangan VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data jabatan awal ada di data_awal.sql. Tunjangan jabatan = 30% dari gaji pokok (dihitung otomatis di form Data Jabatan).

-- =============================================================
-- TABEL PEGAWAI
-- =============================================================
CREATE TABLE IF NOT EXISTS pegawai (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nik VARCHAR(30) NOT NULL UNIQUE,
    nip VARCHAR(20) DEFAULT NULL,
    nama VARCHAR(100) NOT NULL,
    tempat_lahir VARCHAR(100) DEFAULT NULL,
    tanggal_lahir DATE DEFAULT NULL,
    tanggal_masuk DATE DEFAULT NULL,
    jenis_kelamin ENUM('L','P') DEFAULT 'L',
    alamat TEXT DEFAULT NULL,
    no_telepon VARCHAR(20) DEFAULT NULL,
    no_rekening VARCHAR(20) DEFAULT NULL,   -- rekening SeaBank (diawali 90)
    jabatan_id INT DEFAULT NULL,
    foto VARCHAR(255) DEFAULT NULL,
    status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (jabatan_id) REFERENCES jabatan(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- Akun pegawai (role user) terhubung ke data pegawai; ikut terhapus jika pegawainya dihapus
ALTER TABLE users ADD CONSTRAINT fk_users_pegawai FOREIGN KEY (pegawai_id) REFERENCES pegawai(id) ON DELETE CASCADE;

-- =============================================================
-- TABEL PENGGAJIAN
-- =============================================================
CREATE TABLE IF NOT EXISTS penggajian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pegawai_id INT NOT NULL,
    jabatan_id INT DEFAULT NULL,
    periode_bulan TINYINT NOT NULL,
    periode_tahun SMALLINT NOT NULL,
    gaji_pokok DECIMAL(15,2) NOT NULL DEFAULT 0,
    tunjangan_jabatan DECIMAL(15,2) NOT NULL DEFAULT 0,
    tunjangan_makan DECIMAL(15,2) NOT NULL DEFAULT 0,
    tunjangan_transport DECIMAL(15,2) NOT NULL DEFAULT 0,
    tambahan_lembur DECIMAL(15,2) NOT NULL DEFAULT 0,
    potongan_absen DECIMAL(15,2) NOT NULL DEFAULT 0,
    potongan_telat DECIMAL(15,2) NOT NULL DEFAULT 0,
    potongan_bpjs DECIMAL(15,2) NOT NULL DEFAULT 0,
    potongan_pajak DECIMAL(15,2) NOT NULL DEFAULT 0,
    telat_menit INT UNSIGNED NOT NULL DEFAULT 0,    -- total menit telat bulan itu (untuk slip)
    lembur_menit INT UNSIGNED NOT NULL DEFAULT 0,   -- total menit lembur bulan itu (untuk slip)
    total_gaji DECIMAL(15,2) NOT NULL DEFAULT 0,
    bank_penerima VARCHAR(30) DEFAULT NULL,
    no_rekening VARCHAR(20) DEFAULT NULL,
    keterangan VARCHAR(255) DEFAULT NULL,
    dibuat_oleh INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_periode (pegawai_id, periode_bulan, periode_tahun),
    FOREIGN KEY (pegawai_id) REFERENCES pegawai(id) ON DELETE CASCADE,
    FOREIGN KEY (jabatan_id) REFERENCES jabatan(id) ON DELETE SET NULL,
    FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Catatan: potongan_bpjs = 2,7% dan potongan_pajak = 10% dari gaji_pokok; potongan telat dan tambahan lembur
-- dihitung dari menit telat/lembur di tabel absensi (semua otomatis oleh aplikasi)

-- =============================================================
-- TABEL ABSENSI (hadir / sakit / tidak masuk / cuti, 1 baris per pegawai per tanggal)
-- =============================================================
CREATE TABLE IF NOT EXISTS absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pegawai_id INT NOT NULL,
    tanggal DATE NOT NULL,
    status ENUM('hadir','sakit','tidak_masuk','cuti') NOT NULL,
    jam_masuk TIME DEFAULT NULL,                    -- diisi pegawai (absen 05.00-20.00) atau admin
    jam_pulang TIME DEFAULT NULL,
    telat_menit INT UNSIGNED NOT NULL DEFAULT 0,    -- otomatis: masuk setelah 07.30
    lembur_menit INT UNSIGNED NOT NULL DEFAULT 0,   -- otomatis: sebelum 07.30 dan sesudah 17.00
    keterangan TEXT DEFAULT NULL,
    dicatat_oleh INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_absen (pegawai_id, tanggal),
    KEY idx_absen_tanggal (tanggal),
    FOREIGN KEY (pegawai_id) REFERENCES pegawai(id) ON DELETE CASCADE,
    FOREIGN KEY (dicatat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Lampiran bukti sakit (foto, video, PDF, DOC/DOCX); satu absensi boleh punya beberapa file
CREATE TABLE IF NOT EXISTS absensi_lampiran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    absensi_id INT NOT NULL,
    nama_asli VARCHAR(255) NOT NULL,
    nama_file VARCHAR(100) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    ukuran INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (absensi_id) REFERENCES absensi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Permintaan ganti kata sandi dari pegawai (halaman Lupa kata sandi). Hanya super admin yang memprosesnya.
CREATE TABLE IF NOT EXISTS password_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    status ENUM('menunggu','selesai','ditolak') NOT NULL DEFAULT 'menunggu',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    handled_at DATETIME DEFAULT NULL,
    handled_by INT DEFAULT NULL,
    KEY idx_pwreq_status (status),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =============================================================
-- TABEL LOG AKTIVITAS (khusus dilihat oleh super admin)
-- =============================================================
CREATE TABLE IF NOT EXISTS log_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    nama_user VARCHAR(100) DEFAULT NULL,
    aksi ENUM('tambah','edit','hapus','import','login','cetak') NOT NULL,
    modul VARCHAR(50) NOT NULL,
    keterangan VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =============================================================
-- TABEL SESI_TAB (sinyal tab terbuka untuk login tanpa "Ingatkan saya")
-- =============================================================
CREATE TABLE IF NOT EXISTS sesi_tab (
    sid VARCHAR(128) NOT NULL PRIMARY KEY,
    last_ping INT UNSIGNED NOT NULL,
    bye_at INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- =============================================================
-- TABEL LOGIN_KUNCI (pembatas percobaan login per NIP)
-- 5 gagal = cooldown 60 detik. Cooldown ke-3 = akun terkunci sampai dibuka super admin.
-- =============================================================
CREATE TABLE IF NOT EXISTS login_kunci (
    username VARCHAR(50) NOT NULL PRIMARY KEY,
    gagal INT NOT NULL DEFAULT 0,
    jumlah_cooldown INT NOT NULL DEFAULT 0,
    kunci_sampai INT UNSIGNED NOT NULL DEFAULT 0,
    terkunci TINYINT(1) NOT NULL DEFAULT 0,
    diperbarui INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;
payroll_db