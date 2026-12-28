<?php
/**
 * Proxy surat peringatan untuk halaman surat_peringatan.php. TIDAK menyentuh database: semuanya lewat API backend (terenkripsi).
 *
 *   GET ?jenis=daftar&page=&nama=&min_hari=   -> {debitur:[...], total, total_page, page}
 *   GET ?jenis=siapkan&rekening=              -> {sp_ke, debitur, default, sebelumnya, menunggu_batas}
 *   GET ?jenis=riwayat&rekening=              -> {riwayat:[...], sp_berikut}
 *   GET ?jenis=surat&id=                      -> {surat:{...}} isi SP terbit untuk form koreksi (akun non-AO)
 *
 * Penerbitan dan cetak PDF lewat ../sp_pdf.php (POST), bukan di sini.
 * Kode AO untuk akun staff 'ao' dipaksa dari sesi (kunci 'kode_ao'); isi dari browser tidak dipercaya.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
date_default_timezone_set('Asia/Jakarta');
akses_atau_403('web_surat_peringatan');          // hanya pengguna yang diberi menu Surat peringatan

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
$path  = $cfg['path_sp'] ?? $sp['path_sp'];
$jenis = (string)($_GET['jenis'] ?? '');

// AO hanya boleh melihat debitur miliknya
$ao = '';
if (($u['staff'] ?? '') === 'ao') {
    $ao = trim((string)($u['kode_ao'] ?? ''));
    if ($ao === '') keluar(['error' => 'Akun AO ini belum memiliki kode AO.'], 403);
}

function rek_get()
{
    $r = trim((string)($_GET['rekening'] ?? ''));
    if (!preg_match('/^[0-9A-Za-z]{1,15}$/', $r)) keluar(['error' => 'Nomor rekening tidak valid.'], 422);
    return $r;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') keluar(['error' => 'Permintaan tidak dikenal.'], 405);

    if ($jenis === 'daftar') {
        $nama = trim((string)($_GET['nama'] ?? ''));
        if ($nama !== '' && mb_strlen($nama) < 2) keluar(['error' => 'Nama minimal 2 karakter.'], 422);
        $r = api_call('daftar', [
            'page'         => max(1, min(10000, (int)($_GET['page'] ?? 1))),
            'total_record' => 20,
            'nama'         => $nama,
            'min_hari'     => max(0, min(100000, (int)($_GET['min_hari'] ?? 1))),
            'ao'           => $ao,
        ], $path);
        if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Daftar tidak dapat dimuat.')], 502);
        keluar($r);
    }

    if ($jenis === 'siapkan' || $jenis === 'riwayat') {
        $r = api_call($jenis, ['rekening' => rek_get(), 'ao' => $ao], $path);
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
    error_log('api_surat_peringatan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}