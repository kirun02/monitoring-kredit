<?php
/** Detail & keputusan satu analisa. Semua peran memakai halaman ini; panel aksi ditentukan server (hak). Data lewat api/api_wiz_analisa.php. Menu: web_daftar_analisa. */
require __DIR__ . '/lib.php';
page_head('Detail analisa kredit', 'daftar_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="detail" class="wiz">
<h1>Detail analisa <small id="kode"></small></h1>
<p>Cetak PDF: <a href="cetak_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>&amp;jenis=nota" target="_blank">Nota usulan kredit</a> · <a href="cetak_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>&amp;jenis=hasil" target="_blank">Hasil analisa</a> · <a href="cetak_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>&amp;jenis=risiko" target="_blank">Opini main risk</a> · <a href="cetak_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>&amp;jenis=kepatuhan" target="_blank">Opini kepatuhan</a> · <a href="cetak_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>&amp;jenis=keputusan" target="_blank">Keputusan komite</a> · <a href="sppk_analisa.php?id=<?= (int)($_GET['id'] ?? 0) ?>" target="_blank">SPPK</a></p>

<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<p><a href="daftar_analisa.php">&larr; Kembali ke daftar</a></p>
<p class="galat" id="galat" role="alert"></p>
<p class="bantu" id="ok" role="status"></p>

<div class="kartu"><h2 id="status"></h2><p id="alasan-sistem" style="white-space:pre-line"></p>
  <div class="tabel-geser"><table class="ringkas"><tbody id="ringkas"></tbody></table></div></div>

<div class="kartu" id="panel" hidden><h2>Tindakan</h2>
  <div id="p-deviasi" hidden><label for="deviasi-alasan">Alasan mengajukan deviasi *</label>
    <textarea id="deviasi-alasan" rows="3" maxlength="1000" style="width:100%"></textarea>
    <button type="button" class="utama" id="btn-deviasi">Ajukan deviasi</button></div>
  <div id="p-batal" hidden><label for="batal-alasan">Alasan pembatalan (kredit tidak jadi cair) *</label>
    <textarea id="batal-alasan" rows="3" maxlength="1000" style="width:100%"></textarea>
    <button type="button" id="btn-batal">Batalkan</button></div>
  <div id="p-opini" hidden><p>Opini main risk (penilaian 5C) diisi lewat menu <a id="link-opini" href="#"><b>Opini Risiko</b></a>.</p></div>
  <div id="p-kepatuhan" hidden><label for="kep-hasil">Hasil penilaian kepatuhan * (opsional bagi alur komite)</label>
    <select id="kep-hasil"><option value="sesuai">Sesuai ketentuan</option><option value="sesuai_bersyarat">Sesuai dengan syarat</option><option value="tidak_sesuai">Tidak sesuai ketentuan</option></select>
    <label for="kep-narasi">Opini kepatuhan *</label><textarea id="kep-narasi" rows="3" maxlength="2000" style="width:100%"></textarea>
    <button type="button" class="utama" id="btn-kepatuhan">Kirim opini kepatuhan</button></div>
  <div id="p-akhir" hidden><h3>Keputusan dewan komite</h3>
    <label for="akhir-alasan">Pertimbangan / alasan keputusan *</label><textarea id="akhir-alasan" rows="3" maxlength="1000" style="width:100%"></textarea>
    <label for="akhir-plafon">Plafon disetujui (Rp)</label><input id="akhir-plafon" type="number" min="1" step="any">
    <label for="akhir-tenor">Tenor disetujui (bulan)</label><input id="akhir-tenor" type="number" min="1" max="360" step="1">
    <label for="akhir-bunga">Bunga disetujui (% p.a)</label><input id="akhir-bunga" type="number" min="0" max="100" step="any">
    <label for="akhir-syarat">Syarat khusus</label><textarea id="akhir-syarat" rows="2" maxlength="1000" style="width:100%"></textarea>
    <label for="akhir-anggota">Anggota komite yang hadir</label><input id="akhir-anggota" type="text" maxlength="300" style="width:100%">
    <label for="akhir-risalah">No. risalah rapat</label><input id="akhir-risalah" type="text" maxlength="60">
    <p class="bantu">Plafon, tenor, bunga hanya diisi bila menyetujui.</p>
    <button type="button" class="utama" id="btn-akhir-setuju">Setujui kredit</button> <button type="button" id="btn-akhir-tolak">Tolak kredit</button></div>
</div>

<div class="kartu"><h2>Hasil penilaian sistem</h2><div class="tabel-geser"><table class="ringkas" id="hasil-tabel"></table></div></div>
<div class="kartu"><h2>Rekomendasi AO</h2><p id="rekom" style="white-space:pre-line"></p></div>
<div class="kartu"><h2>Riwayat keputusan</h2><div id="keputusan"></div></div>
<div class="kartu"><h2>Opini main risk</h2><div id="opini"></div></div>
<div class="kartu"><h2>Opini kepatuhan</h2><div id="opini-kep"></div></div>
<div class="kartu"><h2>Wawancara</h2><div class="tabel-geser"><table class="ringkas" id="kualitatif"></table></div></div>
<div class="kartu"><h2>SLIK</h2><p id="slik-ringkas"></p><div class="tabel-geser"><table class="ringkas" id="slik"></table></div><div id="terjelek" class="bantu"></div></div>
<div class="kartu"><h2>Agunan</h2><div class="tabel-geser"><table class="ringkas" id="agunan"></table></div></div>
<div class="kartu"><h2>Penghasilan &amp; neraca</h2><div class="tabel-geser"><table class="ringkas"><tbody id="keuangan"></tbody></table></div></div>
</div>
<script src="assets/hasil_analisa.js?v=7"></script>
<?php page_foot();