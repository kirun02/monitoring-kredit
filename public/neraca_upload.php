<?php
// Upload neraca (perkiraan + jurnal harian). Menu: web_upload_neraca. API hanya menerima admin/pimpinan.
require __DIR__ . '/lib.php';
require __DIR__ . '/neraca_lib.php';
akses_atau_403('web_upload_neraca');

$info = ''; $err = ''; $warn = []; $tgl = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {          // token CSRF sudah diperiksa lib.php
    try {
        foreach (['neraca', 'jurnal'] as $f) if (($_FILES[$f]['error'] ?? 1) !== 0) throw new RuntimeException('Pilih kedua file.');
        $tgl = (string)($_POST['tgl'] ?? '');
        $r = nrc_api('unggah', ['tgl' => $tgl, 'simpan' => ($_POST['aksi'] ?? '') === 'simpan',
            'neraca' => array_map(function ($x) { foreach (['saldo1', 'debet', 'kredit', 'saldo2'] as $k) $x[$k] = angka($x[$k] ?? 0); return $x; }, baca_xls($_FILES['neraca']['tmp_name'])),
            'jurnal' => array_map(function ($x) { foreach (['debet', 'kredit'] as $k) $x[$k] = angka($x[$k] ?? 0); return $x; }, baca_xls($_FILES['jurnal']['tmp_name']))]);
        $info = $r['info']; $warn = $r['warn'];
    } catch (Throwable $e) { $err = $e->getMessage(); }
}
page_head('Upload neraca', 'upload_neraca');
?>
<style>
.nrc{display:flex;flex-direction:column;gap:16px}.nrc h1,.nrc h2{margin:0}
.nrc .baris{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end}
.nrc .kartu{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
.nrc .kartu b{display:block;font-size:22px;margin:4px 0;font-variant-numeric:tabular-nums}
.nrc table{width:100%;font-variant-numeric:tabular-nums}.nrc .n{text-align:right;white-space:nowrap}
.nrc details{border-bottom:1px solid #ddd}.nrc summary{cursor:pointer;padding:9px 0}
</style>
<div class="nrc">
<div><h1>Upload neraca</h1><div class="sub">Pilih file perkiraan dan jurnal harian untuk tanggal yang sama. Unggah ulang tanggal yang sama akan mengganti datanya.</div></div>
<?php if ($err) echo '<div class="flash err">' . h($err) . '</div>'; if ($info) echo '<div class="flash ok">' . h($info) . '</div>'; ?>
<?php if ($warn): ?><details class="card"><summary><b><?= count($warn) ?> selisih</b> (klik untuk melihat)</summary><?php foreach ($warn as $w) echo '<div>' . h($w) . '</div>'; ?></details><?php endif; ?>

<form class="card" method="post" enctype="multipart/form-data">
<input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
<div class="baris">
<label class="f">Tanggal jurnal<input type="date" name="tgl" value="<?= h($tgl) ?>" required></label>
<label class="f">File perkiraan (.xls)<input type="file" name="neraca" accept=".xls" required></label>
<label class="f">File jurnal harian (.xls)<input type="file" name="jurnal" accept=".xls" required></label>
<button class="btn primary" name="aksi" value="cek">Cek dulu</button>
<button class="btn" name="aksi" value="simpan">Simpan</button>
</div>
</form>

</div>
<?php page_foot();
