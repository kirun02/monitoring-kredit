<?php
// RIPLAY Personal TANARU (Tabungan Natal & Tahun Baru). Menu: web_tanaru (grup web_grup_riplay).
// Isian diketik manual, dikirim lewat POST ke api/export_riplay.php?produk=tanaru untuk dibuatkan PDF. Data TIDAK disimpan di server.
require __DIR__ . '/lib.php';
page_head('RIPLAY TANARU', 'tanaru');
?>
<link rel="stylesheet" href="assets/riplay.css">

<div>
    <h1>RIPLAY Personal: TANARU</h1>
</div>

<form id="fTanaru" class="rp-form" method="post" action="api/export_riplay.php?produk=tanaru" target="_blank" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">

    <div class="card">
        <h2 class="rp-judul">A. Identitas nasabah</h2>
        <div class="rp-grid">
            <label class="f">Nama nasabah *<input type="text" name="nama" maxlength="100" required></label>
            <label class="f">Nomor CIF<input type="text" name="cif" maxlength="40"></label>
            <label class="f">Nomor rekening<input type="text" name="rekening" maxlength="40"></label>
            <label class="f">Tanggal penjelasan<input type="date" name="tgl"></label>
            <label class="f">Nama petugas<input type="text" name="petugas" maxlength="100"></label>
        </div>
    </div>

    <div class="card">
        <h2 class="rp-judul">B. Paket yang dipilih nasabah</h2>
        <div class="rp-grid">
            <?php foreach ([1 => 250000, 2 => 350000, 3 => 600000, 4 => 900000, 5 => 1200000, 6 => 1500000] as $no => $nom): ?>
            <label class="f" style="flex-direction:row;align-items:center;gap:8px">
                <input type="radio" name="paket" value="<?= $no ?>" data-setoran="<?= $nom ?>">
                Paket <?= $no ?> &mdash; Rp<?= number_format($nom, 0, ',', '.') ?>/bulan
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2 class="rp-judul">C. Simulasi nasabah</h2>
        <div class="rp-grid">
            <label class="f">Setoran per bulan (Rp)<input type="text" name="setoran" id="setoran" class="rp" inputmode="numeric"></label>
            <label class="f">Total setoran (Rp)<input type="text" name="total" id="total" class="rp" inputmode="numeric"></label>
            <label class="f full">Perkiraan waktu akhir program/pencairan<input type="text" name="pencairan" maxlength="100" placeholder="contoh: awal Desember 2027"></label>
        </div>
        <div class="muted" style="margin-top:8px">Memilih paket otomatis mengisi setoran per bulan dan total setoran (setoran &times; 10 bulan). Jangka waktu 10 (sepuluh) bulan, kesesuaian produk, catatan, risiko, dan pernyataan nasabah sudah tetap dan tercetak otomatis. Bagian yang dikosongkan dicetak sebagai garis isian.</div>
    </div>

    <div class="card rp-aksi">
        <div class="bg">
            <button type="submit" class="bg-btn bg-prev" formaction="api/export_riplay.php?produk=tanaru" formtarget="_blank" title="Lihat PDF di tab baru"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-cari"/></svg>Preview</button>
            <button type="submit" class="bg-btn bg-pdf" formaction="api/export_riplay.php?produk=tanaru&amp;unduh=1" formtarget="_blank" title="Unduh PDF"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-pdf"/></svg>PDF</button>
        </div>
        <button type="reset" class="btn">Kosongkan formulir</button>
        <span class="muted">Data hanya dipakai untuk membuat PDF dan tidak disimpan di server.</span>
    </div>
</form>

<script src="assets/riplay.js"></script>
<script>
    window.RIPLAY.formatRupiah(document.getElementById('fTanaru'));
    (function () {
        var f = document.getElementById('fTanaru'), BULAN = 10;
        var fmt = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        var set = function (nm, v) { var el = f.elements[nm]; el.value = v; el.dispatchEvent(new Event('input', {bubbles: true})); };
        f.querySelectorAll('input[name=paket]').forEach(function (r) {
            r.addEventListener('change', function () { set('setoran', fmt(r.dataset.setoran)); });
        });
        document.getElementById('setoran').addEventListener('input', function () {
            var n = parseInt(this.value.replace(/\D/g, ''), 10);
            set('total', isNaN(n) ? '' : fmt(n * BULAN));
        });
    })();
</script>
<?php page_foot();
