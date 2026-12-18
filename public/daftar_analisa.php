<?php
/** Daftar pengajuan kredit (analisa). AO melihat miliknya; komite/risiko melihat semua kecuali yang masih diisi (ditegakkan di backend). Data lewat api/api_wiz_analisa.php. */
require __DIR__ . '/lib.php';
page_head('Daftar pengajuan kredit', 'daftar_analisa');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<style>#daftar .tombol-aksi { display: inline-block; padding: 4px 10px; border: 1px solid currentColor; border-radius: 6px; text-decoration: none; white-space: nowrap; }</style>
<div id="daftar" class="wiz">
<h1>Daftar pengajuan kredit</h1>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" id="uid" value="<?= (int)((auth_user() ?? [])['id'] ?? 0) ?>">

<div class="kartu"><div class="grid">
  <div><label for="cari">Cari (nama, NIK, atau kode)</label><input id="cari" maxlength="60" autocomplete="off"></div>
  <div><label for="filter-status">Status</label>
    <select id="filter-status">
      <option value="">Semua</option>
      <option value="diajukan">Diajukan (belum final)</option>
      <option value="diperiksa">Diperiksa (menunggu opini/komite)</option>
      <option value="diterima">Diterima</option>
      <option value="ditolak">Ditolak</option>
      <option value="dibatalkan">Dibatalkan</option>
    </select></div>
  <div><label><input type="checkbox" id="antrean"> Antrean opini: diperiksa, belum ada opini main risk</label></div>
</div>
<div class="aksi">
  <button type="button" class="utama" id="btn-cari">Cari</button> 
  <a href="wizard_analisa.php">
    <button type="button" id="btn-baru">+ Analisa baru</button>
  </a>
</div>
</div>

<div class="kartu">
  <p class="bantu" id="info" role="status">Memuat...</p>
  <div class="tabel-geser"><table class="ringkas" id="tabel"></table></div>
  <div class="aksi"><button type="button" id="prev" disabled>Sebelumnya</button> <span id="hal"></span> <button type="button" id="next" disabled>Berikutnya</button></div>
</div>
<p class="galat" id="galat" role="alert"></p>
</div>
<script src="assets/daftar_analisa.js?v=6"></script>
<?php page_foot();