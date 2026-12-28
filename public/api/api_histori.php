<?php
/** Proxy untuk histori.php. Semua data lewat API backend (terenkripsi). */
require __DIR__ . '/../lib.php';              // wajib login
require_once __DIR__ . '/api_client.php';
akses_atau_403('web_histori');

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$param = function ($k) { return trim((string)($_GET[$k] ?? '')); };
$jenis = $param('jenis');
$wajib = [
    'cari'          => ['q'],
    'fasilitas'     => ['cif', 'nama', 'alamat'],
    'detail_kredit' => ['norek'],
];
if (!isset($wajib[$jenis])) keluar(['error' => 'Permintaan tidak dikenal.'], 400);

$data = [];
foreach ($wajib[$jenis] as $k) $data[$k] = $param($k);
if ($jenis === 'cari' && mb_strlen($data['q']) < 3) keluar(['error' => 'Ketik minimal 3 karakter.'], 422);

try {
    $cfg = api_cfg();
    $r = api_call($jenis, $data, $cfg['path_histori']);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Data tidak dapat dimuat.')], 502);
    unset($r['status']);
    keluar($r);
} catch (Throwable $e) {
    error_log('api_histori: ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia.'], 502);
}
