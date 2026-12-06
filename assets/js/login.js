/**
 * Halaman login: ikon mata dan perlindungan salin kata sandi.
 * Selama kolom tersembunyi (titik-titik), menyalin atau memotong tidak menghasilkan kata sandi asli.
 * Isi clipboard berupa teks terenkripsi AES-GCM dengan kunci acak yang tidak bisa diekspor dan
 * hilang saat halaman ditutup. Saat kata sandi ditampilkan, salin berjalan normal.
 */
(function () {
  'use strict';
  var input = document.getElementById('password');
  var tombol = document.getElementById('lihatSandi');
  if (!input || !tombol) return;
  var ikon = tombol.querySelector('i');

  // Browser tidak mengirim event salin untuk <input type="password"> (salin diblokir total).
  // Bila browser mendukung -webkit-text-security, kolom dibuat type="text" yang ditutup lewat CSS
  // supaya event salin bisa dicegat. Browser lain tetap memakai type="password" (salin diblokir bawaan).
  var pakaiMask = !!(window.CSS && CSS.supports && CSS.supports('-webkit-text-security', 'disc'));
  if (pakaiMask) { input.type = 'text'; input.classList.add('sandi-tutup'); input.setAttribute('autocomplete', 'current-password'); }
  function tertutup() { return pakaiMask ? input.classList.contains('sandi-tutup') : input.type === 'password'; }

  // ---------- Ikon mata ----------
  tombol.addEventListener('click', function () {
    var tampil = tertutup();
    if (pakaiMask) input.classList.toggle('sandi-tutup', !tampil); else input.type = tampil ? 'text' : 'password';
    ikon.className = tampil ? 'bi bi-eye-slash' : 'bi bi-eye';
    tombol.setAttribute('aria-pressed', tampil ? 'true' : 'false');
    var label = tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
    tombol.setAttribute('aria-label', label);
    tombol.title = label;
    input.focus();
  });

  // ---------- Teks terenkripsi untuk clipboard ----------
  var kunciAes = null;      // CryptoKey, tidak bisa diekspor
  var kunciCadangan = null; // dipakai bila Web Crypto tidak tersedia (halaman tanpa HTTPS)
  var token = '';           // hasil enkripsi terbaru, dipakai handler salin yang harus sinkron
  var versi = 0;

  function acak(n) {
    var a = new Uint8Array(n);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return a;
  }
  function b64(bytes) {
    var s = '';
    for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function bytesTeks(t) { return new TextEncoder().encode(t); }

  var subtle = window.crypto && window.crypto.subtle;
  if (subtle) {
    subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt']).then(function (k) {
      kunciAes = k; perbarui();
    }, function () { subtle = null; kunciCadangan = acak(32); perbarui(); });
  } else {
    kunciCadangan = acak(32);
  }

  function perbarui() {
    var teks = input.value, mine = ++versi;
    if (!teks) { token = ''; return; }
    var iv = acak(12);
    if (kunciAes) {
      subtle.encrypt({ name: 'AES-GCM', iv: iv }, kunciAes, bytesTeks(teks)).then(function (buf) {
        if (mine === versi) token = 'enc:v1:' + b64(iv) + '.' + b64(new Uint8Array(buf));
      }, function () { token = cadangan(teks, iv); });
    } else {
      token = cadangan(teks, iv);
    }
  }
  function cadangan(teks, iv) {
    var d = bytesTeks(teks), k = kunciCadangan || (kunciCadangan = acak(32));
    for (var i = 0; i < d.length; i++) d[i] ^= k[i % k.length] ^ iv[i % iv.length];
    return 'enc:v1:' + b64(iv) + '.' + b64(d);
  }

  input.addEventListener('input', perbarui);
  perbarui();

  function saatSalin(e) {
    if (!tertutup()) return; // sedang ditampilkan: salin normal
    e.preventDefault();
    if (!token) perbarui();
    var hasil = token || ('enc:v1:' + b64(acak(12)) + '.' + b64(acak(16)));
    if (e.clipboardData) e.clipboardData.setData('text/plain', hasil);
    if (e.type === 'cut') { /* potong dibatalkan: kolom tetap utuh */ }
  }
  input.addEventListener('copy', saatSalin);
  input.addEventListener('cut', saatSalin);
  // Seret teks keluar dari kolom tersembunyi juga ditolak
  input.addEventListener('dragstart', function (e) { if (tertutup()) e.preventDefault(); });
})();
