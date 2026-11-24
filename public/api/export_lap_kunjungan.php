<?php
/**
 * Ekspor LAPORAN KUNJUNGAN di HOSTING (letak: folder api/). Tidak menyentuh database: data lewat API (jenis 'laporan', sama seperti api_kunjungan.php).
 *
 *   GET api/export_lap_kunjungan.php?format=pdf|xlsx&tgl1=YYYY-MM-DD&tgl2=YYYY-MM-DD[&id_user=N]
 *
 *   pdf  : mPDF, A4 landscape, header tabel diulang tiap halaman, FOTO kunjungan ikut tercetak (thumbnail dari foto_dir lewat foto_path()).
 *   xlsx : PhpSpreadsheet, angka asli (bukan teks), kolom Foto berisi Ada / -.
 * AO dipaksa melihat kunjungannya sendiri; admin/pimpinan boleh memilih AO. Hak menu: web_lap_kunjungan.
 */
require __DIR__ . '/../lib.php';                  // wajib login
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';
akses_atau_403('web_lap_kunjungan');
date_default_timezone_set('Asia/Jakarta');

foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $al) {
    if (is_file($al)) { require_once $al; break; }
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

const MAKS_FOTO_PDF = 300;       // jumlah foto yang ikut di PDF (menjaga memori dan ukuran berkas); sisanya bertanda "Ada"

function gagal(string $pesan, int $kode = 500): void
{
    if (!headers_sent()) { http_response_code($kode); header('Content-Type: text/plain; charset=utf-8'); }
    echo $pesan;
    exit;
}
function tgl_ok(string $v): bool { return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
function h2($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function rp($v): string { return number_format((float)$v, 0, ',', '.'); }
function tgl_id(string $s): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) ? "$m[3]/$m[2]/$m[1]" : ''; }
function waktu_id(string $s): string { return tgl_id($s) . (strlen($s) >= 16 ? ' ' . substr($s, 11, 5) : ''); }

/** Thumbnail JPEG (sisi terpanjang 420 px) dari foto tersimpan; null bila tidak ada / tidak boleh dilihat. */
function foto_thumb(string $rel, int $uid, string $staff)
{
    if (!preg_match(FOTO_POLA_JALUR, $rel)) return null;
    $p = foto_path($rel, $uid, $staff);
    if ($p === null) return null;
    $im = @imagecreatefromjpeg($p);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im);
    $s = min(1, 420 / max($w, $h));
    $nw = max(1, (int)round($w * $s)); $nh = max(1, (int)round($h * $s));
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($im);
    ob_start();
    imagejpeg($dst, null, 72);
    $data = ob_get_clean();
    imagedestroy($dst);
    return $data ?: null;
}

try {
    // ---------- parameter ----------
    $u     = (array)(auth_user() ?? []);
    $uid   = (int)($u['id'] ?? ($u['id_user'] ?? 0));
    $staff = (string)($u['staff'] ?? '');
    if ($uid < 1) gagal('Akun tidak valid. Silakan masuk ulang.', 403);

    $format = (string)($_GET['format'] ?? 'pdf');
    if (!in_array($format, ['pdf', 'xlsx'], true)) gagal('Format tidak dikenal.', 400);
    $tgl1 = (string)($_GET['tgl1'] ?? date('Y-m-01'));
    $tgl2 = (string)($_GET['tgl2'] ?? date('Y-m-d'));
    if (!tgl_ok($tgl1) || !tgl_ok($tgl2) || $tgl1 > $tgl2) gagal('Rentang tanggal tidak valid.', 422);
    if ((strtotime($tgl2) - strtotime($tgl1)) / 86400 > 366) gagal('Rentang maksimal 366 hari.', 422);

    if ($staff === 'ao') {
        $idFilter = (string)$uid;                                   // AO: dipaksa dari sesi
    } else {
        $idFilter = (string)($_GET['id_user'] ?? '');
        if ($idFilter !== '' && (!ctype_digit($idFilter) || (int)$idFilter < 1 || (int)$idFilter > 32767)) gagal('Pilihan AO tidak valid.', 422);
    }

    // ---------- data ----------
    $r = api_call('laporan', ['tgl1' => $tgl1, 'tgl2' => $tgl2, 'id_user' => $idFilter], api_cfg()['path_kunjungan'], 120);
    if (($r['status'] ?? '') !== 'success') gagal((string)($r['message'] ?? 'Laporan tidak dapat dimuat.'), 502);
    $rows = array_values((array)($r['rows'] ?? []));
    usort($rows, function ($a, $b) { return strcmp((string)($a['waktu'] ?? ''), (string)($b['waktu'] ?? '')); });

    // ringkasan (rumus yang sama dengan kartu di halaman laporan: debitur dihitung sekali)
    $deb = []; $komit = 0;
    foreach ($rows as $x) {
        $rek = trim((string)($x['rekening'] ?? ''));
        if (!isset($deb[$rek])) { $deb[$rek] = 1; }
        $k = (string)($x['tglKomit'] ?? '-');
        if ($k !== '' && $k !== '-') $komit++;
    }
    $namaAo = $idFilter === '' ? 'Semua AO' : (string)($rows[0]['nmuser'] ?? ($staff === 'ao' ? ($u['nama'] ?? 'AO') : ('AO #' . $idFilter)));
    $periode = tgl_id($tgl1) . ' s/d ' . tgl_id($tgl2);
    $nama = 'laporan-kunjungan_' . $tgl1 . '_' . $tgl2;
    $dicetak = date('d/m/Y H:i') . ' oleh ' . (string)($u['nama'] ?? $u['username'] ?? ('user ' . $uid));

    // =====================================================================================================
    // EXCEL
    // =====================================================================================================
    if ($format === 'xlsx') {
        $ss = new Spreadsheet();
        $ws = $ss->getActiveSheet();
        $ws->setTitle('Laporan kunjungan');
        $ws->setCellValue('A1', 'LAPORAN KUNJUNGAN');
        $ws->setCellValue('A2', 'Periode: ' . $periode . '   |   AO: ' . $namaAo);
        $ws->setCellValue('A3', 'Jumlah kunjungan: ' . count($rows) . '   |   Debitur dikunjungi: ' . count($deb) . '   |   Ada komitmen bayar: ' . $komit . '   |   Dicetak: ' . $dicetak);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $kepala = ['No', 'Waktu', 'No. rekening', 'Nama debitur', 'Alamat', 'AO', 'Kolek', 'Plafon', 'Hasil kunjungan', "Tgl\nkomitmen", 'Foto'];
        $HR = 5;
        foreach ($kepala as $i => $t) $ws->setCellValueByColumnAndRow($i + 1, $HR, $t);
        $ws->getStyle("A$HR:K$HR")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F6F5C']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $ws->getRowDimension($HR)->setRowHeight(34);

        $row = $HR;
        foreach ($rows as $i => $x) {
            $row++;
            $ts = strtotime((string)($x['waktu'] ?? ''));
            $ws->setCellValue("A$row", $i + 1);
            if ($ts) { $ws->setCellValue("B$row", XlDate::PHPToExcel($ts)); }
            $ws->setCellValueExplicit("C$row", trim((string)($x['rekening'] ?? '')), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $ws->setCellValue("D$row", trim((string)($x['nama'] ?? '')));
            $ws->setCellValue("E$row", trim((string)($x['alamat'] ?? '')));
            $ws->setCellValue("F$row", (string)($x['nmuser'] ?? ''));
            $ws->setCellValue("G$row", (int)($x['kolek'] ?? 0));
            $ws->setCellValue("H$row", (float)($x['plafon'] ?? 0));
            $ws->setCellValue("I$row", trim((string)($x['keterangan'] ?? '')));
            $k = (string)($x['tglKomit'] ?? '-');
            if ($k !== '' && $k !== '-' && strtotime($k)) $ws->setCellValue("J$row", XlDate::PHPToExcel(strtotime($k)));
            $ws->setCellValue("K$row", preg_match(FOTO_POLA_JALUR, (string)($x['gambar'] ?? '')) ? 'Ada' : '-');
        }
        $akhir = max($row, $HR + 1);
        if ($row > $HR) {
            $ws->getStyle("B" . ($HR + 1) . ":B$akhir")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
            $ws->getStyle("J" . ($HR + 1) . ":J$akhir")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $ws->getStyle("H" . ($HR + 1) . ":H$akhir")->getNumberFormat()->setFormatCode('#,##0');
            $ws->getStyle("A$HR:K$akhir")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFC9C6');
            $ws->getStyle("A" . ($HR + 1) . ":K$akhir")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
            $ws->getStyle("D" . ($HR + 1) . ":E$akhir")->getAlignment()->setWrapText(true);
            $ws->getStyle("I" . ($HR + 1) . ":I$akhir")->getAlignment()->setWrapText(true);
            $ws->getStyle("G" . ($HR + 1) . ":G$akhir")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle("K" . ($HR + 1) . ":K$akhir")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach (['A' => 5, 'B' => 17, 'C' => 15, 'D' => 28, 'E' => 34, 'F' => 18, 'G' => 7, 'H' => 15, 'I' => 44, 'J' => 12, 'K' => 8] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->freezePane('E' . ($HR + 1));
        $ws->setAutoFilter("A$HR:K$akhir");
        $ws->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($HR, $HR);
        $ws->getSheetView()->setZoomScale(90);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nama . '.xlsx"');
        header('Cache-Control: no-store');
        (new Xlsx($ss))->save('php://output');
        exit;
    }

    // =====================================================================================================
    // PDF (mPDF)
    // =====================================================================================================
    if (!class_exists('\\Mpdf\\Mpdf')) gagal('Pustaka mPDF belum terpasang (composer require mpdf/mpdf).');
    @ini_set('memory_limit', '512M');
    @set_time_limit(180);

    $tmp = sys_get_temp_dir() . '/mpdf_lapkun';
    if (!is_dir($tmp)) @mkdir($tmp, 0777, true);
    $pdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8', 'format' => 'A4-L',
        'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 10, 'margin_bottom' => 14,
        'tempDir' => $tmp, 'default_font_size' => 8,
    ]);
    $pdf->SetTitle('Laporan kunjungan ' . $periode);
    $pdf->SetHTMLFooter('<div style="font-size:7pt;color:#666;text-align:right">Laporan kunjungan · ' . h2($periode) . ' · Halaman {PAGENO} dari {nbpg}</div>');

    $css = '
        body { font-family: sans-serif; font-size: 8pt; color: #1b2b27; }
        h1 { font-size: 14pt; margin: 0 0 2px 0; }
        .sub { font-size: 8.5pt; color: #555; margin-bottom: 6px; }
        table.rk { border-collapse: collapse; margin: 4px 0 8px 0; }
        table.rk td { border: 0.4pt solid #bfc9c6; padding: 3px 10px; text-align: center; }
        table.rk .v { font-size: 11pt; font-weight: bold; }
        table.tb { border-collapse: collapse; width: 100%; }
        table.tb th { background: #1f6f5c; color: #fff; padding: 4px 3px; border: 0.4pt solid #1f6f5c; font-size: 7.5pt; }
        table.tb td { border: 0.4pt solid #bfc9c6; padding: 3px; vertical-align: top; }
        table.tb tr { page-break-inside: avoid; }
        .num { text-align: right; } .c { text-align: center; } .muted { color: #666; font-size: 7pt; } .bad { color: #b3261e; font-weight: bold; }
    ';
    $html  = '<h1>Laporan Kunjungan</h1>';
    $html .= '<div class="sub">Periode ' . h2($periode) . ' &nbsp;|&nbsp; AO: <b>' . h2($namaAo) . '</b> &nbsp;|&nbsp; Dicetak ' . h2($dicetak) . '</div>';
    $html .= '<table class="rk"><tr>'
          .  '<td><div class="v">' . count($rows) . '</div>Jumlah kunjungan</td>'
          .  '<td><div class="v">' . count($deb) . '</div>Debitur dikunjungi</td>'
          .  '<td><div class="v">' . $komit . '</div>Ada komitmen bayar</td></tr></table>';

    $html .= '<table class="tb"><thead><tr>'
          .  '<th width="3%">No</th><th width="9%">Waktu</th><th width="24%">Debitur</th><th width="10%">AO</th><th width="5%">Kolek</th>'
          .  '<th width="29%">Hasil kunjungan</th><th width="8%">Komitmen</th><th width="12%">Foto</th>'
          .  '</tr></thead><tbody>';

    if (!$rows) $html .= '<tr><td colspan="8" class="c muted">Tidak ada kunjungan pada rentang ini.</td></tr>';
    $nFoto = 0;
    foreach ($rows as $i => $x) {
        $kol  = (int)($x['kolek'] ?? 0);
        $k    = (string)($x['tglKomit'] ?? '-');
        $rel  = (string)($x['gambar'] ?? '');
        $fotoHtml = '<span class="muted">–</span>';
        if (preg_match(FOTO_POLA_JALUR, $rel)) {
            $data = $nFoto < MAKS_FOTO_PDF ? foto_thumb($rel, $uid, $staff) : null;
            if ($data !== null) {
                $nFoto++;
                $pdf->imageVars['f' . $i] = $data;
                $fotoHtml = '<img src="var:f' . $i . '" style="width:3.6cm" />';
            } else {
                $fotoHtml = '<span class="muted">Ada (tidak ditampilkan)</span>';
            }
        }
        $html .= '<tr>'
              .  '<td class="c">' . ($i + 1) . '</td>'
              .  '<td>' . h2(waktu_id((string)($x['waktu'] ?? ''))) . '</td>'
              .  '<td><b>' . h2($x['nama'] ?? '') . '</b><br><span class="muted">' . h2($x['rekening'] ?? '') . '</span>'
              .  (trim((string)($x['alamat'] ?? '')) !== '' ? '<br><span class="muted">' . h2($x['alamat']) . '</span>' : '') . '</td>'
              .  '<td>' . h2($x['nmuser'] ?? '') . '</td>'
              .  '<td class="c' . ($kol >= 3 ? ' bad' : '') . '">' . $kol . '</td>'
              .  '<td>' . nl2br(h2($x['keterangan'] ?? '')) . '</td>'
              .  '<td class="c">' . ($k !== '' && $k !== '-' ? h2(tgl_id($k)) : '<span class="muted">–</span>') . '</td>'
              .  '<td class="c">' . $fotoHtml . '</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= '<div class="muted" style="margin-top:6px">Kolek diambil dari data kredit terbaru.'
          .  ($nFoto >= MAKS_FOTO_PDF ? ' Foto dibatasi ' . MAKS_FOTO_PDF . ' kunjungan pertama; persempit rentang tanggal untuk foto selengkapnya.' : '') . '</div>';

    $pdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
    header('Cache-Control: no-store');
    $pdf->Output($nama . '.pdf', \Mpdf\Output\Destination::INLINE);
    exit;
} catch (Throwable $e) {
    error_log('export_lap_kunjungan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200) . ' @' . basename($e->getFile()) . ':' . $e->getLine());
    gagal('Laporan tidak dapat dibuat. Coba lagi, atau persempit rentang tanggal.');
}