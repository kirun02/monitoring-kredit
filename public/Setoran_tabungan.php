<?php
// Input setoran tabungan jemput bola (AO menerima setoran tunai dari nasabah di lapangan). Menu: web_pickup.
// Tidak menyentuh database: cari nasabah, simpan (+ foto bukti), dan daftar hari ini lewat api/api_setoran_tabungan.php (proxy ke API Setoran_tabungan).
require __DIR__ . '/lib.php';

$u    = auth_user() ?? [];
$nama = (string)($u['nama'] ?? ($u['username'] ?? ''));

page_head('Setoran tabungan', 'pickup');
?>
<link rel="stylesheet" href="assets/kunjungan.css">   <!-- gaya dialog (.dlg*) sama dengan Input kunjungan -->
<style>
    .st h2 { font-size: 16px; margin: 0 0 10px; }
    .st input[type=text], .st input[type=search], .st textarea { width: 100%; box-sizing: border-box; padding: 12px; font: inherit; border: 1px solid #B8C6C2; border-radius: 10px; }
    .st .jml { font-size: 24px; font-weight: 700; text-align: right; }
    .st [hidden] { display: none !important; }   /* .prev dan .nas punya display sendiri, jadi atribut hidden tidak cukup */
    .cari-row { display: flex; gap: 10px; align-items: stretch; margin-top: 4px; }
    .cari-row input { flex: 1 1 auto; min-width: 0; }
    .cari-row .btn { flex: 0 0 auto; }
    .nas { margin-top: 12px; padding: 12px; border-radius: 10px; background: #EAF4F1; border: 1px solid #BFDCD3; }
    .nas b { font-size: 16px; } .nas .m { font-size: 13px; color: #44514d; margin-top: 2px; }
    .fz { display: block; text-align: center; padding: 20px; border: 2px dashed #B8C6C2; border-radius: 12px; cursor: pointer; background: #F7FAF9; }
    .fz.ok { border-style: solid; border-color: #1F6F5C; }
    .prev { margin-top: 10px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
    .prev img { max-width: 180px; max-height: 140px; border-radius: 8px; border: 1px solid #D5DEDB; }
    .st .aksi { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 4px; }
    .st .sec { margin-bottom: 22px; padding-bottom: 20px; border-bottom: 1px solid #E3EAE7; }
    .st .sec:last-of-type { border-bottom: 0; margin-bottom: 8px; padding-bottom: 0; }
    .hari { margin-top: 22px; padding-top: 20px; border-top: 1px solid #E3EAE7; }
    .hari h2 { font-size: 16px; margin: 0; }
    .tot { display: flex; flex-wrap: wrap; gap: 18px; margin-bottom: 8px; }
    .tot b { font-size: 18px; }
    td.num, th.num { text-align: right; }
    .thumb { width: 52px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid #D5DEDB; display: block; }
</style>

<div>
    <h1>Setoran tabungan</h1>
</div>

<div id="msg" aria-live="polite"></div>

<form id="fS" class="st" autocomplete="off" novalidate>
    <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="jenis" value="insert">
    <input type="hidden" name="kunci" id="kunci">
    <input type="hidden" name="rek" id="rek">
    <input type="hidden" name="jumlah" id="jumlahRaw">
    <input type="hidden" name="lokasi_akurasi" id="lokAkurasi">
    <input type="hidden" name="lokasi_umur" id="lokUmur">

    <section class="sec">
        <h2>1. Nasabah</h2>
        <label for="rekView">No. rekening <span class="wajib" style="color:#b3261e">*</span></label>
        <div class="cari-row">
            <input type="text" id="rekView" readonly placeholder="Pilih nasabah…" autocomplete="off">
            <button type="button" class="btn primary" id="btnCari">Cari nasabah</button>
        </div>
        <div class="nas" id="nas" hidden>
            <b id="nNama"></b>
            <div class="m" id="nMeta"></div>
        </div>
    </section>

    <section class="sec">
        <h2>2. Setoran</h2>
        <label class="f">Jumlah setoran (Rp)
            <input type="text" class="jml" id="jumlah" inputmode="numeric" placeholder="0" maxlength="16">
        </label>
        <div class="muted" id="jumlahInfo" style="margin:4px 0 12px">Isi angka saja, tanpa titik atau koma.</div>
        <label class="f">Keterangan (opsional)
            <input type="text" name="keterangan" id="ket" maxlength="300" placeholder="mis. setoran rutin mingguan">
        </label>
    </section>

    <section class="sec">
        <h2>3. Bukti</h2>
        <label class="f">Lokasi GPS <span class="wajib" style="color:#b3261e">*</span></label>
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <button type="button" class="btn" id="btnGps">Ambil Lokasi</button>
            <textarea id="lokasi" name="lokasi" rows="2" readonly placeholder="Koordinat akan muncul di sini" style="flex:1 1 220px"></textarea>
        </div>
        <div class="muted" id="gpsInfo" style="margin:4px 0 14px">Wajib. Perlu izin lokasi di peramban.</div>

        <label class="f">Foto bukti setoran <span class="wajib" style="color:#b3261e">*</span></label>
        <label class="fz" id="fz" for="foto">
            <b id="fzT">Ambil Foto Bukti</b>
            <div class="muted" id="fzS">Ketuk untuk membuka kamera (di komputer: pilih file). Foto nasabah bersama buku atau slip setoran.</div>
        </label>
        <input type="file" id="foto" accept="image/*" capture="environment" hidden>
        <div class="prev" id="prev" hidden>
            <img id="prevImg" alt="Pratinjau foto bukti setoran">
            <button type="button" class="btn" id="fotoHapus">Hapus foto</button>
        </div>
    </section>

    <div class="aksi">
        <button type="submit" class="btn primary" id="simpan">Simpan setoran</button>
        <button type="button" class="btn" id="kosong">Kosongkan</button>
    </div>
</form>

<div class="hari">
    <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:baseline;margin-bottom:8px">
        <h2>Setoran hari ini</h2>
        <button type="button" class="btn" id="muatUlang">Muat ulang</button>
    </div>
    <div class="tot"><div>Jumlah transaksi <b id="tN">0</b></div><div>Total diterima <b id="tRp">Rp 0</b></div></div>
    <div class="muted" style="margin-bottom:8px">Uang yang kamu terima harus disetorkan ke kantor. Status berubah menjadi "Disetor" setelah diverifikasi teller.</div>
    <div class="scroll">
        <table class="tl" style="width:100%">
            <thead><tr><th>Jam</th><th>Nasabah</th><th class="num">Jumlah</th><th>No. bukti</th><th>Status</th><th>Foto</th></tr></thead>
            <tbody id="tbH"><tr><td colspan="6" class="muted">Memuat…</td></tr></tbody>
        </table>
    </div>
</div>

<!-- DIALOG CARI NASABAH -->
<dialog class="dlg" id="dlg" aria-labelledby="dlgJudul">
    <div class="dlg-h">
        <h2 id="dlgJudul">Cari nasabah</h2>
        <button type="button" class="btn" id="dlgTutup" aria-label="Tutup">&times;</button>
    </div>
    <form class="dlg-s" id="dlgForm" role="search" style="display:flex;gap:8px">
        <input class="fi" id="dlgCari" type="search" maxlength="40" enterkeyhint="search" placeholder="Ketik nama nasabah atau no. rekening" autocomplete="off" autocapitalize="characters" spellcheck="false" style="flex:1;min-width:0">
        <button type="submit" class="btn primary" id="dlgGo">Cari</button>
    </form>
    <div class="dlg-info" id="dlgInfo"></div>
    <ul class="dlg-list" id="dlgList"></ul>
</dialog>

<script>
    (function() {
        var $ = function(id) { return document.getElementById(id); },
            f = $('fS'), nf = new Intl.NumberFormat('id-ID'), fotoBlob = null, sibuk = false;

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { $('msg').innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; if (t) $('msg').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function rp(n) { return 'Rp ' + nf.format(Math.round(Number(n) || 0)); }
        function kunciBaru() { var a = new Uint8Array(16); (window.crypto || window.msCrypto).getRandomValues(a); $('kunci').value = Array.prototype.map.call(a, function(b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
        function jfetch(url, opt) {
            return fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, opt || {})).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error('401'); }
                return r.text().then(function(t) {
                    var d = null; try { d = JSON.parse(t); } catch (e) {}
                    if (!d) throw new Error(r.status === 413 ? 'Foto terlalu besar untuk server.' : 'Respons server tidak terbaca (kode ' + r.status + '). Muat ulang halaman lalu coba lagi.');
                    if (!r.ok || d.error) throw new Error(d.error || 'Gagal (kode ' + r.status + ').');
                    return d;
                });
            });
        }

        // ---------- 1. nasabah (pencarian di dialog) ----------
        var dlg = $('dlg'), dlgList = $('dlgList'), dlgInfo = $('dlgInfo'), dlgCari = $('dlgCari'), tampil = [], seq = 0;

        function tutupDlg() { if (dlg.open) dlg.close(); }
        function petunjuk() { tampil = []; dlgList.innerHTML = ''; dlgInfo.textContent = 'Ketik nama atau no. rekening (minimal 2 karakter), lalu tekan Cari.'; }

        function cari() {
            var q = dlgCari.value.trim(), ini = ++seq;
            if (q.length < 2) { petunjuk(); dlgInfo.textContent = 'Ketik minimal 2 karakter, lalu tekan Cari.'; return; }
            tampil = []; dlgList.innerHTML = ''; dlgInfo.textContent = 'Mencari…'; $('dlgGo').disabled = true;
            jfetch('api/api_setoran_tabungan.php?jenis=cari&q=' + encodeURIComponent(q)).then(function(d) {
                if (ini !== seq) return;                                   // sudah ada pencarian yang lebih baru
                tampil = d.rows || [];
                dlgList.innerHTML = tampil.map(function(x, i) {
                    return '<li><button type="button" class="dlg-item" data-i="' + i + '"><span><span class="t">' + esc(x.nama || '(tanpa nama)') + '</span><br>' +
                        '<span class="m">' + esc(x.rek) + (x.produk ? ' · ' + esc(x.produk) : '') + (x.alamat ? ' · ' + esc(x.alamat) : '') + '</span></span>' +
                        (x.saldo != null && x.saldo !== '' ? '<span class="r">Saldo<br>' + rp(x.saldo) + '</span>' : '') + '</button></li>';
                }).join('');
                dlgInfo.textContent = !tampil.length ? 'Tidak ada nasabah yang cocok.'
                    : (tampil.length >= 20 ? 'Menampilkan 20 nasabah teratas. Persempit pencarian bila belum ketemu.' : tampil.length + ' nasabah ditemukan.');
            }).catch(function(e) { if (ini === seq && e.message !== '401') dlgInfo.textContent = e.message; })
              .then(function() { $('dlgGo').disabled = false; });
        }

        $('btnCari').addEventListener('click', function() {
            dlgCari.value = ''; petunjuk();
            if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
            dlgCari.focus();
        });
        $('dlgTutup').addEventListener('click', tutupDlg);
        dlg.addEventListener('click', function(e) { if (e.target === dlg) tutupDlg(); });        // klik latar
        $('dlgForm').addEventListener('submit', function(e) { e.preventDefault(); cari(); });
        dlgList.addEventListener('click', function(e) {
            var b = e.target.closest('.dlg-item'); if (!b) return;
            var x = tampil[Number(b.getAttribute('data-i'))]; if (!x) return;
            $('rek').value = x.rek; $('rekView').value = x.rek; $('nNama').textContent = x.nama;
            $('nMeta').textContent = x.rek + (x.produk ? ' · ' + x.produk : '') + (x.alamat ? ' · ' + x.alamat : '') + (x.saldo != null && x.saldo !== '' ? ' · saldo ' + rp(x.saldo) : '');
            $('nas').hidden = false; $('btnCari').textContent = 'Ganti nasabah';
            tutupDlg(); $('jumlah').focus();
        });

        // ---------- 2. jumlah ----------
        $('jumlah').addEventListener('input', function() {
            var raw = this.value.replace(/\D+/g, '').replace(/^0+/, '');
            $('jumlahRaw').value = raw; this.value = raw === '' ? '' : nf.format(Number(raw));
            $('jumlahInfo').textContent = raw === '' ? 'Isi angka saja, tanpa titik atau koma.' : rp(raw);
        });

        // ---------- 3. lokasi ----------
        $('btnGps').addEventListener('click', function() {
            if (!navigator.geolocation) { $('gpsInfo').textContent = 'Peramban ini tidak mendukung lokasi.'; return; }
            var b = this; b.disabled = true; $('gpsInfo').textContent = 'Mengambil lokasi… tunggu beberapa detik.';
            navigator.geolocation.getCurrentPosition(function(p) {
                $('lokasi').value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6);
                $('lokAkurasi').value = Math.round(p.coords.accuracy || 0); $('lokUmur').value = Math.max(0, Math.round((Date.now() - p.timestamp) / 1000));
                $('gpsInfo').textContent = 'Lokasi terambil (akurasi ± ' + Math.round(p.coords.accuracy || 0) + ' m).'; b.disabled = false;
            }, function(err) {
                $('gpsInfo').textContent = err.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan peramban.' : 'Lokasi tidak bisa diambil. Coba lagi di tempat terbuka.';
                b.disabled = false;
            }, { enableHighAccuracy: true, timeout: 25000, maximumAge: 0 });
        });

        // ---------- foto (diperkecil di peramban sebelum dikirim) ----------
        function setFoto(blob) {
            fotoBlob = blob;
            if (blob) {
                $('prevImg').src = URL.createObjectURL(blob); $('prev').hidden = false; $('fz').classList.add('ok'); $('fzT').textContent = 'Foto terpilih'; $('fzS').textContent = 'Ketuk untuk mengganti foto.';
            } else {
                $('prev').hidden = true; $('prevImg').removeAttribute('src'); $('foto').value = ''; $('fz').classList.remove('ok'); $('fzT').textContent = 'Ambil Foto Bukti';
                $('fzS').textContent = 'Ketuk untuk membuka kamera (di komputer: pilih file). Foto nasabah bersama buku atau slip setoran.';
            }
        }
        function kecilkan(file) {
            return new Promise(function(ok, gagal) {
                var url = URL.createObjectURL(file), img = new Image();
                img.onload = function() {
                    var s = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
                    c.width = Math.max(1, Math.round(img.naturalWidth * s)); c.height = Math.max(1, Math.round(img.naturalHeight * s));
                    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
                    c.toBlob(function(b) { b ? ok(b) : gagal(new Error('x')); }, 'image/jpeg', 0.85);
                };
                img.onerror = function() { URL.revokeObjectURL(url); gagal(new Error('Foto tidak bisa dibaca.')); };
                img.src = url;
            });
        }
        $('foto').addEventListener('change', function() {
            var file = this.files[0]; if (!file) return;
            if (!/^image\//.test(file.type)) { msg(false, 'File harus berupa gambar.'); this.value = ''; return; }
            kecilkan(file).then(setFoto).catch(function(e) { msg(false, e.message || 'Foto tidak bisa diproses.'); setFoto(null); });
        });
        $('fotoHapus').addEventListener('click', function() { setFoto(null); });

        // ---------- simpan ----------
        function kosongkan() {
            f.reset(); $('rek').value = ''; $('jumlahRaw').value = ''; $('lokasi').value = ''; $('lokAkurasi').value = ''; $('lokUmur').value = '';
            $('nas').hidden = true; $('rekView').value = ''; $('btnCari').textContent = 'Cari nasabah'; $('jumlahInfo').textContent = 'Isi angka saja, tanpa titik atau koma.';
            $('gpsInfo').textContent = 'Wajib. Perlu izin lokasi di peramban.'; setFoto(null); kunciBaru();
        }
        $('kosong').addEventListener('click', function() { if (!sibuk) { kosongkan(); msg(true, ''); } });

        f.addEventListener('submit', function(e) {
            e.preventDefault();
            if (sibuk) return;
            var jml = $('jumlahRaw').value;
            if (!$('rek').value)       { msg(false, 'Pilih nasabah dulu (tombol Cari nasabah).'); return; }
            if (!jml || Number(jml) < 1) { msg(false, 'Isi jumlah setoran.'); $('jumlah').focus(); return; }
            if (!$('lokasi').value)    { msg(false, 'Ambil lokasi GPS dulu.'); return; }
            if (!fotoBlob)             { msg(false, 'Foto bukti setoran wajib diisi.'); return; }
            if (!confirm('Simpan setoran ' + rp(jml) + ' dari ' + $('nNama').textContent + '?\n\nPastikan uang sudah kamu terima.')) return;

            var fd = new FormData(f); fd.set('foto', fotoBlob, 'foto.jpg');
            sibuk = true; $('simpan').disabled = true; $('simpan').textContent = 'Menyimpan…'; msg(true, '');
            jfetch('api/api_setoran_tabungan.php', { method: 'POST', body: fd }).then(function(d) {
                msg(true, (d.message || 'Setoran tersimpan.') + (d.no_bukti ? ' No. bukti: ' + d.no_bukti + '.' : '') + ' Berikan bukti ini kepada nasabah.');
                kosongkan(); muatHariIni();
            }).catch(function(err) { if (err.message !== '401') msg(false, err.message + ' Bila ragu apakah tersimpan, cek daftar "Setoran hari ini" sebelum mengulang.'); })
              .then(function() { sibuk = false; $('simpan').disabled = false; $('simpan').textContent = 'Simpan setoran'; });
        });
        window.addEventListener('beforeunload', function(e) { if (sibuk) { e.preventDefault(); e.returnValue = ''; } });

        // ---------- daftar hari ini ----------
        function muatHariIni() {
            jfetch('api/api_setoran_tabungan.php?jenis=preview').then(function(d) {
                var r = d.rows || [];
                $('tN').textContent = nf.format(d.total || 0); $('tRp').textContent = rp(d.jumlah);
                $('tbH').innerHTML = r.length ? r.map(function(x) {
                    var jam = String(x.waktu || '').slice(11, 16);
                    var st = x.status === 'disetor' ? '<b style="color:#1F6F5C">Disetor</b>' : (x.status === 'ditolak' ? '<b style="color:#b3261e">Ditolak</b>' : 'Belum disetor');
                    return '<tr><td>' + esc(jam) + '</td><td>' + esc(x.nama) + '<div class="muted">' + esc(x.rek) + '</div></td><td class="num">' + rp(x.jumlah) + '</td><td>' + esc(x.no_bukti || '') + '</td><td>' + st + '</td><td>' +
                        (x.foto ? '<a href="' + esc(x.foto) + '" target="_blank" rel="noopener"><img class="thumb" src="' + esc(x.foto) + '" alt="Foto bukti" loading="lazy"></a>' : '<span class="muted">–</span>') + '</td></tr>';
                }).join('') : '<tr><td colspan="6" class="muted">Belum ada setoran hari ini.</td></tr>';
            }).catch(function(e) { if (e.message !== '401') $('tbH').innerHTML = '<tr><td colspan="6" class="muted">' + esc(e.message) + '</td></tr>'; });
        }
        $('muatUlang').addEventListener('click', muatHariIni);

        kunciBaru(); muatHariIni();
    })();
</script>
<?php page_foot();