<?php
/** Opini Risiko (main risk): antrean analisa 'diperiksa' yang belum punya opini, lalu form penilaian 5C. Data lewat api/api_wiz_analisa.php. Menu: web_opini_analisa (atau web_daftar_analisa). */
require __DIR__ . '/lib.php';
if (!boleh('web_opini_analisa') && !boleh('web_daftar_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
page_head('Opini risiko', 'opini_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="opini-halaman" class="wiz">
<h1>Opini risiko <small id="kode"></small></h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<p class="galat" id="galat" role="alert"></p>
<p class="bantu" id="ok" role="status"></p>

<div id="antrean" class="kartu">
  <h2>Antrean opini</h2>
  <p class="bantu" id="info">Memuat...</p>
  <div class="tabel-geser"><table class="ringkas" id="tabel"></table></div>
</div>

<div id="form" hidden>
  <p><a href="opini_analisa.php">&larr; Kembali ke antrean</a> · <a id="link-detail" href="#">Lihat detail analisa</a></p>
  <div class="kartu"><table class="ringkas"><tbody id="ringkas"></tbody></table></div>
  <div class="kartu"><h2>Hasil penilaian sistem</h2><div class="tabel-geser"><table class="ringkas" id="hasil-tabel"></table></div></div>
  <p class="bantu">Pilih penilaian tiap aspek, tekan <b>Buat narasi</b> untuk draf, lalu tinjau dan ubah sesuai pendapat Anda. Draf dibuat dari penilaian dan angka analisa saja (tanpa nama, NIK, atau alamat); jangan menulis data identitas di kolom catatan.</p>
  <div id="aspek"></div>
  <div class="kartu"><h2>Kesimpulan</h2>
    <div class="aksi"><button type="button" id="btn-simpul">Buat kesimpulan dari 5C</button> <span class="bantu">Cukup pilih kelima penilaian; narasi yang masih kosong ikut dibuatkan.</span></div>
    <label for="tingkat">Tingkat risiko keseluruhan *</label>
    <select id="tingkat"><option value="">- belum ditentukan -</option><option value="rendah">Rendah</option><option value="sedang">Sedang</option><option value="tinggi">Tinggi</option></select>
    <label for="kesimpulan">Kesimpulan opini *</label><textarea id="kesimpulan" rows="4" maxlength="2000" style="width:100%"></textarea>
    <label for="mitigasi">Mitigasi yang disarankan</label><textarea id="mitigasi" rows="3" maxlength="1000" style="width:100%"></textarea>
    <button type="button" class="utama" id="kirim">Kirim opini</button>
  </div>
</div>
</div>
<script src="assets/opini_analisa.js?v=5"></script>
<?php page_foot();
