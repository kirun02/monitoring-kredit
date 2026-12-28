<?php
require __DIR__ . '/lib.php';
page_head('Histori fasilitas', 'histori');
?>
<link rel="stylesheet" href="assets/kunjungan.css">

<h1>Histori fasilitas</h1>
<div id="msg" aria-live="polite"></div>

<div class="card">
    <form id="fCari" class="rek-search" role="search">
        <input class="fi" id="q" type="search" placeholder="Nama, CIF, atau nomor rekening" autocomplete="off">
        <button type="submit" class="btn primary">Cari</button>
    </form>
    <ul class="dlg-list" id="daftar" style="max-height:320px"></ul>
</div>

<div class="card" id="detail" hidden>
    <b id="judul"></b>
    <div class="muted" id="alamat"></div>
    <div class="aksi" style="position:static;margin:12px 0">
        <button type="button" class="btn primary" data-tab="kredit">Kredit</button>
        <button type="button" class="btn" data-tab="deposito">Deposito</button>
        <button type="button" class="btn" data-tab="tabungan">Tabungan</button>
    </div>
    <div class="scroll" id="isi"></div>
    <div class="scroll" id="gerak" style="margin-top:16px"></div>
</div>

<script>
(function () {
    function $(id) { return document.getElementById(id); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function uang(v) { return v == null || v === '' ? '-' : Number(v).toLocaleString('id-ID'); }
    function tgl(s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '-';
    }
    function galat(t) { $('msg').innerHTML = t ? '<div class="flash err">' + esc(t) + '</div>' : ''; }

    function ambil(param) {
        galat('');
        return fetch('api/api_histori.php?' + new URLSearchParams(param), {
            credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
        }).then(function (r) {
            if (r.status === 401) { location.href = 'login.php'; }
            return r.json().then(function (d) {
                if (!r.ok) throw new Error(d.error);
                return d;
            });
        }).catch(function (e) { galat(e.message || 'Permintaan gagal.'); throw e; });
    }

    // kolom: [judul, kunci, format]
    var KOLOM = {
        kredit:   [['Rekening', 'norek'], ['Status', 'status'], ['Plafon', 'plafon', uang], ['Baki debet', 'bakidebet', uang], ['Pinjam', 'tgl_pinjam', tgl], ['Tempo', 'tgl_tempo', tgl], ['Kolek', 'kolek']],
        deposito: [['No. deposito', 'nrd'], ['Produk', 'produk'], ['Nominal', 'nominal', uang], ['Bunga %', 'pbunga'], ['Buka', 'tgbuka', tgl], ['Tempo', 'tgtempo', tgl]],
        tabungan: [['Rekening', 'rek'], ['Produk', 'produk'], ['Saldo', 'saldo', uang], ['Buka', 'tgl_buka', tgl]],
        gerak:    [['Batch', 'batch_id'], ['Baki debet', 'bakidebet', uang], ['Kolek', 'kolek'], ['X nunggak', 'xnunggak'], ['Tung. pokok', 'ttung_pkk', uang], ['Tung. bunga', 'ttung_bg', uang], ['Denda', 'denda', uang], ['Bayar akhir', 'tgl_byr_akhir', tgl], ['Nominal bayar', 'nom_byr_akhir', uang]]
    };

    function tabel(jenis, rows) {
        if (!rows.length) return '<p class="muted">Tidak ada data.</p>';
        var k = KOLOM[jenis];
        return '<table class="tl" style="width:100%"><thead><tr>' +
            k.map(function (c) { return '<th>' + c[0] + '</th>'; }).join('') + '</tr></thead><tbody>' +
            rows.map(function (x) {
                return '<tr>' + k.map(function (c, i) {
                    var v = esc(c[2] ? c[2](x[c[1]]) : x[c[1]]);
                    if (jenis === 'kredit' && i === 0) v = '<button type="button" class="btn" data-norek="' + v + '">' + v + '</button>';
                    return '<td>' + v + '</td>';
                }).join('') + '</tr>';
            }).join('') + '</tbody></table>';
    }

    var hasil = [], data = null, urutCari = 0, urutPilih = 0, urutGerak = 0;

    function tab(nama) {
        document.querySelectorAll('[data-tab]').forEach(function (b) {
            b.classList.toggle('primary', b.dataset.tab === nama);
        });
        urutGerak++;
        $('gerak').innerHTML = '';
        $('isi').innerHTML = data ? tabel(nama, data[nama]) : '<p class="muted">Memuat…</p>';
    }

    $('fCari').addEventListener('submit', function (e) {
        e.preventDefault();
        var n = ++urutCari;
        urutPilih++;
        $('detail').hidden = true;
        $('daftar').innerHTML = '<li class="muted">Mencari…</li>';
        ambil({ jenis: 'cari', q: $('q').value.trim() }).then(function (d) {
            if (n !== urutCari) return;
            hasil = d.rows || [];
            $('daftar').innerHTML = hasil.map(function (x, i) {
                return '<li><button type="button" class="dlg-item" data-i="' + i + '"><span><span class="t">' + esc(x.nama) +
                    '</span><br><span class="m">' + esc(x.alamat) + '</span></span><span class="r">' +
                    (x.cif ? 'CIF ' + esc(x.cif) : 'Tanpa CIF') + '</span></button></li>';
            }).join('') || '<li class="muted">Tidak ditemukan.</li>';
        }).catch(function () { $('daftar').innerHTML = ''; });
    });

    $('daftar').addEventListener('click', function (e) {
        var b = e.target.closest('[data-i]');
        if (!b) return;
        var x = hasil[b.dataset.i], n = ++urutPilih;
        data = null;
        $('detail').hidden = false;
        $('judul').textContent = x.nama || '';
        $('alamat').textContent = x.alamat || '';
        tab('kredit');
        ambil({ jenis: 'fasilitas', cif: x.cif || '', nama: x.nama || '', alamat: x.alamat || '' }).then(function (d) {
            if (n !== urutPilih) return;
            data = d;
            tab(document.querySelector('[data-tab].primary').dataset.tab);
        }).catch(function () { $('isi').innerHTML = ''; });
    });

    $('detail').addEventListener('click', function (e) {
        var t = e.target.closest('[data-tab]'), k = e.target.closest('[data-norek]');
        if (t) tab(t.dataset.tab);
        if (!k) return;
        var n = ++urutGerak;
        $('gerak').innerHTML = '<p class="muted">Memuat…</p>';
        ambil({ jenis: 'detail_kredit', norek: k.dataset.norek }).then(function (d) {
            if (n !== urutGerak) return;
            $('gerak').innerHTML = '<b>Pergerakan rekening ' + esc(k.dataset.norek) + '</b>' + tabel('gerak', d.rows || []);
        }).catch(function () { $('gerak').innerHTML = ''; });
    });
})();
</script>
<?php page_foot();
