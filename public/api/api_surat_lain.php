<?php
/**
 * Proxy surat pemberitahuan tunggakan dan surat panggilan untuk halaman surat_lain.php.
 * TIDAK menyentuh database: semuanya lewat API backend (terenkripsi).
 *
 *   GET ?jenis=status&rekening=a,b,c          -> {data:[{rekening, surat:[...]}]}
 *   GET ?jenis=siapkan&rekening=&tipe=        -> {jenis, urutan, debitur, default, sebelumnya, menunggu_batas}
 *   GET ?jenis=surat&id=                      -> {surat:{...}} isi surat terbit untuk form koreksi (akun non-AO)
 *
 * Penerbitan dan cetak PDF lewat ../sl_pdf.php (POST), bukan di sini.
 * Daftar debitur memakai api_surat_peringatan.php?jenis=daftar yang sudah ada.
 * Kode AO untuk akun staff 'ao' dipaksa dari sesi (kunci 'kode_ao'); isi dari browser tidak dipercaya.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
date_default_timezone_set('Asia/Jakarta');
akses_atau_403('web_surat_peringatan');          // izin menu yang sama dengan Surat peringatan

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$u     = auth_user() ?? [];
$sp    = require __DIR__ . '/../sp_config.php';
$cfg   = api_cfg();
$path  = $cfg['path_surat_lain'] ?? ($sp['path_lain'] ?? '/api_monitoring/Surat_lain');
$jenis = (string)($_GET['jenis'] ?? '');

$ao = '';
if (($u['staff'] ?? '') === 'ao') {
    $ao = trim((string)($u['kode_ao'] ?? ''));
    if ($ao === '') keluar(['error' => 'Akun AO ini belum memiliki kode AO.'], 403);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') keluar(['error' => 'Permintaan tidak dikenal.'], 405);

    if ($jenis === 'status') {
        $noreks = [];
        foreach (explode(',', (string)($_GET['rekening'] ?? '')) as $r) {
            $r = trim($r);
            if (preg_match('/^[0-9A-Za-z]{1,15}$/', $r)) $noreks[$r] = $r;
        }
        $noreks = array_slice(array_values($noreks), 0, 50);
        if (!$noreks) keluar(['status' => 'success', 'data' => []]);
        $r = api_call('status', ['rekening' => $noreks, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Status surat tidak dapat dimuat.')], 502);
        keluar($r);
    }

    if ($jenis === 'siapkan') {
        $rek  = trim((string)($_GET['rekening'] ?? ''));
        $tipe = (string)($_GET['tipe'] ?? '');
        if (!preg_match('/^[0-9A-Za-z]{1,15}$/', $rek)) keluar(['error' => 'Nomor rekening tidak valid.'], 422);
        if ($tipe !== 'pemberitahuan' && $tipe !== 'panggilan') keluar(['error' => 'Jenis surat tidak valid.'], 422);
        $r = api_call('siapkan', ['rekening' => $rek, 'tipe' => $tipe, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Data tidak dapat dimuat.')], 422);
        keluar($r);
    }

    if ($jenis === 'surat') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id < 1) keluar(['error' => 'id wajib diisi.'], 422);
        $r = api_call('ambil', ['id' => $id, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Surat tidak dapat dimuat.')], 422);
        keluar($r);
    }

    keluar(['error' => 'Permintaan tidak dikenal.'], 400);
} catch (Throwable $e) {
    error_log('api_surat_lain: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}