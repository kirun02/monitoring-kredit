<?php
/**
 * SEMENTARA: diagnosa penyebab foto kosong dan QR gagal di export_tabungan.php. Letak: folder api/.
 * Buka sekali di browser (harus sudah login), salin hasilnya, lalu HAPUS file ini.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';
require_once __DIR__ . '/../export_lib.php';
date_default_timezone_set('Asia/Jakarta');

if (!(function_exists('boleh') && boleh('web_lap_pickup'))) { http_response_code(403); exit('Akses ditolak.'); }
header('Content-Type: text/plain; charset=utf-8');

function ya($b) { return $b ? 'YA' : 'TIDAK'; }

echo "=== PHP dan GD ===\n";
echo 'PHP                     : ' . PHP_VERSION . "\n";
echo 'GD aktif                : ' . ya(extension_loaded('gd')) . "\n";
foreach (['imagecreatefromstring', 'imagejpeg', 'imagepng', 'imagecopyresampled'] as $fn) echo str_pad($fn, 24) . ': ' . ya(function_exists($fn)) . "\n";
echo 'memory_limit            : ' . ini_get('memory_limit') . "\n";

echo "\n=== Pustaka QR ===\n";
echo 'Mpdf\Mpdf               : ' . ya(class_exists('\Mpdf\Mpdf')) . "\n";
echo 'Mpdf\QrCode\QrCode      : ' . ya(class_exists('\Mpdf\QrCode\QrCode')) . "\n";
echo 'Mpdf\QrCode\Output\Png  : ' . ya(class_exists('\Mpdf\QrCode\Output\Png')) . "\n";
try {
    $qr  = new \Mpdf\QrCode\QrCode('https://www.google.com/maps?q=-7.98,112.63', 'M');
    $out = new \Mpdf\QrCode\Output\Png();
    $bin = $out->output($qr, 320);
    echo 'Uji buat QR             : ' . (is_string($bin) ? 'BERHASIL, ' . strlen($bin) . ' byte' : 'hasil bukan string (' . gettype($bin) . ')') . "\n";
} catch (Throwable $e) {
    echo 'Uji buat QR             : GAGAL ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
echo 'export_qr_png()         : ' . (export_qr_png('https://www.google.com/maps?q=-7.98,112.63') !== null ? 'BERHASIL' : 'null (gagal)') . "\n";

echo "\n=== Foto ===\n";
echo 'FOTO_POLA_JALUR         : ' . (defined('FOTO_POLA_JALUR') ? FOTO_POLA_JALUR : '(tidak terdefinisi)') . "\n";
$fungsiFoto = array_values(array_filter(get_defined_functions()['user'], function ($n) { return stripos($n, 'foto') !== false; }));
echo 'Fungsi foto di foto_lib : ' . ($fungsiFoto ? implode(', ', $fungsiFoto) : '(tidak ada)') . "\n";
echo 'Folder api/ (dirname)   : ' . dirname(__DIR__) . "\n";

try {
    $uu = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
    $r  = api_call('laporan', [
        'id_user' => (string)(int)($uu['id'] ?? ($uu['id_user'] ?? 0)),
        'tgl1' => date('Y-m-01'), 'tgl2' => date('Y-m-d'), 'status' => '', 'ao' => '',
    ], (string)(api_cfg()['path_setoran'] ?? ''), 60);
    $g = '';
    foreach ((array)($r['rows'] ?? []) as $x) { if (!empty($x['gambar'])) { $g = (string)$x['gambar']; break; } }
    echo 'Nilai "gambar" dari API : ' . ($g !== '' ? $g : '(tidak ada baris dengan foto)') . "\n";
    if ($g !== '') {
        echo 'Cocok FOTO_POLA_JALUR   : ' . ya(defined('FOTO_POLA_JALUR') && preg_match(FOTO_POLA_JALUR, $g)) . "\n";
        $cand = dirname(__DIR__) . '/' . ltrim($g, '/');
        echo 'Dicari di               : ' . $cand . "\n";
        echo 'Berkas ada (is_file)    : ' . ya(is_file($cand)) . "\n";
        echo 'realpath                : ' . (realpath($cand) ?: '(tidak ada)') . "\n";
        $thumb = export_gambar_kotak($cand);
        echo 'export_gambar_kotak()   : ' . ($thumb !== null ? 'BERHASIL, ' . strlen($thumb) . ' byte' : 'null (gagal)') . "\n";
    }
} catch (Throwable $e) {
    echo 'Gagal memanggil API     : ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200) . "\n";
}
