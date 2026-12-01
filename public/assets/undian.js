/* Halaman undian (undian.php). Data lewat undian_api.php; aturan & hak akses ada di API. */
(function () {
    'use strict';

    // token CSRF dari atribut data-csrf pada tag <script> (pola yang sama dengan tracker.js)
    var CSRF = (document.currentScript && document.currentScript.getAttribute('data-csrf')) || '';
    var INFO = null, SIBUK = false, TIMER = null;

    // katalog hadiah + sisa jatah datang dari server (INFO.katalog)
    function katalog() { return (INFO && INFO.katalog) || []; }
    function cariHadiah(nama) {
        var n = String(nama).toLowerCase();
        return katalog().filter(function (h) { return h.nama.toLowerCase() === n; })[0] || null;
    }
    function sisaHadiah(nama) { var h = cariHadiah(nama); return h ? h.sisa : null; }   // null = di luar daftar

    function $(id) { return document.getElementById(id); }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;   // textContent: aman dari XSS
        return e;
    }
    function namaHadiah() { return $('unNamaHadiah').value.replace(/\s+/g, ' ').trim(); }   // nama hadiah diketik operator
    function selesai() { SIBUK = false; $('unNamaHadiah').disabled = false; }
    function tidur(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function acak3() { return String(Math.floor(Math.random() * 1000)).padStart(3, '0'); }
    function pesan(teks, galat) {
        var p = $('unPesan');
        p.textContent = teks || '';
        p.className = 'un-pesan' + (teks && galat ? ' flash err' : '');
    }

    // semua aksi lewat POST + header CSRF ke undian_api.php
    function api(aksi, data) {
        var fd = new FormData();
        fd.append('aksi', aksi);
        fd.append('_csrf', CSRF);      // banyak lib.php memeriksa field _csrf pada SETIAP POST (seperti form login)
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch('undian_api.php', {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-CSRF-Token': CSRF }
        }).then(function (r) {
            return r.text().then(function (t) {
                try { return JSON.parse(t); }
                catch (e) {
                    // balasan bukan JSON (halaman login/error/404): tampilkan kode HTTP, isi lengkap ke console
                    console.error('undian_api.php HTTP ' + r.status + ':', t.slice(0, 1500));
                    return { status: 'error', tak_pasti: true, message: 'Server membalas HTTP ' + r.status + ' dan bukan JSON. Buka Console (F12) untuk detailnya.' };
                }
            });
        }).catch(function (e) {
            console.error('undian_api.php gagal:', e);
            return { status: 'error', tak_pasti: true, message: 'Tidak dapat menghubungi undian_api.php (jaringan putus atau berkas belum ada di server).' };
        });
    }

    // geser halaman dengan mulus ke panggung kocokan (tanpa animasi bila perangkat meminta gerak dikurangi)
    function gulirKePanggung() {
        var p = document.querySelector('.un-panggung');
        if (!p) return;
        var kurangi = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        p.scrollIntoView({ behavior: kurangi ? 'auto' : 'smooth', block: 'center' });
    }

    // ---------- animasi putar ----------
    function mulaiPutar() {
        berhenti();
        var roll = $('unRoll');
        roll.className = 'un-roll jalan';
        TIMER = setInterval(function () { roll.textContent = INFO.prefix + '****' + acak3(); }, 70);
    }
    function berhenti(teks) {
        if (TIMER) { clearInterval(TIMER); TIMER = null; }
        var roll = $('unRoll');
        roll.className = 'un-roll';
        if (teks !== undefined) roll.textContent = teks;
    }

    // ---------- tampilan ----------
    function renderInfo() {
        $('unNama').textContent = INFO.undian;
        $('unPrefix').textContent = INFO.prefix;
        $('unPeserta').textContent = INFO.peserta.toLocaleString('id-ID');
        $('unSisa').textContent = INFO.sisa_peserta.toLocaleString('id-ID');
        $('unKontrol').classList.toggle('un-sembunyi', !INFO.boleh_tarik);

        // isi otomatis hadiah berikutnya yang masih ada jatahnya (saat kosong atau jatah hadiah terpilih habis)
        var kosong = !namaHadiah(), cur = cariHadiah(namaHadiah());
        if (!SIBUK && (kosong || (cur && cur.sisa < 1))) {
            var k = katalog().filter(function (h) { return h.sisa > 0; })[0];
            if (k) {
                $('unNamaHadiah').value = k.nama;
                if (kosong) $('unLabel').textContent = 'Siap mengundi: ' + k.nama;
            }
        }
        gambarPilihan();
        aturTombol();
    }

    // pilihan = seluruh katalog hadiah (sisa jatah dari server); hadiah lama di luar daftar tetap tampil
    function gambarPilihan() {
        var wadah = $('unHadiah');
        wadah.textContent = '';
        var daftar = katalog().slice();
        ((INFO && INFO.hadiah) || []).forEach(function (h) {
            if (!cariHadiah(h.nama)) daftar.push({ nama: h.nama, qty: null, sisa: null });
        });
        wadah.classList.toggle('un-sembunyi', !daftar.length);
        var sekarang = namaHadiah().toLowerCase();
        daftar.forEach(function (h) {
            var b = el('button', 'un-pilih');
            b.type = 'button';
            b.disabled = SIBUK || (h.sisa !== null && h.sisa < 1);
            b.setAttribute('aria-pressed', sekarang === h.nama.toLowerCase() ? 'true' : 'false');
            b.appendChild(el('b', null, h.nama));
            b.appendChild(el('small', null, h.sisa === null ? 'Di luar daftar' : (h.sisa < 1 ? 'Sudah habis' : 'Sisa ' + h.sisa + ' dari ' + h.qty)));
            b.addEventListener('click', function () { pilih(h.nama); });
            wadah.appendChild(b);
        });
    }

    function pilih(nama) {
        if (SIBUK) return;
        $('unNamaHadiah').value = nama;
        ubahNama();
        $('unJumlah').focus();
    }

    function ubahNama() {
        var n = namaHadiah();
        if (!SIBUK) $('unLabel').textContent = n.length >= 2 ? 'Siap mengundi: ' + n : 'Ketik nama hadiah, lalu tekan Tarik';
        if (INFO) gambarPilihan();
        aturTombol();
    }

    function aturTombol() {
        var maks = INFO ? Math.max(1, Math.min(INFO.maks_sekali_tarik || 10, INFO.sisa_peserta)) : 1;   // batas sekali tarik dari API
        var sisaH = INFO ? sisaHadiah(namaHadiah()) : null;       // batas sisa jatah hadiah
        if (sisaH !== null) maks = Math.max(1, Math.min(maks, sisaH));
        var j = $('unJumlah');
        j.max = maks;
        var v = parseInt(j.value, 10);
        if (!(v >= 1)) j.value = 1; else if (v > maks) j.value = maks;
        $('unTarik').disabled = SIBUK || !INFO || namaHadiah().length < 2 || INFO.sisa_peserta < 1
            || sisaHadiah(namaHadiah()) === 0;
    }

    function renderPemenang(rows) {
        var tb = $('unTabel');
        tb.textContent = '';
        if (!rows.length) {
            var tr0 = el('tr'); var td0 = el('td', null, 'Belum ada pemenang.'); td0.colSpan = 7;
            tr0.appendChild(td0); tb.appendChild(tr0); return;
        }
        rows.forEach(function (r, i) {
            var tr = el('tr', r.batal ? 'batal' : '');
            tr.appendChild(el('td', null, String(i + 1)));
            tr.appendChild(el('td', null, r.hadiah));
            tr.appendChild(el('td', null, r.nama));
            tr.appendChild(el('td', null, r.rek || r.rek_samar));
            tr.appendChild(el('td', null, r.waktu));
            tr.appendChild(el('td', r.batal ? 'alasan' : '', r.batal ? 'Dibatalkan: ' + r.alasan : 'Sah'));
            var aksi = el('td', 'un-noprint');
            if (INFO && INFO.boleh_tarik && !r.batal) {
                var b = el('button', 'btn', 'Batalkan');
                b.type = 'button';
                b.addEventListener('click', function () { batal(r); });
                aksi.appendChild(b);
            }
            tr.appendChild(aksi);
            tb.appendChild(tr);
        });
    }

    function kartu(w, hadiah) {
        var k = el('div', 'un-kartu');
        k.appendChild(el('small', null, hadiah));
        k.appendChild(el('b', null, w.nama));
        k.appendChild(el('code', null, w.rek_samar));
        $('unHasil').insertBefore(k, $('unHasil').firstChild);
    }

    // ---------- muat data ----------
    function muat() {
        return Promise.all([api('info'), api('pemenang')]).then(function (hasil) {
            var i = hasil[0], p = hasil[1];
            if (i.status !== 'success') {
                pesan(i.message || 'Gagal memuat data undian.', true);
                $('unKontrol').classList.add('un-sembunyi');
                $('unTabel').innerHTML = '';
                return;
            }
            pesan('');
            INFO = i;
            renderInfo();
            if (p.status === 'success') renderPemenang(p.rows);
        });
    }

    // ---------- tarik ----------
    async function tarik() {
        if (SIBUK || !INFO) return;
        var hadiah = namaHadiah();
        if (hadiah.length < 2) { pesan('Nama hadiah wajib diisi (minimal 2 karakter).', true); $('unNamaHadiah').focus(); return; }
        var n = parseInt($('unJumlah').value, 10);
        if (!(n >= 1)) { pesan('Jumlah pemenang tidak valid.', true); return; }
        // nama diketik manual: konfirmasi dulu supaya salah ketik tidak membuat kategori hadiah baru
        if (!window.confirm('Tarik ' + n + ' pemenang untuk hadiah "' + hadiah + '"?\nPastikan nama hadiah sudah benar. Hasilnya langsung tersimpan.')) return;

        SIBUK = true; $('unNamaHadiah').disabled = true; aturTombol(); gambarPilihan(); pesan('');
        $('unPemenang').textContent = '';
        $('unLabel').textContent = 'Mengundi ' + hadiah + '…';
        gulirKePanggung();
        mulaiPutar();

        var t0 = Date.now();
        var r = await api('tarik', { hadiah: hadiah, jumlah: n });
        await tidur(Math.max(0, 2800 - (Date.now() - t0)));       // minimal ±3 detik supaya ada ketegangan

        if (r.status !== 'success') {
            berhenti(INFO.prefix + '****---');
            $('unLabel').textContent = r.tak_pasti ? 'Status undian tidak pasti: cek daftar pemenang' : 'Undian tidak dilakukan.';
            pesan(r.tak_pasti
                ? (r.message || '') + ' Penarikan MUNGKIN sudah tersimpan: periksa Daftar pemenang di bawah SEBELUM menarik lagi.'
                : (r.message || 'Undian gagal.'), true);
            selesai();
            await muat();
            return;
        }

        for (var i = 0; i < r.rows.length; i++) {
            if (i > 0) { $('unPemenang').textContent = ''; mulaiPutar(); await tidur(1400); }
            var w = r.rows[i];
            berhenti(w.rek_samar);
            $('unRoll').classList.add('pop');
            var nm = $('unPemenang');
            nm.textContent = w.nama;
            nm.classList.remove('pop'); void nm.offsetWidth; nm.classList.add('pop');
            $('unLabel').textContent = 'Selamat! ' + r.hadiah;
            kartu(w, r.hadiah);
            if (i < r.rows.length - 1) await tidur(1800);
        }
        selesai();
        await muat();
    }

    // ---------- batal ----------
    async function batal(r) {
        var alasan = window.prompt('Batalkan pemenang "' + r.nama + '" (' + r.hadiah + ').\nAlasan pembatalan (wajib):', '');
        if (alasan === null) return;
        alasan = alasan.trim();
        if (alasan.length < 3) { pesan('Alasan pembatalan minimal 3 karakter.', true); return; }
        var res = await api('batal', { id: r.id, alasan: alasan });
        pesan(res.message || '', res.status !== 'success');
        await muat();
    }

    // jaga-jaga kalau undian.php di server belum versi baru (kotak nama hadiah belum ada): buat kotaknya lewat JS
    if (!$('unNamaHadiah')) {
        var lbNama = el('label', 'f', 'Nama hadiah');
        var inNama = el('input');
        inNama.type = 'text'; inNama.id = 'unNamaHadiah'; inNama.maxLength = 60; inNama.autocomplete = 'off'; inNama.placeholder = 'mis. Sepeda Motor';
        inNama.style.width = 'min(320px, 100%)';
        lbNama.appendChild(inNama);
        var lbJumlah = $('unJumlah').closest('label') || $('unJumlah');
        lbJumlah.parentNode.insertBefore(lbNama, lbJumlah);
        $('unLabel').textContent = 'Ketik nama hadiah, lalu tekan Tarik';
    }

    $('unTarik').addEventListener('click', tarik);
    $('unNamaHadiah').addEventListener('input', ubahNama);
    $('unJumlah').addEventListener('change', aturTombol);
    // cetak = PDF (mPDF) dari api/export_undian.php, dibuka di tab baru; hak akses tetap diputuskan API
    $('unCetak').addEventListener('click', function () { window.open('api/export_undian.php?format=pdf', '_blank', 'noopener'); });
    muat();
})();