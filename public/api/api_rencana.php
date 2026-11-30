<?php
declare(strict_types=1);
/**
 * Notifikasi lonceng: rencana kunjungan milik pengguna yang login (mendatang, hari ini, terlambat sampai 7 hari,
 * dan belum dikunjungi). TIDAK menyentuh database: lewat API backend terenkripsi (jenis_req 'notifikasi').
 * Letak: folder api/
 *   GET  -> {hari_ini, rows:[{id,tanggal,nasabah,keterangan}]}
 *   GET ?demo=1 -> data contoh untuk mencoba tampilan
 */
require __DIR__ . '/../lib.php';             // wajib login
require_once __DIR__ . '/api_client.php';
date_default_timezone_set('Asia/Jakarta');

function keluar_notif($data, $kode = 200)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$u      = auth_user() ?? [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
$hari   = date('Y-m-d');
if ($idUser < 1) keluar_notif(['hari_ini' => $hari, 'rows' => []]);

if (($_GET['demo'] ?? '') === '1') {
    keluar_notif(['hari_ini' => $hari, 'rows' => [
        ['id' => 'd1', 'tanggal' => date('Y-m-d', strtotime('-2 days')), 'nasabah' => 'Contoh Debitur C', 'keterangan' => 'Terlambat 2 hari'],
        ['id' => 'd2', 'tanggal' => $hari,                               'nasabah' => 'Contoh Debitur A', 'keterangan' => 'Rek 1234567890 · Jl. Contoh'],
        ['id' => 'd3', 'tanggal' => date('Y-m-d', strtotime('+3 days')), 'nasabah' => 'Contoh Debitur B', 'keterangan' => 'Survei lokasi'],
    ]]);
}

$path = (string)(api_cfg()['path_rencana'] ?? '');
if ($path === '') keluar_notif(['error' => 'path_rencana belum diatur di config.api.php.'], 500);

try {
    $r = api_call('notifikasi', ['id_user' => $idUser], $path);
    if (($r['status'] ?? '') !== 'success') keluar_notif(['error' => 'Notifikasi tidak dapat dimuat.'], 502);

    $rows = [];
    foreach (($r['rows'] ?? []) as $x) {
        $rows[] = [
            'id'         => (int)($x['id'] ?? 0),
            'tanggal'    => (string)($x['tanggal'] ?? ''),
            'nasabah'    => (string)($x['nasabah'] ?? ''),
            'keterangan' => (string)($x['keterangan'] ?? ''),
        ];
    }
    keluar_notif(['hari_ini' => (string)($r['hari_ini'] ?? $hari), 'rows' => $rows]);
} catch (Throwable $e) {
    error_log('api_notifikasi: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
    keluar_notif(['error' => 'Layanan sedang tidak tersedia.'], 502);
}