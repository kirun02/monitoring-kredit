<?php
// Surat peringatan (SP-1/2/3). Tidak menyentuh database: data lewat api/api_surat_peringatan.php, PDF (mPDF) lewat sp_pdf.php.
require __DIR__ . '/lib.php';

$SP = require __DIR__ . '/sp_config.php';
$u  = auth_user() ?? [];
$bisaKoreksi = ($u['staff'] ?? '') !== 'ao';   // akun AO hanya menerbitkan dan mencetak ulang; koreksi dan pembatalan untuk non-AO

page_head('Surat peringatan', 'surat_peringatan');
?>
<link rel="stylesheet" href="assets/surat_peringatan.css">
<style>[hidden]{display:none!important}</style>

<div>
    <h1>Surat peringatan</h1>
    <p class="muted">Debitur menunggak dari data nominatif terbaru. Terbitkan SP-1, SP-2, lalu SP-3 secara berurutan.</p>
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
            <thead><tr><th>Debitur</th><th>Kolek</th><th>Hari</th><th>Tunggakan (Rp)</th><th>Status SP</th><th></th></tr></thead>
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
        <h2 id="dlgJudul">Terbitkan SP</h2>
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
                    <input class="fi" id="nomor_surat" name="nomor_surat" maxlength="60" placeholder="010/ADM/DAK/XI/2026">
                </div>
                <div>
                    <label class="lbl-f" for="tgl_surat">Tanggal surat <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="tgl_surat" name="tgl_surat">
                </div>
                <div>
                    <label class="lbl-f" for="batas">Batas waktu penyelesaian <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="batas" name="batas">
                </div>
                <div>
                    <label class="lbl-f" for="pk_nomor">Nomor Perjanjian Kredit <span class="wajib">*</span></label>
                    <input class="fi" id="pk_nomor" name="pk_nomor" maxlength="60" placeholder="015/DAK/PK/XI/2025">
                </div>
                <div>
                    <label class="lbl-f" for="pk_tgl">Tanggal Perjanjian Kredit <span class="wajib">*</span></label>
                    <input class="fi" type="date" id="pk_tgl" name="pk_tgl">
                </div>
                <div id="boxHari" hidden>
                    <label class="lbl-f" for="hari_bayar">Tanggal bayar tiap bulan <span class="wajib">*</span></label>
                    <input class="fi" type="number" id="hari_bayar" name="hari_bayar" min="1" max="31" placeholder="1-31">
                </div>
                <div>
                    <label class="lbl-f" for="pokok">Tunggakan pokok (Rp)</label>
                    <input class="fi" id="pokok" name="pokok" inputmode="decimal" value="0">
                </div>
                <div>
                    <label class="lbl-f" for="bunga">Tunggakan bunga (Rp)</label>
                    <input class="fi" id="bunga" name="bunga" inputmode="decimal" value="0">
                </div>
                <div>
                    <label class="lbl-f" for="denda">Tunggakan denda (Rp)</label>
                    <input class="fi" id="denda" name="denda" inputmode="decimal" value="0">
                </div>
                <div>
                    <label class="lbl-f" for="lain">Kewajiban lainnya (Rp)</label>
                    <input class="fi" id="lain" name="lain" inputmode="decimal" value="0">
                </div>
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
            <p class="muted" style="margin-top:10px" id="totalSurat"></p>
            <p class="muted" style="margin-top:10px" id="dCatatan" hidden></p>
            <p class="muted" style="margin-top:10px">Tunggakan pokok, bunga, dan denda terisi dari nominatif terbaru dan boleh dikoreksi di atas (nilai asli dicatat di riwayat bila diubah). Surat yang sudah terbit tetap bisa dikoreksi lewat lencana SP-nya di daftar.</p>
        </form>
    </div>
    <div class="sp-f">
        <button type="button" class="btn" id="btnPreview">Preview PDF</button>
        <button type="button" class="btn primary" id="btnTerbit">Terbitkan &amp; cetak</button>
    </div>
</dialog>

<!-- DIALOG AKSI SP TERBIT -->
<dialog class="sp-dlg" id="dlgAksi" aria-labelledby="aksiJudul">
    <div class="sp-h">
        <h2 id="aksiJudul">SP</h2>
        <button type="button" class="btn" id="aksiTutup" aria-label="Tutup">&times;</button>
    </div>
    <div class="sp-b">
        <div id="aksiMsg" aria-live="polite"></div>
        <div id="aksiInfo"></div>
        <div id="boxBatal" hidden style="margin-top:12px">
            <label class="lbl-f" for="aksiAlasan">Alasan pembatalan <span class="wajib">*</span></label>
            <input class="fi" id="aksiAlasan" maxlength="200" placeholder="Contoh: salah debitur">
            <p class="muted">Hanya SP terakhir yang bisa dibatalkan. Surat dihapus dari daftar, nomornya bisa dipakai lagi, dan SP-nya bisa diterbitkan ulang. Isinya tetap tersimpan di catatan perubahan.</p>
            <button type="button" class="btn" id="btnBatalYa">Ya, batalkan SP</button>
        </div>
    </div>
    <div class="sp-f">
        <button type="button" class="btn" id="btnAksiBatal">Batalkan SP</button>
        <button type="button" class="btn" id="btnAksiKoreksi">Koreksi</button>
        <button type="button" class="btn primary" id="btnAksiCetak">Cetak ulang</button>
    </div>
</dialog>

<!-- DIALOG PDF -->
<dialog class="sp-dlg sp-pdf" id="dlgPdf" aria-label="Surat peringatan">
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
        var CFG = <?= json_encode(['bank' => $SP['bank'], 'kota' => $SP['kota'], 'batas_hari' => $SP['batas_hari'], 'pejabat' => $SP['pejabat']], JSON_UNESCAPED_UNICODE) ?>,
            CSRF = <?= json_encode(csrf_token()) ?>,
            BISA_KOREKSI = <?= json_encode($bisaKoreksi) ?>,
            HARI_INI = <?= json_encode(date('Y-m-d')) ?>,
            msgBox = document.getElementById('msg'),
            fSp = document.getElementById('fSp'),
            f = fSp.elements,
            hal = 1, totalHal = 1, kata = '', minHari = 1, rows = [], cur = null, batasManual = false, koreksiId = 0, aksiSurat = null, sending = false, pdfUrl = null;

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

        // ---------- daftar ----------
        var tbody = document.querySelector('#tbl tbody');

        function muatDaftar(h) {
            hal = h || 1;
            $('btnFilter').disabled = true;
            ambil('api/api_surat_peringatan.php?jenis=daftar&page=' + hal + '&nama=' + encodeURIComponent(kata) + '&min_hari=' + minHari).then(function(r) {
                if (!r.ok) {
                    tbody.innerHTML = '<tr><td colspan="6" class="muted">' + esc((r.d && r.d.error) || 'Daftar belum bisa dimuat.') + '</td></tr>';
                    $('jumlah').textContent = '';
                    return;
                }
                rows = r.d.debitur || [];
                totalHal = r.d.total_page || 1;
                $('jumlah').textContent = (r.d.total || 0) + ' debitur';
                $('pgInfo').textContent = 'Halaman ' + hal + ' dari ' + totalHal;
                $('pgPrev').disabled = hal <= 1;
                $('pgNext').disabled = hal >= totalHal;
                $('pg').style.display = totalHal > 1 ? 'flex' : 'none';
                tbody.innerHTML = rows.length ? rows.map(gambarBaris).join('') : '<tr><td colspan="6" class="muted">Tidak ada debitur yang memenuhi syarat.</td></tr>';
            }).catch(function() {
                tbody.innerHTML = '<tr><td colspan="6" class="muted">Daftar belum bisa dimuat. Periksa koneksi.</td></tr>';
            }).then(function() { $('btnFilter').disabled = false; });
        }

        function gambarBaris(x, i) {
            var total = (+x.tungPokok || 0) + (+x.tungBung || 0) + (+x.denda || 0);
            var ada = {};
            (x.riwayat || []).forEach(function(s) { ada[s.sp_ke] = s; });
            var badges = [1, 2, 3].map(function(k) {
                var s = ada[k];
                return s ? '<button type="button" class="sp-badge" data-id="' + s.id + '" title="' + esc(s.nomor + ' · batas ' + tgl(s.batas) + ' · dicetak ' + s.cetak + 'x · klik untuk cetak ulang / koreksi') + '">SP-' + k + ' · ' + esc(tgl(s.tanggal)) + '</button>'
                         : '<span class="sp-badge kosong">SP-' + k + '</span>';
            }).join('');
            var aksi = x.sp_berikut > 0
                ? '<button type="button" class="btn primary" data-buat="' + i + '">Buat SP-' + x.sp_berikut + '</button>'
                : '<span class="muted">Selesai</span>';
            var tunggu = x.menunggu_batas ? '<div class="sp-wait">Batas SP sebelumnya belum lewat</div>' : '';
            return '<tr><td class="wrap"><b>' + esc(x.nama) + '</b><br><span class="muted">' + esc(x.rekening) + (x.alamat ? ' · ' + esc(x.alamat) : '') + '</span></td>' +
                '<td>' + esc(x.kolek) + '</td><td>' + esc(x.hari) + '<br><span class="muted">' + esc(x.xnunggak) + 'x</span></td>' +
                '<td style="text-align:right">' + rp(total) + '</td>' +
                '<td><div class="sp-badges">' + badges + '</div>' + tunggu + '</td><td>' + aksi + '</td></tr>';
        }

        $('fFilter').addEventListener('submit', function(e) {
            e.preventDefault();
            var n = $('fNama').value.trim();
            if (n !== '' && n.length < 2) { flash(msgBox, false, 'Nama minimal 2 karakter.'); return; }
            msgBox.innerHTML = '';
            kata = n;
            minHari = Math.max(0, parseInt($('fMin').value, 10) || 0);
            muatDaftar(1);
        });
        $('pgPrev').addEventListener('click', function() { if (hal > 1) muatDaftar(hal - 1); });
        $('pgNext').addEventListener('click', function() { if (hal < totalHal) muatDaftar(hal + 1); });

        tbody.addEventListener('click', function(e) {
            var b = e.target.closest('[data-buat]');
            if (b) { bukaForm(rows[+b.getAttribute('data-buat')]); return; }
            var c = e.target.closest('.sp-badge[data-id]');
            if (c) bukaAksi(+c.getAttribute('data-id'));
        });

        // ---------- form terbit ----------
        var dlgForm = $('dlgForm');

        $('pejabat').innerHTML = '<option value="">— pilih pejabat —</option>' + CFG.pejabat.map(function(p, i) {
            return '<option value="' + i + '">' + esc(p.nama + ' — ' + p.jabatan) + '</option>';
        }).join('');

        function bukaForm(x) {
            if (!x) return;
            $('dlgMsg').innerHTML = '';
            aturModeForm(false);
            ambil('api/api_surat_peringatan.php?jenis=siapkan&rekening=' + encodeURIComponent(x.rekening)).then(function(r) {
                if (!r.ok) { flash(msgBox, false, (r.d && r.d.error) || 'Data surat belum bisa dimuat.'); return; }
                cur = r.d;
                var d = cur.debitur, sp = cur.sp_ke;
                $('dlgJudul').textContent = 'Terbitkan SP-' + sp;
                $('dNama').textContent = d.nama;
                $('dMeta').textContent = d.rekening + (d.alamat ? ' · ' + d.alamat : '');
                var total = (+d.pokok || 0) + (+d.bunga || 0) + (+d.denda || 0);
                $('dSum').innerHTML = [['Hari tunggak', d.hari + ' hari (' + d.xnunggak + 'x)'], ['Pokok', rp(d.pokok)], ['Bunga', rp(d.bunga)], ['Denda', rp(d.denda)],
                    ['Total (tanpa lainnya)', rp(total)], ['Posisi data', tgl(d.tgl_posisi)]].map(function(s) {
                    return '<div class="stat"><span>' + esc(s[0]) + '</span><b>' + esc(s[1]) + '</b></div>';
                }).join('');

                var w = $('spWarn');
                w.hidden = !cur.menunggu_batas;
                if (cur.menunggu_batas && cur.sebelumnya) w.textContent = 'Batas waktu SP-' + cur.sebelumnya.sp_ke + ' (' + tgl(cur.sebelumnya.tgl_batas) + ') belum lewat. Pastikan memang perlu diterbitkan sekarang.';

                fSp.reset();
                batasManual = false;
                f.nomor_surat.value = '';
                f.tgl_surat.value = HARI_INI;
                f.batas.value = tambahHari(HARI_INI, CFG.batas_hari[sp] || 7);
                f.pk_nomor.value = cur['default'].pk_nomor || '';
                f.pk_tgl.value = cur['default'].pk_tgl || '';
                f.lain.value = '0';
                f.pokok.value = String(+d.pokok || 0);
                f.bunga.value = String(+d.bunga || 0);
                f.denda.value = String(+d.denda || 0);
                hitungTotal();
                f.kota.value = cur['default'].kota || CFG.kota;
                f.bank.value = cur['default'].bank || CFG.bank;
                f.hari_bayar.value = '';
                $('boxHari').hidden = !!d.tgl_pinjam;
                $('pejabat').value = '';
                if (typeof dlgForm.showModal === 'function') dlgForm.showModal(); else dlgForm.setAttribute('open', '');
                f.nomor_surat.focus();
            }).catch(function() { flash(msgBox, false, 'Permintaan gagal. Periksa koneksi.'); });
        }

        function num(v) { return parseFloat(String(v).replace(',', '.')) || 0; }
        // total yang akan tertulis di surat; beri tanda bila ada angka yang berbeda dari nominatif
        function hitungTotal() {
            if (!cur) return;
            var d = cur.debitur;
            var t = num(f.pokok.value) + num(f.bunga.value) + num(f.denda.value) + num(f.lain.value);
            var beda = Math.abs(num(f.pokok.value) - (+d.pokok || 0)) > 0.005 || Math.abs(num(f.bunga.value) - (+d.bunga || 0)) > 0.005 || Math.abs(num(f.denda.value) - (+d.denda || 0)) > 0.005;
            $('totalSurat').textContent = 'Total di surat: Rp ' + rp(t) + (beda ? ' — ada angka yang diubah dari data nominatif' : '');
        }
        ['pokok', 'bunga', 'denda', 'lain'].forEach(function(k) { f[k].addEventListener('input', hitungTotal); });

        f.batas.addEventListener('input', function() { batasManual = true; });
        f.tgl_surat.addEventListener('change', function() {
            if (!batasManual && cur) f.batas.value = tambahHari(f.tgl_surat.value, CFG.batas_hari[cur.sp_ke] || 7);
        });
        $('dlgTutup').addEventListener('click', function() { dlgForm.close(); });

        function susunData(mode) {
            var nomor = f.nomor_surat.value.trim();
            if (mode === 'koreksi' && !f.alasan.value.trim()) { flash($('dlgMsg'), false, 'Alasan koreksi wajib diisi.'); f.alasan.focus(); return null; }
            if (mode !== 'preview' && !/^\d{1,5}\/\S+$/.test(nomor)) { flash($('dlgMsg'), false, 'Nomor surat wajib diisi, diawali nomor urut (contoh 010/ADM/DAK/XI/2026).'); f.nomor_surat.focus(); return null; }
            if (!f.tgl_surat.value) { flash($('dlgMsg'), false, 'Tanggal surat wajib diisi.'); f.tgl_surat.focus(); return null; }
            if (!f.batas.value) { flash($('dlgMsg'), false, 'Batas waktu wajib diisi.'); f.batas.focus(); return null; }
            if (f.batas.value < f.tgl_surat.value) { flash($('dlgMsg'), false, 'Batas waktu tidak boleh sebelum tanggal surat.'); f.batas.focus(); return null; }
            if (mode !== 'preview' && !f.pk_nomor.value.trim()) { flash($('dlgMsg'), false, 'Nomor Perjanjian Kredit wajib diisi.'); f.pk_nomor.focus(); return null; }
            if (!f.pk_tgl.value) { flash($('dlgMsg'), false, 'Tanggal Perjanjian Kredit wajib diisi.'); f.pk_tgl.focus(); return null; }
            if (!$('boxHari').hidden && !f.hari_bayar.value) { flash($('dlgMsg'), false, 'Tanggal bayar tiap bulan wajib diisi.'); f.hari_bayar.focus(); return null; }
            if (!f.kota.value.trim() || !f.bank.value.trim()) { flash($('dlgMsg'), false, 'Kota dan nama bank wajib diisi.'); return null; }
            var angka = [['pokok', 'Tunggakan pokok'], ['bunga', 'Tunggakan bunga'], ['denda', 'Tunggakan denda'], ['lain', 'Kewajiban lainnya']];
            for (var i = 0; i < angka.length; i++) {
                var v = f[angka[i][0]].value.trim();
                if (v !== '' && !/^\d{1,15}([.,]\d{1,2})?$/.test(v)) { flash($('dlgMsg'), false, angka[i][1] + ' harus berupa angka (tanpa titik pemisah ribuan).'); f[angka[i][0]].focus(); return null; }
            }
            var pj = CFG.pejabat[$('pejabat').value];
            if (!pj) { flash($('dlgMsg'), false, 'Pilih pejabat penandatangan.'); $('pejabat').focus(); return null; }

            var fd = new FormData(fSp);
            fd.set('_csrf', CSRF);
            fd.set('mode', mode);
            fd.set('rekening', cur.debitur.rekening);
            fd.set('sp_ke', cur.sp_ke);
            fd.set('pejabat', pj.nama);
            fd.set('jabatan', pj.jabatan);
            return fd;
        }

        // ---------- kirim ke sp_pdf.php, tampilkan PDF ----------
        function mintaPdf(fd, tombol, judul) {
            if (sending) return Promise.resolve(false);
            sending = true;
            if (tombol) tombol.disabled = true;
            return fetch('sp_pdf.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                var jenis = r.headers.get('Content-Type') || '';
                if (r.ok && jenis.indexOf('application/pdf') === 0) {
                    var nama = (/filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') || '') || [])[1] || 'surat-peringatan.pdf';
                    return r.blob().then(function(b) { tampilPdf(b, nama, judul); return true; });
                }
                return r.json().catch(function() { return {}; }).then(function(d) {
                    var t = d.error || (r.status === 419 ? 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.' : 'Permintaan gagal.');
                    flash(dlgForm.open ? $('dlgMsg') : msgBox, false, t);
                    return false;
                });
            }).catch(function() {
                flash(dlgForm.open ? $('dlgMsg') : msgBox, false, 'Permintaan gagal. Periksa koneksi; bila sedang menerbitkan, cek status SP di daftar sebelum mengulang.');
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
            if (koreksiId) fd.set('id', koreksiId);   // preview koreksi memakai surat yang sedang dikoreksi, bukan SP berikutnya
            $('dlgMsg').innerHTML = '';
            mintaPdf(fd, this, 'Preview SP-' + cur.sp_ke);
        });

        $('btnTerbit').addEventListener('click', function() {
            var mode = koreksiId ? 'koreksi' : 'terbit';
            var fd = susunData(mode);
            if (!fd) return;
            if (koreksiId) fd.set('id', koreksiId);
            var tanya = koreksiId
                ? 'Simpan koreksi SP-' + cur.sp_ke + ' (' + cur.debitur.nama + ') dengan nomor ' + f.nomor_surat.value.trim() + '?\nPerubahan dicatat beserta alasannya.'
                : 'Terbitkan SP-' + cur.sp_ke + ' untuk ' + cur.debitur.nama + ' dengan nomor ' + f.nomor_surat.value.trim() + '?\nSetelah terbit, perubahan hanya lewat Koreksi.';
            if (!confirm(tanya)) return;
            $('dlgMsg').innerHTML = '';
            mintaPdf(fd, this, 'SP-' + cur.sp_ke + ' · ' + f.nomor_surat.value.trim()).then(function(ok) {
                if (!ok) return;
                dlgForm.close();
                flash(msgBox, true, 'SP-' + cur.sp_ke + ' ' + cur.debitur.nama + (koreksiId ? ' berhasil dikoreksi.' : ' berhasil diterbitkan.'));
                muatDaftar(hal);
            });
        });

        // ---------- surat yang sudah terbit: cetak ulang, koreksi, batalkan ----------
        var dlgAksi = $('dlgAksi');

        function cariSurat(id) {
            for (var i = 0; i < rows.length; i++) {
                var a = rows[i].riwayat || [];
                for (var j = 0; j < a.length; j++) if (a[j].id === id) return a[j];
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
            $('aksiJudul').textContent = 'SP-' + s.sp_ke;
            $('aksiInfo').innerHTML = '<div style="font-weight:600">' + esc(s.nomor) + '</div>' +
                '<div class="muted">Tanggal surat ' + esc(tgl(s.tanggal)) + ' · batas ' + esc(tgl(s.batas)) + ' · dicetak ' + esc(s.cetak) + 'x</div>';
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
            if (!confirm('Batalkan SP-' + aksiSurat.sp_ke + ' nomor ' + aksiSurat.nomor + '?\nSurat dihapus dari daftar; isinya tetap tersimpan di catatan perubahan.')) return;
            var fd = new FormData();
            fd.set('_csrf', CSRF); fd.set('mode', 'batal'); fd.set('id', aksiSurat.id); fd.set('alasan', alasan);
            tombol.disabled = true;
            fetch('sp_pdf.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, d: d }; });
            }).then(function(x) {
                tombol.disabled = false;
                if (!x.ok) { flash($('aksiMsg'), false, x.d.error || 'Pembatalan gagal.'); return; }
                dlgAksi.close();
                flash(msgBox, true, x.d.message || 'SP dibatalkan.');
                muatDaftar(hal);
            }).catch(function() { tombol.disabled = false; flash($('aksiMsg'), false, 'Permintaan gagal. Periksa koneksi lalu cek daftar sebelum mengulang.'); });
        });

        // tampilan form: SP baru atau koreksi
        function aturModeForm(koreksi) {
            if (!koreksi) koreksiId = 0;
            $('boxAlasan').hidden = !koreksi;
            $('dCatatan').hidden = !koreksi;   // catatan koreksi hanya tampil saat koreksi
            $('btnTerbit').textContent = koreksi ? 'Simpan koreksi & cetak' : 'Terbitkan & cetak';
        }

        function bukaKoreksi(id) {
            $('dlgMsg').innerHTML = '';
            ambil('api/api_surat_peringatan.php?jenis=surat&id=' + id).then(function(r) {
                if (!r.ok) { flash(msgBox, false, (r.d && r.d.error) || 'Surat belum bisa dimuat.'); return; }
                var s = r.d.surat;
                cur = { sp_ke: s.sp_ke, sebelumnya: null, menunggu_batas: false, 'default': {},
                        debitur: { rekening: s.rekening, nama: s.nama, alamat: s.alamat, pokok: s.pokok, bunga: s.bunga, denda: s.denda, hari: s.hari_tung, xnunggak: s.xnunggak, tgl_posisi: s.tgl_posisi, tgl_pinjam: '' } };
                var d = cur.debitur;
                fSp.reset();
                aturModeForm(true);
                koreksiId = id;
                batasManual = true;   // batas waktu tidak ikut berubah otomatis saat tanggal surat diganti
                $('spWarn').hidden = true;
                $('dlgJudul').textContent = 'Koreksi SP-' + s.sp_ke;
                $('dNama').textContent = d.nama;
                $('dMeta').textContent = d.rekening + (d.alamat ? ' · ' + d.alamat : '');
                $('dSum').innerHTML = [['Hari tunggak', d.hari + ' hari (' + d.xnunggak + 'x)'], ['Posisi data', tgl(d.tgl_posisi)]].map(function(x) {
                    return '<div class="stat"><span>' + esc(x[0]) + '</span><b>' + esc(x[1]) + '</b></div>';
                }).join('');

                f.nomor_surat.value = s.nomor;
                f.tgl_surat.value = s.tgl_surat;
                f.batas.value = s.tgl_batas;
                f.pk_nomor.value = s.no_pk;
                f.pk_tgl.value = s.tgl_pk;
                f.hari_bayar.value = String(s.hari_bayar || '');
                $('boxHari').hidden = false;   // saat koreksi tanggal bayar tiap bulan selalu bisa diubah
                f.pokok.value = String(+s.pokok || 0);
                f.bunga.value = String(+s.bunga || 0);
                f.denda.value = String(+s.denda || 0);
                f.lain.value = String(+s.lain || 0);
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
                f.alasan.value = '';
                hitungTotal();
                $('dCatatan').textContent = 'Koreksi mengubah isi SP yang sudah terbit. Siapa, kapan, alasan, dan isi sebelum/sesudahnya dicatat. Nama, alamat, dan posisi data dari saat terbit tidak berubah. ' +
                    (s.sp_ke < 3 ? 'Nomor, tanggal, dan batas waktu SP ini juga tampil di SP berikutnya, sehingga cetak ulang SP berikutnya ikut berubah.' : '');
                if (typeof dlgForm.showModal === 'function') dlgForm.showModal(); else dlgForm.setAttribute('open', '');
                f.alasan.focus();
            }).catch(function() { flash(msgBox, false, 'Permintaan gagal. Periksa koneksi.'); });
        }

        function cetakUlang(id) {
            var fd = new FormData();
            fd.set('_csrf', CSRF);
            fd.set('mode', 'cetak');
            fd.set('id', id);
            mintaPdf(fd, null, 'Cetak ulang surat').then(function(ok) { if (ok) muatDaftar(hal); });
        }

        muatDaftar(1);
    })();
</script>
<?php page_foot();