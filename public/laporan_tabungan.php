<?php
// Laporan pickup (setoran) tabungan jemput bola. Menu: web_lap_pickup.
// Data lewat api/api_laporan_tabungan.php (proxy ke API Setoran_tabungan, jenis "laporan"); cetak lewat api/export_tabungan.php.
// Role ao hanya melihat setorannya sendiri; admin/pimpinan melihat semua (diputuskan di API).
require __DIR__ . '/lib.php';
date_default_timezone_set('Asia/Jakarta');

page_head('Lap. pickup tabungan', 'lappickup');
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.11/css/jquery.dataTables.min.css">
<style>
    /* Kelas lokal diberi awalan "lp-" supaya tidak bertabrakan dengan CSS global (mis. ".bar" bawaan = bilah progres). */
    .lp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
    .lp-aksi { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 16px; }
    .lp-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
    .lp-kp { display: flex; flex-direction: column; gap: 4px; }
    .lp-kp .jud { font-weight: 600; color: var(--ink); }
    .lp-kp .v { font-size: 22px; font-weight: 600; }
    .lp-kp .sm { font-size: 13px; color: #5b6b67; }
    .lp-kp.utama { border-left: 4px solid #1F6F5C; }
    #aoWrap[hidden], #kpis[hidden], #catatan[hidden] { display: none !important; }

    #tblLap td.num, #tblLap th.num { text-align: right; }
    #tblLap td.nowrap { white-space: nowrap; }
    #tblLap td { vertical-align: middle; }
    .lp-thumb { width: 52px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid #D5DEDB; display: block; }
    .lp-bukti { display: flex; gap: 10px; align-items: center; }
    .lp-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 13px; font-weight: 600; white-space: nowrap; }
    .lp-badge.diterima { background: #FFF4DB; color: #8A5A00; }
    .lp-badge.disetor  { background: #DDF1EA; color: #1F6F5C; }
    .lp-badge.ditolak  { background: #FBE4E2; color: #b3261e; }

    a.btn { text-decoration: none; display: inline-block; }
    a.bg-btn[aria-disabled="true"] { opacity: .45; pointer-events: none; }
    @media (max-width: 900px) { .lp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 600px) { .lp-kpis { grid-template-columns: 1fr; } }
</style>

<div>
    <h1>Lap. pickup tabungan</h1>
    <div class="sub">Setoran tunai jemput bola yang diterima petugas, lengkap dengan status, foto bukti, dan lokasi.</div>
</div>

<div id="msg" aria-live="polite"></div>

<form id="fLap" class="card" autocomplete="off" novalidate>
    <b style="display:block;margin-bottom:12px">Filter laporan</b>
    <div class="lp-grid">
        <label class="f">Dari tanggal<input type="date" name="tgl1" value="<?= h(date('Y-m-01')) ?>"></label>
        <label class="f">Sampai tanggal<input type="date" name="tgl2" value="<?= h(date('Y-m-d')) ?>"></label>
        <label class="f">Status
            <select name="status">
                <option value="">Semua status</option>
                <option value="diterima">Belum disetor</option>
                <option value="disetor">Disetor</option>
                <option value="ditolak">Ditolak</option>
            </select>
        </label>
        <label class="f" id="aoWrap" hidden>Petugas (AO)<select name="ao"><option value="">Semua AO</option></select></label>
    </div>
    <div class="lp-aksi">
        <button type="submit" class="btn primary" id="btnTampil">Tampilkan</button>
        <div class="bg">
            <a class="bg-btn bg-xls" id="unduhXlsx" href="#" aria-disabled="true" title="Unduh Excel"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-xls"/></svg>Excel</a>
            <a class="bg-btn bg-pdf" id="unduhPdf" href="#" aria-disabled="true" target="_blank" rel="noopener" title="Buka PDF di tab baru"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-pdf"/></svg>PDF</a>
        </div>
    </div>
</form>

<div class="lp-kpis" id="kpis" hidden></div>

<div class="card">
    <b style="display:block;margin-bottom:8px">Daftar setoran</b>
    <div class="muted" id="catatan" hidden style="margin-bottom:8px"></div>
    <div class="scroll">
        <table id="tblLap" style="width:100%">
            <thead>
                <tr>
                    <th>No</th><th>Waktu</th><th>AO</th><th>Nasabah</th><th class="num">Jumlah</th>
                    <th>No. bukti</th><th>Status</th><th>Bukti</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.11/js/jquery.dataTables.min.js"></script>
<script src="assets/dt-id.js"></script>
<script>
    $(function() {
        var g = function(id) { return document.getElementById(id); },
            form = g('fLap'), f = form.elements, nf = new Intl.NumberFormat('id-ID'), seq = 0, rows = [],
            LABEL = { diterima: 'Belum disetor', disetor: 'Disetor', ditolak: 'Ditolak' },
            MAKS_HARI = 92;

        // ---------- util ----------
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { g('msg').innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; if (t) g('msg').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function rp(n) { return 'Rp ' + nf.format(Math.round(Number(n) || 0)); }
        function teks(d, t) { return t === 'display' ? esc(d) : (d == null ? '' : d); }
        function atur(el, href) { if (href) { el.href = href; el.removeAttribute('aria-disabled'); } else { el.href = '#'; el.setAttribute('aria-disabled', 'true'); } }
        // waktu dari API: 'YYYY-MM-DD HH:MM:SS' -> tampil DD/MM/YYYY HH:MM, kunci urut YYYYMMDDHHMM
        function pecah(s) {
            var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s || '');
            return m ? { t: m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5], k: m[1] + m[2] + m[3] + m[4] + m[5] } : { t: s || '', k: '' };
        }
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
        function badge(st) {
            var k = LABEL[st] ? st : 'diterima';
            return '<span class="lp-badge ' + k + '">' + esc(LABEL[st] || st) + '</span>';
        }

        // ---------- tabel ----------
        $.fn.dataTable.ext.errMode = 'none';
        var table = $('#tblLap').DataTable({
            data: [], order: [[1, 'desc']], pageLength: 25, lengthMenu: [10, 25, 50, 100], language: window.DT_ID,
            columns: [
                { data: null, orderable: false, searchable: false, defaultContent: '' },
                { data: 'waktu', className: 'nowrap', render: function(d, t) { var p = pecah(d); return t === 'display' ? esc(p.t) : p.k; } },
                { data: 'ao', render: teks },
                { data: 'nama', render: function(d, t, r) {
                    if (t !== 'display') return [r.nama, r.rek, r.keterangan].join(' ');      // pencarian mencakup nama, rekening, dan keterangan
                    return esc(r.nama) + '<div class="muted">' + esc(r.rek) + (r.keterangan ? ' · ' + esc(r.keterangan) : '') + '</div>';
                } },
                { data: 'jumlah', className: 'num nowrap', render: function(d, t) { return t === 'display' ? rp(d) : Number(d) || 0; } },
                { data: 'no_bukti', className: 'nowrap', render: teks },
                { data: 'status', render: function(d, t) { return t === 'display' ? badge(d) : (LABEL[d] || d || ''); } },
                { data: 'foto', orderable: false, searchable: false, render: function(d, t, r) {
                    if (t !== 'display') return '';
                    var foto = d ? '<a href="' + esc(d) + '" target="_blank" rel="noopener"><img class="lp-thumb" src="' + esc(d) + '" alt="Foto bukti" loading="lazy"></a>' : '',
                        peta = r.lokasi ? '<a href="https://www.google.com/maps?q=' + encodeURIComponent(String(r.lokasi).replace(/\s+/g, '')) + '" target="_blank" rel="noopener">Peta</a>' : '';
                    return '<div class="lp-bukti">' + foto + peta + (foto || peta ? '' : '<span class="muted">–</span>') + '</div>';
                } }
            ]
        });
        table.on('draw.dt', function() {                          // nomor urut mengikuti urutan dan pencarian yang sedang tampil
            table.column(0, { search: 'applied', order: 'applied' }).nodes().each(function(c, i) { c.textContent = i + 1; });
        });

        // ---------- ringkasan ----------
        function kartu(judul, jumlah, n, utama) {
            return '<div class="card lp-kp' + (utama ? ' utama' : '') + '"><div class="jud">' + judul + '</div><span class="v">' + rp(jumlah) +
                   '</span><span class="sm">' + nf.format(n) + ' transaksi</span></div>';
        }
        function tampilRingkas(d) {
            var S = { diterima: { n: 0, rp: 0 }, disetor: { n: 0, rp: 0 }, ditolak: { n: 0, rp: 0 } };
            rows.forEach(function(x) { var s = S[x.status] ? x.status : 'diterima'; S[s].n++; S[s].rp += Number(x.jumlah) || 0; });
            g('kpis').hidden = false;
            g('kpis').innerHTML = kartu('Total (tanpa ditolak)', S.diterima.rp + S.disetor.rp, S.diterima.n + S.disetor.n, true) +
                ['diterima', 'disetor', 'ditolak'].map(function(k) { return kartu(LABEL[k], S[k].rp, S[k].n, false); }).join('');
            g('catatan').hidden = !d.terpotong;
            if (d.terpotong) g('catatan').textContent = 'Data dibatasi oleh server dan tidak semuanya tampil. Persempit rentang tanggal atau pilih AO tertentu.';
        }

        function isiAo(list) {
            var pilih = f.ao, cur = pilih.value;
            g('aoWrap').hidden = !list.length;
            if (!list.length) { pilih.value = ''; return; }
            pilih.innerHTML = '<option value="">Semua AO</option>' + list.map(function(a) { return '<option value="' + esc(a.id) + '">' + esc(a.nama) + '</option>'; }).join('');
            pilih.value = cur; if (pilih.selectedIndex < 0) pilih.selectedIndex = 0;
        }

        // ---------- muat data ----------
        function muat() {
            var ini = ++seq, q = new URLSearchParams({ tgl1: f.tgl1.value, tgl2: f.tgl2.value, status: f.status.value, ao: f.ao.value });
            msg(true, '');
            atur(g('unduhXlsx'), ''); atur(g('unduhPdf'), '');
            g('btnTampil').disabled = true; g('btnTampil').textContent = 'Memuat…';

            jfetch('api/api_laporan_tabungan.php?' + q.toString()).then(function(d) {
                if (ini !== seq) return;
                rows = d.rows || [];
                isiAo(d.daftar_ao || []);
                tampilRingkas(d);
                table.clear().rows.add(rows).draw();
                // tautan cetak memakai filter yang SAMA dengan data yang tampil (bukan isi formulir yang mungkin sudah diubah)
                atur(g('unduhXlsx'), 'api/export_tabungan.php?' + q.toString() + '&format=xlsx');
                atur(g('unduhPdf'),  'api/export_tabungan.php?' + q.toString() + '&format=pdf');
            }).catch(function(e) {
                if (ini !== seq) return;
                rows = []; table.clear().draw(); g('kpis').hidden = true; g('catatan').hidden = true;
                if (e.message !== '401') msg(false, e.message);
            }).then(function() {
                if (ini !== seq) return;
                g('btnTampil').disabled = false; g('btnTampil').textContent = 'Tampilkan';
            });
        }

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var t1 = f.tgl1.value, t2 = f.tgl2.value;
            if (!t1 || !t2) { msg(false, 'Isi tanggal awal dan tanggal akhir.'); return; }
            if (t2 < t1)    { msg(false, 'Tanggal akhir tidak boleh sebelum tanggal awal.'); return; }
            if ((new Date(t2) - new Date(t1)) / 86400000 > MAKS_HARI) { msg(false, 'Rentang tanggal maksimal ' + MAKS_HARI + ' hari.'); return; }
            muat();
        });
        muat();
    });
</script>
<?php page_foot();