<?php
/**
 * Endpoint JSON untuk undian.php. Letak: sejajar dengan lib.php (folder public).
 * Browser -> file ini -> api_call() terenkripsi -> API lokal (controller Undian).
 *
 * lib.php sudah: memaksa login (require_login) dan memeriksa token CSRF pada setiap POST (csrf_check, field _csrf),
 * jadi di sini tidak diulang. ID pengguna SELALU dari sesi, bukan dari browser.
 * Hak akses (siapa boleh menarik/melihat) diputuskan di API.
 */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/api/api_client.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function un_out(array $arr, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    un_out(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

$u   = $_SESSION['user'] ?? null;                 // sama seperti lib.php (tracker/lonceng memakai $_SESSION['user']['id'])
$uid = is_array($u) ? ($u['id'] ?? $u['id_user'] ?? null) : null;
if (!ctype_digit((string)$uid) || (int)$uid < 1) {
    un_out(['status' => 'error', 'message' => 'Sesi habis atau akun tidak dikenali. Silakan masuk lagi.'], 401);
}

$aksi = (string)($_POST['aksi'] ?? '');
$isi  = ['id_user' => (int)$uid];

switch ($aksi) {
    case 'info':
    case 'pemenang':
        break;
    case 'tarik':
        $isi['hadiah'] = mb_substr(trim((string)($_POST['hadiah'] ?? '')), 0, 60);
        $isi['jumlah'] = (int)($_POST['jumlah'] ?? 1);
        break;
    case 'batal':
        $isi['id']     = (int)($_POST['id'] ?? 0);
        $isi['alasan'] = mb_substr(trim((string)($_POST['alasan'] ?? '')), 0, 200);
        break;
    default:
        un_out(['status' => 'error', 'message' => 'Aksi tidak dikenal.'], 400);
}

try {
    $path = api_cfg()['path_undian'] ?? '';
    if ($path === '') {
        throw new RuntimeException("path_undian belum diatur di config.api.php (mis. '/api_monitoring/Undian')");
    }
    // api_call menambahkan client_ip dan username (terenkripsi) untuk log API
    $r = api_call($aksi, $isi, $path, 60);
    un_out($r);                                    // {status, message?, ...} apa adanya dari API
} catch (Throwable $e) {
    error_log('undian_api/' . $aksi . ': ' . $e->getMessage());
    un_out(['status' => 'error', 'message' => 'Layanan undian tidak tersedia. Coba lagi nanti.'], 502);
}