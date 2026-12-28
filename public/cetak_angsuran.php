<?php
/**
 * PDF (mPDF) "Daftar Angsuran Pinjaman". Letak: sejajar tagihan.php dan export_lib.php.
 *   cetak_angsuran.php?awal=YYYY-MM-DD&akhir=YYYY-MM-DD&ao=[&unduh=1]     (&contoh=1 = data contoh)
 */
require __DIR__ . '/lib.php';                  // wajib login
require_once __DIR__ . '/api/api_client.php';
require_once __DIR__ . '/export_lib.php';      // export_galat() dan autoload
date_default_timezone_set('Asia/Jakarta');
if (function_exists('boleh') && !boleh('web_tagihan')) export_galat(403, 'Kamu tidak punya akses ke laporan ini.');
export_siap();                                 // muat autoload Composer (mPDF)

$awal  = trim((string)($_GET['awal'] ?? ''));
$akhir = trim((string)($_GET['akhir'] ?? ''));
$ao    = trim((string)($_GET['ao'] ?? ''));
$contoh = ($_GET['contoh'] ?? '') === '1';

function ag_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ag_rp($v): string { return number_format((float)$v, 0, '.', ','); }
function ag_tgl($t): string { $x = strtotime((string)$t); return $x === false ? '' : date('d-m-Y', $x); }
function ag_jml($p, $b): string { return '<td class="n">' . ag_rp($p) . '</td><td class="n">' . ag_rp($b) . '</td><td class="n">' . ag_rp($p + $b) . '</td>'; }

try {
    if ($contoh) {
        $d = ['kode_instansi' => '001', 'nama' => 'DATA CONTOH', 'periode' => '2026-10', 'rows' => [
            ['norek' => '000000000001', 'nama' => 'NASABAH CONTOH A', 'plafond' => 125000000, 'tgl_pinjam' => '2026-04-01', 'jw' => 12, 'tgl_tempo' => '2027-04-01', 'ke' => 5, 'pokok' => 0, 'bunga' => 2750000, 'bayar' => 2750000, 'status' => 'SUDAH'],
            ['norek' => '000000000002', 'nama' => 'NASABAH CONTOH B', 'plafond' => 10700000, 'tgl_pinjam' => '2026-06-02', 'jw' => 12, 'tgl_tempo' => '2027-06-02', 'ke' => 3, 'pokok' => 831985, 'bunga' => 220201, 'bayar' => 0, 'status' => 'BELUM'],
        ]];
    } else {
        $u   = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
        $uid = (int)($u['id'] ?? $u['id_user'] ?? $u['user_id'] ?? 0);
        if ($uid <= 0) export_galat(500, 'Sesi login tidak memuat id pengguna. Hubungi admin.');
        $p = ['uid' => (string)$uid, 'awal' => $awal, 'akhir' => $akhir];
        if ($ao !== '') $p['ao'] = $ao;
        $r = api_call('angsuran', ['params' => $p], api_cfg()['path_monitoring'], 120);
        if (($r['status'] ?? '') !== 'success') export_galat(502, (string)($r['message'] ?? 'Data tidak dapat dimuat dari server.'));
        $d = (array)($r['data'] ?? []);
        if (!empty($d['error'])) export_galat(422, (string)$d['error']);
    }
    $rows = (array)($d['rows'] ?? []);
    if (!$rows) export_galat(404, 'Tidak ada data pada rentang ini.');
    if (count($rows) > 1500) export_galat(413, 'Data terlalu banyak untuk PDF (batas 1.500). Persempit tanggal atau pilih satu AO.');

    // kop + logo sama dengan export lain (config.kop.php)
    $kop = export_kop();
    $html = '';
    if ($kop) {
        $logo = export_logo($kop);
        $html .= '<table width="100%" style="border-collapse:collapse"><tr>';
        if ($logo) $html .= '<td width="14%" style="vertical-align:middle"><img src="' . $logo['uri'] . '" style="height:14mm"></td>';
        $html .= '<td width="' . ($logo ? '86' : '100') . '%" style="vertical-align:middle;font-size:9pt"><b>' . ag_h($kop['nama']) . '</b>';
        foreach (array_slice((array)($kop['baris'] ?? []), 0, 3) as $b) $html .= '<br>' . ag_h($b);
        $html .= '</td></tr></table>';
    }

    $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $per = (string)($d['periode'] ?? '');
    $html .= '<h3>DAFTAR ANGSURAN PINJAMAN PERIODE ' . strtoupper($bln[(int)substr($per, 5, 2)] ?? '') . ' ' . ag_h(substr($per, 0, 4)) . '</h3>'
           . '<div>KODE INSTANSI &nbsp; ' . ag_h($d['kode_instansi'] ?? '') . '<br>NAMA &nbsp; ' . ag_h($d['nama'] ?? '')
           . (empty($d['posisi']) ? '' : '<br>PEMBAYARAN S.D. &nbsp; ' . ag_tgl($d['posisi'])) . '</div>';

    $html .= '<table class="t"><thead><tr>';
    foreach (['NO' => 3, 'NO.REKENING' => 11.5, 'NAMA NASABAH' => 15.5, 'PLAFOND' => 9, 'TGL<br>PINJAM' => 7.5, 'JW' => 2.5, 'TGL<br>J.TEMPO' => 7.5, 'KE' => 2.5, 'POKOK' => 9, 'BUNGA' => 7.5, 'T.ANGSURAN' => 9.5, 'BAYAR' => 8.5, 'KET' => 6.5] as $h => $w) {
        $kanan = in_array($h, ['PLAFOND', 'POKOK', 'BUNGA', 'T.ANGSURAN', 'BAYAR'], true) ? ' class="n"' : '';
        $html .= '<th width="' . $w . '%"' . $kanan . '>' . $h . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    $grup = [];
    foreach ($rows as $x) $grup[substr((string)$x['tgl_pinjam'], 8, 2)][] = $x;
    ksort($grup, SORT_STRING);
    $tp = 0; $tb = 0; $ty = 0; $nBelum = 0; $nKurang = 0;
    foreach ($grup as $hari => $isi) {
        $html .= '<tr><td colspan="13" class="grp">TANGGAL &nbsp; ' . ag_h($hari) . '</td></tr>';
        $p = 0; $b = 0; $y = 0; $no = 0;
        foreach ($isi as $x) {
            $p += $x['pokok']; $b += $x['bunga'];
            $st = (string)($x['status'] ?? '');
            $y += $x['bayar'] ?? 0;
            if ($st === 'BELUM') $nBelum++;
            if ($st === 'KURANG') $nKurang++;
            $warna = $st === 'BELUM' ? ' style="background-color:#f4a6a6"' : ($st === 'KURANG' ? ' style="background-color:#ffe59a"' : '');
            $html .= '<tr' . $warna . '><td>' . (++$no) . '</td><td>' . ag_h($x['norek']) . '</td><td>' . ag_h($x['nama']) . '</td><td class="n">' . ag_rp($x['plafond']) . '</td><td>' . ag_tgl($x['tgl_pinjam'])
                   . '</td><td>' . ag_h($x['jw']) . '</td><td>' . ag_tgl($x['tgl_tempo']) . '</td><td>' . ag_h($x['ke']) . '</td>' . ag_jml($x['pokok'], $x['bunga']) . '<td class="n">' . ag_rp($x['bayar'] ?? 0) . '</td><td style="white-space:nowrap">' . ag_h($st) . '</td></tr>';
        }
        $tp += $p; $tb += $b; $ty += $y;
        $html .= '<tr class="sub"><td colspan="8"></td>' . ag_jml($p, $b) . '<td class="n">' . ag_rp($y) . '</td><td></td></tr>';
    }
    $html .= '<tr class="all"><td colspan="8">TOTAL</td>' . ag_jml($tp, $tb) . '<td class="n">' . ag_rp($ty) . '</td><td></td></tr></tbody></table>'
           . '<div style="margin-top:6px">Belum bayar: <b>' . $nBelum . '</b> rekening (merah) &nbsp; | &nbsp; Bayar kurang: <b>' . $nKurang . '</b> rekening (kuning)</div>';

    $css = 'body{font-family:sans-serif;font-size:7pt} h3{font-size:10pt;margin:8px 0 4px}
        table.t{width:100%;border-collapse:collapse;margin-top:6px} .t th,.t td{padding:1px 2px;text-align:left;vertical-align:top}
        .t th{border-top:0.2mm solid #000;border-bottom:0.2mm solid #000;font-weight:normal}
        .t th.n,.t td.n{text-align:right;white-space:nowrap} .t td.grp{border:0.2mm solid #000;font-weight:bold;padding:2px 6px}
        .t tr.sub td.n{border-top:0.2mm solid #000;font-weight:bold;padding-bottom:5px}
        .t tr.all td{border-top:0.4mm solid #000;border-bottom:0.4mm solid #000;font-weight:bold}';

    // notice dari dalam mPDF jangan ikut tercetak (merusak PDF); tetap masuk log bila log_errors aktif
    ini_set('display_errors', '0');
    ob_start();

    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mpdf';   // folder sementara sama dengan export_lib
    if (!is_dir($tmp)) @mkdir($tmp, 0775, true);

    $mpdf = new \Mpdf\Mpdf(['format' => 'A4', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 10, 'margin_bottom' => 14, 'tempDir' => $tmp]);
    $mpdf->SetTitle('Daftar Angsuran Pinjaman');
    $mpdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt">Halaman {PAGENO} dari {nbpg}</div>');
    $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
    while (ob_get_level() > 0) ob_end_clean();
    $mpdf->Output('daftar_angsuran_' . preg_replace('/[^0-9\-]/', '', $per) . '.pdf', ($_GET['unduh'] ?? '') === '1' ? 'D' : 'I');
} catch (Throwable $e) {
    error_log('cetak_angsuran: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    export_galat(500, 'PDF gagal dibuat. Coba lagi.');
}