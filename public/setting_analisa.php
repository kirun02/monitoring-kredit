<?php
/** Setting analisa kredit (Admin): data produk, parameter per produk, riwayat perubahan. Data lewat api/api_setting.php. Menu: web_setting_analisa. */
require __DIR__ . '/lib.php';
page_head('Setting analisa kredit', 'setting_analisa');
function f($id, $label, $attr = '') { echo '<div><label for="' . $id . '">' . $label . '</label><input id="' . $id . '" ' . $attr . ' autocomplete="off"></div>'; }
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="setting" class="wiz">
<h1>Setting analisa kredit</h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<div class="aksi" role="tablist" style="justify-content:flex-start">
  <button type="button" role="tab" data-tab="produk" class="utama">Data produk</button>
  <button type="button" role="tab" data-tab="param">Parameter produk</button>
  <button type="button" role="tab" data-tab="riwayat">Riwayat perubahan</button>
</div>
<p class="galat" id="galat" role="alert"></p>
<p class="bantu" id="ok" role="status"></p>

<section data-tab="produk">
  <div class="kartu"><h2>Produk</h2><div class="tabel-geser"><table class="ringkas" id="produk-tabel"></table></div>
    <button type="button" id="produk-baru">+ Tambah produk</button></div>
  <div class="kartu" id="produk-form" hidden><h2 id="produk-judul"></h2>
    <div class="grid">
      <?php f('p-kd', 'Kode (maks. 3)', 'maxlength="3"'); f('p-id', 'ID skema (maks. 9)', 'maxlength="9"'); f('p-nm', 'Nama skema SIAK', 'maxlength="100"');
            f('p-alias', 'Nama produk *', 'maxlength="100"'); f('p-bid', 'Bidang usaha', 'maxlength="200"'); ?>
    </div><div class="grid">
      <?php f('p-plaf_min', 'Plafon minimal (Rp)', 'inputmode="decimal"'); f('p-plaf_max', 'Plafon maksimal (Rp, 0 = tanpa batas)', 'inputmode="decimal"');
            f('p-skbg_min', 'Bunga minimal (% p.a)', 'inputmode="decimal"'); f('p-skbg_max', 'Bunga maksimal (% p.a)', 'inputmode="decimal"');
            f('p-jkwt_min', 'Tenor minimal (bulan)', 'inputmode="numeric"'); f('p-jkwt_max', 'Tenor maksimal (bulan)', 'inputmode="numeric"');
            f('p-rpc', 'RPC minimal', 'inputmode="decimal"'); ?>
    </div>
    <p class="bantu">BMPK: <b id="p-bmpk">-</b> (diatur di menu Data Bank, tidak diubah di sini).</p>
    <div class="aksi"><button type="button" id="produk-batal">Batal</button><button type="button" class="utama" id="produk-simpan">Simpan produk</button></div></div>
</section>

<section data-tab="param" hidden>
  <div class="kartu"><h2>Parameter penilaian per produk</h2>
    <p class="bantu">Hanya parameter yang dinilai wizard analisa yang tampil. Baris yang belum pernah disimpan berstatus <b>belum diatur</b> (tidak dinilai). Nilai plafon, bunga, tenor, RPC, dan BMPK diatur di tab Data produk.</p>
    <label for="param-produk">Produk</label><select id="param-produk"></select>
    <div class="tabel-geser"><table class="ringkas" id="param-tabel"></table></div>
    <div class="aksi"><button type="button" class="utama" id="param-simpan">Simpan parameter</button></div></div>
</section>

<section data-tab="riwayat" hidden>
  <div class="kartu"><h2>Riwayat perubahan</h2>
    <label for="log-tabel">Tampilkan</label><select id="log-tabel"><option value="">Semua</option><option value="klproduk">Data produk</option><option value="produk_param">Parameter produk</option></select>
    <div class="tabel-geser"><table class="ringkas" id="log-tabel-isi"></table></div></div>
</section>
</div>
<script src="assets/setting_analisa.js?v=1"></script>
<?php page_foot();
