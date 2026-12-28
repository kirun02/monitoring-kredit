<?php
// Proxy nominatif tabungan -> API Setoran_tabungan, jenis_req "nominatif". Hak menu: web_nom_tabungan.
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
akses_atau_403('web_nom_tabungan');

function keluar($d, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$u      = (array)(auth_user() ?? []);
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
$path   = (string)(api_cfg()['path_setoran'] ?? '');
if ($idUser < 1) keluar(['error' => 'Akun tidak valid. Silakan masuk ulang.'], 403);
if ($path === '') keluar(['error' => "'path_setoran' belum diisi di config.api.php"], 500);

$kirim = ['id_user' => (string)$idUser];
foreach (['kantor', 'produk', 'ao', 'q', 'nol'] as $k) $kirim[$k] = trim((string)($_GET[$k] ?? ''));
foreach (['min', 'max'] as $k) $kirim[$k] = preg_replace('/\D/', '', (string)($_GET[$k] ?? ''));   // "1.000.000" -> "1000000"

try {
    $r = api_call('nominatif', $kirim, $path, 60);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Laporan tidak dapat dimuat.')], 422);
    keluar(['rows' => $r['rows'] ?? [], 'total' => $r['total'] ?? [], 'opsi' => $r['opsi'] ?? []]);
} catch (Throwable $e) {
    error_log('api_nominatif_tabungan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}