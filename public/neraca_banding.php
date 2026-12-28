<?php
// Perbandingan saldo akhir hari antara dua tanggal. Menu: web_neraca_banding.
require __DIR__ . '/lib.php';
require __DIR__ . '/neraca_lib.php';
akses_atau_403('web_neraca_banding');

function rp($n) { $s = number_format(abs((float)$n), 0, ',', '.'); return $n < 0 ? "($s)" : $s; }
$t1 = (string)($_GET['t1'] ?? ''); $t2 = (string)($_GET['t2'] ?? '');
$semua = !empty($_GET['semua']);
$err = ''; $d = ['t1' => $t1, 't2' => $t2, 'rows' => []];
try { $d = nrc_api('banding', ['t1' => $t1, 't2' => $t2]); } catch (Throwable $e) { $err = $e->getMessage(); }
$tampil = function ($s) { return $s ? date('d/m/Y', strtotime($s)) : '-'; };

page_head('Perbandingan saldo', 'neraca_banding');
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
<div><h1>Perbandingan saldo</h1><div class="sub">Saldo akhir hari pada dua tanggal.</div></div>
<?php if ($err) echo '<div class="flash err">' . h($err) . '</div>'; ?>
<form class="card baris" method="get">
<label class="f">Dari tanggal<input type="date" name="t1" value="<?= h($d['t1']) ?>"></label>
<label class="f">Sampai tanggal<input type="date" name="t2" value="<?= h($d['t2']) ?>"></label>
<label><input type="checkbox" name="semua" value="1"<?= $semua ? ' checked' : '' ?>> Tampilkan juga yang tidak berubah</label>
<button class="btn primary">Bandingkan</button>
</form>
<?php if (($t1 && $t1 !== $d['t1']) || ($t2 && $t2 !== $d['t2'])): ?>
<div class="flash info">Tidak ada data tepat di tanggal yang dipilih. Yang dipakai: <?= h($tampil($d['t1'])) ?> dan <?= h($tampil($d['t2'])) ?>.</div>
<?php endif; ?>
<div class="card scroll"><table>
<tr><th>Akun</th><th class="n"><?= h($tampil($d['t1'])) ?></th><th class="n"><?= h($tampil($d['t2'])) ?></th><th class="n">Selisih</th><th class="n">%</th></tr>
<?php foreach ($d['rows'] as $r): $beda = (float)$r['b'] - (float)$r['a']; if (!$semua && abs($beda) < 0.01) continue; $induk = in_array($r['daun'], ['f', false, '0', 0], true); ?>
<tr<?= $induk ? ' style="font-weight:700"' : '' ?>><td style="padding-left:<?= 6 + (int)$r['level'] * 3 ?>px"><?= h($r['nomor'] . ' ' . $r['nama']) ?></td>
<td class="n"><?= rp($r['a']) ?></td><td class="n"><?= rp($r['b']) ?></td><td class="n"><?= ($beda > 0 ? '+' : '') . rp($beda) ?></td>
<td class="n"><?= (float)$r['a'] != 0 ? number_format($beda / abs((float)$r['a']) * 100, 2, ',', '.') : '-' ?></td></tr>
<?php endforeach; ?>
</table></div>
</div>
<?php page_foot();
