<?php
// Mutasi harian dan transaksi besar. Menu: web_neraca (admin/pimpinan; diperiksa juga oleh API).
require __DIR__ . '/lib.php';
require __DIR__ . '/neraca_lib.php';
akses_atau_403('web_neraca');

function rp($n) { $s = number_format(abs((float)$n), 0, ',', '.'); return $n < 0 ? "($s)" : $s; }
$err = ''; $tgl = (string)($_GET['tgl'] ?? '');
$d = ['tgl' => $tgl, 'kartu' => [], 'gerak' => [], 'jurnal' => []];
try { $d = nrc_api('lihat', ['tgl' => $tgl]); } catch (Throwable $e) { $err = $err ?: $e->getMessage(); }
$tgl = $d['tgl']; $kartu = $d['kartu']; $gerak = $d['gerak'];
$min = max(0, (float)($_GET['min'] ?? 10000000));
$akunPilih = (string)($_GET['akun'] ?? '');
$bukti = [];
foreach ($d['jurnal'] as $r) $bukti[$r['bukti']][] = $r;
$tampil = array_filter($bukti, fn($b) => $akunPilih !== '' ? in_array($akunPilih, array_column($b, 'nomor')) : array_sum(array_column($b, 'debet')) >= $min);
uasort($tampil, fn($a, $b) => array_sum(array_column($b, 'debet')) <=> array_sum(array_column($a, 'debet')));
function sisi($b, $k) { return implode(', ', array_unique(array_map(fn($r) => $r['nama'] ?? $r['nomor'], array_filter($b, fn($r) => $r[$k] != 0)))); }

page_head('Mutasi harian', 'neraca');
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
<div><h1>Mutasi harian</h1><div class="sub">Transaksi besar dan akun yang bergerak pada satu tanggal.</div></div>

<?php if ($err) echo '<div class="flash err">' . h($err) . '</div>'; ?>

<form class="card baris" method="get">
<label class="f">Lihat tanggal<input type="date" name="tgl" value="<?= h($tgl) ?>"></label>
<label class="f">Transaksi besar mulai (Rp)<input type="number" name="min" value="<?= h($min) ?>" min="0" step="1000000"></label>
<button class="btn">Tampilkan</button>
</form>

<?php if (!$gerak): ?><div class="card muted">Belum ada data untuk tanggal ini. Unggah lewat menu Upload neraca.</div>
<?php else: ?>
<div class="kartu"><?php foreach ($kartu as $l => $k): ?><div class="card"><span class="muted"><?= h($l) ?></span><b><?= rp($k['akhir']) ?></b><span class="muted"><?= $k['naik'] > 0 ? 'Naik ' . rp($k['naik']) : ($k['naik'] < 0 ? 'Turun ' . rp(abs($k['naik'])) : 'Tetap') ?></span></div><?php endforeach; ?></div>

<div class="card"><h2><?= $akunPilih !== '' ? 'Jurnal akun ' . h($akunPilih) : 'Transaksi besar: dari mana ke mana' ?></h2>
<?php if (!$tampil) echo '<p>Tidak ada transaksi.</p>'; foreach ($tampil as $no => $b): ?>
<details><summary><b><?= rp(array_sum(array_column($b, 'debet'))) ?></b> <?= h(sisi($b, 'kredit')) ?> ke <?= h(sisi($b, 'debet')) ?> (<?= h($no) ?>)</summary>
<div class="scroll"><table><tr><th>Akun</th><th>Keterangan</th><th class="n">Debet</th><th class="n">Kredit</th></tr>
<?php foreach ($b as $r): ?><tr><td><?= h($r['nomor'] . ' ' . $r['nama']) ?></td><td><?= h($r['keterangan']) ?></td><td class="n"><?= rp($r['debet']) ?></td><td class="n"><?= rp($r['kredit']) ?></td></tr><?php endforeach; ?>
</table></div></details>
<?php endforeach; ?>

</div>

<div class="card"><h2>Akun yang bergerak</h2>
<div class="scroll"><table><tr><th>Akun</th><th class="n">Saldo awal</th><th class="n">Debet</th><th class="n">Kredit</th><th class="n">Saldo akhir</th></tr>
<?php foreach ($gerak as $r): ?><tr><td><a href="?tgl=<?= h($tgl) ?>&amp;akun=<?= h($r['nomor']) ?>"><?= h($r['nomor'] . ' ' . $r['nama']) ?></a></td><?php foreach (['saldo1', 'debet', 'kredit', 'saldo2'] as $k) echo '<td class="n">' . rp($r[$k]) . '</td>'; ?></tr><?php endforeach; ?>
</table></div></div>
<?php endif; ?>
</div>
<?php page_foot();