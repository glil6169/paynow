# Panduan Deploy ke Vercel (Employee Space's dan PayNow)

Aplikasi ini memakai PHP dan MySQL. Vercel tidak menyediakan MySQL dan tidak menjalankan PHP secara bawaan, jadi deploy-nya
butuh dua komponen tambahan:

- **Database MySQL online**: panduan ini memakai TiDB Cloud (paket gratis, kompatibel dengan MySQL).
- **Runtime PHP komunitas** `vercel-php` (sudah diatur di `vercel.json`, PHP 8.3).

Yang berjalan di Vercel: landing page, login semua peran, absensi, penggajian, slip PDF, laporan.
Yang tidak berjalan sempurna:

- Upload file (foto pegawai, bukti sakit) tidak tersimpan permanen karena disk Vercel hanya bisa dibaca. Aplikasi menolak
  foto dengan pesan yang jelas. Untuk bukti sakit, gunakan penyimpanan eksternal bila fitur ini dibutuhkan.
- Ekspor/impor Excel memakai PhpSpreadsheet. Runtime Vercel tidak menyertakan ekstensi `gd`, jadi fitur ini perlu diuji
  setelah deploy.

---

## Langkah 1. Buat database di TiDB Cloud

1. Buka https://tidbcloud.com dan daftar (bisa dengan akun Google atau GitHub).
2. Klik **Create Cluster**, pilih paket **Starter** (gratis) dan region terdekat (mis. Singapore). Klik **Create**.
3. Setelah cluster aktif, klik **Connect**. Buat password dengan tombol **Generate Password** dan **simpan**, karena tidak
   ditampilkan lagi.
4. Catat empat nilai ini dari kotak Connect:
   - Host (mis. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`)
   - Port (`4000`)
   - Username (mis. `abc123.root`)
   - Password

## Langkah 2. Import tabel dan data demo

Pakai **HeidiSQL** (sudah ada di Laragon: menu Database).

1. Di HeidiSQL klik **New** untuk membuat sesi baru:
   - Network type: **MariaDB or MySQL (TCP/IP)**
   - Hostname: host dari langkah 1
   - User, Password: dari langkah 1
   - Port: `4000`
   - Tab **SSL**: centang **Use SSL**
2. Klik **Open**.
3. Menu **File > Run SQL file...**, pilih `database.sql`, lalu jalankan. File ini membuat database `payroll_db` beserta semua tabel.
4. Di panel kiri pilih database **payroll_db**, lalu **File > Run SQL file...** dan pilih `demo_data.sql`.
5. Cek tabel `users`: harus ada 32 baris: super admin `1000000001`, admin `1000000002`, admin demo `2021000001`, dan 29 akun pegawai (contoh `2025004505`).

Lewat terminal, hasilnya sama:

```
mysql -h HOST -P 4000 -u USER -p --ssl-mode=VERIFY_IDENTITY < database.sql
mysql -h HOST -P 4000 -u USER -p --ssl-mode=VERIFY_IDENTITY payroll_db < demo_data.sql
```

## Langkah 3. Upload kode ke GitHub

1. Buat akun di https://github.com bila belum punya, lalu klik **New repository** (nama bebas, mis. `paynow`, boleh Private).
2. Buka terminal di folder `payroll-app` (folder yang berisi `index.php` dan `vercel.json`) lalu jalankan:

```
git init
git add .
git commit -m "PayNow dan Employee Space's"
git branch -M main
git remote add origin https://github.com/USERNAME/paynow.git
git push -u origin main
```

Pastikan folder `vendor/` ikut ter-push. Folder itu berisi library Excel dan PDF.

## Langkah 4. Deploy di Vercel

1. Buka https://vercel.com dan masuk dengan GitHub.
2. Klik **Add New > Project**, pilih repository tadi, klik **Import**.
3. Atur:
   - **Framework Preset**: `Other`
   - **Root Directory**: kosongkan bila `vercel.json` ada di root repository
   - **Build Command** dan **Output Directory**: kosongkan
4. Buka **Environment Variables** dan isi:

| Nama | Nilai |
|------|-------|
| `DB_HOST` | host dari TiDB |
| `DB_PORT` | `4000` |
| `DB_NAME` | `payroll_db` |
| `DB_USER` | username dari TiDB |
| `DB_PASS` | password dari TiDB |
| `DB_SSL` | `1` |
| `DEMO_MODE` | `1` (mengunci 3 akun demo dan mengisi form login otomatis) |

5. Klik **Deploy** dan tunggu sampai status **Ready**.
6. Buka alamat `https://nama-project.vercel.app`. Landing page muncul.

Bila build gagal karena versi Node.js, buka **Settings > General > Node.js Version**, pilih `22.x`, lalu **Redeploy**.

Alternatif lewat terminal:

```
npm i -g vercel
vercel          # preview
vercel --prod   # produksi
```

## Langkah 5. Cek hasilnya

1. Di landing page klik **Masuk sebagai admin**. Anda masuk ke PayNow dengan data Sep-Nov 2026.
2. Keluar, lalu klik **Masuk sebagai pegawai**. Anda masuk ke Employee Space's dan bisa absen antara pukul 05.00 dan 20.00 WIB.
3. Keluar, lalu klik **Masuk sebagai super admin**. Menu Log Aktivitas dan Kelola Akun muncul.

## Akun demo

| Peran | Username | Kata sandi | Aplikasi |
|-------|----------|-----------|----------|
| Admin | `2021000001` | `Admin@2026` | PayNow |
| Pegawai | `2025004505` | `Pegawai@2026` | Employee Space's |

Pegawai demo bernama Dewi Lestari. Super admin tidak dijadikan akun demo. Akun super admin dan admin milik Anda (`1000000001`, `1000000002`) ikut terbuat dari `demo_data.sql`; kata sandi awalnya dikirim terpisah dan wajib diganti saat login pertama.

## Kalau ada masalah

| Gejala | Penyebab dan solusi |
|--------|---------------------|
| "Koneksi database gagal" | Cek semua Environment Variables, pastikan `DB_SSL=1`, lalu **Redeploy** (perubahan variabel baru berlaku di deploy berikutnya). |
| Halaman error 500 | Buka project di Vercel, menu **Logs**, lihat pesan error PHP-nya. |
| Login berhasil lalu kembali ke login | Tabel `php_sessions` gagal dibuat. Pastikan user database boleh `CREATE TABLE`. |
| Halaman 404 | Pastikan `vercel.json` dan folder `api/` ada di root repository. |
| Ekspor Excel error | Runtime tidak punya ekstensi `gd`. Fitur lain tetap jalan. |
| Foto pegawai ditolak | Disk Vercel tidak permanen. Simpan data pegawai tanpa foto. |

## Mengembalikan data demo

Pengunjung bisa mengubah data contoh. Untuk mengembalikannya, jalankan ulang `database.sql` lalu `demo_data.sql`
(Langkah 2). Data lama di `payroll_db` terhapus.

## Bila vercel-php bermasalah

`vercel-php` adalah runtime komunitas dan bukan produk resmi Vercel. Bila deploy tetap gagal, aplikasi PHP ini
lebih cocok di layanan yang menjalankan container, seperti Render atau Railway, dengan MySQL dari TiDB yang sama.
