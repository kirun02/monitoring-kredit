<?php
/**
 * Cetak daftar pemenang undian ke PDF (mPDF lewat export_lib.php). Letak: folder api/ (sejajar export_tabungan.php).
 *   GET export_undian.php?format=pdf[&batal=1]
 * Data: API Undian (jenis "pemenang" dan "info") lewat 'path_undian' di config.api.php, sama dengan undian_api.php.
 * Hak akses diputuskan API (PERAN_LIHAT: admin dan pimpinan); id_user SELALU dari sesi login.
 * Rekening: API yang menentukan (admin menerima nomor lengkap, peran lain hanya rek_samar), sama dengan halaman.
 * batal=1 : pemenang yang dibatalkan ikut dicetak (ditandai DIBATALKAN + alasan). Tanpa itu hanya pemenang yang sah.
 * Cek menu boleh('...') sengaja tidak dipakai: halaman undian belum tentu terdaftar di akses_lib.php, dan API sudah menolak peran yang tidak berhak.
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../export_lib.php';
date_default_timezone_set('Asia/Jakarta');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') export_galat(405, 'Method tidak diizinkan.');

$u      = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) {                                            // cadangan: sama seperti undian_api.php
    $su = $_SESSION['user'] ?? null;
    if (is_array($su)) $idUser = (int)($su['id'] ?? ($su['id_user'] ?? 0));
}
if ($idUser < 1) export_galat(403, 'Akun tidak valid. Silakan masuk ulang.');

$format = (string)($_GET['format'] ?? 'pdf');
if ($format !== 'pdf') export_galat(400, 'Format harus pdf.');
$sertakanBatal = ((string)($_GET['batal'] ?? '') === '1');

$path = (string)(api_cfg()['path_undian'] ?? '');
if ($path === '') export_galat(500, "'path_undian' belum diisi di config.api.php");

/** Waktu dari API (mis. "2026-11-30 14:58:48.123+07") -> "Y-m-d H:i:s" zona Asia/Jakarta; '' bila tidak terbaca. */
function un_waktu($s): string { $t = strtotime((string)$s); return $t === false ? '' : date('Y-m-d H:i:s', $t); }

try {
    $rp = api_call('pemenang', ['id_user' => (string)$idUser], $path, 60);
    if (($rp['status'] ?? '') !== 'success') {
        $pesan = (string)($rp['message'] ?? 'Data pemenang tidak dapat dimuat dari server.');
        export_galat(stripos($pesan, 'berhak') !== false ? 403 : 502, $pesan);
    }
    $ri   = api_call('info', ['id_user' => (string)$idUser], $path, 60);          // nama undian, peserta, peran (untuk keterangan)
    $info = (($ri['status'] ?? '') === 'success') ? $ri : [];
    $namaUndian = (string)($info['undian'] ?? 'Undian');

    // kelompokkan per hadiah menurut urutan penarikan pertama; di dalam hadiah urut waktu tarik (id)
    $urut = []; $sah = []; $daftar = []; $batalN = 0;
    foreach ((array)($rp['rows'] ?? []) as $x) {
        $batal = !empty($x['batal']);
        if ($batal) { $batalN++; if (!$sertakanBatal) continue; }
        $h = (string)($x['hadiah'] ?? '');
        if (!isset($urut[$h])) $urut[$h] = count($urut);
        if (!$batal) $sah[$h] = ($sah[$h] ?? 0) + 1;
        $daftar[] = [
            '_urut'  => $urut[$h],
            '_id'    => (int)($x['id'] ?? 0),
            'hadiah' => $h,
            'nama'   => (string)($x['nama'] ?? '') . ($batal ? ' (DIBATALKAN)' : ''),
            'rek'    => (string)($x['rek'] ?? ($x['rek_samar'] ?? '')),
            'waktu'  => un_waktu($x['waktu'] ?? ''),
            'ket'    => $batal ? (string)($x['alasan'] ?? '') : '',
        ];
    }
    if (!$daftar) export_galat(404, 'Belum ada pemenang untuk dicetak.');
    usort($daftar, function ($a, $b) { return ($a['_urut'] <=> $b['_urut']) ?: ($a['_id'] <=> $b['_id']); });

    $ringkas = [];
    foreach ($sah as $h => $n) $ringkas[] = $h . ': ' . number_format($n, 0, ',', '.') . ' pemenang';
    $ringkas[] = 'Total pemenang sah: ' . number_format(array_sum($sah), 0, ',', '.');

    $meta = ['Undian: ' . $namaUndian . (isset($info['peserta']) ? '   |   Jumlah peserta: ' . number_format((int)$info['peserta'], 0, ',', '.') : '')];
    $meta[] = implode('   |   ', $ringkas);
    $meta[] = 'Dicetak: ' . date('d/m/Y H:i') . ' oleh ' . (string)($u['nama'] ?? $u['nmuser'] ?? '-');

    $catatan = [];
    if (!$sertakanBatal && $batalN > 0) $catatan[] = number_format($batalN, 0, ',', '.') . ' pemenang yang dibatalkan tidak dicantumkan.';
    if ($sertakanBatal)                 $catatan[] = 'Pemenang bertanda (DIBATALKAN) tidak berlaku; alasannya tertulis di kolom Keterangan.';
    if ((string)($info['peran'] ?? '') !== 'admin') $catatan[] = 'Nomor rekening ditampilkan sebagian sesuai hak akses.';

    $kolom = [
        ['h' => 'No',           't' => 'no',                      'w' => 5],
        ['h' => 'Hadiah',       'k' => 'hadiah', 't' => 'text',   'w' => 24],
        ['h' => 'Nama',         'k' => 'nama',   't' => 'text',   'w' => 30],
        ['h' => 'No. Rekening', 'k' => 'rek',    't' => 'text',   'w' => 20],      // teks: nol di depan tidak hilang
        ['h' => 'Waktu tarik',  'k' => 'waktu',  't' => 'datetime', 'w' => 16],
    ];
    if ($sertakanBatal) $kolom[] = ['h' => 'Keterangan', 'k' => 'ket', 't' => 'text', 'w' => 24];

    export_kirim([
        'berkas'  => 'daftar_pemenang_undian',
        'judul'   => 'Daftar Pemenang ' . $namaUndian,
        'meta'    => $meta,
        'kolom'   => $kolom,
        'rows'    => $daftar,
        'catatan' => $catatan,
    ], 'pdf');
} catch (Throwable $e) {
    error_log('export_undian: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa nama dan rekening pemenang
    export_galat(502, 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.');
}
