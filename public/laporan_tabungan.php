<?php
// Laporan pickup (setoran) tabungan jemput bola. Menu: web_lap_pickup.
// Tidak menyentuh database: data lewat api/api_laporan_tabungan.php (proxy ke API Setoran_tabungan, jenis "laporan").
// Role ao hanya melihat setorannya sendiri; admin/pimpinan melihat semua (diputuskan di API).
require __DIR__ . '/lib.php';
date_default_timezone_set('Asia/Jakarta');

page_head('Lap. pickup tabungan', 'pickup');
?>
<style>
    .lp .bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
    .lp .bar label { flex: 1 1 150px; }
    .lp input[type=date], .lp select { width: 100%; box-sizing: border-box; padding: 11px; font: inherit; border: 1px solid #B8C6C2; border-radius: 10px; background: #fff; }
    .lp .ringkas { display: flex; flex-wrap: wrap; gap: 8px 28px; margin: 22px 0 6px; padding-top: 18px; border-top: 1px solid #E3EAE7; }
    .lp .ringkas b { display: block; font-size: 18px; }
    .lp .ringkas .sm { font-size: 13px; color: #5b6b67; }
    .lp .hasil { margin-top: 14px; }
    td.num, th.num { text-align: right; }
    .thumb { width: 52px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid #D5DEDB; display: block; }
    .bukti { display: flex; gap: 10px; align-items: center; }
</style>

<div>
    <h1>Lap. pickup tabungan</h1>
    <div class="sub">Setoran tunai jemput bola yang diterima petugas, lengkap dengan status, foto bukti, dan lokasi.</div>
</div>

<div id="msg" aria-live="polite"></div>

<div class="lp">
    <form id="fF" class="bar" autocomplete="off" novalidate>
        <label>Dari tanggal
            <input type="date" id="tgl1" value="<?= h(date('Y-m-01')) ?>">
        </label>
        <label>Sampai tanggal
            <input type="date" id="tgl2" value="<?= h(date('Y-m-d')) ?>">
        </label>
        <label>Status
            <select id="status">
                <option value="">Semua status</option>
                <option value="diterima">Belum disetor</option>
                <option value="disetor">Disetor</option>
                <option value="ditolak">Ditolak</option>
            </select>
        </label>
        <label id="aoWrap" hidden>Petugas (AO)
            <select id="ao"><option value="">Semua AO</option></select>
        </label>
        <button type="submit" class="btn primary" id="btnTampil">Tampilkan</button>
        <button type="button" class="btn" id="btnCsv">Unduh CSV</button>
    </form>

    <div class="ringkas" id="ringkas" hidden></div>
    <div class="muted" id="catatan" hidden></div>

    <div class="hasil scroll">
        <table class="tl" style="width:100%">
            <thead><tr><th>Waktu</th><th>AO</th><th>Nasabah</th><th class="num">Jumlah</th><th>No. bukti</th><th>Status</th><th>Bukti</th></tr></thead>
            <tbody id="tb"><tr><td colspan="7" class="muted">Memuat…</td></tr></tbody>
        </table>
    </div>
</div>

<script>
    (function() {
        var $ = function(id) { return document.getElementById(id); },
            nf = new Intl.NumberFormat('id-ID'), rows = [], sibuk = false,
            LABEL = { diterima: 'Belum disetor', disetor: 'Disetor', ditolak: 'Ditolak' };

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { $('msg').innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; if (t) $('msg').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function rp(n) { return 'Rp ' + nf.format(Math.round(Number(n) || 0)); }
        function jfetch(url) {
            return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error('401'); }
                return r.text().then(function(t) {
                    var d = null; try { d = JSON.parse(t); } catch (e) {}
                    if (!d) throw new Error('Respons server tidak terbaca (kode ' + r.status + '). Muat ulang halaman lalu coba lagi.');
                    if (!r.ok || d.error) throw new Error(d.error || 'Gagal (kode ' + r.status + ').');
                    return d;
                });
            });
        }

        function isiAo(list) {
            var sel = $('ao'), cur = sel.value;
            $('aoWrap').hidden = !list.length;
            if (!list.length) { sel.value = ''; return; }
            sel.innerHTML = '<option value="">Semua AO</option>' + list.map(function(a) { return '<option value="' + esc(a.id) + '">' + esc(a.nama) + '</option>'; }).join('');
            sel.value = cur; if (sel.selectedIndex < 0) sel.selectedIndex = 0;
        }

        function statusHtml(st) {
            var t = esc(LABEL[st] || st);
            return st === 'disetor' ? '<b style="color:#1F6F5C">' + t + '</b>' : (st === 'ditolak' ? '<b style="color:#b3261e">' + t + '</b>' : t);
        }

        function render(d) {
            var S = { diterima: { n: 0, rp: 0 }, disetor: { n: 0, rp: 0 }, ditolak: { n: 0, rp: 0 } };
            rows.forEach(function(x) { var s = S[x.status] ? x.status : 'diterima'; S[s].n++; S[s].rp += Number(x.jumlah) || 0; });
            var tn = S.diterima.n + S.disetor.n, trp = S.diterima.rp + S.disetor.rp;

            $('ringkas').hidden = false;
            $('ringkas').innerHTML =
                '<div><span class="sm">Total (tanpa ditolak)</span><b>' + rp(trp) + '</b><span class="sm">' + nf.format(tn) + ' transaksi</span></div>' +
                ['diterima', 'disetor', 'ditolak'].map(function(k) {
                    return '<div><span class="sm">' + LABEL[k] + '</span><b>' + rp(S[k].rp) + '</b><span class="sm">' + nf.format(S[k].n) + ' transaksi</span></div>';
                }).join('');

            $('catatan').hidden = !d.terpotong;
            if (d.terpotong) $('catatan').textContent = 'Data dibatasi oleh server dan tidak semuanya tampil. Persempit rentang tanggal atau pilih AO tertentu.';

            $('tb').innerHTML = rows.length ? rows.map(function(x) {
                var w = String(x.waktu || ''), tgl = w.slice(8, 10) + '/' + w.slice(5, 7) + '/' + w.slice(0, 4);
                var foto = x.foto ? '<a href="' + esc(x.foto) + '" target="_blank" rel="noopener"><img class="thumb" src="' + esc(x.foto) + '" alt="Foto bukti" loading="lazy"></a>' : '';
                var peta = x.lokasi ? '<a href="https://www.google.com/maps?q=' + encodeURIComponent(x.lokasi) + '" target="_blank" rel="noopener">Peta</a>' : '';
                return '<tr><td>' + esc(tgl) + '<div class="muted">' + esc(w.slice(11, 16)) + '</div></td>' +
                    '<td>' + esc(x.ao) + '</td>' +
                    '<td>' + esc(x.nama) + '<div class="muted">' + esc(x.rek) + (x.keterangan ? ' · ' + esc(x.keterangan) : '') + '</div></td>' +
                    '<td class="num">' + rp(x.jumlah) + '</td><td>' + esc(x.no_bukti) + '</td><td>' + statusHtml(x.status) + '</td>' +
                    '<td><div class="bukti">' + foto + peta + (foto || peta ? '' : '<span class="muted">–</span>') + '</div></td></tr>';
            }).join('') : '<tr><td colspan="7" class="muted">Tidak ada setoran pada rentang ini.</td></tr>';
        }

        function muat() {
            if (sibuk) return;
            var t1 = $('tgl1').value, t2 = $('tgl2').value;
            if (!t1 || !t2) { msg(false, 'Isi tanggal awal dan tanggal akhir.'); return; }
            if (t1 > t2)    { msg(false, 'Tanggal awal tidak boleh sesudah tanggal akhir.'); return; }
            sibuk = true; $('btnTampil').disabled = true; msg(true, '');
            $('tb').innerHTML = '<tr><td colspan="7" class="muted">Memuat…</td></tr>';
            var url = 'api/api_laporan_tabungan.php?tgl1=' + encodeURIComponent(t1) + '&tgl2=' + encodeURIComponent(t2) +
                      '&status=' + encodeURIComponent($('status').value) + '&ao=' + encodeURIComponent($('ao').value);
            jfetch(url).then(function(d) {
                rows = d.rows || []; isiAo(d.daftar_ao || []); render(d);
            }).catch(function(e) {
                rows = []; $('ringkas').hidden = true; $('catatan').hidden = true;
                $('tb').innerHTML = '<tr><td colspan="7" class="muted">Laporan tidak tampil.</td></tr>';
                if (e.message !== '401') msg(false, e.message);
            }).then(function() { sibuk = false; $('btnTampil').disabled = false; });
        }

        // ---------- unduh CSV (dibuat di peramban dari data yang sedang tampil) ----------
        function sel(v, aman) {
            var s = String(v == null ? '' : v);
            if (!aman && /^[=+\-@\t\r]/.test(s)) s = "'" + s;          // cegah rumus terbaca di Excel
            return '"' + s.replace(/"/g, '""') + '"';
        }
        function csv() {
            if (!rows.length) { msg(false, 'Tidak ada data untuk diunduh.'); return; }
            var baris = [['Tanggal', 'Jam', 'AO', 'No. rekening', 'Nasabah', 'Jumlah', 'No. bukti', 'Status', 'Lokasi', 'Keterangan'].map(function(c) { return sel(c, true); }).join(',')];
            rows.forEach(function(x) {
                var w = String(x.waktu || '');
                baris.push([sel(w.slice(0, 10), true), sel(w.slice(11, 16), true), sel(x.ao), sel(x.rek), sel(x.nama), Math.round(Number(x.jumlah) || 0),
                            sel(x.no_bukti), sel(LABEL[x.status] || x.status, true), sel(x.lokasi, true), sel(x.keterangan)].join(','));
            });
            var blob = new Blob(['\ufeff' + baris.join('\r\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = 'pickup_tabungan_' + $('tgl1').value + '_sd_' + $('tgl2').value + '.csv';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function() { URL.revokeObjectURL(a.href); }, 1000);
        }

        $('fF').addEventListener('submit', function(e) { e.preventDefault(); muat(); });
        $('btnCsv').addEventListener('click', csv);
        muat();
    })();
</script>
<?php page_foot();
