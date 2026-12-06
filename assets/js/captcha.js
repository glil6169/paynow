/* Puzzle geser untuk login. Posisi dikirim ke captcha.php, jawabannya hanya ada di server. */
(function () {
  'use strict';
  var root = document.getElementById('captcha');
  if (!root) return;
  var form = document.getElementById('formLogin'), btn = document.getElementById('btnMasuk');
  var bg = root.querySelector('.cp-bg'), piece = root.querySelector('.cp-piece'), muat = root.querySelector('.cp-muat');
  var track = root.querySelector('.cp-track'), fill = root.querySelector('.cp-fill'), hint = root.querySelector('.cp-hint');
  var handle = root.querySelector('.cp-handle'), status = root.querySelector('.cp-status'), segar = root.querySelector('.cp-refresh');
  var URL_API = root.getAttribute('data-url');
  var P = null, frac = 0, jejak = [], t0 = 0, drag = false, selesai = false, sibuk = false, cooldownAkhir = 0, timerUmur = null;

  function setStatus(teks, jenis) { status.textContent = teks || ''; status.className = 'cp-status' + (jenis ? ' cp-' + jenis : ''); }
  function xGambar() { return frac * (P.w - P.pw); }          // posisi kiri keping dalam piksel gambar asli
  function gambar() {
    var maks = track.clientWidth - handle.offsetWidth, px = frac * maks;
    handle.style.transform = 'translateX(' + px + 'px)';
    fill.style.width = (px + handle.offsetWidth / 2) + 'px';
    if (P) piece.style.left = (xGambar() / P.w * 100) + '%';
    handle.setAttribute('aria-valuenow', Math.round(frac * 100));
  }
  function atur(f) { frac = Math.max(0, Math.min(1, f)); gambar(); }
  function tombol() { btn.disabled = !(selesai && Date.now() >= cooldownAkhir); }

  function muatPuzzle() {
    selesai = false; sibuk = true; frac = 0; jejak = []; tombol();
    root.classList.remove('cp-ok', 'cp-salah'); setStatus('');
    muat.hidden = false; piece.style.visibility = 'hidden'; hint.hidden = false; gambar();
    clearTimeout(timerUmur);
    fetch(URL_API + '?aksi=baru', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) throw new Error('gagal');
        P = d;
        piece.style.top = (d.y / d.h * 100) + '%';
        piece.style.width = (d.pw / d.w * 100) + '%';
        piece.style.height = (d.ph / d.h * 100) + '%';
        var tunggu = 2, siap = function () { if (--tunggu === 0) { muat.hidden = true; piece.style.visibility = 'visible'; sibuk = false; gambar(); } };
        bg.onload = siap; piece.onload = siap;
        bg.src = URL_API + '?aksi=img&j=bg&k=' + d.k; piece.src = URL_API + '?aksi=img&j=piece&k=' + d.k;
        timerUmur = setTimeout(function () { if (!selesai) muatPuzzle(); }, (d.umur - 10) * 1000);
      })
      .catch(function () { muat.hidden = false; muat.textContent = 'Puzzle gagal dimuat. Tekan tombol segarkan.'; sibuk = false; });
  }

  function kirim() {
    if (!P || sibuk || selesai || jejak.length < 2) return;
    sibuk = true; setStatus('Memeriksa...');
    fetch(URL_API + '?aksi=cek', {
      method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ x: Math.round(xGambar() * 10) / 10, jejak: jejak })
    }).then(function (r) { return r.json(); }).then(function (d) {
      sibuk = false;
      if (d.ok) {
        selesai = true; root.classList.add('cp-ok'); hint.hidden = true;
        handle.querySelector('i').className = 'bi bi-check-lg';
        setStatus('Terverifikasi. Tekan Masuk.', 'ok'); tombol(); clearTimeout(timerUmur);
      } else {
        root.classList.add('cp-salah'); setStatus(d.baru ? 'Gagal 3 kali. Puzzle diganti.' : 'Belum pas. Coba lagi.', 'salah');
        setTimeout(function () {
          root.classList.remove('cp-salah');
          if (d.baru) { muatPuzzle(); } else { frac = 0; jejak = []; gambar(); }
        }, 600);
      }
    }).catch(function () { sibuk = false; setStatus('Tidak bisa terhubung. Coba lagi.', 'salah'); });
  }

  // ---- Geser dengan mouse atau sentuhan
  function catat(x) { if (jejak.length < 500) jejak.push([Math.round(performance.now() - t0), Math.round(x), 0]); }
  handle.addEventListener('pointerdown', function (e) {
    if (selesai || sibuk || !P) return;
    drag = true; t0 = performance.now(); jejak = []; handle.setPointerCapture(e.pointerId);
    handle._ox = e.clientX - frac * (track.clientWidth - handle.offsetWidth);
    root.classList.add('cp-geser'); hint.hidden = true; e.preventDefault();
  });
  handle.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var maks = track.clientWidth - handle.offsetWidth;
    atur((e.clientX - handle._ox) / maks); catat(e.clientX);
  });
  function lepas() {
    if (!drag) return; drag = false; root.classList.remove('cp-geser');
    if (frac < 0.02) { hint.hidden = false; return; }
    kirim();
  }
  handle.addEventListener('pointerup', lepas);
  handle.addEventListener('pointercancel', lepas);

  // ---- Keyboard: panah menggeser, Enter atau spasi memeriksa
  handle.addEventListener('keydown', function (e) {
    if (selesai || sibuk || !P) return;
    var langkah = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1, PageDown: -8, PageUp: 8 }[e.key];
    if (langkah) {
      if (!jejak.length) t0 = performance.now();
      atur(frac + langkah / (P.w - P.pw)); catat(frac * 1000); hint.hidden = true; e.preventDefault();
    } else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); kirim(); }
  });

  segar.addEventListener('click', function () { if (!drag) muatPuzzle(); });
  window.addEventListener('resize', gambar);

  // ---- Hitung mundur cooldown setelah terlalu banyak percobaan gagal
  var sisa = parseInt(form.getAttribute('data-cooldown') || '0', 10), galat = document.getElementById('pesanGalat');
  if (sisa > 0) {
    cooldownAkhir = Date.now() + sisa * 1000; tombol();
    var iv = setInterval(function () {
      var s = Math.ceil((cooldownAkhir - Date.now()) / 1000);
      if (s <= 0) { clearInterval(iv); cooldownAkhir = 0; if (galat) { galat.className = 'alert alert-info py-2'; galat.textContent = 'Jeda selesai. Selesaikan puzzle lalu coba masuk lagi.'; } tombol(); return; }
      if (galat) galat.textContent = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' + s + ' detik.';
    }, 500);
  }
  form.addEventListener('submit', function (e) { if (!selesai) { e.preventDefault(); setStatus('Selesaikan puzzle dulu.', 'salah'); } });
  muatPuzzle();
})();
