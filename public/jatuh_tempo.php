<?php
// Laporan jatuh tempo kredit. Data lewat api/api_jatuh_tempo.php.
require __DIR__ . '/lib.php';
page_head('Jatuh Tempo Kredit', 'jatuh_tempo');
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.11/css/jquery.dataTables.min.css">
<style>
    #tblJt td.num, #tblJt th.num, .rk td.num, .rk th.num { text-align: right; }
    #tblJt td.deb { white-space: normal; min-width: 220px; }
    .rk { width: 100%; }
</style>

<h1>Jatuh Tempo Kredit</h1>
<div class="sub" id="subTeks">Memuat…</div>
<div id="msg" aria-live="polite"></div>

<form id="fJt" class="card" style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end">
    <label class="f">Status<select name="status"><option value="akan">Akan jatuh tempo</option><option value="lewat">Sudah lewat</option></select></label>
    <label class="f">Posisi data<select name="tgl"><option value="">Terbaru</option></select></label>
    <label class="f" id="wAo" hidden>AO<select name="ao"><option value="">Semua AO</option></select></label>
    <label class="f">Dari bulan<input type="month" name="dari"></label>
    <label class="f">Sampai bulan<input type="month" name="sampai"></label>
    <button type="submit" class="btn primary" id="tampil">Tampilkan</button>
    <button type="button" class="btn" data-q="format=xlsx" disabled>Excel</button>
    <button type="button" class="btn" data-q="format=pdf" disabled>Preview PDF</button>
    <button type="button" class="btn" data-q="format=pdf&amp;unduh=1" disabled>Unduh PDF</button>
</form>

<div class="row" id="kpi"></div>
<div class="card">
    <div class="scroll">
        <table id="tblJt" style="width:100%">
            <thead><tr><th>Debitur</th><th>AO</th><th>Jatuh tempo</th><th>Sisa waktu</th><th class="num">Plafon</th><th class="num">Baki debet</th>
                <th class="num">Tunggakan pokok</th><th class="num">Tunggakan bunga</th><th class="num">Kolek</th><th class="num">Hari tunggak</th></tr></thead>
        </table>
    </div>
</div>
<div class="card"><h2>Per bulan</h2><div class="scroll" id="perBulan"></div></div>
<div class="card"><h2>Per AO</h2><div class="scroll" id="perAo"></div></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.11/js/jquery.dataTables.min.js"></script>
<script src="assets/dt-id.js"></script>
<script>
$(function () {
    var form = document.getElementById('fJt'), f = form.elements, nf = new Intl.NumberFormat('id-ID'), data = [], sel = {};
    function $$(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
    function teks(d) { return esc(d); }
    // kolom angka / tanggal: tampil berformat, urut memakai nilai mentah
    function kol(k) { return { data: k + '_raw', className: 'num', render: function (d, t, r) { return t === 'display' ? esc(r[k]) : d; } }; }

    var table = $('#tblJt').DataTable({
        data: [], order: [], pageLength: 25, language: window.DT_ID,
        columns: [
            { data: 'nama', className: 'deb', render: function (d, t, r) {
                if (t !== 'display') return r.nama + ' ' + r.norek + ' ' + r.alamat;
                return '<b>' + esc(d || '(tanpa nama)') + '</b><br><span class="muted">' + esc(r.norek) + ' · CIF ' + esc(r.cif) + '<br>' + esc(r.alamat) + '</span>';
            } },
            { data: 'ao', render: teks }, kol('tempo'), kol('sisa'), kol('plafon'), kol('bakidebet'), kol('tung_pkk'), kol('tung_bg'),
            { data: 'kolek', className: 'num' }, { data: 'hari', className: 'num' }
        ]
    });

    function pilihan(el, awal, list, val) {
        el.innerHTML = '<option value="">' + awal + '</option>' + list.map(function (a) { return '<option value="' + esc(a.v) + '">' + esc(a.l) + '</option>'; }).join('');
        el.value = val || '';
    }
    function rekap(judul, key, list) {
        return '<table class="rk"><thead><tr><th>' + judul + '</th><th class="num">Rekening</th><th class="num">Baki debet</th><th class="num">Tunggakan pokok</th><th class="num">Tunggakan bunga</th></tr></thead><tbody>' +
            (list || []).map(function (r) { return '<tr><td>' + esc(r[key]) + '</td><td class="num">' + nf.format(r.n) + '</td><td class="num">' + r.baki + '</td><td class="num">' + r.tung_pkk + '</td><td class="num">' + r.tung_bg + '</td></tr>'; }).join('') + '</tbody></table>';
    }
    function kpi(l, v) { return '<div class="card kpi"><div class="muted">' + l + '</div><div class="v">' + esc(v) + '</div></div>'; }
    function pesan(t, c) { $$('msg').innerHTML = t ? '<div class="flash ' + c + '">' + esc(t) + '</div>' : ''; }
    function kosongkan() {
        data = []; table.clear().draw(); $('[data-q]').prop('disabled', true);
        $$('kpi').innerHTML = $$('perBulan').innerHTML = $$('perAo').innerHTML = $$('subTeks').textContent = '';
    }

    function muat() {
        var q = new URLSearchParams(new FormData(form));
        pesan(''); kosongkan(); $$('tampil').disabled = true; $$('subTeks').textContent = 'Memuat…';
        fetch('api/api_jatuh_tempo.php?' + q, { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) location.href = 'login.php';
                return r.json().then(function (d) { if (!r.ok) throw new Error(d.error); return d; });
            })
            .then(function (d) {
                if (d.empty) { $$('subTeks').textContent = 'Belum ada data.'; return; }
                sel = d.sel; data = d.rows;
                $$('wAo').hidden = d.kunci_ao;
                pilihan(f.ao, 'Semua AO', d.aos, d.kunci_ao ? '' : sel.ao);
                pilihan(f.tgl, 'Terbaru', d.dates, sel.tgl);
                f.dari.value = sel.dari.slice(0, 7); f.sampai.value = sel.sampai.slice(0, 7);
                $$('subTeks').textContent = 'Posisi ' + sel.tgl.split('-').reverse().join('/');
                if (d.terpotong) pesan('Daftar dibatasi ' + d.batas + ' baris. Persempit filter. Total dan rekap tetap dari semua data.', 'info');
                var t = d.total;
                $$('kpi').innerHTML = kpi('Rekening', nf.format(t.n)) + kpi('Baki debet', t.baki) + kpi('Tunggakan pokok', t.tung_pkk) + kpi('Tunggakan bunga', t.tung_bg);
                $$('perBulan').innerHTML = rekap('Bulan', 'bulan', d.per_bulan);
                $$('perAo').innerHTML = rekap('AO', 'ao', d.per_ao);
                table.rows.add(data).draw();
                $('[data-q]').prop('disabled', !data.length);
            })
            .catch(function (e) { $$('subTeks').textContent = ''; pesan(e.message || 'Gagal memuat data. Coba lagi.', 'err'); })
            .then(function () { $$('tampil').disabled = false; });
    }

    // cetak memakai filter dari hasil yang sedang tampil
    $('[data-q]').on('click', function () {
        var p = new URLSearchParams({ status: sel.status, tgl: sel.tgl, ao: sel.ao, dari: sel.dari.slice(0, 7), sampai: sel.sampai.slice(0, 7) });
        window.open('api/export_jatuh_tempo.php?' + p + '&' + this.getAttribute('data-q'), '_blank');
    });

    f.status.addEventListener('change', function () { f.dari.value = f.sampai.value = ''; muat(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); muat(); });
    muat();
});
</script>
<?php page_foot();