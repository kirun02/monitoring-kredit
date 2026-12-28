<?php
/** Wizard analisa kredit 7 langkah. Sejajar dengan wizard_riplay.php. Semua data lewat api/api_wiz_analisa.php (backend: Analisa.php). Menu: web_wizard_analisa. */
require __DIR__ . '/lib.php';
page_head('Analisa kredit', 'wizard_analisa');

function f($id, $label, $attr = '', $wajib = true) {
    echo '<div><label for="' . $id . '">' . $label . ($wajib ? ' *' : '') . '</label><input id="' . $id . '" ' . $attr . ($wajib ? ' data-wajib' : '') . ' autocomplete="off"></div>';
}
$rp = 'class="rp" inputmode="numeric" maxlength="19"';
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="wizard" class="wiz">
<h1>Analisa kredit <small id="kode-badge"></small></h1>
<p class="galat" id="info-kembali"></p>
<div class="langkah" aria-label="Langkah">
  <div class="on">1. Data pokok</div><div>2. SLIK</div><div>3. Wawancara</div><div>4. Agunan</div><div>5. Penghasilan</div><div>6. Rekomendasi AO</div><div>7. Hasil</div>
</div>
<input type="hidden" id="csrf" value="<?= h(csrf_token()) ?>">

<section data-langkah="1">
  <div class="kartu"><h2>Produk &amp; permohonan</h2><div class="grid">
    <div><label for="produk-cbs">Produk CBS *</label><select id="produk-cbs" data-wajib><option value="">- pilih -</option><option value="berjangka_tetap">KREDIT BERJANGKA TETAP - POKOK</option><option value="angsuran_efektif">KREDIT ANGSURAN EFEKTIF - POKOK</option></select></div>
    <div><label for="produk">Produk *</label><select id="produk" data-wajib><option value="">Memuat...</option></select></div>
    <?php f('plafon', 'Plafon (Rp)', $rp); f('tenor', 'Tenor (bulan)', 'type="number" min="1" max="360" step="1"');
          f('bunga', 'Bunga per bulan (%)', 'type="number" min="0" max="9" step="0.0001"'); ?>
    <div><label for="metode">Metode bunga (otomatis)</label><select id="metode" disabled><option value=""></option><option value="bullet">Efektif, bunga tetap, pokok di akhir</option><option value="anuitas">Anuitas (angsuran efektif)</option><option value="flat">Flat (data lama)</option><option value="efektif">Efektif (data lama)</option></select></div>
    <?php f('tujuan', 'Tujuan penggunaan', 'maxlength="150"', false); ?>
  </div><p class="bantu" id="batas-info"></p></div>
  <div class="kartu"><h2>Pemohon</h2><div class="grid">
    <?php f('nik', 'NIK (16 digit)', 'inputmode="numeric" maxlength="16"'); f('nama', 'Nama lengkap', 'maxlength="100"');
          f('hp', 'No. HP', 'inputmode="tel" maxlength="30"', false); f('pekerjaan', 'Pekerjaan / usaha', 'maxlength="100"', false); ?>
  </div><div class="grid"><div class="lebar"><label for="alamat">Alamat</label><input id="alamat" maxlength="250"></div></div>
  <div class="grid"><?php f('latitude', 'Latitude (opsional)', 'inputmode="decimal" maxlength="12"', false); f('longitude', 'Longitude (opsional)', 'inputmode="decimal" maxlength="12"', false); ?>
    <div><label>&nbsp;</label><button type="button" id="lokasi-pemohon" class="edit-only">Ambil lokasi saat ini</button></div></div>
  <p class="bantu" id="lokasi-pemohon-info">Boleh dikosongkan. Koordinat diambil dari posisi perangkat saat tombol diklik.</p></div>
  <div class="kartu"><h2>Kontak darurat</h2><div class="grid">
    <?php f('kontak-nama', 'Nama kontak darurat', 'maxlength="100"'); f('kontak-hubungan', 'Hubungan', 'maxlength="40"', false); f('kontak-hp', 'No. HP kontak darurat', 'inputmode="tel" maxlength="30"'); ?>
  </div></div>
  <div class="kartu"><h2>Data tambahan untuk nota usulan (opsional)</h2><div class="grid">
    <?php f('tempat-lahir', 'Tempat lahir', 'maxlength="60"', false); ?>
    <div><label for="tgl-lahir">Tanggal lahir</label><input id="tgl-lahir" type="date"></div>
    <?php f('nama-usaha', 'Nama usaha', 'maxlength="100"', false); ?>
    <div><label for="hubungan-bank">Hubungan dengan bank</label><select id="hubungan-bank"><option value="">- pilih -</option><option value="baru">Nasabah baru</option><option value="lama">Nasabah lama</option></select></div>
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
  <div class="kartu"><h2>Ringkasan</h2>
    <p>Cicilan kredit berjalan: <b id="cicilan-info">Rp 0</b>/bulan &middot; Baki berjalan: <b id="baki-info">Rp 0</b></p>
    <p>Kolektibilitas terburuk: <b id="kol-info">1</b> <span class="bantu">(dari 5 riwayat terjelek di atas; 1 jika tidak ada)</span></p></div>
</section>

<section data-langkah="3" hidden>
  <div class="kartu"><h2>Hasil wawancara / survey</h2>
    <p class="bantu">Makin tinggi nilai jawaban, makin baik. Semua kriteria wajib dijawab.</p>
    <div id="kualitas" role="status">Memuat kriteria...</div></div>
</section>

<section data-langkah="4" hidden>
  <div class="kartu"><h2>Agunan</h2>
    <p class="bantu">Tambahkan semua agunan. Simpan agunan dulu agar foto bisa diunggah (seret foto ke kotak di tiap agunan).</p>
    <div id="agunan-list"></div>
    <button type="button" id="agunan-tambah" class="edit-only">+ Tambah agunan</button>
    <button type="button" id="agunan-simpan" class="edit-only">Simpan agunan</button>
    <p class="bantu">Total nilai agunan: Rp <b id="agunan-total">0</b></p></div>
</section>

<section data-langkah="5" hidden>
  <div class="kartu"><h2>Penghasilan &amp; pengeluaran (per bulan)</h2><div class="grid">
    <?php f('omset', 'Omset / penghasilan utama', $rp);
          f('hpp', 'Harga pokok (%) (0 jika gaji)', 'type="number" min="0" max="100" step="0.01" value="0"');
          f('lain', 'Penghasilan lain-lain', $rp, false); f('hidup', 'Biaya hidup', $rp); f('biaya-lain', 'Biaya lain-lain', $rp, false); ?>
  </div></div>
  <div class="kartu"><h2>Neraca sederhana</h2><div class="grid">
    <?php f('piutang', 'Piutang', $rp, false); f('persediaan', 'Persediaan', $rp, false); f('asl', 'Kas, bank &amp; aset lancar lainnya', $rp, false);
          f('aset-tetap', 'Aset tetap (total)', $rp, false); f('kewajiban', 'Total kewajiban', $rp, false); f('ekuitas', 'Ekuitas (modal)', $rp, false); ?>
  </div><p class="bantu" id="neraca-info"></p></div>
  <div class="kartu"><h2>Kebutuhan kredit (opsional)</h2><div class="grid">
    <?php f('kebutuhan-modal', 'Kebutuhan modal total', $rp, false); f('dana-sendiri', 'Dana sendiri', $rp, false); ?>
  </div><p class="bantu" id="kebutuhan-info"></p></div>
  <div class="kartu"><h2>Rincian biaya rumah tangga (opsional)</h2>
    <p class="bantu">Bila diisi, <b>Biaya hidup</b> di atas dihitung otomatis dari jumlah rincian ini.</p><div class="grid">
    <?php f('rh-hp', 'Biaya HP', $rp, false); f('rh-listrik', 'Listrik', $rp, false); f('rh-makan', 'Makan sehari-hari', $rp, false); f('rh-pendidikan', 'Pendidikan', $rp, false);
          f('rh-wifi', 'Wifi', $rp, false); f('rh-bbm', 'Transportasi (BBM)', $rp, false); f('rh-lain', 'Biaya lain-lain', $rp, false); ?>
  </div></div>
  <div class="kartu"><h2>Perhitungan (perkiraan, hasil resmi dihitung server)</h2><table class="ringkas"><tbody id="hitung-ph"></tbody></table></div>
</section>

<section data-langkah="6" hidden>
  <div class="kartu"><h2>Narasi untuk nota usulan (opsional)</h2>
    <label for="aspek-usaha">Aspek usaha (sejarah, operasional, omzet, lokasi)</label><textarea id="aspek-usaha" rows="5" maxlength="2000" style="width:100%"></textarea>
    <label for="aspek-keluarga">Aspek keluarga</label><textarea id="aspek-keluarga" rows="3" maxlength="2000" style="width:100%"></textarea>
    <label for="trade-checking">Trade checking</label><textarea id="trade-checking" rows="3" maxlength="1500" style="width:100%"></textarea>
    <div class="grid"><div><label for="usulan-provisi">Usulan provisi (%)</label><input id="usulan-provisi" type="number" min="0" max="100" step="any"></div>
      <div><label for="usulan-admin">Usulan administrasi (%)</label><input id="usulan-admin" type="number" min="0" max="100" step="any"></div></div></div>
  <div class="kartu"><label for="rekom">Narasi rekomendasi AO *</label>
    <textarea id="rekom" rows="8" maxlength="3000" style="width:100%" placeholder="Kesimpulan AO berdasarkan wawancara, SLIK, agunan, dan kemampuan bayar."></textarea></div>
</section>

<section data-langkah="7" hidden>
  <div class="kartu"><h2 id="hasil-judul">Memuat hasil...</h2><p id="hasil-ringkas" style="white-space:pre-line"></p>
    <div class="tabel-geser"><table class="ringkas" id="hasil-tabel"></table></div></div>
  <div class="kartu" id="deviasi-box" hidden><h2>Ajukan deviasi</h2>
    <p class="bantu">Analisa ditolak sistem. Deviasi diajukan ke pemutus (komite) untuk diperiksa.</p>
    <label for="deviasi-alasan">Alasan deviasi *</label><textarea id="deviasi-alasan" rows="4" maxlength="1000" style="width:100%"></textarea>
    <button type="button" id="deviasi-kirim">Ajukan deviasi</button></div>
</section>

<p class="galat" id="galat" role="alert"></p>
<div class="aksi"><button type="button" id="kembali" hidden>Kembali</button><button type="button" class="utama" id="lanjut">Lanjut</button><button type="button" id="baru" hidden>Analisa baru</button></div>
</div>
<script src="assets/wizard_analisa.js?v=12"></script>
<?php page_foot();