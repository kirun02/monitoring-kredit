<?php
// Dipakai bersama oleh api_jatuh_tempo.php (layar) dan export_jatuh_tempo.php (cetak). Letak: folder api/.
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
akses_atau_403('web_jatuh_tempo');

/** Return [data, null, 200] atau [null, pesan galat, kode HTTP]. Isian bulan: YYYY-MM. */
function jt_ambil(): array
{
    $get = function (string $k): string { return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : ''; };
    $p = ['status' => $get('status') === 'lewat' ? 'lewat' : 'akan'];
    foreach (['dari', 'sampai'] as $k) {
        $v = $get($k);
        if ($v === '') continue;
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v)) return [null, 'Bulan tidak valid.', 422];
        $p[$k] = $k === 'dari' ? $v . '-01' : date('Y-m-t', strtotime($v . '-01'));
    }
    if ($p['status'] === 'akan' && !isset($p['sampai'])) {           // default: 3 bulan ke depan, sampai akhir bulan
        $awal = substr($p['dari'] ?? date('Y-m-01'), 0, 7) . '-01';
        $p['sampai'] = date('Y-m-t', strtotime($awal . ' +3 months'));
    }
    if (isset($p['dari'], $p['sampai']) && $p['sampai'] < $p['dari']) return [null, 'Bulan akhir tidak boleh sebelum bulan awal.', 422];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $get('tgl'))) $p['tgl'] = $get('tgl');

    $kodeAo = trim((string)($_SESSION['user']['kode_ao'] ?? ''));    // akun AO dikunci dari SESI
    $ao = $kodeAo !== '' ? $kodeAo : $get('ao');
    if ($ao !== '') $p['ao'] = substr($ao, 0, 20);

    try {
        $r = api_call('jatuh_tempo', ['params' => $p], api_cfg()['path_monitoring'], 60);
        if (($r['status'] ?? '') !== 'success') return [null, (string)($r['message'] ?? 'Data tidak dapat dimuat.'), 502];
        $d = (array)($r['data'] ?? []);
        $d['kunci_ao'] = $kodeAo !== '';
        if ($kodeAo !== '') $d['aos'] = [];
        return [$d, null, 200];
    } catch (Throwable $e) {
        error_log('jatuh_tempo: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
        return [null, 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502];
    }
}
