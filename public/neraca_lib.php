<?php
/* Pembaca .XLS CBS + pengirim ke API Neraca.php. Letak: root frontend. config.api.php: 'path_neraca' => '/api_monitoring/Neraca' */
require_once __DIR__ . '/api/api_client.php';

function angka($v): float {
    if (is_int($v) || is_float($v)) return (float)$v;
    $t = str_replace([',', ' '], '', trim((string)$v));
    if (preg_match('/^\((.*)\)$/', $t, $m)) return -(float)$m[1];
    return (float)$t;
}

/* Pembaca .XLS lama dari CBS (BIFF2); baris pertama = nama kolom */
function baca_xls(string $file): array {
    $b = file_get_contents($file); $sel = [];
    for ($i = 0, $len = strlen($b); $i + 4 <= $len; $i += 4 + $n) {
        ['o' => $op, 'n' => $n] = unpack('vo/vn', $b, $i);
        if ($op < 2 || $op > 4) continue;
        $d = substr($b, $i + 4, $n);
        ['r' => $r, 'c' => $c] = unpack('vr/vc', $d);
        if ($op === 4) $v = mb_convert_encoding(substr($d, 8, ord($d[7])), 'UTF-8', 'Windows-1252');
        else $v = unpack($op === 3 ? 'e' : 'v', $d, 7)[1];
        $sel[$r][$c] = $v;
    }
    ksort($sel);
    $kepala = array_map(fn($x) => strtolower(trim($x)), array_shift($sel) ?? []);
    $out = [];
    foreach ($sel as $baris) {
        $x = [];
        foreach ($kepala as $c => $k) $x[$k] = $baris[$c] ?? '';
        if (trim((string)($x['nomor'] ?? '')) !== '') $out[] = $x;
    }
    return $out;
}

function nrc_api(string $jenis, array $isi): array {
    $path = (string)(api_cfg()['path_neraca'] ?? '');
    if ($path === '') throw new RuntimeException("'path_neraca' belum diisi di config.api.php");
    $r = api_call($jenis, $isi + ['id_user' => (string)(auth_user()['id'] ?? '')], $path, 120);
    if (($r['status'] ?? '') !== 'success') throw new RuntimeException((string)($r['message'] ?? 'Permintaan ditolak.'));
    return $r;
}
