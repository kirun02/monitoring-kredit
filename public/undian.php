<?php
/**
 * Halaman Undian. Letak: sejajar dengan lib.php / login.php (folder public).
 * Kepala halaman, sidebar, dan cek login dari lib.php (page_head). Data dan aturan dari API lewat undian_api.php.
 * File pendamping: assets/undian.css, assets/undian.js, undian_api.php
 */
require __DIR__ . '/lib.php';

// 'undian' = kunci menu. Agar halaman ikut dikunci oleh hak akses menu, daftarkan 'undian' di AKTIF_KE_KODE (akses_lib.php)
// dan tambahkan baris di m_menu. Tanpa itu halaman terbuka untuk semua yang login, tetapi API tetap menolak peran yang tidak berhak.
page_head('Undian', 'undian');
?>
<link rel="stylesheet" href="assets/undian.css?v=2">

<div class="un">

    <div class="un-bar">
        <div>
            <h1 style="margin:0">Undian <span id="unNama"></span></h1>
            <div class="sub">Peserta: rekening dengan kode produk <b id="unPrefix">-</b></div>
        </div>
        <div class="un-stat">
            <div>Peserta<br><b id="unPeserta">-</b></div>
            <div>Belum menang<br><b id="unSisa">-</b></div>
        </div>
    </div>

    <div id="unPesan" class="un-pesan"></div>

    <section class="card un-panggung" aria-live="polite">
        <div class="un-label" id="unLabel">Ketik nama hadiah, lalu tekan Tarik</div>
        <div class="un-roll" id="unRoll">&nbsp;</div>
        <div class="un-nama" id="unPemenang">&nbsp;</div>
        <div class="un-hasil" id="unHasil"></div>
    </section>

    <section class="card un-kontrol" id="unKontrol">
        <div class="sub">Pilih hadiah di bawah (sisa jatah tampil di tiap tombol), atau ketik nama hadiah secara manual.</div>
        <div class="un-hadiah" id="unHadiah" role="group" aria-label="Hadiah yang sudah pernah diundi"></div>
        <div class="un-aksi">
            <label class="f">Nama hadiah
                <input type="text" id="unNamaHadiah" maxlength="60" autocomplete="off">
            </label>
            <label class="f">Jumlah pemenang sekali tarik
                <input type="number" id="unJumlah" min="1" value="1" inputmode="numeric">
            </label>
            <button class="btn primary" id="unTarik" type="button" style="height:44px;padding:0 22px" disabled>Tarik pemenang</button>
        </div>
    </section>

    <section class="card">
        <div class="un-bar" style="margin-bottom:8px">
            <h2 style="margin:0">Daftar pemenang</h2>
            <button class="btn un-noprint" type="button" id="unCetak">Cetak</button>
        </div>
        <div class="un-tabel">
            <table>
                <thead>
                    <tr><th>No</th><th>Hadiah</th><th>Nama</th><th>Rekening</th><th>Waktu</th><th>Status</th><th class="un-noprint"></th></tr>
                </thead>
                <tbody id="unTabel"><tr><td colspan="7">Memuat…</td></tr></tbody>
            </table>
        </div>
    </section>

</div>

<script src="assets/undian.js?v=5" data-csrf="<?= h(csrf_token()) ?>"></script>
<?php page_foot();