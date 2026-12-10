<?php
/**
 * Proxy RIPLAY untuk wizard_riplay.php dan wizard_riplay_riwayat.php. TIDAK menyentuh database: semuanya lewat API backend (terenkripsi).
 * Letak: folder api/ (sejajar dengan api_kunjungan.php).
 *
 *   GET  ?jenis=nasabah_cari&nik=            -> {nasabah: {...}|null}
 *   POST jenis=simpan, payload=JSON          -> {dokumen_id, nomor}          (dokumen draft)
 *   POST jenis=berkas (multipart)            -> {message}                    (dokumen_id, jenis_file, berkas)
 *   POST jenis=kirim, dokumen_id             -> {message}                    (draft -> menunggu pimpinan)
 *   POST jenis=setujui, dokumen_id           -> {message}                    (pimpinan; unggah ttd_pimpinan dulu lewat jenis=berkas)
 *   GET  ?jenis=daftar&q=&kode_produk=&tgl1=&tgl2=&page=
 *   GET  ?jenis=detail&id=
 *   GET  ?jenis=berkas_lihat&d=&f=           -> gambar JPEG (hanya berkas milik dokumen tsb)
 *
 * id_user SELALU dari sesi login. Berkas disimpan lewat foto_lib.php (JPEG baru, metadata dibuang) di 'foto_dir'.
 */
require __DIR__ . '/../lib.php';              // wajib login + CSRF untuk POST
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';
date_default_timezone_set('Asia/Jakarta');

const RIPLAY_MENU = 'web_wizard_riplay';      // kode menu di tabel menu; kunci 'wizard_riplay' => 'web_wizard_riplay' di AKTIF_KE_KODE (akses_lib.php)
const RIPLAY_FILE_UNGGAH = ['ktp', 'wajah', 'wajah_ktp', 'ttd_nasabah', 'ttd_petugas', 'ttd_pimpinan'];

function keluar($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if (function_exists('akses_atau_403')) akses_atau_403(RIPLAY_MENU);

$u      = auth_user() ?? [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) keluar(['error' => 'Akun tidak valid. Silakan masuk ulang.'], 403);
$staff  = (string)($u['staff'] ?? '');

$post  = $_SERVER['REQUEST_METHOD'] === 'POST';
$jenis = (string)($post ? ($_POST['jenis'] ?? '') : ($_GET['jenis'] ?? ''));
$cfg   = api_cfg();
$fotoRel = '';

/** Panggil backend Riplay; kegagalan jadi respons error. */
function rp_api($jenis, array $p, $kodeGalat = 422)
{
    global $cfg, $idUser;
    $r = api_call($jenis, $p + ['id_user' => $idUser], $cfg['path_riplay']);
    if (($r['status'] ?? '') !== 'success') keluar(['error' => (string)($r['message'] ?? 'Permintaan gagal.')], $kodeGalat);
    return $r;
}

function rp_id($v)
{
    $id = (int)$v;
    if ($id < 1) keluar(['error' => 'Dokumen tidak valid.'], 422);
    return $id;
}

/** Detail dokumen; AO hanya boleh membuka dokumen buatannya sendiri. */
function rp_dokumen($id)
{
    global $staff, $idUser;
    $d = rp_api('detail', ['dokumen_id' => $id], 404)['dokumen'] ?? null;
    if (!$d) keluar(['error' => 'Dokumen tidak ditemukan.'], 404);
    if ($staff === 'ao' && (int)($d['petugas_id'] ?? 0) !== $idUser) keluar(['error' => 'Dokumen ini bukan milik Anda.'], 403);
    return $d;
}

function rp_tgl($v, $baku)
{
    return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : $baku;
}

try {
    // ---------- cari nasabah menurut NIK ----------
    if (!$post && $jenis === 'nasabah_cari') {
        $nik = preg_replace('/\D/', '', (string)($_GET['nik'] ?? ''));
        if (strlen($nik) !== 16) keluar(['error' => 'NIK harus 16 digit.'], 422);
        $r = rp_api('nasabah_cari', ['jenis_identitas' => 'KTP', 'no_identitas' => $nik]);
        keluar(['nasabah' => $r['nasabah'] ?? null]);
    }

    // ---------- simpan nasabah + dokumen draft ----------
    if ($post && $jenis === 'simpan') {
        $raw = (string)($_POST['payload'] ?? '');
        $p   = strlen($raw) <= 30000 ? json_decode($raw, true) : null;
        if (!is_array($p) || !is_array($p['nasabah'] ?? null) || !is_array($p['data_produk'] ?? null)) keluar(['error' => 'Data tidak lengkap.'], 422);
        $r = rp_api('simpan', ['kode_produk' => (string)($p['kode_produk'] ?? ''), 'nasabah' => $p['nasabah'], 'data_produk' => $p['data_produk']]);
        keluar(['dokumen_id' => (int)($r['dokumen_id'] ?? 0), 'nomor' => (string)($r['nomor'] ?? '')]);
    }

    // ---------- unggah satu berkas (foto / tanda tangan) ----------
    if ($post && $jenis === 'berkas') {
        $id = rp_id($_POST['dokumen_id'] ?? 0);
        $jf = (string)($_POST['jenis_file'] ?? '');
        if (!in_array($jf, RIPLAY_FILE_UNGGAH, true)) keluar(['error' => 'Jenis berkas tidak valid.'], 422);
        if ($jf === 'ttd_pimpinan' && $staff !== 'pimpinan') keluar(['error' => 'Hanya pimpinan yang dapat membubuhkan tanda tangan pimpinan.'], 403);
        if (!isset($_FILES['berkas'])) keluar(['error' => 'Berkas wajib diisi.'], 422);

        try {
            $fotoRel = foto_simpan($_FILES['berkas'], $idUser);
        } catch (RuntimeException $e) {
            keluar(['error' => $e->getMessage()], 422);
        }
        $sha = hash_file('sha256', foto_dir() . '/' . $fotoRel);
        $r = api_call('file_tambah', ['dokumen_id' => $id, 'jenis_file' => $jf, 'path' => $fotoRel, 'sha256' => $sha, 'id_user' => $idUser], $cfg['path_riplay']);
        if (($r['status'] ?? '') !== 'success') {
            foto_hapus($fotoRel);
            keluar(['error' => (string)($r['message'] ?? 'Berkas gagal disimpan.')], 422);
        }
        keluar(['message' => 'Berkas tersimpan.']);
    }

    if ($post && $jenis === 'kirim') {
        rp_api('kirim', ['dokumen_id' => rp_id($_POST['dokumen_id'] ?? 0)]);
        keluar(['message' => 'Dokumen dikirim ke pimpinan.']);
    }

    if ($post && $jenis === 'setujui') {
        if ($staff !== 'pimpinan') keluar(['error' => 'Hanya pimpinan yang dapat menyetujui.'], 403);
        rp_api('setujui', ['dokumen_id' => rp_id($_POST['dokumen_id'] ?? 0)]);
        keluar(['message' => 'Dokumen disetujui.']);
    }

    // ---------- riwayat ----------
    if (!$post && $jenis === 'daftar') {
        $r = rp_api('daftar', [
            'kode_produk' => (string)($_GET['kode_produk'] ?? ''),
            'q'    => trim((string)($_GET['q'] ?? '')),
            'tgl1' => rp_tgl($_GET['tgl1'] ?? '', date('Y-m-01')),
            'tgl2' => rp_tgl($_GET['tgl2'] ?? '', date('Y-m-d')),
            'page' => max(1, min(10000, (int)($_GET['page'] ?? 1))),
        ]);
        keluar(['rows' => $r['rows'] ?? [], 'total' => (int)($r['total'] ?? 0), 'page' => (int)($r['page'] ?? 1), 'per' => 20]);
    }

    if (!$post && $jenis === 'detail') {
        $d  = rp_dokumen(rp_id($_GET['id'] ?? 0));
        $id = (int)$d['id'];
        foreach ($d['files'] as &$f) {
            $f['url'] = preg_match(FOTO_POLA_JALUR, (string)$f['path'])
                ? 'api/api_wiz_riplay.php?jenis=berkas_lihat&d=' . $id . '&f=' . rawurlencode((string)$f['path']) : '';
            unset($f['path']);
        }
        unset($f, $d['token_verifikasi']);
        keluar(['dokumen' => $d, 'saya' => $idUser]);
    }

    // ---------- tampilkan berkas ----------
    if (!$post && $jenis === 'berkas_lihat') {
        $d = rp_dokumen(rp_id($_GET['d'] ?? 0));
        $f = (string)($_GET['f'] ?? '');
        $sah = false;
        foreach ($d['files'] as $x) if (($x['path'] ?? '') === $f) { $sah = true; break; }
        if (!$sah || !preg_match(FOTO_POLA_JALUR, $f) || !is_file(foto_dir() . '/' . $f)) { http_response_code(404); exit; }
        $p = foto_dir() . '/' . $f;
        header('Content-Type: image/jpeg');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($p));
        readfile($p);
        exit;
    }

    keluar(['error' => 'Permintaan tidak dikenal.'], 400);
} catch (Throwable $e) {
    try { foto_hapus($fotoRel); } catch (Throwable $e2) {}
    error_log('api_wiz_riplay: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa data nasabah
    keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
}