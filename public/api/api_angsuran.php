<?php
/**
 * Proxy Daftar Angsuran untuk cetak_angsuran.php. Letak: folder api/.
 *   GET ?awal=YYYY-MM-DD&akhir=YYYY-MM-DD&ao=
 */
require __DIR__ . '/../lib.php';           // wajib login
require_once __DIR__ . '/api_client.php';
akses_atau_403('web_tagihan');             // hak akses menu Tagihan AO

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') keluar(['error' => 'Method tidak diizinkan.'], 405);

$u   = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$uid = (int)($u['id'] ?? $u['id_user'] ?? $u['user_id'] ?? 0);
if ($uid <= 0) keluar(['error' => 'Sesi login tidak memuat id pengguna. Hubungi admin.'], 500);

$awal    = trim((string)($_GET['awal'] ?? ''));
$akhir   = trim((string)($_GET['akhir'] ?? ''));
$ao      = trim((string)($_GET['ao'] ?? ''));
$tglOk = function (string $t): bool { $d = DateTime::createFromFormat('Y-m-d', $t); return $d && $d->format('Y-m-d') === $t; };
if (($awal === '') !== ($akhir === ''))                              keluar(['error' => 'Isi tanggal awal dan tanggal akhir, atau kosongkan keduanya.'], 422);
if ($awal !== '' && (!$tglOk($awal) || !$tglOk($akhir)))              keluar(['error' => 'Tanggal tidak valid.'], 422);
if ($awal !== '' && $akhir < $awal)                                   keluar(['error' => 'Tanggal akhir tidak boleh sebelum tanggal awal.'], 422);
if ($awal !== '' && substr($awal, 0, 7) !== substr($akhir, 0, 7))     keluar(['error' => 'Tanggal awal dan akhir harus dalam bulan yang sama.'], 422);
if ($ao !== '' && !preg_match('/^[A-Za-z0-9_.\-]{1,20}$/', $ao))      keluar(['error' => 'Kode AO tidak valid.'], 422);
if ($awal === '') keluar(['error' => 'Tanggal awal dan akhir wajib diisi.'], 422);

try {
    $p = ['uid' => (string)$uid, 'awal' => $awal, 'akhir' => $akhir];
    if ($ao !== '') $p['ao'] = $ao;

    $r = api_call('angsuran', ['params' => $p], api_cfg()['path_monitoring'], 60);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Data tidak dapat dimuat.')], 502);

    $d = (array)($r['data'] ?? []);
    if (!empty($d['error'])) keluar(['error' => (string)$d['error']], 422);
    keluar($d);
} catch (Throwable $e) {
    error_log('api_angsuran: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}
