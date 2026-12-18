<?php
// Proxy (folder api/). Hanya meneruskan ke backend (Analisa.php). id_user dari sesi, tidak pernah dari browser.
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';

function keluar($d, $kode = 200) {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}
function nilai_post($k, $maks = 2000000) {          // setiap isian dikirim browser sebagai JSON
    if (!isset($_POST[$k])) return null;
    $v = $_POST[$k];
    if (!is_string($v) || strlen($v) > $maks) keluar(['error' => 'Data terlalu besar atau tidak valid.'], 422);
    return json_decode($v, true);
}

const AKSI = ['master', 'buat', 'simpan_langkah', 'ambil', 'daftar', 'kriteria', 'hasil', 'final', 'deviasi_ajukan', 'batalkan', 'opini', 'opini_narasi', 'opini_kesimpulan', 'opini_kepatuhan', 'putus_akhir', 'kembalikan', 'foto_hapus'];

if (!boleh('web_wizard_analisa') && !boleh('web_daftar_analisa')) keluar(['error' => 'Tidak punya akses.'], 403);
$aksi = $_POST['aksi'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($aksi, AKSI, true)) keluar(['error' => 'Permintaan tidak dikenal.'], 400);
$idUser = (int)((auth_user() ?? [])['id'] ?? 0);
if ($idUser < 1) keluar(['error' => 'Silakan masuk ulang.'], 403);

$isi = ['id_user' => $idUser];
foreach (['id', 'langkah', 'page', 'id_foto'] as $k) if (($v = nilai_post($k, 20)) !== null) $isi[$k] = (int)$v;
foreach (['kd_skema' => 3, 'status' => 12, 'q' => 60, 'alasan' => 1000, 'tingkat' => 10, 'narasi' => 2000, 'hasil_kepatuhan' => 20, 'aspek' => 12, 'penilaian' => 10, 'catatan' => 300, 'mitigasi' => 1000, 'syarat' => 1000, 'anggota' => 300, 'no_risalah' => 60] as $k => $maks) {
    if (($v = nilai_post($k, 4000)) !== null) $isi[$k] = is_string($v) ? mb_substr($v, 0, $maks) : '';
}
if (($v = nilai_post('milik', 10)) !== null) $isi['milik'] = (bool)$v;   // daftar: hanya analisa buatan sendiri
if (($v = nilai_post('setuju', 10)) !== null) $isi['setuju'] = (bool)$v;   // hanya dipakai putus_akhir; hak dicek di backend
if (($v = nilai_post('antrean', 10)) !== null) $isi['antrean'] = (bool)$v;   // daftar: antrean opini main risk
foreach (['plafon_setuju', 'tenor_setuju', 'bunga_setuju'] as $k) if (($v = nilai_post($k, 30)) !== null) $isi[$k] = is_numeric($v) ? $v + 0 : null;   // hanya putus_akhir; nilai dicek ulang di backend
if (is_array($v = nilai_post('biaya'))) $isi['biaya'] = $v;   // hanya putus_akhir; dicek ulang di backend
if (($v = nilai_post('data')) !== null) {
    if (!is_array($v)) keluar(['error' => 'Format data tidak valid.'], 422);
    $isi['data'] = $v;
}
try {
    $tunggu = in_array($aksi, ['opini_narasi', 'opini_kesimpulan'], true) ? 170 : null;   // AI lokal lambat; null = bawaan 30 detik
    if ($tunggu) @set_time_limit(190);
    $r = api_call($aksi, $isi, api_cfg()['path_analisa'], $tunggu);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Gagal diproses.')], 422);
    unset($r['status']);
    // berkas foto ada di hosting: hapus bila catatannya dihapus (foto_hapus) atau agunannya dihapus (simpan_langkah 4)
    if ($aksi === 'foto_hapus' && !empty($r['path'])) { foto_hapus((string)$r['path']); unset($r['path']); }
    if (!empty($r['foto_hapus']) && is_array($r['foto_hapus'])) { foreach ($r['foto_hapus'] as $p) foto_hapus((string)$p); unset($r['foto_hapus']); }
    keluar($r);
} catch (Throwable $e) {
    error_log('api_wiz_analisa: ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia.'], 502);
}