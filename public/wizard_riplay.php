<?php
/** Buat RIPLAY. Letak: sejajar dengan kunjungan.php. Semua data lewat api/api_wiz_riplay.php. Hak akses: kode menu web_wizard_riplay (kunci 'wizard_riplay' di AKTIF_KE_KODE, akses_lib.php). */
require __DIR__ . '/lib.php';

$u     = auth_user() ?? [];
$nama  = (string)($u['nama'] ?? ($u['username'] ?? ''));
$staff = (string)($u['staff'] ?? '');

page_head('Buat RIPLAY', 'wizard_riplay');
?>
<link rel="stylesheet" href="assets/wizard_riplay.css?v=10">
<div id="wizard" class="wiz">
<h1>Buat RIPLAY</h1>
  <div class="langkah" aria-label="Langkah">
    <div class="on">1. Data nasabah (KYC)</div><div>2. Produk</div><div>3. Review</div><div>4. Simpan &amp; cetak</div>
  </div>

  <!-- 1. Data nasabah -->
  <section data-langkah="1">
    <div class="kartu">
      <h2>Cari nasabah</h2>
      <div class="baris">
        <div><label for="nik">NIK (16 digit) *</label><input id="nik" inputmode="numeric" maxlength="16" autocomplete="off"></div>
        <button type="button" id="btn-cari">Cari data</button>
      </div>
      <p class="bantu" id="info-cari"></p>
    </div>
    <div class="kartu">
      <h2>Identitas</h2>
      <div class="grid">
        <div><label for="nama">Nama lengkap *</label><input id="nama" maxlength="100"></div>
        <div><label for="hp">No. HP</label><input id="hp" inputmode="tel" maxlength="30"></div>
        <div><label for="cif">Nomor CIF (jika ada)</label><input id="cif" maxlength="40"></div>
      </div>
      <div class="grid"><div class="lebar"><label for="alamat">Alamat</label><input id="alamat" maxlength="250"></div></div>
      <div class="grid">
        <div><label for="kawin">Status perkawinan</label>
          <select id="kawin"><option value="">Pilih</option><option value="belum">Belum menikah</option><option value="menikah">Menikah</option><option value="cerai_hidup">Cerai hidup</option><option value="cerai_mati">Cerai mati</option></select></div>
        <div><label for="kerja">Pekerjaan / usaha</label><input id="kerja" maxlength="100"></div>
        <div><label for="hasil">Penghasilan (Rp)</label><input id="hasil" class="wz-rp" inputmode="numeric" autocomplete="off"></div>
      </div>
    </div>
    <div class="kartu">
      <h2>Foto data diri</h2>
      <div class="grid">
        <div class="foto-isi">
          <label for="f-ktp">Foto KTP *</label>
          <label class="foto-zone" for="f-ktp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><b>Ambil Foto KTP</b><span>Ketuk untuk membuka kamera (di komputer: pilih file)</span></label>
          <input type="file" id="f-ktp" accept="image/*" capture="environment" hidden>
          <div class="foto-prev" hidden><img alt="Pratinjau foto ktp"><button type="button">Hapus foto</button></div>
        </div>
        <div class="foto-isi">
          <label for="f-wajah">Foto wajah nasabah *</label>
          <label class="foto-zone" for="f-wajah"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><b>Ambil Foto Wajah</b><span>Ketuk untuk membuka kamera (di komputer: pilih file)</span></label>
          <input type="file" id="f-wajah" accept="image/*" capture="user" hidden>
          <div class="foto-prev" hidden><img alt="Pratinjau foto wajah nasabah"><button type="button">Hapus foto</button></div>
        </div>
        <div class="foto-isi">
          <label for="f-wktp">Foto nasabah memegang KTP (opsional)</label>
          <label class="foto-zone" for="f-wktp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><b>Ambil Foto dengan KTP</b><span>Ketuk untuk membuka kamera (di komputer: pilih file)</span></label>
          <input type="file" id="f-wktp" accept="image/*" capture="user" hidden>
          <div class="foto-prev" hidden><img alt="Pratinjau foto nasabah memegang ktp"><button type="button">Hapus foto</button></div>
        </div>
      </div>
      <p class="bantu">Foto diperkecil otomatis. Pastikan tulisan dan wajah terlihat jelas.</p>
      <label class="cek"><input type="checkbox" id="setuju">Nasabah sudah diberi penjelasan dan menyetujui pengambilan serta penyimpanan data dan foto untuk keperluan layanan bank.</label>
    </div>
    <p class="galat" id="err1" role="alert"></p>
    <div class="aksi"><button type="button" class="utama" id="lanjut1">Lanjut: pilih produk</button></div>
  </section>

  <!-- 2. Produk -->
  <section data-langkah="2" hidden>
    <div class="kartu">
      <h2>Jenis RIPLAY</h2>
      <label for="produk">Produk *</label><select id="produk"></select>
    </div>
    <div class="kartu">
      <h2 id="judul-isian">Isian</h2>
      <div class="grid" id="isian"></div>
    </div>
    <p class="galat" id="err2" role="alert"></p>
    <div class="aksi"><button type="button" id="kembali2">Kembali</button><button type="button" class="utama" id="lanjut2">Lanjut: review</button></div>
  </section>

  <!-- 3. Review -->
  <section data-langkah="3" hidden>
    <div class="kartu"><h2>Ringkasan</h2><div class="tabel-geser"><table class="ringkas"><tbody id="ringkas"></tbody></table></div></div>
    <div class="kartu">
      <h2>Penandatanganan</h2>
      <div class="grid">
        <div><label for="petugas">Petugas</label><input id="petugas" value="<?= h($nama) ?>" readonly></div>
        <div><label for="tanggal">Tanggal</label><input id="tanggal" type="date"></div>
      </div>
    </div>
    <div class="kartu">
      <h2>Tanda tangan</h2>
      <label class="cek"><input type="checkbox" id="baca">Nasabah sudah membaca ringkasan dan dokumen RIPLAY.</label>
      <div class="ttd-tiga">
        <div><h3>Nasabah</h3><div class="pad-kotak"><canvas class="pad" id="pad-nasabah"></canvas><span class="petunjuk">Tanda tangan di sini</span></div><button type="button" data-ulang="nasabah">Ulangi</button></div>
        <div><h3>Petugas</h3><div class="pad-kotak"><canvas class="pad" id="pad-petugas"></canvas><span class="petunjuk">Tanda tangan di sini</span></div><button type="button" data-ulang="petugas">Ulangi</button></div>
      </div>
    </div>
    <p class="galat" id="err3" role="alert"></p>
    <div class="aksi"><button type="button" id="kembali3">Kembali</button><button type="button" id="btn-preview">Preview PDF</button><button type="button" class="utama" id="btn-simpan">Simpan</button></div>
  </section>

  <!-- 4. Simpan & cetak -->
  <section data-langkah="4" hidden>
    <div class="kartu sukses">
      <h2>RIPLAY tersimpan</h2>
      <div class="nomor" id="no-dokumen"></div>
      <p class="bantu">Data, foto, dan tanda tangan sudah tersimpan.</p>
      <p class="galat" id="err4" role="alert"></p>
      <div class="aksi" style="justify-content:center">
        <button type="button" id="btn-cetak">Cetak PDF</button>
        <a class="tombol" href="wizard_riplay_riwayat.php">Lihat riwayat</a>
        <button type="button" class="utama" id="btn-baru">Buat RIPLAY lagi</button>
      </div>
    </div>
  </section>
</div>

<script>window.WIZ_RIPLAY = <?= json_encode(['csrf' => csrf_token(), 'staff' => $staff, 'petugas' => $nama], JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="assets/riplay.js"></script>   <!-- pembantu lama: RIPLAY.simulasi() -->
<script src="assets/wizard_riplay.js?v=10"></script>
<?php page_foot();