<?php
/** Wizard analisa kredit 7 langkah. Sejajar dengan wizard_riplay.php. Data lewat api/api_wiz_analisa.php. Menu: web_wizard_analisa. */
require __DIR__ . '/lib.php';
page_head('Analisa kredit', 'wizard_analisa');

function f($id, $label, $attr = '', $wajib = true) {
    echo '<div><label for="' . $id . '">' . $label . ($wajib ? ' *' : '') . '</label><input id="' . $id . '" ' . $attr . ($wajib ? ' data-wajib' : '') . ' autocomplete="off"></div>';
}
$rp = 'class="rp" inputmode="numeric" maxlength="19"';
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="wizard" class="wiz">
<h1>Analisa kredit</h1>
<div class="langkah" aria-label="Langkah">
  <div class="on">1. Data pokok</div><div>2. SLIK</div><div>3. Kualitas</div><div>4. Agunan</div><div>5. Penghasilan</div><div>6. Rekomendasi AO</div><div>7. Hasil</div>
</div>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">
<div class="kartu" id="draft-box" hidden><h2>Analisa yang belum selesai</h2><div id="draft-list"></div></div>
<p class="bantu" id="draft-info" role="status"></p>

<section data-langkah="1">
  <div class="kartu"><h2>Pemohon</h2><div class="grid">
    <?php f('nik', 'NIK (16 digit)', 'inputmode="numeric" maxlength="16"'); f('nama', 'Nama lengkap', 'maxlength="100"');
          f('hp', 'No. HP', 'inputmode="tel" maxlength="30"', false); f('pekerjaan', 'Pekerjaan / usaha', 'maxlength="100"', false); ?>
  </div><div class="grid"><div class="lebar"><label for="alamat">Alamat</label><input id="alamat" maxlength="250"></div></div></div>
  <div class="kartu"><h2>Permohonan kredit</h2><div class="grid">
    <?php f('plafon', 'Plafon (Rp)', $rp); f('tenor', 'Tenor (bulan)', 'type="number" min="1" max="360" step="1"');
          f('bunga', 'Bunga per tahun (%)', 'type="number" min="0" max="100" step="0.01"'); ?>
    <div><label for="metode">Metode bunga</label><select id="metode"><option value="flat">Flat</option><option value="efektif">Efektif</option><option value="anuitas">Anuitas</option></select></div>
    <?php f('tujuan', 'Tujuan penggunaan', 'maxlength="150"', false); ?>
  </div></div>
</section>

<section data-langkah="2" hidden>
  <div class="kartu"><h2>Upload SLIK (IDEB)</h2>
    <p class="bantu">File <code>.txt</code> hasil export IDEB OJK (format JSON). Dipakai untuk menghitung kredit yang masih berjalan.</p>
    <label class="cek"><input type="checkbox" id="tanpa-slik">Tidak ada data SLIK (nasabah belum pernah punya kredit)</label>
    <div id="slik-area"><input type="file" id="slik-file" accept=".txt">
      <div id="slik-info" class="bantu" role="status"></div>
      <div class="tabel-geser"><table class="ringkas" id="slik-tabel"></table></div>
      <p class="bantu">Centang fasilitas yang <b>tetap berjalan</b>. Hilangkan centang untuk kredit yang akan dilunasi / top-up. Cicilan adalah perkiraan flat (plafon awal ÷ tenor + bunga) dan bisa dikoreksi.</p>
      <div id="slik-terjelek" class="bantu"></div></div>
  </div>
  <div class="kartu"><h2>Kredit yang sedang berjalan</h2><div class="grid">
    <?php f('cicilan-lain', 'Total cicilan bank lain (Rp/bulan)', $rp); ?>
    <div><label for="kol">Kolektibilitas terburuk (otomatis dari SLIK) *</label><select id="kol" data-wajib disabled><option value="">Pilih</option><option value="1">1 Lancar / belum ada kredit</option><option value="2">2 Dalam perhatian khusus</option><option value="3">3 Kurang lancar</option><option value="4">4 Diragukan</option><option value="5">5 Macet</option></select></div>
  </div><p class="bantu">Cicilan = jumlah fasilitas yang dicentang. Kolektibilitas = yang paling buruk dari 5 riwayat terjelek di atas (1 jika tidak ada).</p></div>
</section>

<section data-langkah="3" hidden>
  <div class="kartu"><h2>Hasil wawancara / survey</h2><div id="kualitas" role="status">Memuat kriteria...</div>
    <p class="bantu">Total skor: <b id="skor-kualitas">0</b></p></div>
</section>

<section data-langkah="4" hidden>
  <div class="kartu"><h2>Agunan</h2><p class="bantu">Tambahkan semua agunan. Kosongkan jika tanpa agunan.</p>
    <div id="agunan-list"></div>
    <button type="button" id="agunan-tambah">+ Tambah agunan</button>
    <p class="bantu">Total nilai taksiran: Rp <b id="agunan-total">0</b></p></div>
</section>

<section data-langkah="5" hidden>
  <div class="kartu"><h2>Penghasilan &amp; pengeluaran (per bulan)</h2><div class="grid">
    <?php f('omset', 'Omset / penghasilan utama', $rp);
          f('hpp', 'Harga pokok (%) (0 jika gaji)', 'type="number" min="0" max="100" step="0.01" value="0"');
          f('lain', 'Penghasilan lain-lain', $rp, false); f('hidup', 'Biaya hidup', $rp); f('biaya-lain', 'Biaya lain-lain', $rp, false); ?>
  </div></div>
  <div class="kartu"><h2>Perhitungan</h2><table class="ringkas"><tbody id="hitung-ph"></tbody></table></div>
</section>

<section data-langkah="6" hidden>
  <div class="kartu"><label for="rekom">Narasi rekomendasi AO *</label>
    <textarea id="rekom" rows="8" maxlength="3000" style="width:100%" placeholder="Kesimpulan AO berdasarkan hasil wawancara, SLIK, agunan, dan kemampuan bayar."></textarea></div>
</section>

<section data-langkah="7" hidden>
  <div class="kartu"><h2 id="hasil-judul"></h2><p id="hasil-alasan" style="white-space:pre-line"></p>
    <div class="tabel-geser"><table class="ringkas"><tbody id="hasil-rinci"></tbody></table></div></div>
</section>

<p class="galat" id="galat" role="alert"></p>
<div class="aksi"><button type="button" id="kembali" hidden>Kembali</button><button type="button" class="utama" id="lanjut">Lanjut</button><button type="button" id="baru" hidden>Analisa baru</button></div>
</div>
<script src="assets/wizard_analisa.js?v=5"></script>
<?php page_foot();