<?php
/**
 * Landing page. Sengaja tidak memuat database: halaman ini tetap tampil walau koneksi DB bermasalah.
 * Dashboard admin ada di dashboard.php, login di login.php.
 */
if (session_status() === PHP_SESSION_NONE && !getenv('VERCEL') && getenv('SESSION_DB') !== '1') {
    @session_start();
}
$sudahLogin = !empty($_SESSION['user_id']);
$tujuan     = (($_SESSION['role'] ?? '') === 'user') ? 'employee/index.php' : 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PayNow - Absensi dan Penggajian Pegawai</title>
<meta name="description" content="PayNow: pegawai absen dan membuka slip gaji sendiri, admin mengelola data pegawai, absensi, dan penggajian otomatis.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/paynow-favicon.png">
<link rel="apple-touch-icon" href="assets/img/paynow-apple-touch.png">
<meta name="theme-color" content="#6d2fe0">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
  /* ---------- Token: primitif -> semantik ---------- */
  :root {
    /* Palet dari logo: ungu #6d2fe0 sampai lavender, teks indigo gelap #241378 */
    --indigo-50:#f3ecff; --indigo-100:#e4d6ff; --indigo-600:#6d2fe0; --indigo-700:#4c1d95;
    --violet-600:#7c3aed; --violet-800:#5b21b6; --ink:#1e1066;
    --slate-50:#faf7ff; --slate-200:#e6dcf8; --slate-500:#6b6385; --slate-700:#3b3358; --slate-900:#1e1066;
    --green-100:#dcfce7; --green-700:#15803d; --amber-100:#fef3c7; --amber-700:#b45309; --red-100:#fee2e2; --red-700:#b91c1c;

    --c-brand: var(--indigo-600);
    --c-brand-strong: var(--indigo-700);
    --c-brand-2: var(--violet-600);
    --c-bg: #ffffff;
    --c-surface: var(--slate-50);
    --c-border: var(--slate-200);
    --c-text: var(--slate-900);
    --c-muted: var(--slate-500);
    --c-body: var(--slate-700);
    --grad: linear-gradient(135deg, var(--violet-800), var(--violet-600));

    --radius: 16px;
    --shadow: 0 1px 2px rgba(15,23,42,.06), 0 12px 32px -12px rgba(109,47,224,.25);
    --gutter: clamp(16px, 4vw, 32px);
  }
  *, *::before, *::after { box-sizing: border-box; }
  html { scroll-behavior: smooth; scroll-padding-top: 76px; }
  body { margin:0; font-family:'Plus Jakarta Sans','Segoe UI',Roboto,Arial,sans-serif; font-size:1rem; line-height:1.6;
         color:var(--c-body); background:var(--c-bg); -webkit-font-smoothing:antialiased; }
  h1,h2,h3 { color:var(--c-text); line-height:1.2; margin:0; letter-spacing:-.02em; }
  p { margin:0; }
  a { color:var(--c-brand); }
  .wrap { width:100%; max-width:1120px; margin:0 auto; padding:0 var(--gutter); }
  :focus-visible { outline:3px solid #c4a5fb; outline-offset:2px; border-radius:6px; }

  /* ---------- Tombol ---------- */
  .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:48px; padding:0 22px;
         border-radius:12px; font:inherit; font-weight:600; text-decoration:none; border:1.5px solid transparent;
         cursor:pointer; transition:transform .15s ease, box-shadow .15s ease, background-color .15s ease; }
  .btn:active { transform:translateY(1px); }
  .btn-primary { background:var(--grad); color:#fff; box-shadow:0 8px 20px -8px rgba(109,47,224,.7); }
  .btn-primary:hover { box-shadow:0 12px 24px -8px rgba(109,47,224,.8); color:#fff; }
  .btn-ghost { background:#fff; color:var(--c-brand-strong); border-color:var(--c-border); }
  .btn-ghost:hover { background:var(--indigo-50); border-color:var(--indigo-100); }
  .btn-sm { min-height:44px; padding:0 16px; font-size:.95rem; }

  /* ---------- Navigasi ---------- */
  .nav { position:sticky; top:0; z-index:50; background:rgba(255,255,255,.9); backdrop-filter:blur(10px);
         border-bottom:1px solid var(--c-border); }
  .nav .wrap { display:flex; align-items:center; justify-content:space-between; min-height:64px; gap:12px; }
  .brand { display:flex; align-items:center; gap:10px; font-weight:800; color:var(--c-text); text-decoration:none; font-size:1.05rem; }
  .brand-logos { display:flex; }
  .brand-logos img { width:38px; height:38px; border-radius:10px; box-shadow:0 2px 8px rgba(109,47,224,.25); }
  .brand-logos img + img { margin-left:6px; }
  .brand-text { display:none; }
  @media (min-width:480px) { .brand-text { display:inline; } }
  .nav-links { display:none; gap:4px; }
  .nav-links a { padding:10px 14px; border-radius:10px; color:var(--c-body); text-decoration:none; font-weight:500; }
  .nav-links a:hover { background:var(--c-surface); color:var(--c-text); }
  @media (min-width:820px) { .nav-links { display:flex; } }

  /* ---------- Hero ---------- */
  .hero { position:relative; overflow:hidden; background:
            radial-gradient(900px 420px at 85% -10%, var(--indigo-100), transparent 60%),
            radial-gradient(700px 380px at -10% 10%, #efe3ff, transparent 55%), var(--c-bg); }
  .hero .wrap { display:grid; gap:48px; padding-top:56px; padding-bottom:72px; align-items:center; }
  @media (min-width:900px) { .hero .wrap { grid-template-columns:1.05fr .95fr; padding-top:88px; padding-bottom:104px; } }
  .eyebrow { display:inline-flex; align-items:center; gap:8px; padding:6px 12px; border-radius:999px; background:var(--indigo-50);
             color:var(--c-brand-strong); font-weight:600; font-size:.85rem; margin-bottom:20px; }
  .hero h1 { font-size:clamp(2.1rem, 5.2vw, 3.4rem); font-weight:800; }
  .hero h1 span { background:var(--grad); -webkit-background-clip:text; background-clip:text; color:transparent; }
  .hero .lead { margin-top:20px; font-size:1.125rem; max-width:34em; }
  .cta { display:flex; flex-wrap:wrap; gap:12px; margin-top:32px; }

  /* kartu contoh slip di hero */
  .slip { background:#fff; border:1px solid var(--c-border); border-radius:20px; box-shadow:var(--shadow); padding:24px; max-width:420px; margin-inline:auto; width:100%; }
  .slip-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; }
  .slip-head b { color:var(--c-text); }
  .chip { display:inline-block; padding:3px 10px; border-radius:999px; font-size:.78rem; font-weight:700; }
  .chip-g { background:var(--green-100); color:var(--green-700); }
  .chip-a { background:var(--amber-100); color:var(--amber-700); }
  .chip-r { background:var(--red-100); color:var(--red-700); }
  .slip dl { margin:0; }
  .slip .row { display:flex; justify-content:space-between; gap:16px; padding:9px 0; border-bottom:1px dashed var(--c-border); font-size:.95rem; }
  .slip .row dd { margin:0; font-variant-numeric:tabular-nums; color:var(--c-text); font-weight:600; }
  .slip .row.minus dd { color:var(--red-700); }
  .slip .total { display:flex; justify-content:space-between; align-items:baseline; margin-top:16px; padding:14px 16px; border-radius:12px; background:var(--grad); color:#fff; }
  .slip .total b { font-size:1.35rem; font-variant-numeric:tabular-nums; }
  .slip-note { margin-top:12px; font-size:.8rem; color:var(--c-muted); }
  .week { display:flex; gap:6px; margin-top:20px; flex-wrap:wrap; }
  .week small { color:var(--c-muted); width:100%; }

  /* ---------- Seksi umum ---------- */
  section { padding:72px 0; }
  .sec-head { max-width:40em; margin-bottom:40px; }
  .sec-head h2 { font-size:clamp(1.6rem, 3.6vw, 2.25rem); font-weight:800; }
  .sec-head p { margin-top:12px; font-size:1.05rem; }
  .alt { background:var(--c-surface); }

  /* Dua produk */
  .grid2 { display:grid; gap:24px; }
  @media (min-width:860px) { .grid2 { grid-template-columns:1fr 1fr; } }
  .card { background:#fff; border:1px solid var(--c-border); border-radius:var(--radius); padding:28px; }
  .product { display:flex; flex-direction:column; gap:16px; }
  .product .logo { width:88px; height:88px; filter:drop-shadow(0 10px 16px rgba(109,47,224,.25)); }
  .product h3 { font-size:1.4rem; font-weight:800; }
  .tag { font-size:.82rem; font-weight:600; color:var(--c-brand-strong); }
  .ticks { list-style:none; margin:4px 0 0; padding:0; display:grid; gap:10px; }
  .ticks li { display:flex; gap:10px; align-items:flex-start; }
  .ticks i { color:var(--c-brand); margin-top:3px; flex:none; }

  /* Langkah */
  .steps { display:grid; gap:20px; counter-reset:s; }
  @media (min-width:860px) { .steps { grid-template-columns:repeat(3,1fr); } }
  .step { position:relative; padding:24px; padding-top:56px; }
  .step::before { counter-increment:s; content:counter(s); position:absolute; top:20px; left:24px; width:30px; height:30px; border-radius:50%;
                  background:var(--indigo-50); color:var(--c-brand-strong); font-weight:800; display:grid; place-items:center; }
  .step h3 { font-size:1.1rem; margin-bottom:6px; }

  /* Akun demo */
  .demo-grid { display:grid; gap:20px; max-width:860px; margin-inline:auto; }
  @media (min-width:900px) { .demo-grid { grid-template-columns:repeat(2,1fr); } }
  .demo { display:flex; flex-direction:column; gap:14px; }
  .demo h3 { font-size:1.15rem; display:flex; align-items:center; gap:10px; }
  .cred { display:grid; gap:8px; }
  .cred .field { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:8px 8px 8px 14px; background:var(--c-surface);
                 border:1px solid var(--c-border); border-radius:10px; }
  .cred .lab { font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; color:var(--c-muted); font-weight:700; display:block; }
  .cred code { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:.95rem; color:var(--c-text); word-break:break-all; user-select:all; -webkit-user-select:all; }
  .copy { flex:none; min-width:44px; min-height:44px; padding:0 12px; border:0; background:transparent; border-radius:8px; color:var(--c-brand-strong); cursor:pointer; font:inherit; font-weight:600; font-size:.88rem; white-space:nowrap; }
  .copy:hover { background:var(--indigo-100); }
  .demo .ticks li { font-size:.95rem; }
  .demo .btn { margin-top:auto; }
  .warn { display:flex; gap:12px; align-items:flex-start; margin-top:28px; padding:16px 18px; border-radius:12px; background:var(--amber-100); color:#78350f; font-size:.95rem; }
  .warn i { margin-top:3px; }

  /* Footer */

  .kontak-grid { display:grid; gap:16px; }
  @media (min-width:700px) { .kontak-grid { grid-template-columns:repeat(3,1fr); } }
  .kontak { display:flex; align-items:center; gap:14px; padding:18px; text-decoration:none; color:var(--c-text); min-height:44px;
            transition:transform .18s, box-shadow .18s, border-color .18s; }
  .kontak:hover { transform:translateY(-3px); border-color:var(--c-brand); box-shadow:0 12px 28px rgba(109,47,224,.18); }
  .kontak:focus-visible { outline:3px solid var(--c-brand); outline-offset:3px; }
  .kontak .ikon { flex:none; width:48px; height:48px; border-radius:14px; display:grid; place-items:center; font-size:1.4rem; color:#fff; }
  .kontak .ikon.ig { background:linear-gradient(135deg,#6d2fe0,#d946ef 60%,#f97316); }
  .kontak .ikon.yt { background:#e11d48; }
  .kontak .ikon.wa { background:#16a34a; }
  .kontak strong { display:block; font-size:1rem; }
  .kontak span.sub { display:block; color:var(--c-muted); font-size:.9rem; overflow-wrap:anywhere; }
  @media (prefers-reduced-motion: reduce) { .kontak { transition:none; } .kontak:hover { transform:none; } }
  footer { padding:40px 0; border-top:1px solid var(--c-border); color:var(--c-muted); font-size:.92rem; }
  footer .wrap { display:flex; flex-wrap:wrap; justify-content:space-between; gap:12px; }

  @media (prefers-reduced-motion: reduce) { html { scroll-behavior:auto; } .btn { transition:none; } }
</style>
</head>
<body>

<header class="nav">
  <div class="wrap">
    <a class="brand" href="#atas" aria-label="PayNow, ke atas">
      <span class="brand-logos" aria-hidden="true"><img src="assets/img/paynow-64.png" width="38" height="38" alt=""></span>
      <span class="brand-text">PayNow</span>
    </a>
    <nav class="nav-links" aria-label="Navigasi utama">
      <a href="#aplikasi">Aplikasi</a>
      <a href="#cara">Cara pakai</a>
      <a href="#demo">Akun demo</a>
      <a href="#kontak">Kontak</a>
    </nav>
    <?php if ($sudahLogin): ?>
      <a class="btn btn-primary btn-sm" href="<?= $tujuan ?>"><i class="bi bi-speedometer2" aria-hidden="true"></i> Buka aplikasi</a>
    <?php else: ?>
      <a class="btn btn-primary btn-sm" href="login.php"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Masuk</a>
    <?php endif; ?>
  </div>
</header>

<main id="atas">
  <section class="hero" style="padding:0">
    <div class="wrap">
      <div>
        <span class="eyebrow"><i class="bi bi-stars" aria-hidden="true"></i> Absensi dan penggajian dalam satu aplikasi</span>
        <h1>Pegawai absen sendiri. <span>Gaji terhitung otomatis.</span></h1>
        <p class="lead">Pegawai absen dan membuka slip gaji di area pegawai. Admin mengelola data pegawai, absensi, dan penggajian di panel admin. Pajak, BPJS, telat, dan lembur masuk ke perhitungan tanpa input manual.</p>
        <div class="cta">
          <?php if ($sudahLogin): ?>
            <a class="btn btn-primary" href="<?= $tujuan ?>">Lanjut ke aplikasi <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
          <?php else: ?>
            <a class="btn btn-primary" href="login.php">Masuk ke aplikasi <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
          <?php endif; ?>
          <a class="btn btn-ghost" href="#demo">Coba dengan akun demo</a>
        </div>
      </div>

      <div class="slip" role="img" aria-label="Contoh slip gaji pegawai Anggota Tim tanpa telat: total diterima Rp 6.853.500">
        <div class="slip-head"><b>Slip gaji</b><span class="chip chip-g">Contoh</span></div>
        <dl>
          <div class="row"><dt>Gaji pokok</dt><dd>Rp 4.500.000</dd></div>
          <div class="row"><dt>Tunjangan jabatan</dt><dd>Rp 1.350.000</dd></div>
          <div class="row"><dt>Tunjangan makan 20%</dt><dd>Rp 900.000</dd></div>
          <div class="row"><dt>Tunjangan transport 15%</dt><dd>Rp 675.000</dd></div>
          <div class="row minus"><dt>Pajak 10%</dt><dd>- Rp 450.000</dd></div>
          <div class="row minus"><dt>BPJS 2,7%</dt><dd>- Rp 121.500</dd></div>
        </dl>
        <div class="total"><span>Total diterima</span><b>Rp 6.853.500</b></div>
        <p class="slip-note">Contoh perhitungan jabatan Anggota Tim tanpa telat, lembur, atau hari tidak masuk.</p>
        <div class="week" aria-hidden="true">
          <small>Absensi minggu ini</small>
          <span class="chip chip-g">Sen H</span><span class="chip chip-g">Sel H</span><span class="chip chip-a">Rab S</span><span class="chip chip-g">Kam H</span><span class="chip chip-r">Jum TM</span>
        </div>
      </div>
    </div>
  </section>

  <section id="aplikasi">
    <div class="wrap">
      <div class="sec-head">
        <h2>Satu aplikasi, dua sisi</h2>
        <p>Pegawai dan admin memakai data yang sama. Absen yang dicatat pegawai langsung muncul di tabel absensi admin dan ikut masuk ke gaji bulan itu.</p>
      </div>
      <div class="grid2">
        <article class="card product">
          <img class="logo" src="assets/img/paynow-192.png" width="88" height="88" alt="Logo PayNow">
          <div>
            <p class="tag">Untuk pegawai</p>
            <h3>Area Pegawai</h3>
          </div>
          <p>Ruang kerja pribadi tiap pegawai. Masuk dengan NIP, lalu absen dan cek gaji dari ponsel atau laptop.</p>
          <ul class="ticks">
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Absen masuk dan pulang antara pukul 05.00 dan 20.00</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Telat dan lembur tercatat otomatis dari jam absen</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Lihat rincian gaji dan unduh slip dalam format PDF</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Lupa kata sandi? Kirim permintaan dengan NIP, super admin akan mengaturkan yang baru</li>
          </ul>
        </article>

        <article class="card product">
          <img class="logo" src="assets/img/paynow-192.png" width="88" height="88" alt="Logo PayNow">
          <div>
            <p class="tag">Untuk admin dan super admin</p>
            <h3>Panel Admin</h3>
          </div>
          <p>Panel pengelolaan penggajian. Admin mengurus data harian, super admin mengawasi laporan dan akun.</p>
          <ul class="ticks">
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Data pegawai dan jabatan, lengkap dengan rekening SeaBank</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Absensi bulanan: hadir, sakit (dengan bukti), dan tidak masuk</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Penggajian otomatis dengan pajak 10%, BPJS 2,7%, potongan telat, dan upah lembur 1,5x</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Cetak slip gaji PDF, ekspor laporan ke Excel</li>
            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Super admin: impor Excel, log aktivitas, dan kelola akun</li>
          </ul>
        </article>
      </div>
    </div>
  </section>

  <section id="cara" class="alt">
    <div class="wrap">
      <div class="sec-head">
        <h2>Cara pakainya</h2>
        <p>Dari pegawai baru sampai slip gaji, alurnya tiga langkah.</p>
      </div>
      <div class="steps">
        <div class="card step">
          <h3>Admin menambah pegawai</h3>
          <p>Admin mengisi data di PayNow. Sistem membuat NIP dan akun login. Kata sandi awal berupa tanggal masuk dengan format bulan-hari-tahun.</p>
        </div>
        <div class="card step">
          <h3>Pegawai absen setiap hari</h3>
          <p>Pegawai masuk ke area pegawai dengan NIP, lalu menekan absen masuk dan pulang. Admin mengoreksi absensi mulai hari berikutnya bila perlu.</p>
        </div>
        <div class="card step">
          <h3>Gaji dihitung dan dicetak</h3>
          <p>Admin memilih pegawai dan periode. Semua komponen terisi dari jabatan dan absensi. Pegawai membuka slip PDF dari akunnya sendiri.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="demo">
    <div class="wrap">
      <div class="sec-head">
        <h2>Coba semua fitur dengan akun demo</h2>
        <p>Tiga akun di bawah sudah berisi data contoh untuk September sampai November 2026. Pilih peran yang ingin Anda lihat.</p>
      </div>

      <div class="demo-grid">
        <article class="card demo">
          <h3><i class="bi bi-person-badge" aria-hidden="true" style="color:var(--c-brand)"></i> Pegawai</h3>
          <p class="tag">Area pegawai</p>
          <div class="cred">
            <div class="field"><div><span class="lab">NIP</span><code>2025004505</code></div><button class="copy" type="button" data-copy="2025004505" aria-label="Salin NIP pegawai demo"><i class="bi bi-clipboard" aria-hidden="true"></i> <span>Salin</span></button></div>
            <div class="field"><div><span class="lab">Kata sandi</span><code>Pegawai@2026</code></div><button class="copy" type="button" data-copy="Pegawai@2026" aria-label="Salin kata sandi pegawai demo"><i class="bi bi-clipboard" aria-hidden="true"></i> <span>Salin</span></button></div>
          </div>
          <ul class="ticks">
            <li><i class="bi bi-check2" aria-hidden="true"></i>Absen masuk dan pulang</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>Riwayat absensi sendiri</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>Gaji dan unduh slip PDF</li>
          </ul>
          <a class="btn btn-primary" href="login.php?demo=pegawai">Masuk sebagai pegawai</a>
        </article>

        <article class="card demo">
          <h3><i class="bi bi-person-gear" aria-hidden="true" style="color:var(--c-brand)"></i> Admin</h3>
          <p class="tag">Panel admin</p>
          <div class="cred">
            <div class="field"><div><span class="lab">NIP</span><code>2021000001</code></div><button class="copy" type="button" data-copy="2021000001" aria-label="Salin NIP admin demo"><i class="bi bi-clipboard" aria-hidden="true"></i> <span>Salin</span></button></div>
            <div class="field"><div><span class="lab">Kata sandi</span><code>Admin@2026</code></div><button class="copy" type="button" data-copy="Admin@2026" aria-label="Salin kata sandi admin demo"><i class="bi bi-clipboard" aria-hidden="true"></i> <span>Salin</span></button></div>
          </div>
          <ul class="ticks">
            <li><i class="bi bi-check2" aria-hidden="true"></i>Data pegawai dan jabatan</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>Absensi bulanan dan bukti sakit</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>Penggajian, slip PDF, laporan, ekspor Excel</li>
          </ul>
          <a class="btn btn-primary" href="login.php?demo=admin">Masuk sebagai admin</a>
        </article>
      </div>

      <div class="warn" role="note">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <p>Siapa saja bisa memakai akun ini, jadi jangan memasukkan data pribadi atau data perusahaan yang asli. Akun demo dikunci dan tidak bisa diubah atau dihapus. Login memakai puzzle verifikasi dan dibatasi 5 percobaan.</p>
      </div>
    </div>
  </section>
  <section id="kontak">
    <div class="wrap">
      <div class="sec-head">
        <h2>Hubungi dan ikuti kami</h2>
        <p>Ada pertanyaan atau ingin mencoba lebih jauh? Hubungi lewat salah satu kanal ini.</p>
      </div>
      <div class="kontak-grid">
        <a class="card kontak" href="https://www.instagram.com/t.x.m.x.m.i/?hl=id" target="_blank" rel="noopener noreferrer" aria-label="Instagram t.x.m.x.m.i, buka di tab baru">
          <span class="ikon ig" aria-hidden="true"><i class="bi bi-instagram"></i></span>
          <div><strong>Instagram</strong><span class="sub">@t.x.m.x.m.i</span></div>
        </a>
        <a class="card kontak" href="https://wa.me/6288222877992" target="_blank" rel="noopener noreferrer" aria-label="Chat WhatsApp 088222877992, buka di tab baru">
          <span class="ikon wa" aria-hidden="true"><i class="bi bi-whatsapp"></i></span>
          <div><strong>WhatsApp</strong><span class="sub">088222877992</span></div>
        </a>
        <a class="card kontak" href="https://www.youtube.com/@pmrdlkgu" target="_blank" rel="noopener noreferrer" aria-label="YouTube pmrdlkgu, buka di tab baru">
          <span class="ikon yt" aria-hidden="true"><i class="bi bi-youtube"></i></span>
          <div><strong>YouTube</strong><span class="sub">@pmrdlkgu</span></div>
        </a>
      </div>
    </div>
  </section>
</main>

<footer>
  <div class="wrap">
    <span>&copy; 2026 PayNow. Hak cipta dilindungi.</span>
    <span>Sistem absensi dan penggajian pegawai</span>
  </div>
</footer>

<script>
// Salin ke clipboard. Cadangan execCommand dipakai bila navigator.clipboard tidak tersedia (mis. alamat http:// biasa).
function salin(teks) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(teks);
  }
  return new Promise(function (ok, gagal) {
    var t = document.createElement('textarea');
    t.value = teks;
    t.setAttribute('readonly', '');
    t.style.position = 'fixed';
    t.style.top = '0';
    t.style.opacity = '0';
    document.body.appendChild(t);
    t.select();
    t.setSelectionRange(0, teks.length);
    var berhasil = false;
    try { berhasil = document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(t);
    berhasil ? ok() : gagal();
  });
}
document.querySelectorAll('.copy').forEach(function (btn) {
  var label = btn.querySelector('span');
  var awal = label.textContent;
  btn.addEventListener('click', function () {
    salin(btn.dataset.copy).then(function () {
      label.textContent = 'Tersalin';
    }, function () {
      // Gagal menyalin: pilih teksnya supaya bisa disalin dengan Ctrl+C
      var kode = btn.closest('.field').querySelector('code');
      var r = document.createRange(); r.selectNodeContents(kode);
      var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
      label.textContent = 'Tekan Ctrl+C';
    }).then(function () {
      setTimeout(function () { label.textContent = awal; }, 1800);
    });
  });
});
</script>
</body>
</html>
