<?php
/** Excel ATMR + KPMM. Letak: folder api/.  GET export_kpmm.php?tgl=YYYY-MM-DD */
require __DIR__ . '/../lib.php';           // wajib login
require_once __DIR__ . '/../neraca_lib.php';
require_once __DIR__ . '/../export_lib.php';   // autoload PhpSpreadsheet dan export_galat()
akses_atau_403('web_kpmm');
export_siap();                                 // muat autoload Composer

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

$nama = [1 => 'Kas', 5 => 'Kredit dengan agunan tunai', 6 => 'AYDA lebih dari 1 tahun', 8 => 'Kredit dengan agunan emas', 9 => 'Penempatan pada bank lain',
    12 => 'Tanah/bangunan bersertipikat dengan HT', 17 => 'Tanah/bangunan bersertipikat tanpa HT', 18 => 'Usaha mikro dan kecil', 19 => 'Kendaraan/mesin dengan fidusia',
    21 => 'Tagihan atau kredit lain', 22 => 'Jatuh tempo atau macet', 23 => 'Aset tetap dan tidak berwujud', 24 => 'AYDA belum 1 tahun', 26 => 'Aset lainnya'];

try {
    $d = nrc_api('kpmm', ['tgl' => (string)($_GET['tgl'] ?? '')]);
    $sub = 'Perkiraan ' . date('d/m/Y', strtotime($d['tgl'])) . ', nominatif ' . date('d/m/Y', strtotime($d['tgl_nominatif'])) . ' (estimasi internal, bukan cetakan CBS)';

    $ss = new Spreadsheet();
    $ss->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
    $siapkan = function ($ws, string $judul, array $lebar) use ($sub) {
        $k = export_kop();                              // baris 1-4: kop dari config.kop.php
        if ($k) {
            $teks = array_merge([(string)$k['nama']], array_slice((array)($k['baris'] ?? []), 0, 3));
            $logo = export_logo($k);
            foreach ($teks as $n => $t) {
                $ws->setCellValue('A' . ($n + 1), (string)$t);
                if ($logo) $ws->getStyle('A' . ($n + 1))->getAlignment()->setIndent(12);   // ruang untuk logo
            }
            $ws->getStyle('A1')->getFont()->setBold(true)->setSize(12);
            if ($logo) {
                $g = new Drawing();
                $g->setPath($logo['path']);
                $g->setHeight((int)round(min(50, 90 * $logo['h'] / $logo['w'])))->setCoordinates('A1')->setOffsetX(3)->setOffsetY(3);
                $g->setWorksheet($ws);
            }
        }
        $ws->setCellValue('A6', $judul);
        $ws->setCellValue('A7', $sub);
        $ws->getStyle('A6')->getFont()->setBold(true);
        foreach ($lebar as $c => $w) $ws->getColumnDimension($c)->setWidth($w);
        $ws->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
    };
    $rapikan = function ($ws, string $area, string $angka) {
        $ws->getStyle($area)->getBorders()->getAllBorders()->setBorderStyle('thin');
        $ws->getStyle($angka)->getNumberFormat()->setFormatCode('#,##0;(#,##0);0');
    };

    $a = $ss->getActiveSheet(); $a->setTitle('ATMR');
    $siapkan($a, 'PERHITUNGAN ATMR', ['A' => 44, 'B' => 18, 'C' => 15, 'D' => 18, 'E' => 8, 'F' => 18]);
    $a->fromArray(['Komponen', 'Nominal', 'CKPN', 'Setelah CKPN', 'Bobot', 'ATMR'], null, 'A9');
    $i = 10; $kotor = 0;
    foreach ($d['pos'] as $p) {
        $no = (int)$p['pos']; $kotor += (float)$p['atmr'];
        $a->fromArray([$no . '. ' . ($nama[$no] ?? ''), (float)$p['nominal'], (float)$p['ckpn']], null, "A$i", true);
        $a->setCellValue("D$i", "=MAX(0,B$i-C$i)");
        $a->setCellValue("E$i", $p['bobot'] / 100);
        $a->setCellValue("F$i", "=D$i*E$i");
        $a->getStyle("E$i")->getNumberFormat()->setFormatCode('0%');
        $i++;
    }
    $akhir = $i - 1; $jml = $i;
    $a->setCellValue("A$jml", 'Jumlah ATMR sebelum selisih lebih PPKA');     $a->setCellValue("F$jml", "=SUM(F10:F$akhir)");
    $a->setCellValue('A' . ($jml + 1), 'Selisih lebih PPKA umum');           $a->setCellValue('F' . ($jml + 1), round($kotor - (float)$d['atmr'], 2));
    $a->setCellValue('A' . ($jml + 2), 'Jumlah ATMR');                       $a->setCellValue('F' . ($jml + 2), "=F$jml-F" . ($jml + 1));
    $rapikan($a, 'A9:F' . ($jml + 2), 'B10:F' . ($jml + 2));
    foreach (["E10:E$akhir"] as $r) $a->getStyle($r)->getNumberFormat()->setFormatCode('0%');
    $a->getStyle('A9:F9')->getFont()->setBold(true);

    $k = $ss->createSheet(); $k->setTitle('KPMM');
    $siapkan($k, 'KEWAJIBAN PENYEDIAAN MODAL MINIMUM', ['A' => 50, 'B' => 20]);
    $k->fromArray(['Keterangan', 'Jumlah'], null, 'A9');
    $i = 10;
    foreach ($d['modal'] as $l => $v) { $k->fromArray([$l, (float)$v], null, "A$i", true); $i++; }
    $inti = $i; $pel = $i + 1; $mod = $i + 2; $atmr = $i + 3;
    $isi = [
        ['Jumlah modal inti', '=SUM(B10:B' . ($i - 1) . ')'],
        ['Modal pelengkap (PPKA umum)', (float)$d['pelengkap']],
        ['Jumlah modal', "=B$inti+B$pel"],
        ['ATMR', "='ATMR'!F" . ($jml + 2)],
        ['Rasio KPMM', "=B$mod/B$atmr"],
        ['Rasio modal inti', "=B$inti/B$atmr"],
        ['Kekurangan modal (12% ATMR)', "=MAX(0,12%*B$atmr-B$mod)"],
        ['Kekurangan modal inti (8% ATMR)', "=MAX(0,8%*B$atmr-B$inti)"],
        ['Kekurangan terhadap Rp6 miliar', "=MAX(0,6000000000-B$inti)"],
    ];
    $k->fromArray($isi, null, "A$inti", true);
    $rapikan($k, 'A9:B' . ($inti + 8), 'B10:B' . ($inti + 8));
    $k->getStyle('B' . ($inti + 4) . ':B' . ($inti + 5))->getNumberFormat()->setFormatCode('0.00%');
    $k->getStyle('A9:B9')->getFont()->setBold(true);

    $ss->setActiveSheetIndex(0);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="KPMM_' . $d['tgl'] . '.xlsx"');
    header('Cache-Control: no-store');
    (new Xlsx($ss))->save('php://output');
    exit;
} catch (Throwable $e) {
    error_log('export_kpmm: ' . substr($e->getMessage(), 0, 200));
    export_galat(500, 'Excel KPMM gagal dibuat. ' . substr($e->getMessage(), 0, 200));
}