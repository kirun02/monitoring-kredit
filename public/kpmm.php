<?php
// Estimasi KPMM harian. Menu: web_kpmm (admin/pimpinan; diperiksa juga oleh API).
require __DIR__ . '/lib.php';
require __DIR__ . '/neraca_lib.php';
akses_atau_403('web_kpmm');

function rp($n) { $s = number_format(abs((float)$n), 0, ',', '.'); return $n < 0 ? "($s)" : $s; }
function pc($n) { return number_format((float)$n, 2, ',', '.') . '%'; }
$nama = [1 => 'Kas', 5 => 'Kredit agunan tunai', 6 => 'AYDA lebih dari 1 tahun', 8 => 'Kredit agunan emas', 9 => 'Penempatan pada bank lain',
    12 => 'Sertipikat dengan hak tanggungan', 17 => 'Sertipikat tanpa hak tanggungan', 18 => 'Usaha mikro dan kecil', 19 => 'Kendaraan dengan fidusia',
    21 => 'Kredit/tagihan lainnya', 22 => 'Jatuh tempo atau macet', 23 => 'Aset tetap dan tidak berwujud', 24 => 'AYDA belum 1 tahun', 26 => 'Aset lainnya'];
$err = ''; $d = null; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {          // token CSRF sudah diperiksa lib.php
    try { $ok = nrc_api('ayda', ['ayda' => (array)($_POST['ayda'] ?? [])])['disimpan'] . ' tanggal AYDA disimpan.'; }
    catch (Throwable $e) { $err = $e->getMessage(); }
}
try { $d = nrc_api('kpmm', ['tgl' => (string)($_GET['tgl'] ?? '')]); } catch (Throwable $e) { $err = $err ?: $e->getMessage(); }

page_head('KPMM', 'kpmm');
?>
<style>
.nrc{display:flex;flex-direction:column;gap:16px}.nrc h1,.nrc h2{margin:0}
.nrc .kartu{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}
.nrc .kartu b{display:block;font-size:22px;margin:4px 0}
.nrc table{width:100%;font-variant-numeric:tabular-nums}.nrc .n{text-align:right;white-space:nowrap}
.nrc summary{cursor:pointer;padding:9px 0;border-bottom:1px solid #ddd}
</style>
<div class="nrc">
<div><h1>KPMM</h1><div class="sub">Estimasi untuk pemantauan. Angka resmi tetap dari CBS dan laporan ke OJK.</div></div>
<form class="card" method="get" style="display:flex;gap:12px;align-items:flex-end">
<label class="f">Tanggal<input type="date" name="tgl" value="<?= h($d['tgl'] ?? '') ?>"></label><button class="btn primary">Tampilkan</button>
<?php if ($d): ?><a class="btn" target="_blank" href="kpmm_pdf.php?tgl=<?= h($d['tgl']) ?>">Cetak PDF</a> <a class="btn" href="api/export_kpmm.php?tgl=<?= h($d['tgl']) ?>">Unduh Excel</a><?php endif; ?></form>
<?php if ($err) echo '<div class="flash err">' . h($err) . '</div>'; if ($ok) echo '<div class="flash ok">' . h($ok) . '</div>'; if ($d):
$modal = $d['inti'] + $d['pelengkap']; $atmr = (float)$d['atmr']; $selisih = $d['inti'] - 6000000000; ?>
<div class="flash info">Perkiraan posisi <?= h(date('d/m/Y', strtotime($d['tgl']))) ?>, nominatif kredit posisi <?= h(date('d/m/Y', strtotime($d['tgl_nominatif']))) ?>.</div>
<?php foreach ($d['warn'] as $w) echo '<div class="flash info">' . h($w) . '</div>'; ?>
<div class="kartu">
<div class="card"><span class="muted">Rasio KPMM (min. 12%)</span><b><?= $atmr ? pc($modal / $atmr * 100) : '-' ?></b></div>
<div class="card"><span class="muted">Rasio modal inti (min. 8%)</span><b><?= $atmr ? pc($d['inti'] / $atmr * 100) : '-' ?></b></div>
<div class="card"><span class="muted">Modal inti</span><b><?= rp($d['inti']) ?></b><span class="muted"><?= $selisih < 0 ? 'Kurang ' : 'Lebih ' ?><?= rp(abs($selisih)) ?> dari Rp6 miliar</span></div>
<div class="card"><span class="muted">ATMR</span><b><?= rp($atmr) ?></b></div>
</div>
<div class="card"><h2>Modal</h2><table>
<?php foreach ($d['modal'] + ['Modal inti' => $d['inti'], 'Modal pelengkap (PPKA umum)' => $d['pelengkap'], 'Jumlah modal' => $modal] as $l => $v): ?>
<tr><td><?= h($l) ?></td><td class="n"><?= rp($v) ?></td></tr><?php endforeach; ?></table></div>
<?php if ($d['ayda']): ?><form class="card" method="post"><h2>Tanggal pengambilalihan AYDA</h2>
<input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
<div class="scroll"><table><tr><th>Akun</th><th class="n">Nilai</th><th>Tanggal diambil alih</th></tr>
<?php foreach ($d['ayda'] as $a): ?><tr><td><?= h($a['nomor'] . ' ' . $a['nama']) ?></td><td class="n"><?= rp($a['nilai']) ?></td>
<td><input type="date" name="ayda[<?= h($a['nomor']) ?>]" value="<?= h($a['tgl_ambil']) ?>" max="<?= date('Y-m-d') ?>"></td></tr><?php endforeach; ?>
</table></div><button class="btn primary">Simpan tanggal</button></form><?php endif; ?>
<div class="card"><h2>ATMR per pos</h2>
<?php foreach ($d['pos'] as $p): $isi = array_filter($d['rek'], function ($r) use ($p) { return (int)$r['pos'] === (int)$p['pos']; }); ?>
<details><summary><b><?= rp($p['atmr']) ?></b> · <?= h($p['pos'] . '. ' . $nama[$p['pos']]) ?> · nominal <?= rp($p['nominal']) ?> · CKPN <?= rp($p['ckpn']) ?> · bobot <?= (int)$p['bobot'] ?>%</summary>
<?php if ($isi): ?><div class="scroll"><table><tr><th>No. rekening</th><th>Nama</th><th>Kolek</th><th>Jatuh tempo</th><th>Agunan/ikatan</th><th class="n">Baki debet</th></tr>
<?php foreach ($isi as $r): ?><tr><td><?= h($r['norek']) ?></td><td><?= h($r['nama']) ?></td><td><?= h($r['kolek']) ?></td><td><?= h($r['tgl_tempo']) ?></td><td><?= h($r['agunan'] ?? '(tanpa agunan)') ?></td><td class="n"><?= rp($r['bakidebet']) ?></td></tr><?php endforeach; ?>
</table></div><?php endif; ?></details>
<?php endforeach; ?></div>
<?php endif; ?>
</div>
<?php page_foot();