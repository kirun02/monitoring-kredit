<?php
// Nominatif tabungan (posisi saldo per rekening). Menu: web_nom_tabungan.
require __DIR__ . '/lib.php';
page_head('Nominatif tabungan', 'nomtab');
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.11/css/jquery.dataTables.min.css">
<style>
    .nt-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; }
    .nt-aksi { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-top: 16px; }
    #tblNom td.num, #tblNom th.num { text-align: right; white-space: nowrap; }
</style>

<div>
    <h1>Nominatif tabungan</h1>
    <div class="sub" id="per">Posisi saldo per rekening.</div>
</div>
<div id="msg" aria-live="polite"></div>

<form id="fNom" class="card" autocomplete="off">
    <div class="nt-grid">
        <label class="f">Kantor<select name="kantor"><option value="">Semua kantor</option></select></label>
        <label class="f">Produk<select name="produk"><option value="">Semua produk</option></select></label>
        <label class="f">AO<select name="ao"><option value="">Semua AO</option></select></label>
        <label class="f">Cari<input type="search" name="q" maxlength="80" placeholder="Rekening, nama, alamat"></label>
        <label class="f">Saldo dari<input type="text" name="min" inputmode="numeric" maxlength="20" placeholder="Tanpa batas"></label>
        <label class="f">Saldo sampai<input type="text" name="max" inputmode="numeric" maxlength="20" placeholder="Tanpa batas"></label>
    </div>
    <div class="nt-aksi">
        <button type="submit" class="btn primary" id="btnTampil">Tampilkan</button>
        <label><input type="checkbox" name="nol" value="1"> Sertakan saldo nol</label>
        <button type="button" class="btn" id="btnCsv" disabled>Unduh CSV</button>
    </div>
</form>

<div class="card">
    <b id="ringkas" style="display:block;margin-bottom:8px"></b>
    <div class="scroll">
        <table id="tblNom" style="width:100%">
            <thead><tr><th>Rekening</th><th>Nama</th><th>Produk</th><th>AO</th><th class="num">Saldo awal</th><th class="num">Debet</th><th class="num">Kredit</th><th class="num">Saldo</th></tr></thead>
        </table>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.11/js/jquery.dataTables.min.js"></script>
<script src="assets/dt-id.js"></script>
<script>
$(function () {
    var form = document.getElementById('fNom'), f = form.elements, rows = [],
        nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
    function teks(d, t) { return t === 'display' ? esc(d) : (d || ''); }
    function uang(k) { return { data: k, className: 'num', render: function (d, t) { return t === 'display' ? nf.format(Number(d) || 0) : Number(d) || 0; } }; }

    $.fn.dataTable.ext.errMode = 'none';
    var table = $('#tblNom').DataTable({
        data: [], pageLength: 25, deferRender: true, searching: false, language: window.DT_ID,
        columns: [
            { data: 'rek', render: teks },
            { data: 'nama', render: function (d, t, r) { return t === 'display' ? esc(d) + '<div class="muted">' + esc(r.alamat) + ' ' + esc(r.kota) + '</div>' : d; } },
            { data: 'produk', render: teks },
            { data: 'nama_ao', render: teks },
            uang('saldo_aw'), uang('debet'), uang('kredit'), uang('saldo')
        ]
    });

    function isi(sel, list) {
        if (sel.options.length > 1) return;
        (list || []).forEach(function (o) { sel.add(new Option(o.nama, o.id)); });
    }
    function muat() {
        var q = new URLSearchParams(new FormData(form)), btn = document.getElementById('btnTampil'), csv = document.getElementById('btnCsv');
        btn.disabled = true; csv.disabled = true; document.getElementById('msg').innerHTML = '';
        fetch('api/api_nominatif_tabungan.php?' + q, { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) location.href = 'login.php';
                return r.json();
            })
            .then(function (d) {
                if (d.error) throw new Error(d.error);
                rows = d.rows;
                ['kantor', 'produk', 'ao'].forEach(function (k) { isi(f[k], d.opsi[k]); });
                table.clear().rows.add(rows).draw();
                var t = d.total;
                document.getElementById('ringkas').textContent = nf.format(t.n) + ' rekening, total saldo Rp ' + nf.format(t.saldo) +
                    (Number(t.n) > rows.length ? ' (tabel dan CSV hanya memuat ' + nf.format(rows.length) + ' rekening pertama, persempit filter)' : '');
                document.getElementById('per').textContent = 'Posisi saldo per rekening' + (t.per ? ', data diperbarui ' + t.per : '') + '.';
                csv.disabled = !rows.length;
            })
            .catch(function (e) {
                rows = []; table.clear().draw(); document.getElementById('ringkas').textContent = '';
                document.getElementById('msg').innerHTML = '<div class="flash err">' + esc(e.message) + '</div>';
            })
            .then(function () { btn.disabled = false; });
    }

    document.getElementById('btnCsv').addEventListener('click', function () {
        var kol = ['rek', 'nama', 'alamat', 'kota', 'kantor', 'produk', 'kode_ao', 'nama_ao', 'tgl_buka', 'saldo_aw', 'debet', 'kredit', 'saldo'],
            angka = ['saldo_aw', 'debet', 'kredit', 'saldo'];
        function sel(r, k) {
            var v = String(r[k] == null ? '' : r[k]);
            if (angka.indexOf(k) >= 0) return v.replace('.', ',');
            if (k === 'rek' && /^\d+$/.test(v)) return '="' + v + '"';   // nol di depan tidak hilang di Excel
            if (/^[=+\-@]/.test(v)) v = "'" + v;                          // cegah teks dibaca sebagai rumus
            return '"' + v.replace(/"/g, '""') + '"';
        }
        var isiCsv = [kol.join(';')].concat(rows.map(function (r) { return kol.map(function (k) { return sel(r, k); }).join(';'); }));
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + isiCsv.join('\r\n')], { type: 'text/csv' }));
        a.download = 'nominatif_tabungan.csv';
        a.click();
        URL.revokeObjectURL(a.href);
    });
    // tampilkan pemisah ribuan saat mengetik: 1000000 -> 1.000.000
    [f.min, f.max].forEach(function (el) {
        el.addEventListener('input', function () {
            var v = el.value.replace(/\D/g, '').slice(0, 15);
            el.value = v ? nf.format(Number(v)) : '';
        });
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var a = f.min.value.replace(/\D/g, ''), b = f.max.value.replace(/\D/g, '');
        if (a && b && Number(a) > Number(b)) {
            document.getElementById('msg').innerHTML = '<div class="flash err">Saldo dari tidak boleh lebih besar dari Saldo sampai.</div>';
            return;
        }
        muat();
    });
    muat();
});
</script>
<?php page_foot();