/*
 * Dialog interaktif PayNow dan Employee Space's.
 * Memakai elemen <dialog> bawaan browser: fokus terkunci di dalam dialog, Esc menutup,
 * latar belakang tidak bisa diklik.
 *
 * Cara pakai di HTML (tanpa JavaScript tambahan):
 *   <a href="..."  data-konfirmasi="Pesan" data-judul="Judul" data-tipe="bahaya|peringatan|info"
 *      data-ok="Ya, hapus" data-batal="Batal" data-ikon="bi-trash3" data-detail="Baris1|Baris2"
 *      data-ketik="HAPUS">
 *   <form data-konfirmasi="...">
 * Cara pakai di JavaScript:
 *   if (await PS.konfirmasi({ judul, pesan, tipe })) { ... }
 *   await PS.info({ judul, pesan });
 *   PS.toast('Tersimpan', 'sukses');
 */
(function () {
  'use strict';

  var IKON = { bahaya: 'bi-trash3', peringatan: 'bi-exclamation-triangle', info: 'bi-box-arrow-right', sukses: 'bi-check-lg' };
  var dialogAktif = null;

  function el(tag, cls, teks) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (teks != null) e.textContent = teks;
    return e;
  }

  function kunciScroll(on) { document.documentElement.classList.toggle('ps-dialog-terbuka', on); }

  /** Membuat dan menampilkan dialog. Mengembalikan Promise<boolean>. */
  function tampil(opt) {
    opt = opt || {};
    var tipe = opt.tipe || 'info';
    var tanpaBatal = opt.tanpaBatal === true;

    return new Promise(function (selesai) {
      var dlg = el('dialog', 'ps-dialog ps-' + tipe);
      var idJudul = 'ps-j-' + Date.now(), idPesan = 'ps-p-' + Date.now();
      dlg.setAttribute('aria-labelledby', idJudul);
      dlg.setAttribute('aria-describedby', idPesan);
      dlg.setAttribute('role', tipe === 'bahaya' ? 'alertdialog' : 'dialog');

      var badan = el('div', 'ps-badan');
      var ikon = el('div', 'ps-ikon');
      var i = el('i', 'bi ' + (opt.ikon || IKON[tipe] || IKON.info));
      i.setAttribute('aria-hidden', 'true');
      ikon.appendChild(i);

      var judul = el('h2', 'ps-judul', opt.judul || 'Konfirmasi');
      judul.id = idJudul;
      var pesan = el('p', 'ps-pesan');
      pesan.id = idPesan;
      if (opt.nama) {
        pesan.appendChild(document.createTextNode((opt.pesan || '') + ' '));
        pesan.appendChild(el('strong', 'ps-nama', opt.nama));
      } else {
        pesan.textContent = opt.pesan || '';
      }
      badan.appendChild(ikon); badan.appendChild(judul); badan.appendChild(pesan);

      if (opt.detail && opt.detail.length) {
        var ul = el('ul', 'ps-detail');
        opt.detail.forEach(function (d) {
          var li = el('li');
          var c = el('i', 'bi bi-dot'); c.setAttribute('aria-hidden', 'true');
          li.appendChild(c); li.appendChild(document.createTextNode(d));
          ul.appendChild(li);
        });
        badan.appendChild(ul);
      }

      var input = null, ok = null;
      if (opt.ketik) {
        var wrap = el('div', 'ps-ketik');
        var lbl = el('label', null);
        lbl.setAttribute('for', 'ps-ketik-' + idJudul);
        lbl.appendChild(document.createTextNode('Ketik '));
        lbl.appendChild(el('code', null, opt.ketik));
        lbl.appendChild(document.createTextNode(' untuk melanjutkan'));
        input = el('input', 'form-control');
        input.id = 'ps-ketik-' + idJudul;
        input.type = 'text'; input.autocomplete = 'off'; input.spellcheck = false;
        input.setAttribute('autocapitalize', 'characters');
        wrap.appendChild(lbl); wrap.appendChild(input);
        badan.appendChild(wrap);
      }

      var aksi = el('div', 'ps-aksi');
      var batal = null;
      if (!tanpaBatal) {
        batal = el('button', 'btn ps-btn ps-btn-batal', opt.batal || 'Batal');
        batal.type = 'button';
        aksi.appendChild(batal);
      }
      ok = el('button', 'btn ps-btn ps-btn-ok');
      ok.type = 'button';
      var teksOk = el('span', 'ps-ok-teks', opt.ok || 'Ya, lanjutkan');
      ok.appendChild(teksOk);
      aksi.appendChild(ok);
      badan.appendChild(aksi);
      dlg.appendChild(badan);
      document.body.appendChild(dlg);

      if (input) {
        ok.disabled = true;
        input.addEventListener('input', function () {
          var cocok = input.value.trim().toUpperCase() === String(opt.ketik).toUpperCase();
          ok.disabled = !cocok;
          input.classList.toggle('is-valid', cocok);
        });
        input.addEventListener('keydown', function (e) {
          if (e.key === 'Enter') { e.preventDefault(); if (!ok.disabled) ok.click(); }
        });
      }

      var selesaiSekali = false;
      function tutup(hasil) {
        if (selesaiSekali) return;
        selesaiSekali = true;
        dlg.classList.add('ps-keluar');
        var hapus = function () {
          if (dlg.open) dlg.close();
          dlg.remove(); kunciScroll(false); dialogAktif = null;
          selesai(hasil);
        };
        // Hormati preferensi gerak berkurang
        if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) hapus();
        else setTimeout(hapus, 140);
      }

      ok.addEventListener('click', function () {
        if (ok.disabled) return;
        if (opt.tetapTerbuka) {
          // Dialog dibiarkan terbuka dengan status memuat sampai halaman berpindah
          ok.disabled = true; if (batal) batal.disabled = true;
          if (input) input.disabled = true;
          ok.classList.add('ps-memuat');
          teksOk.textContent = opt.memuat || 'Memproses...';
          var sp = el('span', 'spinner-border spinner-border-sm'); sp.setAttribute('aria-hidden', 'true');
          ok.insertBefore(sp, teksOk);
          dlg.classList.add('ps-sibuk');
          selesaiSekali = true; selesai(true);
        } else tutup(true);
      });
      if (batal) batal.addEventListener('click', function () { tutup(false); });
      dlg.addEventListener('cancel', function (e) {     // tombol Esc
        e.preventDefault();
        if (dlg.classList.contains('ps-sibuk')) return;
        tutup(false);
      });
      dlg.addEventListener('click', function (e) {       // klik di luar kartu
        if (e.target === dlg && !dlg.classList.contains('ps-sibuk')) tutup(false);
      });

      dialogAktif = dlg;
      kunciScroll(true);
      dlg.showModal();
      // Aksi berbahaya: fokus awal ke tombol aman. Aksi biasa: ke tombol utama.
      var awal = input || (tipe === 'bahaya' && batal ? batal : ok);
      awal.focus();
    });
  }

  function opsiDariElemen(node) {
    var d = node.dataset;
    return {
      judul: d.judul, pesan: d.konfirmasi, nama: d.nama, tipe: d.tipe || 'info',
      ok: d.ok, batal: d.batal, ikon: d.ikon, ketik: d.ketik, memuat: d.memuat,
      detail: d.detail ? d.detail.split('|') : null, tetapTerbuka: true
    };
  }

  // ----- Pemasangan otomatis: <a>, <button>, <form> dengan data-konfirmasi -----
  document.addEventListener('click', function (e) {
    var node = e.target.closest('a[data-konfirmasi], button[data-konfirmasi]');
    if (!node || node.dataset.sudah === '1') return;
    e.preventDefault();
    tampil(opsiDariElemen(node)).then(function (ya) {
      if (!ya) return;
      if (node.tagName === 'A') { window.location.href = node.href; return; }
      var f = node.form;
      if (f) { node.dataset.sudah = '1'; if (f.requestSubmit) f.requestSubmit(node); else f.submit(); }
    });
  });

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.matches || !f.matches('form[data-konfirmasi]') || f.dataset.sudah === '1') return;
    if (e.submitter && e.submitter.dataset.sudah === '1') return;
    e.preventDefault();
    tampil(opsiDariElemen(f)).then(function (ya) {
      if (ya) { f.dataset.sudah = '1'; HTMLFormElement.prototype.submit.call(f); }
    });
  }, true);

  // Tombol Kembali memulihkan halaman dari cache: tutup dialog yang masih berstatus memuat
  window.addEventListener('pageshow', function (e) {
    if (e.persisted && dialogAktif) { dialogAktif.remove(); dialogAktif = null; kunciScroll(false); }
  });

  // ----- Toast -----
  function toast(teks, jenis, ms) {
    jenis = jenis || 'info';
    var wadah = document.getElementById('ps-toasts');
    if (!wadah) {
      wadah = el('div', 'ps-toasts');
      wadah.id = 'ps-toasts';
      wadah.setAttribute('role', 'status');
      wadah.setAttribute('aria-live', 'polite');
      document.body.appendChild(wadah);
    }
    var t = el('div', 'ps-toast ps-toast-' + jenis);
    var i = el('i', 'bi ' + (jenis === 'sukses' ? 'bi-check-circle-fill' : jenis === 'galat' ? 'bi-x-circle-fill' : 'bi-info-circle-fill'));
    i.setAttribute('aria-hidden', 'true');
    var s = el('span', null, teks);
    var x = el('button', 'ps-toast-x'); x.type = 'button'; x.setAttribute('aria-label', 'Tutup');
    x.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
    t.appendChild(i); t.appendChild(s); t.appendChild(x);
    wadah.appendChild(t);
    var pergi = function () { t.classList.add('ps-toast-pergi'); setTimeout(function () { t.remove(); }, 200); };
    x.addEventListener('click', pergi);
    setTimeout(pergi, ms || 4500);
  }

  window.PS = {
    konfirmasi: function (o) { return tampil(o); },
    info: function (o) { o = o || {}; o.tanpaBatal = true; o.ok = o.ok || 'Mengerti'; o.tipe = o.tipe || 'peringatan'; return tampil(o); },
    toast: toast
  };
})();
