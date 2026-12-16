<?php
/**
 * Unggah foto agunan (multipart). Berkas diproses dan disimpan oleh foto_lib.php (dibaca ulang jadi JPEG, EXIF dibuang, di luar folder web),
 * lalu jalurnya dicatat di backend (foto_tambah). Bila backend menolak, berkas langsung dihapus lagi.
 * Letak: folder api/. Tampil lewat foto.php (wajib login). id_user selalu dari sesi.
 */
require __DIR__ . '/../lib.php';              // wajib login + CSRF untuk POST
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';

function keluar($d, $kode = 200) {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!boleh('web_wizard_analisa')) keluar(['error' => 'Tidak punya akses.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') keluar(['error' => 'Permintaan tidak dikenal.'], 400);
$idUser = (int)((auth_user() ?? [])['id'] ?? 0);
if ($idUser < 1) keluar(['error' => 'Silakan masuk ulang.'], 403);

$id        = (int)($_POST['id'] ?? 0);
$idAgunan  = (int)($_POST['id_agunan'] ?? 0);
if ($id < 1 || $idAgunan < 1) keluar(['error' => 'Simpan agunan dulu sebelum mengunggah foto.'], 422);

if (empty($_FILES['foto']) || ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) keluar(['error' => 'Pilih foto terlebih dahulu.'], 422);

$rel = '';
try {
    $rel = foto_simpan($_FILES['foto'] ?? [], $idUser);
} catch (RuntimeException $e) {
    keluar(['error' => $e->getMessage()], 422);
}
try {
    $r = api_call('foto_tambah', ['id_user' => $idUser, 'id' => $id, 'id_agunan' => $idAgunan, 'path' => $rel], api_cfg()['path_analisa']);
    if (($r['status'] ?? '') !== 'success') { foto_hapus($rel); keluar(['error' => (string)($r['message'] ?? 'Foto ditolak.')], 422); }
    keluar(['foto' => ['id' => (int)($r['id'] ?? 0), 'path' => $rel]]);
} catch (Throwable $e) {
    foto_hapus($rel);
    error_log('api_foto_agunan: ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi.'], 502);
}
