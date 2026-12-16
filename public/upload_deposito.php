<?php
// Upload nominatif deposito dari Excel (.xlsx) ke tbl_deposito. Menu: web_upload_deposito. Hanya admin/pimpinan (akun AO ditolak oleh API).
// Excel dibaca di hosting lewat api/api_deposito_upload.php, barisnya dikirim terenkripsi ke API (Deposito_api.php). Isi file tidak disimpan di hosting.
// Format Excel: kolom nrd, nama, nominal (wajib) dan kolom opsional lain (lihat tabel format di halaman).
require __DIR__ . '/lib.php';
page_head('Upload deposito', 'upload_deposito');
?>
<div>
    <h1>Upload nominatif deposito</h1>
    <div class="sub">Unggah file Excel (.xlsx) berisi nominatif deposito. Kunci data: <b>no. deposito (kolom nrd)</b>. Yang belum ada ditambahkan, yang sudah ada diperbarui.</div>
</div>

<div id="msg" aria-live="polite"></div>

<form id="fDep" class="card" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
    <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end">
        <label class="f" style="flex:1 1 320px">File Excel (.xlsx)
            <input type="file" name="berkas" id="berkas" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
        </label>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:14px">
        <button type="button" class="btn primary" id="btnPeriksa">Periksa dulu (tidak menyimpan)</button>
        <button type="button" class="btn" id="btnSimpan" disabled>Simpan ke database</button>
        <span class="muted" id="status"></span>
    </div>
    <div class="muted" style="margin-top:10px">
        Tombol <b>Simpan</b> aktif setelah file yang sama lolos pemeriksaan. Mengganti file mengharuskan memeriksa ulang.
        File besar diproses bertahap (200 baris per kiriman) dan bisa memakan beberapa menit; jangan tutup halaman sebelum selesai.
    </div>
</form>

<div class="card">
    <b>Format Excel</b>
    <div class="muted" style="margin:6px 0 8px">Baris judul harus memuat nama kolom berikut (huruf besar/kecil bebas, urutan bebas, kolom lain diabaikan) dan berada di 15 baris pertama. Hanya lembar pertama yang dibaca. Sebaiknya kolom <code>nrd</code>, <code>no_cif</code>, <code>norek</code>, dan <code>dnolama</code> berformat teks.</div>
    <div class="scroll">
        <table style="width:100%">
            <thead><tr><th>Kolom Excel</th><th>Isi di database</th></tr></thead>
            <tbody>
                <tr><td><code>nrd</code> *</td><td>No. deposito / bilyet (kunci)</td></tr>
                <tr><td><code>nama</code> *</td><td>Nama nasabah</td></tr>
                <tr><td><code>nominal</code> *</td><td>Nominal deposito</td></tr>
                <tr><td><code>no_cif</code></td><td>No. CIF</td></tr>
                <tr><td><code>tgbuka</code>, <code>tgtempo</code>, <code>tglmulai</code>, <code>tgltempo</code></td><td>Tanggal (tanggal Excel, dd/mm/yyyy, yyyy-mm-dd, atau 24-Sep-17)</td></tr>
                <tr><td><code>waktu</code>, <code>swaktu</code>, <code>dino</code></td><td>Angka bulat (jangka waktu, dll.)</td></tr>
                <tr><td><code>pbunga</code></td><td>Suku bunga (%)</td></tr>
                <tr><td><code>bunga</code>, <code>pajak</code>, <code>bbunga</code>, <code>bl1</code> s.d. <code>bl7</code>, <code>saldo_pembukuan</code>, <code>sawal</code></td><td>Angka rupiah</td></tr>
                <tr><td><code>namapro</code>, <code>produk</code>, <code>kdpro</code>, <code>kdpro2</code></td><td>Nama dan kode produk</td></tr>
                <tr><td><code>norek</code>, <code>dnolama</code></td><td>No. rekening tujuan bunga, no. deposito lama</td></tr>
                <tr><td><code>cara_byrbg</code></td><td>Cara bayar bunga</td></tr>
                <tr><td><code>alamat</code>, <code>kota</code>, <code>kantor</code></td><td>Alamat, kota, kantor</td></tr>
                <tr><td><code>ao</code></td><td>Kode AO</td></tr>
            </tbody>
        </table>
    </div>
    <div class="muted" style="margin-top:8px">* wajib ada nilainya di tiap baris. Baris tanpa <code>nrd</code> (kosong/total) dilewati. Nomor deposito ganda dalam file: baris pertama yang dipakai. Kolom yang tidak ada di file tidak mengubah data lama. <b>Deposito yang tidak ada di file tidak dihapus.</b></div>
</div>

<div id="hasil"></div>

<script>
    (function() {
        var form = document.getElementById('fDep'), berkas = document.getElementById('berkas'),
            btnP = document.getElementById('btnPeriksa'), btnS = document.getElementById('btnSimpan'), status = document.getElementById('status'),
            msgBox = document.getElementById('msg'), hasil = document.getElementById('hasil'), nf = new Intl.NumberFormat('id-ID'),
            lulus = '', gagalCsv = [], sibuk = false;

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { msgBox.innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; if (t) msgBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function sidik() { var f = berkas.files[0]; return f ? [f.name, f.size, f.lastModified].join('|') : ''; }
        function segarkanTombol() { btnS.disabled = sibuk || !(lulus && lulus === sidik()); }

        berkas.addEventListener('change', function() { lulus = ''; segarkanTombol(); hasil.innerHTML = ''; msg(true, ''); });
        window.addEventListener('beforeunload', function(e) { if (sibuk) { e.preventDefault(); e.returnValue = ''; } });

        function kpi(l, v, c, n) { return '<div class="card kpi"><div class="muted">' + l + '</div><div class="v ' + (c || '') + '">' + nf.format(v) + '</div>' + (n ? '<div class="n">' + n + '</div>' : '') + '</div>'; }

        function tampil(d) {
            var simpan = d.mode === 'simpan';
            gagalCsv = d.gagal || [];
            var h = '<div class="flash ' + (d.gagal_n ? 'info' : 'ok') + '">' +
                (simpan ? 'Selesai disimpan: ' : 'Hasil pemeriksaan (belum ada yang disimpan): ') + esc(d.berkas) + ' · ' + nf.format(d.baris_file) + ' baris data dibaca' +
                (simpan ? ' · ' + nf.format(d.kiriman) + ' kiriman.' : '.') + '</div>';
            if (d.kolom_tidak_ada && d.kolom_tidak_ada.length) h += '<div class="flash info">Kolom opsional tidak ada di file: ' + esc(d.kolom_tidak_ada.join(', ')) + '.</div>';
            h += '<div class="row">' +
                kpi(simpan ? 'Baru ditambahkan' : 'Akan ditambahkan', d.baru, 'good') +
                kpi(simpan ? 'Diperbarui' : 'Akan diperbarui', d.diperbarui) +
                kpi('Total nominal di file (Rp)', Math.round(d.total_saldo)) +
                kpi('Duplikat dalam file', d.duplikat_file || 0, '', 'nrd sama; baris pertama dipakai') +
                kpi('Gagal', d.gagal_n, d.gagal_n ? 'bad' : '', 'dilewati, tidak disimpan') +
                (d.dilewati ? kpi('Ditolak server', d.dilewati, 'bad', 'tidak lolos validasi model') : '') +
                '</div>';
            if (d.gagal_n) {
                h += '<div class="card"><div style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;margin-bottom:8px"><b>Baris yang gagal</b>' +
                    '<button type="button" class="btn" id="unduhGagal">Unduh daftar (CSV)</button></div>' +
                    (d.gagal.length < d.gagal_n ? '<div class="muted" style="margin-bottom:6px">Menampilkan ' + nf.format(d.gagal.length) + ' dari ' + nf.format(d.gagal_n) + ' baris gagal.</div>' : '') +
                    '<div class="scroll"><table style="width:100%"><thead><tr><th>Baris Excel</th><th>No. deposito</th><th>Nama</th><th>Alasan</th></tr></thead><tbody>' +
                    d.gagal.map(function(g) { return '<tr><td>' + esc(g.baris) + '</td><td>' + esc(g.rek) + '</td><td>' + esc(g.nama) + '</td><td>' + esc(g.alasan) + '</td></tr>'; }).join('') +
                    '</tbody></table></div></div>';
            }
            hasil.innerHTML = h;
            var u = document.getElementById('unduhGagal');
            if (u) u.addEventListener('click', function() {
                var baris = ['baris,rek,nama,alasan'].concat(gagalCsv.map(function(g) {
                    return [g.baris, g.rek, g.nama, g.alasan].map(function(x) { return '"' + String(x == null ? '' : x).replace(/"/g, '""') + '"'; }).join(',');
                }));
                var a = document.createElement('a');
                a.href = URL.createObjectURL(new Blob(['\ufeff' + baris.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
                a.download = 'deposito_gagal.csv';
                document.body.appendChild(a); a.click(); a.remove();
            });
        }

        function kirim(mode) {
            if (!berkas.files.length) { msg(false, 'Pilih file Excel (.xlsx) dulu.'); return; }
            if (mode === 'simpan' && !confirm('Simpan data deposito dari file ini ke database?')) return;
            var fd = new FormData(form);
            fd.set('mode', mode);
            msg(true, ''); hasil.innerHTML = '';
            sibuk = true; btnP.disabled = true; btnS.disabled = true;
            status.textContent = mode === 'simpan' ? 'Menyimpan… (file besar bisa beberapa menit)' : 'Memeriksa… (file besar bisa beberapa menit)';
            var kunciFile = sidik();
            fetch('api/api_deposito_upload.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function(r) {
                    if (r.status === 401) { location.href = 'login.php'; throw new Error('401'); }
                    return r.text().then(function(t) {
                        var d = null; try { d = JSON.parse(t); } catch (e) {}
                        if (!d) throw new Error(r.status === 413 ? 'File terlalu besar untuk server.' : 'Respons server tidak terbaca (kode ' + r.status + '). Kemungkinan file melebihi post_max_size di php.ini, atau token halaman kedaluwarsa; muat ulang halaman.');
                        if (!r.ok || d.error) throw new Error(d.error || ('Gagal (kode ' + r.status + ').'));
                        return d;
                    });
                })
                .then(function(d) {
                    tampil(d);
                    if (mode === 'periksa') { lulus = kunciFile; msg(true, 'Pemeriksaan selesai. Cek ringkasan di bawah; bila sudah sesuai, klik "Simpan ke database".'); }
                    else { lulus = ''; msg(true, 'Data deposito sudah disimpan.'); }
                })
                .catch(function(e) { if (e && e.message !== '401') msg(false, e.message || 'Gagal memproses file.'); })
                .then(function() { sibuk = false; btnP.disabled = false; status.textContent = ''; segarkanTombol(); });
        }
        btnP.addEventListener('click', function() { kirim('periksa'); });
        btnS.addEventListener('click', function() { kirim('simpan'); });
    })();
</script>
<?php page_foot();
