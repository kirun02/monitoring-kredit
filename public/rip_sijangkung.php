<?php
// RIPLAY Personal SIJANGKUNG (Simpanan Berjangka Pasti Untung). Menu: web_sijangkung (grup web_grup_riplay).
// Isian diketik manual, dikirim lewat POST ke api/export_riplay.php?produk=sijangkung untuk dibuatkan PDF. Data TIDAK disimpan di server.
require __DIR__ . '/lib.php';
page_head('RIPLAY SIJANGKUNG', 'sijangkung');

// setoran per bulan => bonus (sesuai form RIPLAY SIJANGKUNG)
$paket = [
    50000 => 18000, 100000 => 36000, 200000 => 71500, 300000 => 107000,
    400000 => 143000, 500000 => 179000, 1000000 => 357500,
];
?>
<link rel="stylesheet" href="assets/riplay.css">

<div>
    <h1>RIPLAY Personal: SIJANGKUNG</h1>
</div>

<form id="fSijangkung" class="rp-form" method="post" action="api/export_riplay.php?produk=sijangkung" target="_blank" autocomplete="off">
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
            <?php foreach ($paket as $nom => $bonus): ?>
            <label class="f" style="flex-direction:row;align-items:center;gap:8px">
                <input type="radio" name="paket" value="<?= $nom ?>" data-setoran="<?= $nom ?>" data-bonus="<?= $bonus ?>">
                Rp<?= number_format($nom, 0, ',', '.') ?>/bulan &nbsp;|&nbsp; Bonus Rp<?= number_format($bonus, 0, ',', '.') ?>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2 class="rp-judul">C. Simulasi personal</h2>
        <div class="rp-grid">
            <label class="f">Setoran per bulan (Rp)<input type="text" name="setoran" id="setoran" class="rp" inputmode="numeric"></label>
            <label class="f">Total simpanan (Rp)<input type="text" name="total" id="total" class="rp" inputmode="numeric"></label>
            <label class="f">Bonus simpanan (Rp)<input type="text" name="bonus" id="bonus" class="rp" inputmode="numeric"></label>
        </div>
        <div class="muted" style="margin-top:8px">Memilih paket otomatis mengisi setoran per bulan, total simpanan (setoran &times; 12 bulan), dan bonus simpanan. Jangka waktu 12 (dua belas) bulan, kesesuaian produk, poin yang dijelaskan, dan pernyataan nasabah sudah tetap dan tercetak otomatis. Bagian yang dikosongkan dicetak sebagai garis isian.</div>
    </div>

    <div class="card rp-aksi">
        <div class="bg">
            <button type="submit" class="bg-btn bg-prev" formaction="api/export_riplay.php?produk=sijangkung" formtarget="_blank" title="Lihat PDF di tab baru"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-cari"/></svg>Preview</button>
            <button type="submit" class="bg-btn bg-pdf" formaction="api/export_riplay.php?produk=sijangkung&amp;unduh=1" formtarget="_blank" title="Unduh PDF"><svg class="ic" aria-hidden="true"><use href="assets/ikon.svg#i-pdf"/></svg>PDF</button>
        </div>
        <button type="reset" class="btn">Kosongkan formulir</button>
        <span class="muted">Data hanya dipakai untuk membuat PDF dan tidak disimpan di server.</span>
    </div>
</form>

<script src="assets/riplay.js"></script>
<script>
    window.RIPLAY.formatRupiah(document.getElementById('fSijangkung'));
    (function () {
        var f = document.getElementById('fSijangkung'), BULAN = 12;
        var fmt = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        var set = function (nm, v) { var el = f.elements[nm]; el.value = v; el.dispatchEvent(new Event('input', {bubbles: true})); };
        f.querySelectorAll('input[name=paket]').forEach(function (r) {
            r.addEventListener('change', function () {
                set('setoran', fmt(r.dataset.setoran));
                set('bonus', fmt(r.dataset.bonus));
            });
        });
        document.getElementById('setoran').addEventListener('input', function () {
            var n = parseInt(this.value.replace(/\D/g, ''), 10);
            set('total', isNaN(n) ? '' : fmt(n * BULAN));
        });
    })();
</script>
<?php page_foot();
