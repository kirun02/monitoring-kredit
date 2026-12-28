<?php
/** Setting jenis agunan: safety margin, pakai taksasi, persen harga pasar. Hanya Admin (dicek di backend). Menu: web_setting_agunan. */
require __DIR__ . '/lib.php';
if (!boleh('web_setting_agunan') && !boleh('web_setting_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
page_head('Setting jenis agunan', 'setting_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div class="wiz">
<h1>Setting jenis agunan</h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<p class="bantu"><b>Safety margin</b> dipakai untuk lending limit dan CRA. Bila <b>Pakai taksasi</b> aktif, AO mengisi luas dan harga, lalu nilai agunan dihitung otomatis:
  luas × (harga pasar + persen harga pasar + NJOP) ÷ 3. Perubahan hanya berlaku untuk analisa baru; angka pada analisa lama tidak berubah.</p>
<p class="galat" id="galat" role="alert"></p><p class="bantu" id="ok" role="status"></p>
<div class="kartu"><div class="tabel-geser"><table class="ringkas" id="tabel"></table></div></div>
<div class="kartu"><h2>Tambah jenis agunan</h2><div class="grid">
  <div><label for="n-kode">Kode (maks. 10)</label><input id="n-kode" maxlength="10"></div>
  <div><label for="n-nama">Nama</label><input id="n-nama" maxlength="100"></div>
  <div><label for="n-sm">Safety margin (%)</label><input id="n-sm" type="number" min="0" max="100" step="any" value="80"></div>
  <div><label for="n-pct">Persen harga pasar (%)</label><input id="n-pct" type="number" min="0.01" max="100" step="any" value="90"></div>
  <div><label class="cek"><input type="checkbox" id="n-taksasi">Pakai taksasi</label></div>
</div><div class="aksi"><button type="button" class="utama" id="n-simpan">Tambah</button></div></div>
</div>
<script src="assets/setting_agunan.js?v=1"></script>
<?php page_foot();
