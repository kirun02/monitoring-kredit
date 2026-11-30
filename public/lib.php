<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';
require_once __DIR__ . '/akses_lib.php';          // hak akses menu per pengguna
auth_session_start();
if (!defined('PUBLIC_PAGE')) require_login();                                   // semua halaman dan endpoint data wajib login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !defined('NO_CSRF_CHECK')) csrf_check();

// ---------- LIB HOSTING: TIDAK menyentuh database. Semua data diambil dari API backend (api_client.php). ----------
// Upload nominatif tidak ada di sini; itu tetap di server lokal.

// ---------- format dasar ----------
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function flash(string $cat, string $msg): void { $_SESSION['flash'][] = [$cat, $msg]; }
function redirect(string $to) { header('Location: ' . $to); exit; }

// ---------- tracker lokasi AO: hanya akun ber-kode_ao; script dimuat di semua halaman (assets/tracker.js) ----------
const TRACKER_INTERVAL_DETIK = 900;            // kirim lokasi tiap 15 menit
const TRACKER_JAM_AWAL       = 6;               // jam kerja (WIB), awal termasuk, akhir tidak
const TRACKER_JAM_AKHIR      = 20;
const TRACKER_HARI           = [1, 2, 3, 4, 5, 6];   // 1 = Senin ... 7 = Minggu
const TRACKER_WAJIB_GPS      = true;            // true: pada jam kerja layar ditutup sampai izin lokasi diberikan dan GPS menyala
const TRACKER_HANYA_MOBILE   = true;            // true: PC/laptop tidak dilacak dan tidak diblokir

function tracker_script_html(): string {
    if (defined('PUBLIC_PAGE')) return '';
    $u = $_SESSION['user'] ?? null;
    if (!is_array($u) || trim((string)($u['kode_ao'] ?? '')) === '') return '';
    return '<script src="assets/tracker.js?v=1" defer data-url="api/api_tracking.php" data-csrf="' . h(csrf_token()) . '"'
         . ' data-uid="' . h((string)($u['id'] ?? '')) . '" data-interval="' . TRACKER_INTERVAL_DETIK . '"'
         . ' data-jam="' . TRACKER_JAM_AWAL . '-' . TRACKER_JAM_AKHIR . '" data-hari="' . implode(',', TRACKER_HARI) . '"'
         . ' data-wajib="' . (TRACKER_WAJIB_GPS ? '1' : '0') . '" data-mobile="' . (TRACKER_HANYA_MOBILE ? '1' : '0') . '" data-logout="logout.php"></script>';
}

/**
 * Tombol lonceng (rencana kunjungan mendatang milik AO). Tampil untuk pengguna yang TIDAK punya menu
 * rencana kunjungan (supervisor yang menyusun rencana tidak memerlukannya). Item menuju halaman Input kunjungan
 * bila pengguna punya menunya; bila tidak, item hanya teks.
 */
function lonceng_html(): string {
    if (defined('PUBLIC_PAGE') || boleh('web_rencana')) return '';
    $u    = $_SESSION['user'] ?? [];
    $link = boleh('web_kunjungan') ? 'kunjungan.php' : '';
    return '<div class="lonceng" id="lonceng" data-url="api/api_notifikasi.php" data-link="' . h($link) . '" data-uid="' . h((string)($u['id'] ?? '')) . '">'
         . '<button type="button" class="lc-btn" aria-haspopup="true" aria-expanded="false" aria-label="Notifikasi rencana kunjungan">'
         . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>'
         . '<span class="lc-badge" hidden></span></button>'
         . '<div class="lc-panel" role="region" aria-label="Notifikasi" hidden>'
         . '<div class="lc-judul">Rencana kunjungan mendatang</div>'
         . '<div class="lc-list" aria-live="polite"></div></div></div>';
}

/**
 * Kepala halaman. Navigasi dibangun dari menu yang boleh dibuka user (akses_lib.php);
 * halaman yang kuncinya dikenal di AKTIF_KE_KODE ditolak (403) bila user tidak punya menunya.
 */
function page_head(string $title, string $active): void {
    $flashes = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
    $kode    = akses_kode_aktif($active);
    $boleh   = defined('PUBLIC_PAGE') || akses_halaman_ok($kode, $active);
    if (!$boleh) http_response_code(403);

    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . h($title) .'</title>'
       . '<link rel="stylesheet" href="assets/style.css?v=3">'
       . '<link rel="stylesheet" href="assets/mobile.css">'
       . '<link rel="stylesheet" href="assets/header-rapi.css?v=1">'
       . '<link rel="stylesheet" href="assets/sidebar.css?v=3">'
       . '<link rel="stylesheet" href="assets/bell.css?v=3">'
       . '<script src="assets/sidebar.js?v=3" defer></script>'
       . '<script src="assets/bell.js?v=2" defer></script>' . tracker_script_html()
       . '</head><body class="ada-samping">'
       . '<header class="top">'
       . '<button type="button" class="sb-toggle" aria-controls="samping" aria-expanded="false" aria-label="Buka menu"><span class="sb-bar" aria-hidden="true"></span></button>'
       . '<a class="brand" href="index.php">Monitoring Kredit</a>' . lonceng_html() . auth_header_html()
       . '</header>'
       . '<aside id="samping" class="samping" aria-label="Menu utama">'
       . '<div class="sb-kepala"><span>Menu</span><button type="button" class="sb-x" aria-label="Tutup menu">&times;</button></div>'
       . '<nav>' . menu_samping_html($kode) . '</nav></aside><div class="sb-lapis"></div><main>';

    if (!$boleh) {
        echo '<div class="flash err">' . h(akses_pesan()) . '</div></main></body></html>';
        exit;
    }
    foreach ($flashes as [$c, $m]) echo '<div class="flash ' . h($c) . '">' . h($m) . '</div>';
}
function page_foot(): void { echo '</main></body></html>'; }