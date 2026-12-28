<?php
// Laporan pencapaian target karyawan: target vs aktual untuk kredit (OS, realisasi, NOA baru, penagihan) serta tabungan dan deposito (saldo/nominal dan NOA baru),
// lengkap dengan grafik. Hak: web_target_ao (menu Target). Data lewat api/api_kpi_ao.php; Excel lewat api/export_target.php.
// Karyawan yang bukan admin/pimpinan/main_risk/kepatuhan hanya melihat miliknya (dikunci di backend).
require __DIR__ . '/lib.php';
page_head('Pencapaian target', 'laptarget');
?>
<style>
    .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px; }
    .kpi { border: 1px solid #D5DEDB; border-radius: 12px; padding: 14px 16px; background: #fff; }
    .kpi .jd { font-size: 13px; color: #5B6B67; }
    .kpi .pc { font-size: 30px; font-weight: 700; line-height: 1.2; margin: 2px 0 6px; }
    .kpi .bar { height: 8px; border-radius: 6px; background: #E6ECEA; overflow: hidden; }
    .kpi .bar > i { display: block; height: 100%; background: #0E6B63; }
    .kpi .bar > i.mid { background: #D99A00; }
    .kpi .bar > i.low { background: #C0392B; }
    .kpi .ket { font-size: 12px; color: #5B6B67; margin-top: 6px; }
    .cp-ok  { background: #E3F3E7; color: #14532D; font-weight: 600; }
    .cp-mid { background: #FFF3CD; color: #7A5600; font-weight: 600; }
    .cp-low { background: #FDE2E2; color: #8A1C1C; font-weight: 600; }
    .tbl-lap td.num, .tbl-lap th.num { text-align: right; white-space: nowrap; }
    .tbl-lap tr.tot td { font-weight: 700; background: #EEF3F1; }
    .tbl-lap tr.kantor td { color: #5B6B67; }
    .grafik { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 16px; }
    .grafik .gc { border: 1px solid #D5DEDB; border-radius: 12px; padding: 12px; background: #fff; }
    .grafik .gc h3 { margin: 0 0 8px; font-size: 14px; }
    .grafik .cv { position: relative; height: 320px; }
    .tabs { display: flex; gap: 8px; margin-bottom: 16px; }
    .tabs button { border: 1px solid #B8C6C2; background: #fff; border-radius: 999px; padding: 8px 18px; font: inherit; cursor: pointer; }
    .tabs button.on { background: #0E6B63; border-color: #0E6B63; color: #fff; font-weight: 600; }
</style>

<div>
    <h1>Pencapaian target</h1>
    <div class="sub" id="sub">Memuat…</div>
</div>

<div id="msg" aria-live="polite"></div>

<div class="card" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
    <a class="btn" href="target.php">Atur target</a>
    <div class="bg" style="margin-left:auto">
        <a class="bg-btn bg-xls" id="unduhXlsx" href="api/export_target.php" title="Unduh Excel (tabel dan grafik)"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-xls"/></svg>Excel</a>
    </div>
</div>

<div class="tabs" role="tablist">
    <button type="button" class="on" id="tabKredit" data-t="kredit" role="tab">Kredit</button>
    <button type="button" id="tabSimpanan" data-t="simpanan" role="tab">Tabungan &amp; deposito</button>
</div>

<!-- ===================== KREDIT ===================== -->
<div id="p-kredit">
    <div class="kpi-grid" id="kpi"></div>

    <div class="card">
        <b>Pencapaian kredit per karyawan</b>
        <div class="scroll" style="margin-top:8px">
            <table id="tblT" class="tl tbl-lap" style="width:100%">
                <thead>
                    <tr>
                        <th rowspan="2">Karyawan</th>
                        <th class="num" colspan="4" style="text-align:center">OS (baki debet)</th>
                        <th class="num" colspan="3" style="text-align:center">Realisasi kredit baru</th>
                        <th class="num" colspan="3" style="text-align:center">NOA baru</th>
                        <th class="num" colspan="3" style="text-align:center">Penagihan (pembayaran)</th>
                    </tr>
                    <tr>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th><th class="num">Tumbuh bulan ini</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                    </tr>
                </thead>
                <tbody id="tbT"><tr><td colspan="14" class="muted">Memuat…</td></tr></tbody>
            </table>
        </div>
        <div class="muted" style="margin-top:8px">Semua angka dalam Rupiah (NOA dalam jumlah rekening). Capai = aktual dibagi target. Warna: hijau 100% ke atas, kuning 70–99%, merah di bawah 70%. Tanda – = target belum diisi. Tumbuh bulan ini = OS sekarang dikurangi OS awal bulan. Penagihan = total pembayaran pokok dan bunga bulan ini, termasuk angsuran debitur lancar; pelunasan tidak dihitung.</div>
    </div>

    <div class="grafik" id="grafik" hidden>
        <div class="gc"><h3>OS: target vs aktual per karyawan</h3><div class="cv"><canvas id="cOS"></canvas></div></div>
        <div class="gc"><h3>Realisasi kredit baru: target vs aktual per karyawan</h3><div class="cv"><canvas id="cReal"></canvas></div></div>
        <div class="gc"><h3>Penagihan (pembayaran bulan ini): target vs aktual per karyawan</h3><div class="cv"><canvas id="cTagih"></canvas></div></div>
        <div class="gc"><h3>Persentase capai kredit per karyawan (garis merah = 100%)</h3><div class="cv"><canvas id="cPct"></canvas></div></div>
    </div>
</div>

<!-- ===================== TABUNGAN & DEPOSITO ===================== -->
<div id="p-simpanan" hidden>
    <div class="kpi-grid" id="kpi2"></div>

    <div class="card">
        <b>Pencapaian tabungan dan deposito per karyawan</b>
        <div class="scroll" style="margin-top:8px">
            <table id="tblS" class="tl tbl-lap" style="width:100%">
                <thead>
                    <tr>
                        <th rowspan="2">Karyawan</th>
                        <th class="num" colspan="3" style="text-align:center">Saldo tabungan</th>
                        <th class="num" colspan="3" style="text-align:center">NOA tabungan baru</th>
                        <th class="num" colspan="3" style="text-align:center">Nominal deposito</th>
                        <th class="num" colspan="3" style="text-align:center">NOA deposito baru</th>
                    </tr>
                    <tr>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                        <th class="num">Target</th><th class="num">Aktual</th><th class="num">Capai</th>
                    </tr>
                </thead>
                <tbody id="tbS"><tr><td colspan="13" class="muted">Memuat…</td></tr></tbody>
            </table>
        </div>
        <div class="muted" style="margin-top:8px">Saldo tabungan dan nominal deposito = posisi data terakhir yang diunggah (nominatif tabungan dan deposito), dikelompokkan menurut kode AO. NOA baru = jumlah rekening yang dibuka pada bulan periode (tanggal buka). Rekening tanpa kode AO atau dengan kode yang tidak dikenal dihitung di baris kantor. Tanda – = target belum diisi atau data belum tersedia.</div>
    </div>

    <div class="grafik" id="grafik2" hidden>
        <div class="gc"><h3>Saldo tabungan: target vs aktual per karyawan</h3><div class="cv"><canvas id="cTab"></canvas></div></div>
        <div class="gc"><h3>Nominal deposito: target vs aktual per karyawan</h3><div class="cv"><canvas id="cDep"></canvas></div></div>
        <div class="gc"><h3>Persentase capai tabungan dan deposito per karyawan (garis merah = 100%)</h3><div class="cv"><canvas id="cPct2"></canvas></div></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function() {
        var nf = new Intl.NumberFormat('id-ID'), nf1 = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }),
            msgBox = document.getElementById('msg'), charts = [];

        function $(id) { return document.getElementById(id); }
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { msgBox.innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; }
        function info(t) { msgBox.innerHTML = t ? '<div class="flash info">' + esc(t) + '</div>' : ''; }
        function rp(v) { return v == null ? '–' : nf.format(Math.round(v)); }
        function pct(v) { return v == null ? '–' : nf1.format(v) + '%'; }
        function kelas(v) { return v == null ? '' : (v >= 100 ? 'cp-ok' : (v >= 70 ? 'cp-mid' : 'cp-low')); }
        function hit(a, b) { return b > 0 ? Math.round(a * 1000 / b) / 10 : null; }
        function singkat(v) {
            var a = Math.abs(v);
            if (a >= 1e9) return (v / 1e9).toFixed(1).replace('.', ',') + ' M';
            if (a >= 1e6) return Math.round(v / 1e6) + ' jt';
            return nf.format(v);
        }
        function nama(r) { return r.nama_ao || r.nama || r.nama_user || r.kode_ao || '-'; }
        function tgl(s) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : (s || ''); }
        var BLN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        function bulan(p) { var m = /^(\d{4})-(\d{2})/.exec(p || ''); return m ? BLN[+m[2] - 1] + ' ' + m[1] : (p || ''); }
        function num(v) { return v == null ? 0 : Number(v) || 0; }

        function kartu(judul, aktual, target, fmt, satuan) {
            var p = hit(aktual, target), k = kelas(p), lebar = p == null ? 0 : Math.min(p, 100);
            return '<div class="kpi"><div class="jd">' + esc(judul) + '</div><div class="pc">' + pct(p) + '</div>' +
                   '<div class="bar"><i class="' + (k === 'cp-ok' ? '' : (k === 'cp-mid' ? 'mid' : 'low')) + '" style="width:' + lebar + '%"></i></div>' +
                   '<div class="ket">Aktual ' + satuan + fmt(aktual) + ' dari target ' + satuan + (target > 0 ? fmt(target) : '–') + '</div></div>';
        }
        // tiga sel: target, aktual, capai
        function sel(t, a, c) {
            return '<td class="num">' + (num(t) > 0 ? rp(t) : '–') + '</td><td class="num">' + rp(a) + '</td><td class="num ' + kelas(c) + '">' + pct(c) + '</td>';
        }
        function namaSel(r) {
            return '<b>' + esc(nama(r)) + '</b>' + (r.kode_ao && nama(r) !== r.kode_ao ? '<div class="muted">' + esc(r.kode_ao) + '</div>' : '');
        }

        // ---------- tab ----------
        function pilihTab(t) {
            var s = t === 'simpanan';
            $('p-kredit').hidden = s; $('p-simpanan').hidden = !s;
            $('tabKredit').classList.toggle('on', !s); $('tabSimpanan').classList.toggle('on', s);
            charts.forEach(function(c) { c.resize(); });
        }
        $('tabKredit').addEventListener('click', function() { pilihTab('kredit'); });
        $('tabSimpanan').addEventListener('click', function() { pilihTab('simpanan'); });

        // ---------- grafik ----------
        function gambar(rows) {
            charts.forEach(function(c) { c.destroy(); }); charts = [];
            var ao = rows.filter(function(r) { return !r.is_kantor; });
            if (typeof Chart === 'undefined' || !ao.length) { $('grafik').hidden = true; $('grafik2').hidden = true; return; }
            $('grafik').hidden = false; $('grafik2').hidden = false;
            var lab = ao.map(function(r) { var n = nama(r); return n.length > 18 ? n.slice(0, 17) + '…' : n; });
            var sb = { ticks: { callback: function(v) { return singkat(v); } }, beginAtZero: true };
            var TG = '#9CA3AF', AK = '#0E6B63';
            function dua(id, t1, v1, t2, v2) {
                charts.push(new Chart($(id), {
                    type: 'bar',
                    data: { labels: lab, datasets: [{ label: t1, data: v1, backgroundColor: TG }, { label: t2, data: v2, backgroundColor: AK }] },
                    options: { responsive: true, maintainAspectRatio: false, scales: { y: sb },
                               plugins: { tooltip: { callbacks: { label: function(c) { return c.dataset.label + ': Rp ' + nf.format(Math.round(c.parsed.y)); } } } } }
                }));
            }
            function persen(id, daftar) {
                var ds = daftar.map(function(d) { return { label: d[0], data: ao.map(function(r) { return r[d[1]]; }), backgroundColor: d[2] }; });
                ds.push({ type: 'line', label: '100%', data: lab.map(function() { return 100; }), borderColor: '#B91C1C', borderDash: [6, 4], borderWidth: 2, pointRadius: 0 });
                charts.push(new Chart($(id), {
                    type: 'bar', data: { labels: lab, datasets: ds },
                    options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { callback: function(v) { return v + '%'; } } } } }
                }));
            }
            function v(k) { return ao.map(function(r) { return num(r[k]); }); }
            dua('cOS', 'Target OS', v('target_os'), 'OS aktual', v('aktual_os'));
            dua('cReal', 'Target realisasi', v('target_realisasi'), 'Realisasi aktual', v('aktual_realisasi'));
            dua('cTagih', 'Target penagihan', v('target_penagihan'), 'Pembayaran aktual', v('aktual_penagihan'));
            persen('cPct', [['Capai OS (%)', 'capai_os', '#0E6B63'], ['Capai realisasi (%)', 'capai_real', '#2563EB'], ['Capai NOA (%)', 'capai_noa', '#D97706'], ['Capai penagihan (%)', 'capai_tagih', '#7C3AED']]);
            dua('cTab', 'Target tabungan', v('target_tabungan'), 'Saldo tabungan', v('aktual_tabungan'));
            dua('cDep', 'Target deposito', v('target_deposito'), 'Nominal deposito', v('aktual_deposito'));
            persen('cPct2', [['Capai tabungan (%)', 'capai_tabungan', '#0E6B63'], ['Capai NOA tabungan (%)', 'capai_noa_tabungan', '#2563EB'],
                             ['Capai deposito (%)', 'capai_deposito', '#D97706'], ['Capai NOA deposito (%)', 'capai_noa_deposito', '#7C3AED']]);
        }

        function tampilKredit(rows) {
            var T = { to: 0, ao: 0, tr: 0, ar: 0, tn: 0, an: 0, tp: 0, ap: 0 };
            rows.forEach(function(r) {
                T.to += num(r.target_os); T.ao += num(r.aktual_os);
                T.tr += num(r.target_realisasi); T.ar += num(r.aktual_realisasi);
                T.tn += num(r.target_noa); T.an += num(r.noa_realisasi);
                T.tp += num(r.target_penagihan); T.ap += num(r.aktual_penagihan);
            });
            $('kpi').innerHTML = kartu('OS (baki debet)', T.ao, T.to, rp, 'Rp ') + kartu('Realisasi kredit baru', T.ar, T.tr, rp, 'Rp ') + kartu('NOA baru', T.an, T.tn, rp, '') + kartu('Penagihan (pembayaran bulan ini)', T.ap, T.tp, rp, 'Rp ');

            var h = rows.map(function(r) {
                return '<tr' + (r.is_kantor ? ' class="kantor"' : '') + '><td>' + namaSel(r) + '</td>' +
                    sel(r.target_os, r.aktual_os, r.capai_os) +
                    '<td class="num">' + (r.pertumbuhan_os == null ? '–' : rp(r.pertumbuhan_os)) + '</td>' +
                    sel(r.target_realisasi, r.aktual_realisasi, r.capai_real) +
                    sel(r.target_noa, r.noa_realisasi, r.capai_noa) +
                    sel(r.target_penagihan, r.aktual_penagihan, r.capai_tagih) + '</tr>';
            }).join('');
            var tumbuh = 0; rows.forEach(function(r) { tumbuh += num(r.pertumbuhan_os); });
            h += '<tr class="tot"><td>TOTAL</td>' + sel(T.to, T.ao, hit(T.ao, T.to)) + '<td class="num">' + rp(tumbuh) + '</td>' +
                 sel(T.tr, T.ar, hit(T.ar, T.tr)) + sel(T.tn, T.an, hit(T.an, T.tn)) + sel(T.tp, T.ap, hit(T.ap, T.tp)) + '</tr>';
            $('tbT').innerHTML = h;
        }

        function tampilSimpanan(rows) {
            var T = { tt: 0, at: 0, tnt: 0, ant: 0, td: 0, ad: 0, tnd: 0, and: 0 };
            rows.forEach(function(r) {
                T.tt += num(r.target_tabungan);     T.at += num(r.aktual_tabungan);
                T.tnt += num(r.target_noa_tabungan); T.ant += num(r.noa_tabungan_baru);
                T.td += num(r.target_deposito);     T.ad += num(r.aktual_deposito);
                T.tnd += num(r.target_noa_deposito); T.and += num(r.noa_deposito_baru);
            });
            $('kpi2').innerHTML = kartu('Saldo tabungan', T.at, T.tt, rp, 'Rp ') + kartu('NOA tabungan baru', T.ant, T.tnt, rp, '') +
                                  kartu('Nominal deposito', T.ad, T.td, rp, 'Rp ') + kartu('NOA deposito baru', T.and, T.tnd, rp, '');
            var h = rows.map(function(r) {
                return '<tr' + (r.is_kantor ? ' class="kantor"' : '') + '><td>' + namaSel(r) + '</td>' +
                    sel(r.target_tabungan, r.aktual_tabungan, r.capai_tabungan) +
                    sel(r.target_noa_tabungan, r.noa_tabungan_baru, r.capai_noa_tabungan) +
                    sel(r.target_deposito, r.aktual_deposito, r.capai_deposito) +
                    sel(r.target_noa_deposito, r.noa_deposito_baru, r.capai_noa_deposito) + '</tr>';
            }).join('');
            h += '<tr class="tot"><td>TOTAL</td>' + sel(T.tt, T.at, hit(T.at, T.tt)) + sel(T.tnt, T.ant, hit(T.ant, T.tnt)) +
                 sel(T.td, T.ad, hit(T.ad, T.td)) + sel(T.tnd, T.and, hit(T.and, T.tnd)) + '</tr>';
            $('tbS').innerHTML = h;
        }

        function tampil(d) {
            var rows = d.rows || [];
            $('sub').textContent = 'Periode ' + bulan(d.periode) + ', posisi data kredit ' + tgl(d.tgl_posisi) +
                (d.tgl_tabungan ? ', tabungan diperbarui ' + tgl(d.tgl_tabungan) : '') +
                (d.tgl_deposito ? ', deposito diperbarui ' + tgl(d.tgl_deposito) : '') + '. Target diisi di menu Target.';
            tampilKredit(rows);
            tampilSimpanan(rows);
            gambar(rows);
            if (d.peringatan && d.peringatan.length) info(d.peringatan.join(' '));
        }

        function kosong(t) {
            $('tbT').innerHTML = '<tr><td colspan="14" class="muted">' + t + '</td></tr>';
            $('tbS').innerHTML = '<tr><td colspan="13" class="muted">' + t + '</td></tr>';
        }

        fetch('api/api_kpi_ao.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error('401'); }
                return r.json().catch(function() { return {}; }).then(function(d) { if (!r.ok || d.error) throw new Error(d.error || 'Gagal (kode ' + r.status + ').'); return d; });
            })
            .then(function(d) {
                if (d.empty) { $('sub').textContent = ''; kosong(esc(d.pesan)); return; }
                tampil(d);
            })
            .catch(function(e) {
                if (e.message === '401') return;
                $('sub').textContent = '';
                kosong('–');
                msg(false, e.message);
            });
    })();
</script>
<?php page_foot();