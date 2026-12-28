<?php
// Surat pemberitahuan tunggakan (pra-SP) dan surat panggilan. Tidak menyentuh database:
// daftar debitur lewat api/api_surat_peringatan.php (sudah ada), status/siapkan lewat api/api_surat_lain.php, PDF (mPDF) lewat sl_pdf.php.
require __DIR__ . '/lib.php';

$SP = require __DIR__ . '/sp_config.php';
$u  = auth_user() ?? [];
$bisaKoreksi = ($u['staff'] ?? '') !== 'ao';   // akun AO hanya menerbitkan dan mencetak ulang; koreksi dan pembatalan untuk non-AO

page_head('Pemberitahuan dan panggilan', 'surat_peringatan');
?>
<link rel="stylesheet" href="assets/surat_peringatan.css">
<style>[hidden]{display:none!important}</style>

<div>
    <h1>Pemberitahuan tunggakan dan panggilan</h1>
    <p class="muted">Debitur menunggak dari data nominatif terbaru. Pemberitahuan boleh diterbitkan berkali-kali; surat panggilan merujuk pemberitahuan terakhir secara otomatis, atau diisi manual bila belum ada.
        <a href="surat_peringatan.php">Ke surat peringatan (SP-1/2/3)</a></p>
</div>

<div id="msg" aria-live="polite"></div>

<div class="card">
    <form class="sp-filter" id="fFilter">
        <div class="f grow">
            <label class="lbl-f" for="fNama">Nama debitur</label>
            <input class="fi" id="fNama" maxlength="60" placeholder="Minimal 2 huruf (kosongkan untuk semua)" autocomplete="off">
        </div>
        <div class="f">
            <label class="lbl-f" for="fMin">Minimal hari tunggak</label>
            <input class="fi" id="fMin" type="number" min="0" max="100000" value="1" style="width:130px">
        </div>
        <button type="submit" class="btn primary" id="btnFilter">Tampilkan</button>
    </form>
</div>

<div class="card">
    <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:baseline;margin-bottom:8px">
        <b>Daftar debitur</b><span class="muted" id="jumlah"></span>
    </div>
    <div class="scroll">
        <table id="tbl" class="tl" style="width:100%">
            <thead><tr><th>Debitur</th><th>Hari</th><th>Tunggakan (Rp)</th><th>Pemberitahuan</th><th>Panggilan</th><th></th></tr></thead>
            <tbody><tr><td colspan="6" class="muted">Memuat…</td></tr></tbody>
        </table>
    </div>
    <div id="pg" style="display:none;align-items:center;justify-content:space-between;gap:8px;padding-top:10px">
        <button type="button" class="btn" id="pgPrev">Sebelumnya</button>
        <span class="muted" id="pgInfo"></span>
        <button type="button" class="btn" id="pgNext">Berikutnya</button>
    </div>
</div>

<!-- DIALOG TERBIT -->
<dialog class="sp-dlg" id="dlgForm" aria-labelledby="dlgJudul">
    <div class="sp-h">
        <h2 id="dlgJudul">Terbitkan surat</h2>
        <button type="button" class="btn" id="dlgTutup" aria-label="Tutup">&times;</button>
    </div>
    <div class="sp-b">
        <div id="dlgMsg" aria-live="polite"></div>
        <div id="spWarn" class="flash err" hidden></div>
        <div style="font-weight:600" id="dNama"></div>
        <div class="muted" id="dMeta"></div>
        <div class="sp-sum" id="dSum"></div>

        <form id="fSp" novalidate autocomplete="off">
            <div class="sp-grid">
                <div>
                    <label class="lbl-f" for="nomor_surat">Nomor surat <span class="wajib">*</span></label>
                    <input class="fi" id="nomor_surat" name="nomor_surat" maxlength="60" placeholder="010/ADM/DAK/XII/2026">
                </div>
                <div>
                    <label class="lbl-f" for="tgl_surat">Tanggal surat <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="tgl_surat" name="tgl_surat">
                </div>

                <!-- khusus pemberitahuan -->
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="pk_nomor">Nomor Perjanjian Kredit <span class="wajib">*</span></label>
                    <input class="fi" id="pk_nomor" name="pk_nomor" maxlength="60" placeholder="015/DAK/PK/XI/2025">
                </div>
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="batas">Batas waktu penyelesaian</label>
                    <input class="fi" type="date" id="batas" name="batas">
                    <div class="muted" id="hintBatas">Boleh kosong untuk pemberitahuan pertama.</div>
                </div>
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="tung_dari">Tunggakan angsuran dari tanggal <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="tung_dari" name="tung_dari">
                </div>
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="tung_sampai">Sampai dengan tanggal <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="tung_sampai" name="tung_sampai">
                </div>
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="lain">Kewajiban lainnya (Rp)</label>
                    <input class="fi" id="lain" name="lain" inputmode="decimal" value="0">
                </div>
                <div data-untuk="pemberitahuan">
                    <label class="lbl-f" for="total">Total tunggakan di surat (Rp)</label>
                    <input class="fi" id="total" name="total" inputmode="decimal">
                    <div class="muted" id="hintTotal">Terisi dari nominatif; ketik angka lain bila perlu.</div>
                </div>

                <!-- khusus panggilan -->
                <div data-untuk="panggilan">
                    <label class="lbl-f" for="tgl_hadir">Hari/tanggal menghadap <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="tgl_hadir" name="tgl_hadir">
                    <div class="muted">Harus hari kerja (Senin sampai Jumat).</div>
                </div>
                <div data-untuk="panggilan">
                    <label class="lbl-f" for="jam_hadir">Pukul <span class="wajib">*</span></label>
                    <input class="fi" type="time" id="jam_hadir" name="jam_hadir">
                </div>
                <div data-untuk="panggilan" data-ref="manual">
                    <label class="lbl-f" for="ref_nomor">Nomor surat pemberitahuan sebelumnya <span class="wajib">*</span></label>
                    <input class="fi" id="ref_nomor" name="ref_nomor" maxlength="60">
                </div>
                <div data-untuk="panggilan" data-ref="manual">
                    <label class="lbl-f" for="ref_tgl">Tanggal surat pemberitahuan tersebut <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="ref_tgl" name="ref_tgl">
                </div>
                <div class="lebar" data-untuk="panggilan">
                    <label class="lbl-f" for="tempat">Tempat <span class="wajib">*</span></label>
                    <input class="fi" id="tempat" name="tempat" maxlength="200">
                </div>
                <div data-untuk="panggilan">
                    <label class="lbl-f" for="pic">Bertemu dengan <span class="wajib">*</span></label>
                    <input class="fi" id="pic" name="pic" maxlength="150" placeholder="Nama dan jabatan yang ditemui">
                </div>
                <div data-untuk="panggilan">
                    <label class="lbl-f" for="kontak">Kontak / hotline</label>
                    <input class="fi" id="kontak" name="kontak" maxlength="100" placeholder="Telp. (0341) ...">
                </div>

                <!-- umum -->
                <div>
                    <label class="lbl-f" for="kota">Kota penerbitan <span class="wajib">*</span></label>
                    <input class="fi" id="kota" name="kota" maxlength="50">
                </div>
                <div class="lebar">
                    <label class="lbl-f" for="bank">Nama bank (penandatangan) <span class="wajib">*</span></label>
                    <input class="fi" id="bank" name="bank" maxlength="100">
                </div>
                <div class="lebar">
                    <label class="lbl-f" for="pejabat">Pejabat penandatangan <span class="wajib">*</span></label>
                    <select class="fi" id="pejabat"></select>
                </div>
                <div class="lebar" id="boxAlasan" hidden>
                    <label class="lbl-f" for="alasan">Alasan koreksi <span class="wajib">*</span></label>
                    <input class="fi" id="alasan" name="alasan" maxlength="200" placeholder="Contoh: salah ketik nominal">
                </div>
            </div>
            <p class="muted" style="margin-top:10px" id="dCatatan"></p>
        </form>
    </div>
    <div class="sp-f">
        <button type="button" class="btn" id="btnPreview">Preview PDF</button>
        <button type="button" class="btn primary" id="btnTerbit">Terbitkan &amp; cetak</button>
    </div>
</dialog>

<!-- DIALOG AKSI SURAT TERBIT -->
<dialog class="sp-dlg" id="dlgAksi" aria-labelledby="aksiJudul">
    <div class="sp-h">
        <h2 id="aksiJudul">Surat</h2>
        <button type="button" class="btn" id="aksiTutup" aria-label="Tutup">&times;</button>
    </div>
    <div class="sp-b">
        <div id="aksiMsg" aria-live="polite"></div>
        <div id="aksiInfo"></div>
        <div id="boxBatal" hidden style="margin-top:12px">
            <label class="lbl-f" for="aksiAlasan">Alasan pembatalan <span class="wajib">*</span></label>
            <input class="fi" id="aksiAlasan" maxlength="200" placeholder="Contoh: salah debitur">
            <p class="muted">Surat dihapus dari daftar dan nomornya bisa dipakai lagi. Isinya tetap tersimpan di catatan perubahan.</p>
            <button type="button" class="btn" id="btnBatalYa">Ya, batalkan surat</button>
        </div>
    </div>
    <div class="sp-f">
        <button type="button" class="btn" id="btnAksiBatal">Batalkan surat</button>
        <button type="button" class="btn" id="btnAksiKoreksi">Koreksi</button>
        <button type="button" class="btn primary" id="btnAksiCetak">Cetak ulang</button>
    </div>
</dialog>

<!-- DIALOG PDF -->
<dialog class="sp-dlg sp-pdf" id="dlgPdf" aria-label="Surat">
    <div class="sp-h">
        <h2 id="pdfJudul">Surat</h2>
        <div style="display:flex;gap:8px">
            <a class="btn" id="pdfBuka" target="_blank" rel="noopener">Buka di tab baru</a>
            <a class="btn primary" id="pdfUnduh">Unduh</a>
            <button type="button" class="btn" id="pdfTutup" aria-label="Tutup">&times;</button>
        </div>
    </div>
    <iframe id="pdfFrame" title="Pratinjau PDF"></iframe>
</dialog>

<script>
    (function() {
        var CFG = <?= json_encode([
                'bank' => $SP['bank'], 'kota' => $SP['kota'], 'pejabat' => $SP['pejabat'],
                'batas_hari' => (int)($SP['batas_hari_pemberitahuan'] ?? 7),
                'tempat' => (string)($SP['tempat'] ?? ''), 'kontak' => (string)($SP['kontak'] ?? ''),
            ], JSON_UNESCAPED_UNICODE) ?>,
            CSRF = <?= json_encode(csrf_token()) ?>,
            BISA_KOREKSI = <?= json_encode($bisaKoreksi) ?>,
            HARI_INI = <?= json_encode(date('Y-m-d')) ?>,
            NAMA = { pemberitahuan: 'Pemberitahuan', panggilan: 'Panggilan' },
            msgBox = document.getElementById('msg'),
            fSp = document.getElementById('fSp'),
            f = fSp.elements,
            hal = 1, totalHal = 1, kata = '', minHari = 1, rows = [], status = {}, statusOk = true,
            cur = null, batasManual = false, totalManual = false, koreksiId = 0, aksiSurat = null, sending = false, pdfUrl = null;

        function $(id) { return document.getElementById(id); }
        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        function flash(box, ok, t) {
            box.innerHTML = '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>';
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        function rp(n) { return (Number(n) || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 }); }
        function tgl(s) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : ''; }

        function ambil(url, opsi) {
            opsi = opsi || {};
            opsi.credentials = 'same-origin';
            opsi.headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'fetch' }, opsi.headers || {});
            return fetch(url, opsi).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, status: r.status, d: d }; });
            });
        }

        function tambahHari(ymd, n) {
            var p = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
            if (!p) return '';
            var d = new Date(+p[1], +p[2] - 1, +p[3] + n);
            return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
        }

        function akhirPekan(ymd) {
            var p = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
            if (!p) return false;
            var w = new Date(+p[1], +p[2] - 1, +p[3]).getDay();
            return w === 0 || w === 6;
        }

        // ---------- daftar ----------
        var tbody = document.querySelector('#tbl tbody'), dt = null;
        var UKURAN = 20;   // sama dengan total_record di api_surat_peringatan.php

        // status surat pemberitahuan/panggilan untuk debitur di halaman ini
        function muatStatus(list) {
            status = {};
            statusOk = true;
            if (!list.length) return Promise.resolve();
            var daftar = list.map(function(x) { return x.rekening; }).join(',');
            return ambil('api/api_surat_lain.php?jenis=status&rekening=' + encodeURIComponent(daftar)).then(function(r) {
                if (!r.ok) { statusOk = false; flash(msgBox, false, (r.d && r.d.error) || 'Status surat belum bisa dimuat.'); return; }
                (r.d.data || []).forEach(function(x) { status[x.rekening] = x.surat || []; });
            }).catch(function() { statusOk = false; flash(msgBox, false, 'Status surat belum bisa dimuat. Periksa koneksi.'); });
        }

        // satu halaman daftar + statusnya -> {rows,total,totalHal} atau {error}
        function ambilDaftar(h) {
            return ambil('api/api_surat_peringatan.php?jenis=daftar&page=' + h + '&nama=' + encodeURIComponent(kata) + '&min_hari=' + minHari).then(function(r) {
                if (!r.ok) return { error: (r.d && r.d.error) || 'Daftar belum bisa dimuat.' };
                var list = r.d.debitur || [];
                return muatStatus(list).then(function() {
                    return { rows: list, total: r.d.total || 0, totalHal: r.d.total_page || 1 };
                });
            }).catch(function() { return { error: 'Daftar belum bisa dimuat. Periksa koneksi.' }; });
        }

        function lencana(list, jenis) {
            var a = list.filter(function(s) { return s.jenis === jenis; });
            if (!a.length) return '<span class="sp-badge kosong">Belum ada</span>';
            return a.map(function(s) {
                var info = s.nomor + (s.batas ? ' · ' + (jenis === 'panggilan' ? 'menghadap ' : 'batas ') + tgl(s.batas) : '') + ' · dicetak ' + s.cetak + 'x · klik untuk cetak ulang / koreksi';
                return '<button type="button" class="sp-badge" data-id="' + s.id + '" title="' + esc(info) + '">' + esc(NAMA[jenis] + '-' + s.urutan) + ' · ' + esc(tgl(s.tanggal)) + '</button>';
            }).join('');
        }

        // isi tiap kolom (dipakai DataTables dan tampilan cadangan)
        function selDebitur(x) { return '<b>' + esc(x.nama) + '</b><br><span class="muted">' + esc(x.rekening) + (x.alamat ? ' · ' + esc(x.alamat) : '') + '</span>'; }
        function selHari(x) { return esc(x.hari) + '<br><span class="muted">' + esc(x.xnunggak) + 'x</span>'; }
        function selTunggak(x) { return rp((+x.tungPokok || 0) + (+x.tungBung || 0) + (+x.denda || 0)); }
        function selLencana(x, jenis) { return '<div class="sp-badges">' + lencana(status[x.rekening] || [], jenis) + '</div>'; }
        function selAksi(i) {
            return '<div style="display:flex;flex-direction:column;gap:6px">' +
                '<button type="button" class="btn primary" data-pb="' + i + '">Buat pemberitahuan</button>' +
                '<button type="button" class="btn" data-pg="' + i + '">Buat panggilan</button></div>';
        }

        // ----- tampilan DataTables: pencarian dan pilihan jumlah baris dimatikan, paging tetap per 20 baris dari server -----
        function muatSkrip(src) {
            return new Promise(function(ok, gagal) {
                var s = document.createElement('script');
                s.src = src; s.onload = ok; s.onerror = gagal;
                document.head.appendChild(s);
            });
        }

        function siapDataTables() {
            var p = Promise.resolve();
            if (!window.jQuery) p = p.then(function() { return muatSkrip('https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js'); });
            return p.then(function() {
                if (window.jQuery.fn && window.jQuery.fn.DataTable) return;
                var l = document.createElement('link');
                l.rel = 'stylesheet';
                l.href = 'https://cdn.jsdelivr.net/npm/datatables.net-dt@1.13.8/css/jquery.dataTables.min.css';
                document.head.appendChild(l);
                return muatSkrip('https://cdn.jsdelivr.net/npm/datatables.net@1.13.8/js/jquery.dataTables.min.js');
            });
        }

        function initDT() {
            jQuery.fn.dataTable.ext.errMode = 'none';
            dt = jQuery('#tbl').DataTable({
                serverSide: true,
                processing: true,
                searching: false,       // kotak cari bawaan dimatikan (pakai filter di atas)
                lengthChange: false,    // pilihan jumlah baris dimatikan
                ordering: false,
                autoWidth: false,
                pageLength: UKURAN,
                pagingType: 'simple_numbers',
                language: {
                    processing: 'Memuat…', emptyTable: 'Tidak ada debitur yang memenuhi syarat.', zeroRecords: 'Tidak ada debitur yang memenuhi syarat.',
                    info: 'Menampilkan _START_–_END_ dari _TOTAL_ debitur', infoEmpty: '', paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
                },
                ajax: function(data, callback) {
                    $('btnFilter').disabled = true;
                    ambilDaftar(Math.floor(data.start / UKURAN) + 1).then(function(x) {
                        $('btnFilter').disabled = false;
                        if (x.error) {
                            rows = [];
                            flash(msgBox, false, x.error);
                            callback({ draw: data.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                            return;
                        }
                        rows = x.rows;
                        $('jumlah').textContent = x.total + ' debitur';
                        callback({ draw: data.draw, recordsTotal: x.total, recordsFiltered: x.total, data: x.rows });
                    });
                },
                columns: [
                    { data: null, className: 'wrap', render: function(d, t, x) { return selDebitur(x); } },
                    { data: null, render: function(d, t, x) { return selHari(x); } },
                    { data: null, className: 'dt-body-right', render: function(d, t, x) { return selTunggak(x); } },
                    { data: null, render: function(d, t, x) { return selLencana(x, 'pemberitahuan'); } },
                    { data: null, render: function(d, t, x) { return selLencana(x, 'panggilan'); } },
                    { data: null, render: function(d, t, x, meta) { return selAksi(meta.row); } }
                ]
            });
        }

        // ----- tampilan cadangan (bila DataTables gagal dimuat), pager sendiri -----
        function muatDaftar(h) {
            hal = h || 1;
            $('btnFilter').disabled = true;
            ambilDaftar(hal).then(function(x) {
                $('btnFilter').disabled = false;
                if (x.error) {
                    tbody.innerHTML = '<tr><td colspan="6" class="muted">' + esc(x.error) + '</td></tr>';
                    $('jumlah').textContent = '';
                    return;
                }
                rows = x.rows;
                totalHal = x.totalHal;
                $('jumlah').textContent = x.total + ' debitur';
                $('pgInfo').textContent = 'Halaman ' + hal + ' dari ' + totalHal;
                $('pgPrev').disabled = hal <= 1;
                $('pgNext').disabled = hal >= totalHal;
                $('pg').style.display = totalHal > 1 ? 'flex' : 'none';
                tbody.innerHTML = rows.length ? rows.map(function(r, i) {
                    return '<tr><td class="wrap">' + selDebitur(r) + '</td><td>' + selHari(r) + '</td><td style="text-align:right">' + selTunggak(r) + '</td>' +
                        '<td>' + selLencana(r, 'pemberitahuan') + '</td><td>' + selLencana(r, 'panggilan') + '</td><td>' + selAksi(i) + '</td></tr>';
                }).join('') : '<tr><td colspan="6" class="muted">Tidak ada debitur yang memenuhi syarat.</td></tr>';
            });
        }

        function muatUlang() { if (dt) dt.ajax.reload(null, false); else muatDaftar(hal); }

        $('fFilter').addEventListener('submit', function(e) {
            e.preventDefault();
            var n = $('fNama').value.trim();
            if (n !== '' && n.length < 2) { flash(msgBox, false, 'Nama minimal 2 karakter.'); return; }
            msgBox.innerHTML = '';
            kata = n;
            minHari = Math.max(0, parseInt($('fMin').value, 10) || 0);
            if (dt) dt.ajax.reload(); else muatDaftar(1);   // kembali ke halaman pertama
        });
        $('pgPrev').addEventListener('click', function() { if (hal > 1) muatDaftar(hal - 1); });
        $('pgNext').addEventListener('click', function() { if (hal < totalHal) muatDaftar(hal + 1); });

        $('tbl').addEventListener('click', function(e) {
            var b = e.target.closest('[data-pb]');
            if (b) { bukaForm(rows[+b.getAttribute('data-pb')], 'pemberitahuan'); return; }
            b = e.target.closest('[data-pg]');
            if (b) { bukaForm(rows[+b.getAttribute('data-pg')], 'panggilan'); return; }
            var c = e.target.closest('.sp-badge[data-id]');
            if (c) bukaAksi(+c.getAttribute('data-id'));
        });

        // ---------- form terbit ----------
        var dlgForm = $('dlgForm');

        $('pejabat').innerHTML = '<option value="">— pilih pejabat —</option>' + CFG.pejabat.map(function(p, i) {
            return '<option value="' + i + '">' + esc(p.nama + ' — ' + p.jabatan) + '</option>';
        }).join('');

        function num(v) { return parseFloat(String(v).replace(',', '.')) || 0; }

        // total tunggakan terisi otomatis (pokok + bunga + denda + lainnya) sampai pengguna mengetik angka sendiri
        function totalOtomatis() {
            if (totalManual || !cur) return;
            var d = cur.debitur;
            f.total.value = String(Math.round(((+d.pokok || 0) + (+d.bunga || 0) + (+d.denda || 0) + num(f.lain.value)) * 100) / 100);
            $('hintTotal').textContent = 'Terisi dari nominatif; ketik angka lain bila perlu.';
        }
        f.lain.addEventListener('input', totalOtomatis);
        f.total.addEventListener('input', function() {
            totalManual = f.total.value.trim() !== '';
            $('hintTotal').textContent = totalManual ? 'Memakai angka yang kamu ketik (bukan dari nominatif). Kosongkan untuk kembali otomatis.' : 'Terisi dari nominatif; ketik angka lain bila perlu.';
            if (!totalManual) totalOtomatis();
        });

        function tampilkanBagian(jenis, adaRujukan) {
            Array.prototype.forEach.call(fSp.querySelectorAll('[data-untuk]'), function(el) {
                // isian rujukan manual hanya tampil untuk panggilan yang belum punya pemberitahuan di sistem
                el.hidden = el.getAttribute('data-untuk') !== jenis || (el.getAttribute('data-ref') === 'manual' && adaRujukan);
            });
        }

        function bukaForm(x, jenis) {
            if (!x) return;
            $('dlgMsg').innerHTML = '';
            aturModeForm(false);
            ambil('api/api_surat_lain.php?jenis=siapkan&tipe=' + jenis + '&rekening=' + encodeURIComponent(x.rekening)).then(function(r) {
                if (!r.ok) { flash(msgBox, false, (r.d && r.d.error) || 'Data surat belum bisa dimuat.'); return; }
                cur = r.d;
                var d = cur.debitur, u = cur.urutan;
                $('dlgJudul').textContent = 'Terbitkan ' + NAMA[jenis] + ' ke-' + u;
                $('dNama').textContent = d.nama;
                $('dMeta').textContent = d.rekening + (d.alamat ? ' · ' + d.alamat : '');
                var total = (+d.pokok || 0) + (+d.bunga || 0) + (+d.denda || 0);
                $('dSum').innerHTML = [['Hari tunggak', d.hari + ' hari (' + d.xnunggak + 'x)'], ['Pokok', rp(d.pokok)], ['Bunga', rp(d.bunga)], ['Denda', rp(d.denda)],
                    ['Total (tanpa lainnya)', rp(total)], ['Posisi data', tgl(d.tgl_posisi)]].map(function(s) {
                    return '<div class="stat"><span>' + esc(s[0]) + '</span><b>' + esc(s[1]) + '</b></div>';
                }).join('');

                var w = $('spWarn'), sb = cur.sebelumnya;
                w.hidden = !cur.menunggu_batas;
                if (cur.menunggu_batas && sb) w.textContent = 'Batas waktu Pemberitahuan-' + sb.urutan + ' (' + tgl(sb.tgl_batas) + ') belum lewat. Pastikan memang perlu diterbitkan sekarang.';

                fSp.reset();
                batasManual = false;
                tampilkanBagian(jenis, !!sb);
                f.nomor_surat.value = '';
                f.tgl_surat.value = HARI_INI;
                f.kota.value = cur['default'].kota || CFG.kota;
                f.bank.value = cur['default'].bank || CFG.bank;
                $('pejabat').value = '';
                if (jenis === 'pemberitahuan') {
                    f.pk_nomor.value = cur['default'].pk_nomor || '';
                    f.tung_dari.value = cur['default'].tung_dari || '';
                    f.tung_sampai.value = cur['default'].tung_sampai || '';
                    f.lain.value = '0';
                    totalManual = false;
                    totalOtomatis();
                    // pemberitahuan pertama boleh tanpa batas; berikutnya wajib
                    f.batas.value = u >= 2 ? tambahHari(HARI_INI, CFG.batas_hari) : '';
                    $('hintBatas').textContent = u >= 2 ? 'Wajib diisi mulai pemberitahuan ke-2.' : 'Boleh kosong untuk pemberitahuan pertama.';
                    $('dCatatan').textContent = 'Periode tunggakan terisi perkiraan dari hari tunggak; periksa dan ubah bila perlu. Jumlah tunggakan diambil dari nominatif terbaru. Surat yang sudah terbit tetap bisa dikoreksi lewat lencana suratnya di daftar.';
                } else {
                    f.tgl_hadir.value = '';
                    f.jam_hadir.value = '09:00';
                    f.tempat.value = CFG.tempat;
                    f.pic.value = '';
                    f.kontak.value = CFG.kontak;
                    f.ref_nomor.value = '';
                    f.ref_tgl.value = '';
                    $('dCatatan').textContent = (sb
                        ? 'Surat merujuk Pemberitahuan-' + sb.urutan + ' nomor ' + sb.nomor + ' tanggal ' + tgl(sb.tgl_surat) + ' (otomatis). '
                        : 'Belum ada pemberitahuan tercatat di sistem untuk debitur ini; isi nomor dan tanggal surat pemberitahuan yang pernah dikirim. ')
                        + 'Surat yang sudah terbit tetap bisa dikoreksi lewat lencana suratnya di daftar.';
                }
                if (typeof dlgForm.showModal === 'function') dlgForm.showModal(); else dlgForm.setAttribute('open', '');
                f.nomor_surat.focus();
            }).catch(function() { flash(msgBox, false, 'Permintaan gagal. Periksa koneksi.'); });
        }

        $('dlgTutup').addEventListener('click', function() { dlgForm.close(); });

        function gagal(t, el) { flash($('dlgMsg'), false, t); if (el) el.focus(); return null; }

        function susunData(mode) {
            var jenis = cur.jenis, nomor = f.nomor_surat.value.trim();
            if (mode === 'koreksi' && !f.alasan.value.trim()) return gagal('Alasan koreksi wajib diisi.', f.alasan);
            if (mode !== 'preview' && !/^\d{1,5}\/\S+$/.test(nomor)) return gagal('Nomor surat wajib diisi, diawali nomor urut (contoh 010/ADM/DAK/XII/2026).', f.nomor_surat);
            if (!f.tgl_surat.value) return gagal('Tanggal surat wajib diisi.', f.tgl_surat);

            if (jenis === 'pemberitahuan') {
                if (mode !== 'preview' && !f.pk_nomor.value.trim()) return gagal('Nomor Perjanjian Kredit wajib diisi.', f.pk_nomor);
                if (!f.tung_dari.value || !f.tung_sampai.value) return gagal('Periode tunggakan (dari dan sampai tanggal) wajib diisi.', f.tung_dari);
                if (f.tung_sampai.value < f.tung_dari.value) return gagal('Tanggal akhir tunggakan tidak boleh sebelum tanggal awal.', f.tung_sampai);
                if (f.total.value.trim() !== '' && !/^\d{1,15}([.,]\d{1,2})?$/.test(f.total.value.trim())) return gagal('Total tunggakan harus berupa angka (tanpa titik pemisah ribuan).', f.total);
                if (f.batas.value && f.batas.value < f.tgl_surat.value) return gagal('Batas waktu tidak boleh sebelum tanggal surat.', f.batas);
                if (cur.urutan >= 2 && !f.batas.value) return gagal('Batas waktu wajib diisi mulai pemberitahuan ke-2.', f.batas);
            } else {
                if (!f.tgl_hadir.value) return gagal('Tanggal menghadap wajib diisi.', f.tgl_hadir);
                if (f.tgl_hadir.value < f.tgl_surat.value) return gagal('Tanggal menghadap tidak boleh sebelum tanggal surat.', f.tgl_hadir);
                if (akhirPekan(f.tgl_hadir.value)) return gagal('Tanggal menghadap harus hari kerja (Senin sampai Jumat).', f.tgl_hadir);
                if (!f.jam_hadir.value) return gagal('Jam menghadap wajib diisi.', f.jam_hadir);
                if (!f.tempat.value.trim()) return gagal('Tempat wajib diisi.', f.tempat);
                if (!f.pic.value.trim()) return gagal('Nama yang ditemui wajib diisi.', f.pic);
                if (!cur.sebelumnya && mode !== 'preview') {
                    if (!f.ref_nomor.value.trim()) return gagal('Nomor surat pemberitahuan sebelumnya wajib diisi.', f.ref_nomor);
                    if (!f.ref_tgl.value) return gagal('Tanggal surat pemberitahuan sebelumnya wajib diisi.', f.ref_tgl);
                    if (f.ref_tgl.value > f.tgl_surat.value) return gagal('Tanggal pemberitahuan sebelumnya tidak boleh setelah tanggal surat panggilan.', f.ref_tgl);
                }
            }
            if (!f.kota.value.trim() || !f.bank.value.trim()) return gagal('Kota dan nama bank wajib diisi.');
            var pj = CFG.pejabat[$('pejabat').value];
            if (!pj) return gagal('Pilih pejabat penandatangan.', $('pejabat'));

            var fd = new FormData(fSp);
            fd.set('_csrf', CSRF);
            fd.set('mode', mode);
            fd.set('rekening', cur.debitur.rekening);
            fd.set('tipe', jenis);
            fd.set('pejabat', pj.nama);
            fd.set('jabatan', pj.jabatan);
            return fd;
        }

        // ---------- kirim ke sl_pdf.php, tampilkan PDF ----------
        function mintaPdf(fd, tombol, judul) {
            if (sending) return Promise.resolve(false);
            sending = true;
            if (tombol) tombol.disabled = true;
            return fetch('sl_pdf.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                var jenis = r.headers.get('Content-Type') || '';
                if (r.ok && jenis.indexOf('application/pdf') === 0) {
                    var nama = (/filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') || '') || [])[1] || 'surat.pdf';
                    return r.blob().then(function(b) { tampilPdf(b, nama, judul); return true; });
                }
                return r.json().catch(function() { return {}; }).then(function(d) {
                    var t = d.error || (r.status === 419 ? 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.' : 'Permintaan gagal.');
                    flash(dlgForm.open ? $('dlgMsg') : msgBox, false, t);
                    return false;
                });
            }).catch(function() {
                flash(dlgForm.open ? $('dlgMsg') : msgBox, false, 'Permintaan gagal. Periksa koneksi; bila sedang menerbitkan, cek status surat di daftar sebelum mengulang.');
                return false;
            }).then(function(ok) {
                sending = false;
                if (tombol) tombol.disabled = false;
                return ok;
            });
        }

        function tampilPdf(blob, nama, judul) {
            if (pdfUrl) URL.revokeObjectURL(pdfUrl);
            pdfUrl = URL.createObjectURL(blob);
            $('pdfJudul').textContent = judul;
            $('pdfFrame').src = pdfUrl;
            $('pdfBuka').href = pdfUrl;
            $('pdfUnduh').href = pdfUrl;
            $('pdfUnduh').setAttribute('download', nama);
            var d = $('dlgPdf');
            if (!d.open) { if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', ''); }
        }

        $('pdfTutup').addEventListener('click', function() { $('dlgPdf').close(); $('pdfFrame').removeAttribute('src'); });

        $('btnPreview').addEventListener('click', function() {
            var fd = susunData('preview');
            if (!fd) return;
            if (koreksiId) fd.set('id', koreksiId);   // preview koreksi memakai surat yang sedang dikoreksi
            $('dlgMsg').innerHTML = '';
            mintaPdf(fd, this, 'Preview ' + NAMA[cur.jenis] + '-' + cur.urutan);
        });

        $('btnTerbit').addEventListener('click', function() {
            var mode = koreksiId ? 'koreksi' : 'terbit';
            var fd = susunData(mode);
            if (!fd) return;
            if (koreksiId) fd.set('id', koreksiId);
            var label = NAMA[cur.jenis] + '-' + cur.urutan;
            var tanya = koreksiId
                ? 'Simpan koreksi ' + label + ' (' + cur.debitur.nama + ') dengan nomor ' + f.nomor_surat.value.trim() + '?\nPerubahan dicatat beserta alasannya.'
                : 'Terbitkan ' + label + ' untuk ' + cur.debitur.nama + ' dengan nomor ' + f.nomor_surat.value.trim() + '?\nSetelah terbit, perubahan hanya lewat Koreksi.';
            if (!confirm(tanya)) return;
            $('dlgMsg').innerHTML = '';
            mintaPdf(fd, this, label + ' · ' + f.nomor_surat.value.trim()).then(function(ok) {
                if (!ok) return;
                dlgForm.close();
                flash(msgBox, true, label + ' ' + cur.debitur.nama + (koreksiId ? ' berhasil dikoreksi.' : ' berhasil diterbitkan.'));
                muatUlang();
            });
        });

        // ---------- surat yang sudah terbit: cetak ulang, koreksi, batalkan ----------
        var dlgAksi = $('dlgAksi');

        function cariSurat(id) {
            for (var rek in status) {
                for (var i = 0; i < status[rek].length; i++) if (status[rek][i].id === id) return status[rek][i];
            }
            return null;
        }

        function bukaAksi(id) {
            var s = cariSurat(id);
            if (!s) { cetakUlang(id); return; }
            aksiSurat = s;
            $('aksiMsg').innerHTML = '';
            $('boxBatal').hidden = true;
            $('aksiAlasan').value = '';
            $('aksiJudul').textContent = NAMA[s.jenis] + '-' + s.urutan;
            $('aksiInfo').innerHTML = '<div style="font-weight:600">' + esc(s.nomor) + '</div>' +
                '<div class="muted">Tanggal surat ' + esc(tgl(s.tanggal)) + (s.batas ? ' · ' + (s.jenis === 'panggilan' ? 'menghadap ' : 'batas ') + esc(tgl(s.batas)) : '') + ' · dicetak ' + esc(s.cetak) + 'x</div>';
            $('btnAksiKoreksi').hidden = !BISA_KOREKSI;
            $('btnAksiBatal').hidden = !BISA_KOREKSI;
            if (typeof dlgAksi.showModal === 'function') dlgAksi.showModal(); else dlgAksi.setAttribute('open', '');
        }

        $('aksiTutup').addEventListener('click', function() { dlgAksi.close(); });
        $('btnAksiCetak').addEventListener('click', function() { dlgAksi.close(); cetakUlang(aksiSurat.id); });
        $('btnAksiKoreksi').addEventListener('click', function() { dlgAksi.close(); bukaKoreksi(aksiSurat.id); });
        $('btnAksiBatal').addEventListener('click', function() { $('boxBatal').hidden = false; $('aksiAlasan').focus(); });

        $('btnBatalYa').addEventListener('click', function() {
            var alasan = $('aksiAlasan').value.trim(), tombol = this;
            if (!alasan) { flash($('aksiMsg'), false, 'Alasan pembatalan wajib diisi.'); $('aksiAlasan').focus(); return; }
            if (!confirm('Batalkan ' + NAMA[aksiSurat.jenis] + '-' + aksiSurat.urutan + ' nomor ' + aksiSurat.nomor + '?\nSurat dihapus dari daftar; isinya tetap tersimpan di catatan perubahan.')) return;
            var fd = new FormData();
            fd.set('_csrf', CSRF); fd.set('mode', 'batal'); fd.set('id', aksiSurat.id); fd.set('alasan', alasan);
            tombol.disabled = true;
            fetch('sl_pdf.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, d: d }; });
            }).then(function(x) {
                tombol.disabled = false;
                if (!x.ok) { flash($('aksiMsg'), false, x.d.error || 'Pembatalan gagal.'); return; }
                dlgAksi.close();
                flash(msgBox, true, x.d.message || 'Surat dibatalkan.');
                muatUlang();
            }).catch(function() { tombol.disabled = false; flash($('aksiMsg'), false, 'Permintaan gagal. Periksa koneksi lalu cek daftar sebelum mengulang.'); });
        });

        // tampilan form: surat baru atau koreksi
        function aturModeForm(koreksi) {
            if (!koreksi) koreksiId = 0;
            $('boxAlasan').hidden = !koreksi;
            $('btnTerbit').textContent = koreksi ? 'Simpan koreksi & cetak' : 'Terbitkan & cetak';
        }

        function bukaKoreksi(id) {
            $('dlgMsg').innerHTML = '';
            ambil('api/api_surat_lain.php?jenis=surat&id=' + id).then(function(r) {
                if (!r.ok) { flash(msgBox, false, (r.d && r.d.error) || 'Surat belum bisa dimuat.'); return; }
                var s = r.d.surat;
                // rujukan panggilan selalu diisi dari form saat koreksi (sebelumnya = null)
                cur = { jenis: s.jenis, urutan: s.urutan, sebelumnya: null,
                        debitur: { rekening: s.rekening, nama: s.nama, alamat: s.alamat, pokok: s.pokok, bunga: s.bunga, denda: s.denda, hari: s.hari_tung, xnunggak: s.xnunggak, tgl_posisi: s.tgl_posisi } };
                var d = cur.debitur;
                fSp.reset();
                aturModeForm(true);
                koreksiId = id;
                tampilkanBagian(s.jenis, false);
                $('spWarn').hidden = true;
                $('dlgJudul').textContent = 'Koreksi ' + NAMA[s.jenis] + '-' + s.urutan;
                $('dNama').textContent = d.nama;
                $('dMeta').textContent = d.rekening + (d.alamat ? ' · ' + d.alamat : '');
                $('dSum').innerHTML = [['Hari tunggak', d.hari + ' hari (' + d.xnunggak + 'x)'], ['Pokok', rp(d.pokok)], ['Bunga', rp(d.bunga)], ['Denda', rp(d.denda)], ['Posisi data', tgl(d.tgl_posisi)]].map(function(x) {
                    return '<div class="stat"><span>' + esc(x[0]) + '</span><b>' + esc(x[1]) + '</b></div>';
                }).join('');

                f.nomor_surat.value = s.nomor;
                f.tgl_surat.value = s.tgl_surat;
                f.kota.value = s.kota;
                f.bank.value = s.bank;
                var idx = -1;
                CFG.pejabat.forEach(function(p, i) { if (p.nama === s.pejabat && p.jabatan === s.jabatan) idx = i; });
                if (idx < 0) {   // pejabat lama tidak ada di daftar sekarang: tambahkan agar tetap terpilih
                    CFG.pejabat.push({ nama: s.pejabat, jabatan: s.jabatan });
                    idx = CFG.pejabat.length - 1;
                    $('pejabat').insertAdjacentHTML('beforeend', '<option value="' + idx + '">' + esc(s.pejabat + ' — ' + s.jabatan) + '</option>');
                }
                $('pejabat').value = String(idx);

                if (s.jenis === 'pemberitahuan') {
                    f.pk_nomor.value = s.no_pk;
                    f.batas.value = s.tgl_batas || '';
                    f.tung_dari.value = s.tung_dari;
                    f.tung_sampai.value = s.tung_sampai;
                    f.lain.value = String(+s.lain || 0);
                    var hitung = (+s.pokok || 0) + (+s.bunga || 0) + (+s.denda || 0) + (+s.lain || 0);
                    totalManual = Math.abs((+s.total || 0) - hitung) > 0.004;
                    f.total.value = String(+s.total || 0);
                    $('hintTotal').textContent = totalManual ? 'Memakai angka yang kamu ketik (bukan dari nominatif). Kosongkan untuk kembali otomatis.' : 'Terisi dari nominatif; ketik angka lain bila perlu.';
                    $('hintBatas').textContent = s.urutan >= 2 ? 'Wajib diisi mulai pemberitahuan ke-2.' : 'Boleh kosong untuk pemberitahuan pertama.';
                } else {
                    f.tgl_hadir.value = s.tgl_hadir;
                    f.jam_hadir.value = s.jam_hadir;
                    f.tempat.value = s.tempat;
                    f.pic.value = s.pic;
                    f.kontak.value = s.kontak;
                    f.ref_nomor.value = s.ref_nomor;
                    f.ref_tgl.value = s.ref_tgl;
                }
                f.alasan.value = '';
                $('dCatatan').textContent = 'Koreksi mengubah isi surat yang sudah terbit. Siapa, kapan, alasan, dan isi sebelum/sesudahnya dicatat. Nama, alamat, dan nominal pokok/bunga/denda dari saat terbit tidak berubah.';
                if (typeof dlgForm.showModal === 'function') dlgForm.showModal(); else dlgForm.setAttribute('open', '');
                f.alasan.focus();
            }).catch(function() { flash(msgBox, false, 'Permintaan gagal. Periksa koneksi.'); });
        }

        function cetakUlang(id) {
            var fd = new FormData();
            fd.set('_csrf', CSRF);
            fd.set('mode', 'cetak');
            fd.set('id', id);
            mintaPdf(fd, null, 'Cetak ulang surat').then(function(ok) { if (ok) muatUlang(); });
        }

        siapDataTables().then(initDT).catch(function() { muatDaftar(1); });
    })();
</script>
<?php page_foot();