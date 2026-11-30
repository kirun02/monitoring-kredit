<?php
/**
 * Proxy "Laporan kegiatan AO harian" untuk Tracking.php (API), jenis_req "kegiatan". Letak: folder api/.
 * TIDAK menyentuh database: semuanya lewat API (terenkripsi), memakai 'path_tracking' di config.api.php.
 *
 *   GET ?tgl=YYYY-MM-DD[&ao=ID]
 *     -> {peran, tgl, ao:{id,nama}|null, daftar_ao:[{id,nama}],
 *         kegiatan:[{jenis,id,jam,judul,detail,ket,jumlah,status,foto,lat,lng}],
 *         rute:[{waktu,lat,lng,acc}]}
 *
 * Catatan:
 *  - id_user SELALU dari sesi login. API (bukan proxy) yang menentukan siapa boleh melihat apa:
 *    role "ao" hanya melihat kegiatannya sendiri (parameter ao diabaikan), "admin"/"pimpinan" memilih AO.
 *    Admin/pimpinan tanpa parameter ao hanya menerima daftar_ao.
 *  - Hak menu: web_lap_kegiatan_ao.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';

akses_atau_403('web_lap_kegiatan_ao');
date_default_timezone_set('Asia/Jakarta');

const KA_TIMEOUT = 60;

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

function ka_tgl_ok($t)
{
    return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

/** Jalur foto dari API -> URL yang boleh dipakai halaman. Dua pola yang dikenal: foto setoran (lewat foto.php) dan foto promosi. Selain itu dikosongkan. */
function ka_foto_url($g)
{
    $g = (string)$g;
    if ($g === '') return '';
    if (preg_match(FOTO_POLA_JALUR, $g)) return 'foto.php?f=' . rawurlencode($g);
    if (preg_match('#^uploads/promosi/\d{4}/\d{2}/[0-9a-f]{16}\.jpg$#', $g)) return $g;
    return '';
}

function ka_angka($v)
{
    return is_numeric($v) ? (float)$v : null;
}

// ---------- sesi dan filter ----------
if ($_SERVER['REQUEST_METHOD'] !== 'GET') gagal('Metode tidak diizinkan.', 405);

$u      = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) gagal('Akun tidak valid. Silakan masuk ulang.', 403);

$path = (string)(api_cfg()['path_tracking'] ?? '');
if ($path === '') gagal("'path_tracking' belum diisi di config.api.php", 500);

$tgl = trim((string)($_GET['tgl'] ?? ''));
$ao  = trim((string)($_GET['ao'] ?? ''));
if (!ka_tgl_ok($tgl))                                       gagal('Tanggal tidak valid.');
if ($ao !== '' && (!ctype_digit($ao) || strlen($ao) > 9))   gagal('AO tidak valid.');

// ---------- panggil API ----------
try {
    $r = api_call('kegiatan', ['id_user' => (string)$idUser, 'tgl' => $tgl, 'ao' => $ao], $path, KA_TIMEOUT);
    if (($r['status'] ?? '') !== 'success') gagal((string)($r['message'] ?? 'Laporan tidak dapat dimuat.'));

    $kegiatan = [];
    foreach (array_slice((array)($r['kegiatan'] ?? []), 0, 500) as $x) {
        $jenis = (string)($x['jenis'] ?? '');
        if (!in_array($jenis, ['kunjungan', 'promosi', 'tabungan'], true)) continue;
        $lat = ka_angka($x['lat'] ?? null);
        $lng = ka_angka($x['lng'] ?? null);
        $ok  = $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180;
        $kegiatan[] = [
            'jenis'  => $jenis,
            'id'     => (string)($x['id'] ?? ''),
            'jam'    => (string)($x['jam'] ?? ''),
            'judul'  => (string)($x['judul'] ?? ''),
            'detail' => (string)($x['detail'] ?? ''),
            'ket'    => (string)($x['ket'] ?? ''),
            'jumlah' => ka_angka($x['jumlah'] ?? null),
            'status' => (string)($x['status'] ?? ''),
            'foto'   => ka_foto_url($x['foto'] ?? ''),
            'lat'    => $ok ? $lat : null,
            'lng'    => $ok ? $lng : null,
        ];
    }

    $rute = [];
    foreach (array_slice((array)($r['rute'] ?? []), 0, 200) as $x) {
        $lat = ka_angka($x['lat'] ?? null);
        $lng = ka_angka($x['lng'] ?? null);
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) continue;
        $rute[] = ['waktu' => (string)($x['waktu'] ?? ''), 'lat' => $lat, 'lng' => $lng, 'acc' => ka_angka($x['acc'] ?? null)];
    }

    $daftarAo = [];
    foreach (array_slice((array)($r['daftar_ao'] ?? []), 0, 500) as $a) {
        $daftarAo[] = ['id' => (string)($a['id'] ?? ''), 'nama' => (string)($a['nama'] ?? '')];
    }

    $aoInfo = null;
    if (!empty($r['ao']) && is_array($r['ao'])) $aoInfo = ['id' => (string)($r['ao']['id'] ?? ''), 'nama' => (string)($r['ao']['nama'] ?? '')];

    keluar([
        'peran'     => (string)($r['peran'] ?? ''),
        'tgl'       => $tgl,
        'ao'        => $aoInfo,
        'daftar_ao' => $daftarAo,
        'kegiatan'  => $kegiatan,
        'rute'      => $rute,
    ]);
} catch (Throwable $e) {
    error_log('api_laporan_ao: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa isi laporan
    gagal('Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502);
}
