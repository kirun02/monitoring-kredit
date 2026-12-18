<?php
/** Opini kepatuhan: antrean dan form. Data lewat api/api_wiz_analisa.php; hak dicek di backend. Menu: web_kepatuhan_analisa (atau web_daftar_analisa). */
require __DIR__ . '/lib.php';
if (!boleh('web_kepatuhan_analisa') && !boleh('web_daftar_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
page_head('Opini kepatuhan', 'kepatuhan_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div class="wiz" id="tindak" data-mode="kepatuhan">
<h1>Opini kepatuhan <small id="kode"></small></h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<p class="galat" id="galat" role="alert"></p>
<p class="bantu" id="ok" role="status"></p>
<div id="antrean" class="kartu"><h2>Antrean</h2><p class="bantu" id="info">Memuat...</p><div class="tabel-geser"><table class="ringkas" id="tabel"></table></div></div>
<div id="form" hidden>
  <p><a href="kepatuhan_analisa.php">&larr; Kembali ke antrean</a> · <a id="link-detail" href="#">Lihat detail analisa</a></p>
  <div class="kartu"><table class="ringkas"><tbody id="ringkas"></tbody></table></div>
  <div class="kartu"><h2>Hasil penilaian sistem</h2><div class="tabel-geser"><table class="ringkas" id="hasil-tabel"></table></div></div>
  <div class="kartu"><h2>Opini yang sudah masuk</h2><div id="opini"></div></div>
  <div class="kartu"><h2>Opini kepatuhan</h2>
    <label for="arah">Hasil penilaian kepatuhan *</label><select id="arah"><option value="">- pilih -</option><option value="sesuai">Sesuai ketentuan</option><option value="sesuai_bersyarat">Sesuai bersyarat</option><option value="tidak_sesuai">Tidak sesuai</option></select>
    <div class="aksi"><button type="button" id="btn-narasi">Buat narasi</button></div>
    <label for="narasi">Opini kepatuhan *</label><textarea id="narasi" rows="6" maxlength="1000" style="width:100%"></textarea>
    <div class="aksi"><button type="button" class="utama" id="kirim">Kirim opini kepatuhan</button></div>
  </div>
</div>
</div>
<script src="assets/tindak_analisa.js?v=1"></script>
<?php page_foot();
