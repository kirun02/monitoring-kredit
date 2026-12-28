<?php
/**
 * Proxy "Tracker lokasi AO" untuk Lokasi_ao.php (API). Letak: folder api/. TIDAK menyentuh database: lewat API (terenkripsi).
 *
 *   POST lat, lng, accuracy (+ _csrf)  -> {ok:true, waktu}     hanya untuk akun role AO yang kode_ao-nya terisi
 *
 * Catatan:
 *  - id_user dan kode_ao SELALU dari sesi login. API memeriksa ulang kode_ao dan status aktif di app_user.
 *  - lib.php sudah menjalankan require_login (JSON 401 bila sesi habis) dan csrf_check (419).
 *    Setiap kiriman memperpanjang sesi (auth_user() memperbarui 'last'); batas 8 jam sejak login tetap berlaku.
 *  - config.api.php : 'path_lokasi' => '/api_monitoring/Lokasi_ao'
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
date_default_timezone_set('Asia/Jakarta');

function trk_keluar(array $data, int $kode = 200): void
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') trk_keluar(['ok' => false, 'msg' => 'Metode tidak diizinkan.'], 405);

$u      = (array)(auth_user() ?? []);
$idUser = (int)($u['id'] ?? 0);
$role   = strtolower(trim((string)($u['staff'] ?? '')));   // admin | pimpinan | ao | ...
if ($idUser < 1 || $role !== 'ao' || trim((string)($u['kode_ao'] ?? '')) === '') {
    trk_keluar(['ok' => false, 'msg' => 'Pelacakan lokasi hanya untuk akun AO.'], 403);
}

$path = (string)(api_cfg()['path_lokasi'] ?? '');
if ($path === '') trk_keluar(['ok' => false, 'msg' => "'path_lokasi' belum diisi di config.api.php"], 500);

// ---------- validasi koordinat ----------
$lat = $_POST['lat'] ?? '';
$lng = $_POST['lng'] ?? '';
if (!is_numeric($lat) || !is_numeric($lng)) trk_keluar(['ok' => false, 'msg' => 'Koordinat tidak valid.'], 422);
$lat = (float)$lat;
$lng = (float)$lng;
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
    trk_keluar(['ok' => false, 'msg' => 'Koordinat tidak valid.'], 422);
}
$akurasi = (isset($_POST['accuracy']) && is_numeric($_POST['accuracy'])) ? (int)max(0, min(100000, (float)$_POST['accuracy'])) : 0;

// ---------- kirim ke API ----------
try {
    $r = api_call('simpan', [
        'id_user' => (string)$idUser,
        'lat'     => number_format($lat, 7, '.', ''),
        'lng'     => number_format($lng, 7, '.', ''),
        'akurasi' => $akurasi,
    ], $path, 30);

    if (($r['status'] ?? '') !== 'success') {
        trk_keluar(['ok' => false, 'msg' => (string)($r['message'] ?? 'Lokasi tidak dapat disimpan.')], 422);
    }
    trk_keluar(['ok' => true, 'waktu' => (string)($r['waktu'] ?? '')]);
} catch (Throwable $e) {
    error_log('api_tracking: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa koordinat
    trk_keluar(['ok' => false, 'msg' => 'Layanan sedang tidak tersedia.'], 502);
}