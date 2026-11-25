<?php
/**
 * Proxy "Setoran tabungan (jemput bola)" untuk Setoran_tabungan.php (API).
 * Letak: folder api/. TIDAK menyentuh database: semuanya lewat API (terenkripsi).
 *
 *   GET  ?jenis=cari&q=KATA        -> {rows:[{rek,nama,alamat,saldo,produk}]}   cari nasabah (nama / no. rekening)
 *   GET  ?jenis=preview            -> {rows:[...], total, jumlah}               setoran hari ini milik pemakai login
 *   POST jenis=insert (multipart)  -> {message, no_bukti, waktu, duplikat}      simpan setoran + foto bukti
 *
 * Catatan:
 *  - id_user SELALU dari sesi login.
 *  - Nama nasabah TIDAK dikirim dari browser; API mengambilnya dari data tabungan berdasarkan no. rekening.
 *  - Foto disimpan di hosting lewat foto_lib.php (di luar folder web, dilihat lewat foto.php yang wajib login);
 *    API hanya menerima jalurnya.
 *  - config.api.php : 'path_setoran' => '/api_monitoring/Setoran_tabungan'
 *  - Hak menu       : web_pickup
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';

akses_atau_403('web_pickup');
date_default_timezone_set('Asia/Jakarta');

const POLA_REK    = '/^[0-9A-Za-z.\-\/]{1,30}$/';
const POLA_KUNCI  = '/^[a-f0-9]{32}$/';
const POLA_LOKASI = '/^-?\d{1,3}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/';
const TIMEOUT_API = 60;

// =====================================================================
// Helper
// =====================================================================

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

/** Panggil API hosting; kalau status bukan success, langsung balas error ke browser. */
function panggil_api($jenis, array $data, $path, $pesanDefault)
{
    $r = api_call($jenis, $data, $path, TIMEOUT_API);
    if (($r['status'] ?? '') !== 'success') {
        throw new ApiDitolak((string)($r['message'] ?? $pesanDefault));
    }
    return $r;
}

class ApiDitolak extends RuntimeException {}

// =====================================================================
// Handler per jenis
// =====================================================================

function aksi_cari($idUser, $path)
{
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2 || mb_strlen($q) > 40) gagal('Ketik minimal 2 karakter.');

    $r = panggil_api('cari', ['id_user' => (string)$idUser, 'q' => $q], $path, 'Pencarian gagal.');

    $rows = [];
    foreach (array_slice((array)($r['rows'] ?? []), 0, 20) as $x) {
        $rows[] = [
            'rek'    => (string)($x['rek'] ?? ''),
            'nama'   => (string)($x['nama'] ?? ''),
            'alamat' => (string)($x['alamat'] ?? ''),
            'saldo'  => $x['saldo'] ?? null,
            'produk' => (string)($x['produk'] ?? ''),
        ];
    }
    keluar(['rows' => $rows]);
}

function aksi_preview($idUser, $path)
{
    $r = panggil_api('preview', ['id_user' => (string)$idUser, 'tgl' => date('Y-m-d')], $path, 'Daftar tidak dapat dimuat.');

    $rows = [];
    $jumlah = 0.0;
    foreach ((array)($r['rows'] ?? []) as $x) {
        $g = (string)($x['gambar'] ?? '');
        $x['foto'] = preg_match(FOTO_POLA_JALUR, $g) ? 'foto.php?f=' . rawurlencode($g) : '';
        unset($x['gambar']);
        $jumlah += (float)($x['jumlah'] ?? 0);
        $rows[] = $x;
    }
    keluar(['rows' => $rows, 'total' => count($rows), 'jumlah' => $jumlah]);
}

function aksi_insert($idUser, $path, &$fotoRel)
{
    // --- ambil & bersihkan input ---
    $rek     = trim((string)($_POST['rek'] ?? ''));
    $jumlah  = preg_replace('/\D+/', '', (string)($_POST['jumlah'] ?? ''));
    $ket     = trim(mb_substr((string)preg_replace('/\s+/u', ' ', (string)($_POST['keterangan'] ?? '')), 0, 300));
    $kunci   = (string)($_POST['kunci'] ?? '');
    $lokasi  = trim((string)($_POST['lokasi'] ?? ''));
    $akurasi = (isset($_POST['lokasi_akurasi']) && is_numeric($_POST['lokasi_akurasi']))
        ? max(0, min(10000000, (float)$_POST['lokasi_akurasi'])) : null;
    $umur    = (isset($_POST['lokasi_umur']) && is_numeric($_POST['lokasi_umur']))
        ? max(0, min(604800, (int)$_POST['lokasi_umur'])) : null;

    // --- validasi ---
    if (!preg_match(POLA_REK, $rek))                                   gagal('Pilih nasabah dulu (tombol Cari).');
    if ($jumlah === '' || strlen($jumlah) > 12 || (int)$jumlah < 1)    gagal('Jumlah setoran tidak valid.');
    if (!preg_match(POLA_KUNCI, $kunci))                               gagal('Permintaan tidak valid. Muat ulang halaman.');
    if (!preg_match(POLA_LOKASI, $lokasi))                             gagal('Lokasi wajib diambil dulu (tombol Ambil Lokasi).');
    if (!isset($_FILES['foto']) || ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        gagal('Foto bukti setoran wajib diisi.');
    }

    // --- simpan foto, lalu kirim ke API ---
    try {
        $fotoRel = foto_simpan($_FILES['foto'], $idUser);
    } catch (RuntimeException $e) {
        gagal($e->getMessage());
    }

    try {
        $r = panggil_api('insert', [
            'id_user'        => (string)$idUser,
            'rek'            => $rek,
            'jumlah'         => $jumlah,
            'keterangan'     => $ket,
            'kunci'          => $kunci,
            'lokasi'         => $lokasi,
            'lokasi_akurasi' => $akurasi,
            'lokasi_umur'    => $umur,
            'foto'           => $fotoRel,
        ], $path, 'Gagal menyimpan setoran.');
    } catch (ApiDitolak $e) {
        foto_hapus($fotoRel);
        gagal($e->getMessage());
    }

    // Kunci yang sama dikirim ulang (ketuk ganda / jaringan putus): API membalas sukses dengan
    // no_bukti yang sama, jadi foto kiriman kedua tidak dipakai.
    $duplikat = !empty($r['duplikat']);
    if ($duplikat) foto_hapus($fotoRel);

    keluar([
        'message'  => (string)($r['message'] ?? 'Setoran tersimpan.'),
        'no_bukti' => (string)($r['no_bukti'] ?? ''),
        'waktu'    => (string)($r['waktu'] ?? ''),
        'duplikat' => $duplikat,
    ]);
}

// =====================================================================
// Main
// =====================================================================

$u      = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) gagal('Akun tidak valid. Silakan masuk ulang.', 403);

$path = (string)(api_cfg()['path_setoran'] ?? '');
if ($path === '') gagal("'path_setoran' belum diisi di config.api.php", 500);

$post    = $_SERVER['REQUEST_METHOD'] === 'POST';
$jenis   = (string)($post ? ($_POST['jenis'] ?? '') : ($_GET['jenis'] ?? ''));
$fotoRel = '';

try {
    if (!$post && $jenis === 'cari')    aksi_cari($idUser, $path);
    if (!$post && $jenis === 'preview') aksi_preview($idUser, $path);
    if ($post  && $jenis === 'insert')  aksi_insert($idUser, $path, $fotoRel);

    gagal('Permintaan tidak dikenal.', 400);
} catch (ApiDitolak $e) {
    gagal($e->getMessage());                       // cari / preview ditolak API
} catch (Throwable $e) {
    try { foto_hapus($fotoRel); } catch (Throwable $e2) {}
    error_log('api_setoran_tabungan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa isi setoran
    gagal('Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502);
}