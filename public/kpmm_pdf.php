<?php
// Cetak ATMR + KPMM (PDF, mPDF). Data dari API yang sama dengan kpmm.php.
require __DIR__ . '/lib.php';
require __DIR__ . '/neraca_lib.php';
akses_atau_403('web_kpmm');
require_once __DIR__ . '/export_lib.php';
export_siap();                                    // muat autoload Composer (PhpSpreadsheet dan mPDF)
if (!class_exists('Mpdf\\Mpdf')) exit('mPDF belum terpasang. Jalankan: composer require mpdf/mpdf');

function rp($n) { $s = number_format(abs((float)$n), 0, ',', '.'); return $n < 0 ? "($s)" : $s; }
try { $d = nrc_api('kpmm', ['tgl' => (string)($_GET['tgl'] ?? '')]); }
catch (Throwable $e) { http_response_code(422); exit(h($e->getMessage())); }

$nama = [1 => 'Kas', 2 => 'Surat berharga Bank Indonesia', 3 => 'Surat berharga Pemerintah Pusat', 4 => 'Surat berharga Pemerintah Daerah',
    5 => 'Kredit dengan agunan tunai', 6 => 'AYDA lebih dari 1 tahun', 7 => 'Properti terbengkalai lebih dari 1 tahun', 8 => 'Kredit dengan agunan emas perhiasan',
    9 => 'Penempatan pada bank lain', 10 => 'Kredit kepada/dijamin bank lain atau Pemda', 11 => 'Bagian kredit dijamin BUMN/BUMD penjamin',
    12 => 'Kredit agunan tanah/bangunan bersertipikat dengan HT', 13 => 'Kredit kepada BUMN/BUMD', 14 => 'Dijamin BUMN/BUMD tanpa persyaratan',
    15 => 'Dijamin asuransi swasta', 16 => 'Kredit pegawai atau pensiunan', 17 => 'Kredit agunan tanah/bangunan bersertipikat tanpa HT',
    18 => 'Kredit usaha mikro dan kecil', 19 => 'Kredit agunan kendaraan/mesin dengan fidusia', 20 => 'Penyertaan modal', 21 => 'Tagihan atau kredit lain',
    22 => 'Kredit jatuh tempo atau macet', 23 => 'Aset tetap, inventaris, aset tidak berwujud', 24 => 'AYDA belum 1 tahun',
    25 => 'Properti terbengkalai belum 1 tahun', 26 => 'Aset lainnya'];
$pos = array_column($d['pos'], null, 'pos');
$atmr = (float)$d['atmr']; $inti = (float)$d['inti']; $modal = $inti + (float)$d['pelengkap'];
$periode = date('d/m/Y', strtotime($d['tgl']));

// Kop dan logo dari config.kop.php (sama dengan laporan lain)
$k = export_kop();
$kop = '';
if ($k) {
    $logo = export_logo($k);
    $kop = '<table class="kop"><tr>' . ($logo ? '<td style="width:24mm"><img src="' . $logo['uri'] . '" style="height:16mm"></td>' : '')
        . '<td><b style="font-size:13pt">' . h($k['nama']) . '</b>';
    foreach (array_slice((array)($k['baris'] ?? []), 0, 3) as $t) $kop .= '<br>' . h($t);
    $kop .= '</td></tr></table><hr>';
}
$sub = 'Posisi perkiraan ' . $periode . ', nominatif ' . date('d/m/Y', strtotime($d['tgl_nominatif'])) . ' (estimasi internal, bukan cetakan CBS)';

$html = '<style>body{font-family:sans-serif;font-size:9pt}table{width:100%;border-collapse:collapse;margin-top:8px}
td,th{border:0.5px solid #000;padding:3px 5px}.n{text-align:right}table.kop td{border:none;vertical-align:middle}h3{font-size:10pt;margin:10px 0 0}</style>';
$html .= $kop . '<h3>PERHITUNGAN ATMR</h3>' . $sub
    . '<table><thead><tr><th>KOMPONEN</th><th>NOMINAL</th><th>CKPN</th><th>SETELAH CKPN</th><th>BOBOT</th><th>ATMR</th></tr></thead>';
$kotor = 0;
foreach ($nama as $no => $l) {
    $p = $pos[$no] ?? null;
    $nom = (float)($p['nominal'] ?? 0); $ck = (float)($p['ckpn'] ?? 0); $a = (float)($p['atmr'] ?? 0); $kotor += $a;
    $html .= '<tr><td>' . $no . '. ' . h($l) . '</td><td class="n">' . rp($nom) . '</td><td class="n">' . rp($ck) . '</td><td class="n">' . rp($nom - $ck)
        . '</td><td class="n">' . ($p ? (int)$p['bobot'] . '%' : '-') . '</td><td class="n">' . rp($a) . '</td></tr>';
}
$html .= '<tr><td colspan="5">Jumlah ATMR sebelum selisih lebih PPKA umum</td><td class="n">' . rp($kotor) . '</td></tr>'
    . '<tr><td colspan="5">Selisih lebih PPKA umum</td><td class="n">' . rp($kotor - $atmr) . '</td></tr>'
    . '<tr><td colspan="5"><b>Jumlah ATMR</b></td><td class="n"><b>' . rp($atmr) . '</b></td></tr></table>';

$baris = $d['modal'] + ['JUMLAH MODAL INTI' => $inti, 'Modal pelengkap (PPKA umum)' => $d['pelengkap'], 'JUMLAH MODAL' => $modal, 'ATMR' => $atmr];
$html .= '<pagebreak />' . $kop . '<h3>KEWAJIBAN PENYEDIAAN MODAL MINIMUM (KPMM)</h3>' . $sub . '<table><tr><th>KETERANGAN</th><th>JUMLAH</th></tr>';
foreach ($baris as $l => $v) $html .= '<tr><td>' . h($l) . '</td><td class="n">' . rp($v) . '</td></tr>';
foreach (['Rasio KPMM (%)' => $atmr ? number_format($modal / $atmr * 100, 2, ',', '.') : '-',
          'Modal minimum (12% dari ATMR)' => rp(0.12 * $atmr), 'Kekurangan modal' => rp(max(0, 0.12 * $atmr - $modal)),
          'Rasio modal inti (%)' => $atmr ? number_format($inti / $atmr * 100, 2, ',', '.') : '-',
          'Modal inti minimum (8% dari ATMR)' => rp(0.08 * $atmr), 'Kekurangan modal inti' => rp(max(0, 0.08 * $atmr - $inti)),
          'Kekurangan terhadap modal inti minimum Rp6 miliar' => rp(max(0, 6000000000 - $inti))] as $l => $v)
    $html .= '<tr><td>' . h($l) . '</td><td class="n">' . $v . '</td></tr>';
$html .= '</table>';

$pdf = new \Mpdf\Mpdf(['format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'tempDir' => sys_get_temp_dir()]);
$pdf->SetFooter('Halaman {PAGENO}');
$pdf->WriteHTML($html);
$pdf->Output('KPMM_' . $d['tgl'] . '.pdf', 'I');