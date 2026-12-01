# PayNow - Sistem Penggajian Pegawai (PHP 8.1.10 + Laragon + MySQL)

Aplikasi ini dibuat dengan PHP native (tanpa framework) + PDO MySQL, Bootstrap 5,
PhpSpreadsheet untuk export/import Excel, dan FPDF untuk cetak slip gaji PDF.
Kompatibel dengan PHP 8.1.10 di Laragon.

> Catatan: nama folder project di disk tetap `payroll-app` (tidak diubah) agar
> instalasi yang sudah ada tidak perlu mengubah path/BASE_URL. Yang berubah
> hanya nama tampilan aplikasi menjadi **PayNow**.

## 0. Landing Page, Akun Demo, dan Deploy

- `index.php` sekarang landing page (deskripsi Employee Space's dan PayNow). Dashboard admin pindah ke `dashboard.php`.
  Setelah **Keluar**, pengguna kembali ke landing page.
- `demo_data.sql` berisi 3 akun demo, 7 pegawai, absensi Sep-Nov 2026, dan gaji Sep-Okt 2026. Jalankan **setelah** `database.sql`:
  `demo_superadmin` / `Demo@2026`, `demo_admin` / `Demo@2026`, pegawai `2025004505` / `01-06-2025`.
- Variabel lingkungan `DEMO_MODE=1` mengunci akun demo (tidak bisa diubah atau dihapus) dan membuat tombol di landing page
  mengisi form login otomatis. Di Laragon variabel ini tidak perlu diisi.
- Panduan lengkap deploy ke Vercel ada di **DEPLOY_VERCEL.md**.

## 1. Persiapan Folder di Laragon

1. Buka folder Laragon Anda, biasanya di `C:\laragon\www`.
2. Salin (copy-paste) seluruh folder `payroll-app` ini ke dalam `C:\laragon\www\`.
   Hasil akhirnya harus seperti: `C:\laragon\www\payroll-app\index.php`, dst.
3. Jalankan Laragon, klik **Start All** (Apache & MySQL harus menyala/hijau).

## 2. Membuat & Mengimport Database

> **Hanya ada 1 file database: `database.sql`.** File ini sudah memuat semua fitur
> (Ingatkan Saya, gaji pokok + tunjangan, cetak slip, NIP, absensi, rekening SeaBank,
> pajak/BPJS otomatis). File `migration_*.sql` sudah dihapus.
> **Perhatian:** file ini menghapus lalu membuat ulang semua tabel, jadi data lama di
> `payroll_db` hilang. Setelah import, buka `install.php` untuk membuat akun login lagi,
> lalu isi rekening SeaBank semua pegawai (penggajian ditolak bila rekening kosong).

Ada 2 cara, pilih salah satu:

### Cara A — Lewat HeidiSQL / phpMyAdmin (GUI, paling mudah)
1. Buka Laragon → klik menu **Database** (akan membuka HeidiSQL) atau buka
   `http://localhost/phpmyadmin` di browser.
2. Buat database baru bernama **`payroll_db`** (jika belum otomatis dibuat oleh script SQL).
3. Pilih database `payroll_db` tersebut, lalu cari menu **Import** / **Execute SQL file**.
4. Pilih file **`database.sql`** yang ada di folder project ini, lalu jalankan/Execute.
5. Pastikan tidak ada error — akan muncul tabel: `users`, `jabatan`, `pegawai`, `penggajian`, `log_aktivitas`.

### Cara B — Lewat Terminal / CMD (untuk yang terbiasa command line)
1. Buka Terminal Laragon (klik kanan pada Laragon → Terminal), lalu jalankan:
   ```
   cd C:\laragon\www\payroll-app
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS payroll_db"
   mysql -u root payroll_db < database.sql
   ```
2. Jika MySQL Anda memakai password, tambahkan `-p` lalu masukkan passwordnya:
   ```
   mysql -u root -p payroll_db < database.sql
   ```

## 3. Konfigurasi Koneksi Database

Buka file `config/database.php`, sesuaikan jika perlu:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'payroll_db');
define('DB_USER', 'root');
define('DB_PASS', '');   // default Laragon: kosong
```

`BASE_URL` sekarang **dideteksi otomatis** (tidak perlu diubah) dan cocok untuk:
- `http://localhost/payroll-app/`
- `http://payroll-app.test/` (virtual host Laragon, folder aplikasi = document root)
- `http://payroll-app.test/payroll-app/` (folder aplikasi bersarang di dalam document root)

Bila ingin menetapkan manual, isi `BASE_URL_MANUAL` di `config/database.php`.

## 4. Install Dependency Excel (PhpSpreadsheet)

Fitur export & import Excel butuh library **PhpOffice/PhpSpreadsheet**. Install lewat Composer:
1. Pastikan Composer sudah terpasang (Laragon biasanya sudah menyediakan; kalau belum,
   download di https://getcomposer.org/download/).
2. Buka Terminal Laragon, arahkan ke folder project:
   ```
   cd C:\laragon\www\payroll-app
   composer install
   ```
3. Tunggu sampai folder `vendor/` terbentuk. Jika sukses, fitur export/import Excel siap dipakai.

> Tanpa langkah ini, semua fitur lain tetap berjalan normal — hanya menu
> **Export Excel** dan **Import Excel** yang membutuhkan folder `vendor/`.
> Fitur **cetak Slip Gaji PDF** memakai library **FPDF** yang sudah disertakan
> langsung di `vendor/fpdf/` (tidak perlu install Composer tambahan).

## 5. Membuat Akun Login Pertama Kali

1. Buka browser, akses: `http://localhost/payroll-app/install.php`
2. Isi form untuk membuat **1 akun Admin** dan **1 akun Super Admin** (bebas username/password).
3. Setelah berhasil, halaman `install.php` otomatis terkunci (tidak bisa dipakai lagi
   selama tabel `users` masih berisi data) — ini untuk keamanan.
4. Silakan login di `http://localhost/payroll-app/login.php`.

## 6. Hak Akses Role

| Fitur                              | Admin | Super Admin |
|-------------------------------------|:-----:|:------------:|
| Beranda (dashboard)                 | ✅    | ✅ (versi ringkasan laporan & log) |
| Data Pegawai (CRUD)                 | ✅    | ❌ |
| Data Jabatan (CRUD)                 | ✅    | ❌ |
| Absensi (hadir / sakit / tidak masuk + bukti sakit) | ✅ | ❌ |
| Penggajian Pegawai (CRUD)           | ✅    | ❌ |
| Cetak Slip Gaji (PDF per karyawan)  | ✅    | ❌ |
| Laporan (lihat + export Excel)      | ✅    | ✅ (lihat + export + **import** Excel) |
| Log Aktivitas Admin                 | ❌    | ✅ |
| Kelola Akun (tambah/edit/hapus login)| ❌   | ✅ |

Setiap aksi tambah/edit/hapus/import yang dilakukan admin otomatis tercatat
di tabel `log_aktivitas` dan bisa dilihat Super Admin di menu **Log Aktivitas**.

Menambah akun login baru **hanya bisa dilakukan Super Admin**, lewat menu **Kelola Akun**
di dalam aplikasi (bukan lagi lewat `install.php`, yang hanya dipakai sekali di awal
untuk membuat 2 akun pertama).

## 6b. Fitur "Ingatkan Saya" (Remember Me)

- Saat login, centang **"Ingatkan saya di perangkat ini"** agar tidak perlu login ulang
  setiap membuka website di device yang sama.
- Masa berlakunya **sliding window 4 jam** dihitung dari aktivitas terakhir di device tersebut:
  - Login jam 16:00 lalu tutup browser jam 16:05 tanpa logout → sistem tetap mengenali
    device itu sampai jam **20:05**.
  - Kalau sebelum jam 20:05 Anda membuka lagi web-nya (misal jam 17:00), jam kedaluwarsa
    otomatis mundur lagi menjadi jam **21:00**, dan seterusnya.
  - Kalau lewat 4 jam tanpa aktivitas, device harus login manual lagi.
- Token disimpan di tabel `remember_tokens` (bukan password asli) dan otomatis terhapus
  saat masa berlaku habis atau saat user menekan **Keluar**.

## 6c. Batas Total Gaji

Total gaji pada modul Penggajian (dan saat import Excel) **tidak akan pernah minus** —
jika total tunjangan dikurangi potongan menghasilkan angka negatif, sistem otomatis
membulatkannya menjadi **Rp 0**.

## 6d. Cetak Slip Gaji (PDF)

- Di menu **Penggajian**, setiap baris data yang sudah dibuat penggajiannya punya
  tombol PDF (ikon <i>file-earmark-pdf</i>) untuk mencetak **slip gaji per 1 karyawan**.
- Slip dibuka di tab baru dalam bentuk PDF dengan desain minimalis, memuat seluruh
  data penggajian: nama, NIK, jabatan, periode, tunjangan jabatan/makan/transport,
  potongan absen/telat/BPJS/pajak, total gaji diterima, keterangan, serta info
  pembuat & tanggal dibuat.
- Setiap slip yang dicetak otomatis tercatat di **Log Aktivitas**.

## 6e. Absensi (tampilan admin)

Menu **Absensi** (khusus Admin) berupa **tabel bulanan**: baris = pegawai, kolom = tanggal. Ganti bulan dan tahun lewat dua dropdown.

- Setiap sel adalah dropdown: **H** (Hadir, hijau), **S** (Sakit, kuning), **TM** (Tidak Masuk, merah), atau kosong.
  Perubahan **tersimpan otomatis**. Tanggal yang belum terjadi dan tanggal sebelum pegawai masuk tidak bisa diubah.
- Pegawai yang absen sendiri lewat Employee Space's otomatis tercatat **Hadir** dengan jam masuk dan pulangnya.
- **Telat** dan **Lembur** (kolom di kanan tabel, format jam:menit) dihitung **otomatis** dari jam absen pegawai:
  masuk setelah 07.30 = telat (tanpa batas), datang sebelum 07.30 dan pulang setelah 17.00 = lembur.
- Ikon jam di sel Hadir membuka detail jam masuk, jam pulang, telat, dan lembur. Admin baru bisa **mengubahnya mulai hari
  berikutnya** (hari ini hanya bisa dilihat). Telat dan lembur ikut terhitung ulang dari jam yang diubah, dan angkanya juga boleh diisi manual.
- Memilih **S** membuka form keterangan sakit bergaya email (perihal, isi, lampiran). Sakit wajib diisi keterangan
  atau minimal satu bukti. Lampiran boleh foto, video (MP4/MOV/WEBM), PDF, DOC/DOCX, maksimal 5 file dan 25 MB per file.
- Mengganti status sel (misalnya Hadir ke Sakit) menghapus jam kerja atau bukti sakit hari itu, dengan konfirmasi.
- Tombol **Isi hari kerja kosong = Hadir** mengisi semua sel kosong Senin-Jumat sampai hari ini (tanpa jam masuk/pulang).
- File bukti disimpan di `assets/uploads/absensi/` dengan nama acak. Folder itu diblokir lewat `.htaccess`,
  jadi file hanya bisa dibuka lewat `absensi/lampiran.php` oleh Admin yang sudah login.
- **Export Excel**: semua absensi bulan terpilih (sheet Absensi, termasuk jam masuk/pulang, telat, lembur) plus sheet Rekap.
- **Import Excel**: membaca kolom NIK, Tanggal, Status, Keterangan. Jam masuk/pulang, telat, dan lembur tidak ikut diimport.
- Jika upload gagal untuk file besar, naikkan `upload_max_filesize` dan `post_max_size` di `php.ini` Laragon.

## 6f. Rekening SeaBank Pegawai

- Form tambah/edit pegawai punya kolom **No. Rekening SeaBank** (placeholder "isikan rekening seabank").
  Hanya angka, harus diawali **90**, panjang 10-15 digit. Satu nomor tidak boleh dipakai dua pegawai.
- Penggajian selalu memakai rekening SeaBank ini. Nomornya disalin ke slip saat slip dibuat,
  sehingga slip lama tidak berubah kalau rekening pegawai diganti kemudian.

## 6g. Aturan Hitung Penggajian

Saat pegawai dipilih di form Penggajian, **semua kolom terisi otomatis** dan tidak bisa diedit. Server menghitung ulang
semuanya saat disimpan, jadi angka dari form atau file Excel tidak dipakai.

| Komponen | Sumber / aturan |
|----------|-----------------|
| Gaji Pokok, Tunjangan Jabatan | dari Data Jabatan milik pegawai |
| Tunjangan Makan / Transport | 20% / 15% gaji pokok |
| **Tambahan Lembur** | menit lembur di Absensi x upah per menit x **1,5** |
| **Potongan Pajak** | **10% dari gaji pokok** |
| **Potongan BPJS** | **2,7% dari gaji pokok** |
| Potongan Tidak Masuk | gaji pokok / 26 hari x jumlah hari TM di Absensi. Sakit tidak dipotong |
| Potongan Telat | menit telat di Absensi x upah per menit |
| Rekening tujuan | rekening SeaBank pegawai di Data Pegawai |

Upah per menit = gaji pokok / 26 hari / 8 jam / 60. Pegawai tanpa jabatan atau tanpa rekening SeaBank tidak bisa diproses.
Semua tarif ada di `includes/auth.php` (`TARIF_PAJAK`, `TARIF_BPJS`, `HARI_KERJA_BULANAN`, `JAM_KERJA_HARIAN`, `FAKTOR_LEMBUR`, dan seterusnya).
Data penggajian lama tidak berubah sampai Anda mengedit atau mengimport ulangnya.

## 6h. Employee Space's (login pegawai)

- Halaman login bertuliskan **Employee Space's**. Pegawai masuk dengan **NIP** dan kata sandi. Admin dan super admin masuk
  dengan username seperti biasa dan langsung diarahkan ke PayNow, sedangkan pegawai diarahkan ke `employee/`.
- Akun pegawai **dibuat otomatis** saat admin menambah pegawai di **Data Pegawai**. Username = NIP, kata sandi awal =
  **tanggal masuk format bulan-hari-tahun** (mis. masuk 5 Maret 2026 -> `03-05-2026`). Mengubah NIK/tanggal masuk ikut
  memperbarui username, tetapi kata sandi tidak berubah. Untuk pegawai lama yang belum punya akun, super admin masih bisa
  membuatnya manual di **Kelola Akun** (Tambah Akun, role Pegawai).
- **Lupa kata sandi?** Pegawai memasukkan NIP, lalu permintaan masuk ke Kelola Akun. Super admin melihat notifikasi
  (badge di menu dan kotak peringatan), mengatur kata sandi baru, lalu menyampaikannya langsung ke pegawai.
  Hanya super admin yang bisa mengatur kata sandi pegawai.
- Pegawai hanya punya dua menu: **Absensi** dan **Gaji** (data miliknya sendiri, termasuk unduh slip PDF).
- **Absen masuk dan pulang hanya bisa pukul 05.00 sampai 20.00** (dicek di server). Masuk setelah 07.30 dihitung telat;
  datang sebelum 07.30 dan pulang setelah 17.00 dihitung lembur. Contoh: masuk 05.00, pulang 20.00 = lembur 5:30.
- Jika pegawai lupa absen, admin mengoreksinya mulai hari berikutnya lewat tabel Absensi.

## 7. Struktur Folder

```
payroll-app/
├── config/database.php      -> koneksi DB & BASE_URL
├── includes/                -> auth.php, header.php, footer.php (layout & helper)
├── assets/css/style.css     -> styling
├── assets/uploads/pegawai/  -> foto pegawai yang diupload
├── assets/uploads/absensi/  -> bukti sakit (diblokir dari akses URL langsung)
├── login.php / logout.php / install.php / 403.php
├── index.php                -> landing page
├── dashboard.php            -> beranda/dashboard admin & super admin
├── api/index.php + vercel.json -> penghubung deploy Vercel
├── demo_data.sql            -> data dan akun demo
├── pegawai/index.php         -> CRUD data pegawai
├── jabatan/index.php         -> CRUD data jabatan
├── absensi/index.php         -> tabel absensi bulanan (dropdown) + bukti sakit
├── absensi/api.php           -> simpan perubahan sel & jam kerja (AJAX)
├── employee/index.php        -> Employee Space's: absen masuk/pulang pegawai
├── employee/gaji.php         -> Employee Space's: slip gaji pegawai
├── lupa_password.php         -> permintaan ganti kata sandi (NIP)
├── absensi/lampiran.php      -> penyaji file bukti sakit (khusus admin login)
├── penggajian/index.php      -> CRUD penggajian (autofill dari jabatan)
├── penggajian/absensi_ringkas.php -> JSON rekap absensi untuk form penggajian
├── penggajian/slip.php       -> cetak slip gaji PDF per karyawan (FPDF)
├── vendor/fpdf/               -> library FPDF (sudah disertakan, tanpa Composer)
├── laporan/index.php         -> tampilan laporan
├── laporan/export.php        -> export Excel (PhpSpreadsheet)
├── laporan/import.php        -> import Excel (super admin, PhpSpreadsheet)
├── log/index.php             -> log aktivitas (super admin)
├── users/index.php           -> kelola akun login (super admin)
├── database.sql              -> schema + data contoh jabatan/pegawai
└── composer.json             -> dependency phpoffice/phpspreadsheet
```

## 8. Catatan Penting

- Format export Excel: nama sheet otomatis diganti sesuai periode laporan
  (misal "Laporan Juli 2026"), **tidak lagi bernama "Sheet1"**.
- Import Excel di menu Laporan (khusus Super Admin) mengharuskan file mengikuti
  format kolom hasil export (kolom NIK dipakai untuk mencocokkan data pegawai).
- Jika ingin reset akun login, hapus semua baris di tabel `users` lalu buka lagi `install.php`.
- Semua password disimpan ter-hash (bcrypt via `password_hash()`), aman dari database dump biasa.
