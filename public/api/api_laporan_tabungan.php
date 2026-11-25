<?php
/**
 * Proxy "Laporan pickup tabungan" untuk Setoran_tabungan.php (API), jenis_req "laporan".
 * Letak: folder api/. TIDAK menyentuh database: semuanya lewat API (terenkripsi).
 *
 *   GET ?tgl1=YYYY-MM-DD&tgl2=YYYY-MM-DD[&status=diterima|disetor|ditolak][&ao=ID]
 *     -> {rows:[{id,waktu,ao,rek,nama,jumlah,no_bukti,status,keterangan,lokasi,foto}],
 *         total, terpotong, daftar_ao:[{id,nama}], peran}
 *
 * Catatan:
 *  - id_user SELALU dari sesi login. API (bukan proxy) yang menentukan siapa boleh melihat apa:
 *    role "ao" hanya melihat setorannya sendiri, "admin"/"pimpinan" melihat semua.
 *  - Proxy memakai path yang sama dengan api_setoran_tabungan.php ('path_setoran' di config.api.php).
 *  - Hak menu: web_lap_pickup.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';

akses_atau_403('web_lap_pickup');
date_default_timezone_set('Asia/Jakarta');

const POLA_LOKASI = '/^-?\d{1,3}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/';
const MAKS_HARI   = 92;
const TIMEOUT_API = 60;

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function gagal($pesan, $kode = 422)
{
    keluar(['error' => (string)$pesan], $kode);
}

function tgl_valid($t)
{
    return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

// ---------- sesi dan konfigurasi ----------
if ($_SERVER['REQUEST_METHOD'] !== 'GET') gagal('Metode tidak diizinkan.', 405);

$u      = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) gagal('Akun tidak valid. Silakan masuk ulang.', 403);

$path = (string)(api_cfg()['path_setoran'] ?? '');
if ($path === '') gagal("'path_setoran' belum diisi di config.api.php", 500);

// ---------- filter ----------
$tgl1   = trim((string)($_GET['tgl1'] ?? ''));
$tgl2   = trim((string)($_GET['tgl2'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$ao     = (string)($_GET['ao'] ?? '');

if (!tgl_valid($tgl1) || !tgl_valid($tgl2)) gagal('Tanggal tidak valid.');
if ($tgl1 > $tgl2)                          gagal('Tanggal awal tidak boleh sesudah tanggal akhir.');
if ((strtotime($tgl2) - strtotime($tgl1)) / 86400 > MAKS_HARI) gagal('Rentang tanggal maksimal ' . MAKS_HARI . ' hari.');
if (!in_array($status, ['', 'diterima', 'disetor', 'ditolak'], true)) gagal('Status tidak valid.');
if ($ao !== '' && (!ctype_digit($ao) || strlen($ao) > 9))             gagal('AO tidak valid.');

// ---------- panggil API ----------
try {
    $r = api_call('laporan', [
        'id_user' => (string)$idUser,
        'tgl1'    => $tgl1,
        'tgl2'    => $tgl2,
        'status'  => $status,
        'ao'      => $ao,
    ], $path, TIMEOUT_API);

    if (($r['status'] ?? '') !== 'success') gagal((string)($r['message'] ?? 'Laporan tidak dapat dimuat.'));

    $rows = [];
    foreach ((array)($r['rows'] ?? []) as $x) {
        $g   = (string)($x['gambar'] ?? '');
        $lok = trim((string)($x['lokasi'] ?? ''));
        $rows[] = [
            'id'         => (int)($x['id'] ?? 0),
            'waktu'      => (string)($x['waktu'] ?? ''),
            'ao'         => (string)($x['ao'] ?? ''),
            'rek'        => (string)($x['rek'] ?? ''),
            'nama'       => (string)($x['nama'] ?? ''),
            'jumlah'     => (float)($x['jumlah'] ?? 0),
            'no_bukti'   => (string)($x['no_bukti'] ?? ''),
            'status'     => (string)($x['status'] ?? ''),
            'keterangan' => (string)($x['keterangan'] ?? ''),
            'lokasi'     => preg_match(POLA_LOKASI, $lok) ? $lok : '',
            'foto'       => preg_match(FOTO_POLA_JALUR, $g) ? 'foto.php?f=' . rawurlencode($g) : '',
        ];
    }

    $daftarAo = [];
    foreach (array_slice((array)($r['daftar_ao'] ?? []), 0, 500) as $a) {
        $daftarAo[] = ['id' => (string)($a['id'] ?? ''), 'nama' => (string)($a['nama'] ?? '')];
    }

    keluar([
        'rows'      => $rows,
        'total'     => count($rows),
        'terpotong' => !empty($r['terpotong']),      // API membatasi jumlah baris
        'daftar_ao' => $daftarAo,                    // kosong untuk role ao
        'peran'     => (string)($r['peran'] ?? ''),
    ]);
} catch (Throwable $e) {
    error_log('api_laporan_tabungan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa isi laporan
    gagal('Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502);
}
