<?php
// Proxy (folder api/). Meneruskan ke backend Setting.php. id_user dari sesi. Hak akses menu: web_setting_analisa (backend mengecek peran Admin lagi).
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';

function keluar($d, $kode = 200) {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}
function nilai_post($k, $maks = 500000) {
    if (!isset($_POST[$k])) return null;
    $v = $_POST[$k];
    if (!is_string($v) || strlen($v) > $maks) keluar(['error' => 'Data terlalu besar atau tidak valid.'], 422);
    return json_decode($v, true);
}

const AKSI = ['produk_daftar', 'produk_simpan', 'param_daftar', 'param_simpan', 'log_daftar'];

if (!boleh('web_setting_analisa')) keluar(['error' => 'Tidak punya akses.'], 403);
$aksi = $_POST['aksi'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($aksi, AKSI, true)) keluar(['error' => 'Permintaan tidak dikenal.'], 400);
$idUser = (int)((auth_user() ?? [])['id'] ?? 0);
if ($idUser < 1) keluar(['error' => 'Silakan masuk ulang.'], 403);

$isi = ['id_user' => $idUser];
foreach (['kd_skema' => 3, 'kd_asal' => 3, 'tabel' => 20] as $k => $maks) {
    if (($v = nilai_post($k, 100)) !== null) $isi[$k] = is_string($v) ? mb_substr($v, 0, $maks) : '';
}
foreach (['data', 'rows'] as $k) {
    if (($v = nilai_post($k)) !== null) { if (!is_array($v)) keluar(['error' => 'Format data tidak valid.'], 422); $isi[$k] = $v; }
}
try {
    $r = api_call($aksi, $isi, api_cfg()['path_setting']);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Gagal diproses.')], 422);
    unset($r['status']);
    keluar($r);
} catch (Throwable $e) {
    error_log('api_setting: ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia.'], 502);
}
