<?php
// Cetak jatuh tempo: ?format=xlsx (PhpSpreadsheet) atau pdf (mPDF) + filter yang sama dengan layar.
require __DIR__ . '/jatuh_tempo_ambil.php';
require_once __DIR__ . '/../export_lib.php';
if (!class_exists('Mpdf\\Mpdf') || !class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
    foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $al) {
        if (is_file($al)) { require_once $al; break; }
    }
}
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;

date_default_timezone_set('Asia/Jakarta');
@ini_set('memory_limit', '512M');
@set_time_limit(180);

function stop(string $m, int $k) { http_response_code($k); header('Content-Type: text/plain; charset=utf-8'); exit($m); }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

[$d, $galat, $kode] = jt_ambil();
if ($galat !== null) stop($galat, $kode);
if (!empty($d['empty']) || empty($d['rows'])) stop('Tidak ada data pada filter ini.', 404);

$kop = [];
foreach (['config.kop.php', 'config_kop.php'] as $n) {
    if (is_file(__DIR__ . '/../' . $n)) { $kop = (array)(require __DIR__ . '/../' . $n); break; }
}
$sel = $d['sel'];
$tg = function ($t) { return $t ? date('d/m/Y', strtotime($t)) : 'awal'; };
$judul = 'LAPORAN JATUH TEMPO KREDIT (' . ($sel['status'] === 'lewat' ? 'SUDAH LEWAT' : 'AKAN JATUH TEMPO') . ')';
$ket = 'Posisi ' . $tg($sel['tgl']) . ' | Jatuh tempo: ' . $tg($sel['dari']) . ' s.d. ' . ($sel['sampai'] ? $tg($sel['sampai']) : 'sebelum posisi')
     . ($sel['ao'] !== '' ? ' | AO ' . $sel['ao'] : '');
$file = 'jatuh_tempo_' . $sel['status'] . '_' . $sel['tgl'];
$kolom = ['No', 'No. Rekening', 'CIF', 'Nama', 'Alamat', 'AO', 'Tgl Pinjam', 'Jatuh Tempo', 'Sisa Waktu', 'Plafon', 'Baki Debet', 'Tung. Pokok', 'Tung. Bunga', 'Kolek', 'Hari Tunggak'];
$rekap = ['Rekap per bulan' => ['bulan', $d['per_bulan']], 'Rekap per AO' => ['ao', $d['per_ao']]];

if (($_GET['format'] ?? '') === 'pdf') {
    if (count($d['rows']) > 3000) stop('Data lebih dari 3.000 baris, terlalu berat untuk PDF. Persempit filter atau pakai Excel.', 422);
    $html = '';
    if (!empty($kop['nama'])) {
        $logo = (!empty($kop['logo']) && is_file($kop['logo'])) ? '<img src="' . e($kop['logo']) . '" height="50">' : '';
        $html .= '<table class="kop"><tr><td width="70">' . $logo . '</td><td><b style="font-size:14pt">' . e($kop['nama']) . '</b><br>'
               . implode('<br>', array_map('e', $kop['baris'] ?? [])) . '</td></tr></table><hr>';
    }
    $html .= '<h3>' . e($judul) . '</h3><p>' . e($ket) . '</p><table class="t"><thead><tr><th>No</th><th>Rekening / Nama</th><th>AO</th><th>Jatuh Tempo</th><th>Sisa Waktu</th><th>Plafon</th><th>Baki Debet</th><th>Tung. Pokok</th><th>Tung. Bunga</th><th>Kolek</th></tr></thead><tbody>';
    foreach ($d['rows'] as $i => $r) {
        $html .= '<tr><td>' . ($i + 1) . '</td><td>' . e($r['norek']) . '<br>' . e($r['nama']) . '</td><td>' . e($r['ao']) . '</td><td>' . e($r['tempo']) . '</td><td>' . e($r['sisa']) . '</td>';
        foreach (['plafon', 'bakidebet', 'tung_pkk', 'tung_bg'] as $k) $html .= '<td align="right">' . e($r[$k]) . '</td>';
        $html .= '<td align="center">' . e($r['kolek']) . '</td></tr>';
    }
    $t = $d['total'];
    $html .= '<tr><td colspan="5"><b>Total ' . (int)$t['n'] . ' rekening</b></td><td align="right"><b>' . e($t['plafon']) . '</b></td><td align="right"><b>' . e($t['baki'])
           . '</b></td><td align="right"><b>' . e($t['tung_pkk']) . '</b></td><td align="right"><b>' . e($t['tung_bg']) . '</b></td><td></td></tr></tbody></table>';

    @ini_set('pcre.backtrack_limit', '10000000');
    $pdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4-L', 'tempDir' => sys_get_temp_dir(), 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8]);
    $pdf->SetFooter('Dicetak ' . date('d/m/Y H:i') . '||Halaman {PAGENO} dari {nbpg}');
    $pdf->WriteHTML('<style>body{font-size:8pt} .t{width:100%;border-collapse:collapse} .t th,.t td{border:0.5px solid #888;padding:3px} .t th{background:#E9F1EF}</style>' . $html);
    $pdf->Output($file . '.pdf', isset($_GET['unduh']) ? 'D' : 'I');
    exit;
}

$ss = new Spreadsheet();
$ws = $ss->getActiveSheet()->setTitle('Rincian');
$atas = array_values(array_filter(array_merge([$kop['nama'] ?? ''], $kop['baris'] ?? [], [$judul, $ket])));
foreach ($atas as $i => $x) $ws->setCellValueExplicit('A' . ($i + 1), $x, DataType::TYPE_STRING);
$ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
$h = count($atas) + 2;
$ws->fromArray($kolom, null, 'A' . $h);
$n = $h;
foreach ($d['rows'] as $i => $r) {
    $n++;
    $isi = [$i + 1, $r['norek'], $r['cif'], $r['nama'], $r['alamat'], $r['ao'],
            $r['pinjam_raw'] ? Date::PHPToExcel($r['pinjam_raw']) : null, Date::PHPToExcel($r['tempo_raw']), $r['sisa'],
            $r['plafon_raw'], $r['bakidebet_raw'], $r['tung_pkk_raw'], $r['tung_bg_raw'], $r['kolek'], $r['hari']];
    foreach ($isi as $c => $v) {
        $sc = Coordinate::stringFromColumnIndex($c + 1) . $n;
        // teks ditulis eksplisit: nol di depan norek tetap ada, tidak dibaca sebagai rumus
        if (in_array($c, [1, 2, 3, 4, 5, 8], true)) $ws->setCellValueExplicit($sc, (string)$v, DataType::TYPE_STRING);
        else $ws->setCellValue($sc, $v);
    }
}
$ws->getStyle("A$h:O$h")->getFont()->setBold(true);
$ws->getStyle('G' . ($h + 1) . ":H$n")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
$ws->getStyle('J' . ($h + 1) . ":M$n")->getNumberFormat()->setFormatCode('#,##0');
foreach ([6, 20, 16, 30, 45, 22, 13, 13, 18, 16, 16, 16, 16, 7, 13] as $c => $w) $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c + 1))->setWidth($w);
$ws->setAutoFilter("A$h:O$n");
$ws->freezePane('A' . ($h + 1));

foreach ($rekap as $nama => [$key, $list]) {
    $s = $ss->createSheet()->setTitle($nama);
    $s->fromArray([$key === 'ao' ? 'AO' : 'Bulan', 'Rekening', 'Plafon', 'Baki Debet', 'Tung. Pokok', 'Tung. Bunga'], null, 'A1');
    foreach ($list as $i => $r) {
        $b = $i + 2;
        $s->setCellValueExplicit("A$b", (string)$r[$key], DataType::TYPE_STRING);
        $s->fromArray([$r['n'], $r['plafon_raw'], $r['baki_raw'], $r['tung_pkk_raw'], $r['tung_bg_raw']], null, "B$b", true);
    }
    $s->getStyle('A1:F1')->getFont()->setBold(true);
    $s->getStyle('C2:F' . (count($list) + 1))->getNumberFormat()->setFormatCode('#,##0');
    foreach (range('A', 'F') as $c) $s->getColumnDimension($c)->setWidth(18);
}
$ss->setActiveSheetIndex(0);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $file . '.xlsx"');
header('Cache-Control: no-store');
\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($ss, 'Xlsx')->save('php://output');
