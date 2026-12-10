<?php
// Proxy (folder api/). Hanya meneruskan ke backend. id_user dari sesi.
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';

function keluar($d, $kode = 200) {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
function nilai_post($k, $maks = 2000000) {          // setiap isian dikirim sebagai JSON
    $v = $_POST[$k] ?? 'null';
    if (!is_string($v) || strlen($v) > $maks) keluar(['error' => 'Data terlalu besar atau tidak valid.'], 422);
    return json_decode($v, true);
}

if (!boleh('web_wizard_analisa')) keluar(['error' => 'Tidak punya akses.'], 403);
$aksi = $_POST['aksi'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($aksi, ['kriteria', 'draft_simpan', 'draft_daftar', 'draft_buka', 'draft_hapus', 'simpan'], true)) keluar(['error' => 'Permintaan tidak dikenal.'], 400);
$idUser = (int)((auth_user() ?? [])['id'] ?? 0);
if ($idUser < 1) keluar(['error' => 'Silakan masuk ulang.'], 403);

$isi = ['id_user' => $idUser];
if (in_array($aksi, ['draft_simpan', 'draft_buka', 'draft_hapus', 'simpan'], true)) $isi['draft_id'] = (int)nilai_post('draft_id', 20);
if (in_array($aksi, ['draft_simpan', 'simpan'], true)) {
    $isi['data'] = nilai_post('data');
    if (!is_array($isi['data'])) keluar(['error' => 'Format data tidak valid.'], 422);
}
if ($aksi === 'draft_simpan') $isi['langkah'] = (int)nilai_post('langkah', 5);
try {
    $r = api_call('analisa_' . $aksi, $isi, api_cfg()['path_analisa']);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Gagal diproses.')], 422);
    keluar($r['data'] ?? []);
} catch (Throwable $e) {
    error_log('api_wiz_analisa: ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia.'], 502);
}