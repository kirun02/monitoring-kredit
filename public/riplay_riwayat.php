<?php
/** Riwayat RIPLAY (DataTables). Data lewat api/api_wiz_riplay.php. */
require __DIR__ . '/lib.php';
$staff = (string)((auth_user() ?? [])['staff'] ?? '');
page_head('Riwayat RIPLAY', 'riwayat_riplay');
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="assets/wizard_riplay.css?v=8">
<style>
    #riwayat.wiz { width: 100%; max-width: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 20px; }
    #riwayat .saring { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; }
    #riwayat .saring input, #riwayat .saring select, #riwayat .dataTables_filter input { width: auto; }
    #riwayat dialog input { width: 100%; }
</style>

<div id="riwayat" class="wiz">
    <div><h1>Riwayat RIPLAY</h1></div>

    <div class="card saring">
        <label class="f">Dari tanggal<input type="date" id="tgl1"></label>
        <label class="f">Sampai tanggal<input type="date" id="tgl2"></label>
        <label class="f">Produk<select id="f-produk"></select></label>
        <button type="button" class="utama" id="tampilkan">Tampilkan</button>
        <a class="tombol" href="wizard_riplay.php">+ Buat RIPLAY</a>
    </div>

    <div class="card">
        <p class="galat" id="err" role="alert"></p>
        <div class="tabel-geser">
            <table id="tbl-riwayat" class="display" style="width:100%">
                <thead><tr><th>Nomor</th><th>Tanggal</th><th>Nasabah</th><th>Jenis RIPLAY</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody id="isi"></tbody>
            </table>
        </div>
    </div>
    <dialog id="dlg"></dialog>
</div>

<script>window.WIZ_RIPLAY = <?= json_encode(['csrf' => csrf_token(), 'staff' => $staff], JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="assets/riplay.js?v=5"></script>
<script src="assets/wizard_riplay.js?v=6"></script>
<?php page_foot();