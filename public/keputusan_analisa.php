<?php
/** Keputusan komite: antrean dan form. Data lewat api/api_wiz_analisa.php; hak dicek di backend. Menu: web_keputusan_analisa (atau web_daftar_analisa). */
require __DIR__ . '/lib.php';
if (!boleh('web_keputusan_analisa') && !boleh('web_daftar_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
page_head('Keputusan komite', 'keputusan_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div class="wiz" id="tindak" data-mode="komite">
<h1>Keputusan komite <small id="kode"></small></h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<p class="galat" id="galat" role="alert"></p>
<p class="bantu" id="ok" role="status"></p>
<div id="antrean" class="kartu"><h2>Antrean</h2><p class="bantu" id="info">Memuat...</p><div class="tabel-geser"><table class="ringkas" id="tabel"></table></div></div>
<div id="form" hidden>
  <p><a href="keputusan_analisa.php">&larr; Kembali ke antrean</a> · <a id="link-detail" href="#">Lihat detail analisa</a></p>
  <div class="kartu"><table class="ringkas"><tbody id="ringkas"></tbody></table></div>
  <div class="kartu"><h2>Hasil penilaian sistem</h2><div class="tabel-geser"><table class="ringkas" id="hasil-tabel"></table></div></div>
  <div class="kartu"><h2>Opini yang sudah masuk</h2><div id="opini"></div></div>
  <div class="kartu"><h2>Keputusan dewan komite</h2>
    <label for="arah">Keputusan *</label><select id="arah"><option value="">- pilih -</option><option value="setuju">Setujui kredit</option><option value="tolak">Tolak kredit</option></select>
    <div id="blok-setuju" hidden>
      <label for="plafon">Plafon disetujui (Rp)</label><input id="plafon" type="number" min="1" step="any">
      <label for="tenor">Tenor disetujui (bulan)</label><input id="tenor" type="number" min="1" max="360">
      <label for="bunga">Bunga disetujui (% per bulan)</label><input id="bunga" type="number" min="0" max="9" step="any">
      <label for="b-provisi">Provisi (%)</label><input id="b-provisi" data-biaya="provisi" type="number" min="0" step="any">
      <label for="b-admin">Administrasi (%)</label><input id="b-admin" data-biaya="admin" type="number" min="0" step="any">
      <label for="b-akta">Akta pengikatan / SKMHT (Rp)</label><input id="b-akta" data-biaya="akta" type="number" min="0" step="any">
      <label for="b-waarmerking">Waarmerking (Rp)</label><input id="b-waarmerking" data-biaya="waarmerking" type="number" min="0" step="any">
      <label for="b-cek">Cek (Rp)</label><input id="b-cek" data-biaya="cek" type="number" min="0" step="any">
      <label for="b-materai">Materai (Rp)</label><input id="b-materai" data-biaya="materai" type="number" min="0" step="any">
      <label for="b-pengikatan">Pengikatan kredit</label><input id="b-pengikatan" data-biaya="pengikatan" maxlength="60">
      <label for="syarat">Syarat khusus</label><textarea id="syarat" rows="3" maxlength="1000" style="width:100%"></textarea>
    </div>
    <div class="aksi"><button type="button" id="btn-narasi">Buat narasi</button></div>
    <label for="narasi" id="lbl-narasi">Pertimbangan / alasan keputusan *</label><textarea id="narasi" rows="6" maxlength="1000" style="width:100%"></textarea>
    <label for="anggota">Anggota komite yang hadir</label><input id="anggota" maxlength="300" style="width:100%">
    <label for="risalah">No. risalah rapat</label><input id="risalah" maxlength="60">
    <div class="aksi"><button type="button" class="utama" id="kirim">Simpan keputusan</button></div>
  </div>
  <div class="kartu"><h2>Kembalikan ke analisa</h2>
    <p class="bantu">Analisa dikembalikan ke AO untuk diperbaiki. Opini yang sudah masuk tidak berlaku lagi dan harus diisi ulang setelah AO mengajukan kembali.</p>
    <label for="kembali-alasan">Alasan dikembalikan *</label><textarea id="kembali-alasan" rows="3" maxlength="1000" style="width:100%"></textarea>
    <div class="aksi"><button type="button" id="btn-kembali">Kembalikan ke AO</button></div>
  </div>
</div>
</div>
<script src="assets/tindak_analisa.js?v=5"></script>
<?php page_foot();