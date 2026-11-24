<?php
/**
 * Upload tabungan dari Excel (.xlsx). Letak: folder api/.
 *
 *   POST api/api_tabungan_upload.php   (multipart: berkas, mode=periksa|simpan, _csrf)
 *     -> membaca Excel di hosting, memeriksa baris, lalu (mode simpan) mengirim barisnya terenkripsi ke API Tabungan_api.php
 *        (memakai Tabungan_model yang sama dengan halaman mobile). Yang belum ada ditambahkan, yang sudah ada diperbarui.
 *     mode periksa = tidak ada yang tersimpan; hanya menghitung berapa yang akan ditambahkan / diperbarui.
 *
 * Hak akses: menu 'web_upload_tabungan'; hak unggah (admin/pimpinan) diputuskan API. Isi file TIDAK dicatat di log.
 * Pembaca Excel dan pengirim ke API: ../tabungan_lib.php.
 */
require __DIR__ . '/../lib.php';           // wajib login (dan pemeriksaan token CSRF untuk POST)
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../tabungan_lib.php';
akses_atau_403('web_upload_tabungan');

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') keluar(['error' => 'Method tidak diizinkan.'], 405);

$u   = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$uid = (int)($u['id'] ?? $u['id_user'] ?? $u['user_id'] ?? 0);
if ($uid <= 0) keluar(['error' => 'Sesi login tidak memuat id pengguna. Hubungi admin.'], 500);

$f = $_FILES['berkas'] ?? null;
if (!$f || !is_array($f)) keluar(['error' => 'Pilih file Excel (.xlsx) dulu.'], 422);
if ($f['error'] !== UPLOAD_ERR_OK) {
    $pesan = [UPLOAD_ERR_INI_SIZE => 'File melebihi batas upload server (upload_max_filesize di php.ini).', UPLOAD_ERR_FORM_SIZE => 'File terlalu besar.',
              UPLOAD_ERR_PARTIAL => 'File hanya terkirim sebagian. Coba lagi.', UPLOAD_ERR_NO_FILE => 'Pilih file Excel (.xlsx) dulu.'];
    keluar(['error' => $pesan[$f['error']] ?? 'File gagal diunggah.'], 422);
}
if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'xlsx') keluar(['error' => 'File harus berformat .xlsx. Simpan ulang dari Excel dengan Save As .xlsx.'], 422);
if ((string)@file_get_contents($f['tmp_name'], false, null, 0, 4) !== "PK\x03\x04") keluar(['error' => 'File bukan .xlsx yang valid (bukan berkas Excel modern).'], 422);
if ((int)$f['size'] > 64 * 1024 * 1024) keluar(['error' => 'Ukuran file maksimal 64 MB.'], 422);

$simpan = (string)($_POST['mode'] ?? 'periksa') === 'simpan';

@set_time_limit(900);
@ini_set('memory_limit', '512M');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();   // proses panjang tidak mengunci sesi

try {
    tab_cek_hak($uid);                                                // akun yang tidak berhak ditolak sejak "Periksa"
    $m = tab_muat($f['tmp_name']);
    $siap = count($m['rows']);
    $hasil = [
        'mode' => $simpan ? 'simpan' : 'periksa', 'berkas' => (string)$f['name'],
        'baris_file' => $m['baris_file'], 'siap' => $siap, 'total_saldo' => $m['total_saldo'], 'duplikat_file' => $m['dobel'],
        'gagal_n' => $m['gagal_n'], 'gagal' => $m['gagal'], 'kolom_ada' => $m['kolom_ada'], 'kolom_tidak_ada' => $m['kolom_tidak_ada'],
    ];
    if (!$m['rows']) keluar(['error' => 'Tidak ada baris yang lolos pemeriksaan.'] + $hasil, 422);

    if (!$simpan) {
        $ada = tab_cek_ada($m['rows'], $uid);
        keluar($hasil + ['baru' => max(0, $siap - $ada), 'diperbarui' => $ada, 'dilewati' => 0]);
    }
    $k = tab_impor($m['rows'], $uid);
    keluar($hasil + $k);
} catch (RuntimeException $e) {
    keluar(['error' => $e->getMessage()], 422);                       // pesan buatan sendiri: aman ditampilkan
} catch (Throwable $e) {
    error_log('api_tabungan_upload: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa isi file
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}
