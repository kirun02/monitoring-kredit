<?php
/**
 * Cetak laporan pickup (setoran) tabungan jemput bola ke Excel / PDF. Letak: folder api/ (sejajar export_promosi.php).
 *   GET export_tabungan.php?tgl1=YYYY-MM-DD&tgl2=YYYY-MM-DD[&status=diterima|disetor|ditolak][&ao=ID]&format=xlsx|pdf
 * Hak akses: menu 'web_lap_pickup'. Pembuat berkas: export_lib.php (export_kirim). Isi setoran TIDAK dicatat di log.
 *
 * Kolom Foto (bukti setoran) dan QR Lokasi (tautan Google Maps) berukuran sama, 4 x 4 cm (EXPORT_GBR_CM di export_lib.php).
 * Butuh export_lib.php versi terbaru (tipe kolom 'foto' dan 'qr').
 *
 * KEAMANAN: id_user SELALU dari sesi login. Yang menentukan siapa boleh melihat apa adalah API (Setoran_tabungan, jenis_req "laporan"):
 * role "ao" hanya melihat setorannya sendiri (parameter ao diabaikan), "admin"/"pimpinan" melihat semua.
 * Memakai path yang sama dengan api_laporan_tabungan.php ('path_setoran' di config.api.php).
 */
require __DIR__ . '/../lib.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../foto_lib.php';        // FOTO_POLA_JALUR: pola jalur foto yang sah
require_once __DIR__ . '/../export_lib.php';
date_default_timezone_set('Asia/Jakarta');

const TB_MAKS_HARI = 92;      // samakan dengan proxy dan API
const TB_MAKS_PDF  = 200;     // baris setinggi 4 cm: sekitar 4 baris per halaman, jadi 200 baris = kira-kira 50 halaman
const TB_POLA_LOK  = '/^-?\d{1,3}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') export_galat(405, 'Method tidak diizinkan.');
if (function_exists('boleh') && !boleh('web_lap_pickup')) export_galat(403, 'Kamu tidak punya akses ke laporan ini.');

$u      = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$idUser = (int)($u['id'] ?? ($u['id_user'] ?? 0));
if ($idUser < 1) export_galat(403, 'Akun tidak valid. Silakan masuk ulang.');

$format = (string)($_GET['format'] ?? 'xlsx');
if (!in_array($format, ['xlsx', 'pdf'], true)) export_galat(400, 'Format harus xlsx atau pdf.');
$pdf = $format === 'pdf';

$tgl1   = trim((string)($_GET['tgl1'] ?? ''));
$tgl2   = trim((string)($_GET['tgl2'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$ao     = (string)($_GET['ao'] ?? '');

function tb_tgl_ok(string $t): bool { $d = DateTime::createFromFormat('Y-m-d', $t); return $d && $d->format('Y-m-d') === $t; }
function tb_tgl($t): string { $x = strtotime((string)$t); return $x === false ? '' : date('d/m/Y', $x); }
function tb_n($v): string { return number_format((float)$v, 0, ',', '.'); }

/**
 * Jalur foto dari API (mis. "202611/u6_1d461964d456525f.jpg") -> berkas di disk.
 * Pola jalur divalidasi FOTO_POLA_JALUR (dari foto_lib.php); lokasi berkas dicari lewat foto_path() / foto_dir() milik foto_lib.php,
 * yaitu cara yang sama dengan foto.php. Hasil '' bila tidak ketemu (sel foto dikosongkan).
 */
function tb_foto_file(string $jalur): string
{
    if ($jalur === '' || !preg_match(FOTO_POLA_JALUR, $jalur) || strpos($jalur, '..') !== false) return '';
    $calon = [];
    try { if (function_exists('foto_path')) { $p = foto_path($jalur); if (is_string($p) && $p !== '') $calon[] = $p; } } catch (Throwable $e) {}
    try { if (function_exists('foto_dir'))  { $d = foto_dir();       if (is_string($d) && $d !== '') $calon[] = rtrim($d, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $jalur); } } catch (Throwable $e) {}
    foreach ($calon as $f) { if (is_file($f)) return $f; }
    return '';
}

if (!tb_tgl_ok($tgl1) || !tb_tgl_ok($tgl2))                                          export_galat(422, 'Tanggal tidak valid.');
if ($tgl1 > $tgl2)                                                                   export_galat(422, 'Tanggal awal tidak boleh sesudah tanggal akhir.');
if ((strtotime($tgl2) - strtotime($tgl1)) / 86400 > TB_MAKS_HARI)                    export_galat(422, 'Rentang tanggal maksimal ' . TB_MAKS_HARI . ' hari.');
if (!in_array($status, ['', 'diterima', 'disetor', 'ditolak'], true))                export_galat(422, 'Status tidak valid.');
if ($ao !== '' && (!ctype_digit($ao) || strlen($ao) > 9))                            export_galat(422, 'AO tidak valid.');

$path = (string)(api_cfg()['path_setoran'] ?? '');
if ($path === '') export_galat(500, "'path_setoran' belum diisi di config.api.php");

$LABEL = ['diterima' => 'Belum disetor', 'disetor' => 'Disetor', 'ditolak' => 'Ditolak'];

try {
    $r = api_call('laporan', [
        'id_user' => (string)$idUser,
        'tgl1'    => $tgl1,
        'tgl2'    => $tgl2,
        'status'  => $status,
        'ao'      => $ao,
    ], $path, 120);
    if (($r['status'] ?? '') !== 'success') export_galat(502, (string)($r['message'] ?? 'Data tidak dapat dimuat dari server.'));

    $S = ['diterima' => ['n' => 0, 'rp' => 0.0], 'disetor' => ['n' => 0, 'rp' => 0.0], 'ditolak' => ['n' => 0, 'rp' => 0.0]];
    $rows = [];
    foreach ((array)($r['rows'] ?? []) as $x) {
        $st = (string)($x['status'] ?? '');
        if (!isset($S[$st])) $st = 'diterima';
        $jml = (float)($x['jumlah'] ?? 0);
        $S[$st]['n']++;
        $S[$st]['rp'] += $jml;
        $lok = trim((string)($x['lokasi'] ?? ''));
        $ok  = (bool)preg_match(TB_POLA_LOK, $lok);
        $rows[] = [
            'waktu'    => (string)($x['waktu'] ?? ''),
            'ao'       => (string)($x['ao'] ?? ''),
            'rek'      => (string)($x['rek'] ?? ''),
            // kolom Status sudah tidak ada: setoran yang ditolak ditandai di nama supaya tidak salah dibaca sebagai bagian dari JUMLAH
            'nama'     => (string)($x['nama'] ?? '') . ($st === 'ditolak' ? ' (DITOLAK)' : ''),
            'jumlah'   => $jml,
            'no_bukti' => (string)($x['no_bukti'] ?? ''),
            'foto'     => tb_foto_file((string)($x['gambar'] ?? '')),
            'peta'     => $ok ? 'https://www.google.com/maps?q=' . rawurlencode(str_replace(' ', '', $lok)) : '',
            'lokasi'   => $ok ? $lok : '',
        ];
    }
    if ($pdf && count($rows) > TB_MAKS_PDF) {
        export_galat(413, 'Data terlalu banyak untuk PDF (' . tb_n(count($rows)) . ' baris, batas ' . tb_n(TB_MAKS_PDF) . ' karena tiap baris memuat foto 4 x 4 cm). Persempit rentang tanggal atau pilih satu AO, atau unduh Excel.');
    }
    $total = $S['diterima']['rp'] + $S['disetor']['rp'];          // total TIDAK menghitung setoran yang ditolak (sama dengan halaman)

    // nama AO untuk keterangan: role ao = dirinya sendiri; admin/pimpinan = AO yang dipilih (dicari di daftar_ao)
    $namaAo = 'semua';
    if ((string)($r['peran'] ?? '') === 'ao') {
        $namaAo = (string)($rows[0]['ao'] ?? ($u['nama'] ?? '-'));
    } elseif ($ao !== '') {
        $namaAo = 'ID ' . $ao;
        foreach ((array)($r['daftar_ao'] ?? []) as $a) {
            if ((string)($a['id'] ?? '') === $ao) { $namaAo = (string)($a['nama'] ?? $namaAo); break; }
        }
    }

    $ringkas = [];
    foreach ($LABEL as $k => $lb) $ringkas[] = $lb . ': ' . tb_n($S[$k]['n']) . ' transaksi, Rp ' . tb_n($S[$k]['rp']);

    $catatan = [
        'JUMLAH tidak menghitung setoran yang bertanda (DITOLAK).',
        'Pindai kode QR dengan kamera HP untuk membuka lokasi setoran di Google Maps.',
    ];
    if (!empty($r['terpotong'])) $catatan[] = 'Data dibatasi oleh server dan tidak semuanya tercantum. Persempit rentang tanggal atau pilih AO tertentu.';

    export_kirim([
        'berkas'  => 'laporan_pickup_tabungan',
        'judul'   => 'Laporan Pickup Tabungan',
        'meta'    => [
            'Rentang: ' . tb_tgl($tgl1) . ' s/d ' . tb_tgl($tgl2) . '   |   Status: ' . ($status === '' ? 'semua' : $LABEL[$status]) . '   |   AO: ' . $namaAo,
            implode('   |   ', $ringkas),
            'Dicetak: ' . date('d/m/Y H:i') . ' oleh ' . (string)($u['nama'] ?? $u['nmuser'] ?? '-'),
        ],
        // 'w' = lebar relatif di PDF dan lebar (karakter) di Excel; kolom foto dan qr selalu 4 cm di Excel, dan di PDF 'w' dipilih agar muat 4 cm
        'kolom'   => [
            ['h' => 'No',                     't' => 'no',                      'w' => 4],
            ['h' => 'Waktu',                  'k' => 'waktu',    't' => 'datetime', 'w' => 16],
            ['h' => 'AO',                     'k' => 'ao',       't' => 'text', 'w' => 12],
            ['h' => 'No. Rekening',           'k' => 'rek',      't' => 'text', 'w' => 18],      // teks: nol di depan tidak hilang di Excel
            ['h' => 'Nasabah',                'k' => 'nama',     't' => 'text', 'w' => 26],
            ['h' => 'Jumlah (Rp)',            'k' => 'jumlah',   't' => 'rp',   'w' => 14],
            ['h' => 'No. Bukti',              'k' => 'no_bukti', 't' => 'text', 'w' => 21],
            ['h' => 'Foto',                   'k' => 'foto',     't' => 'foto', 'w' => 28],
            ['h' => 'QR Lokasi (Google Maps)', 'k' => 'peta',    't' => 'qr',   'w' => 28],
            ['h' => 'Lokasi',                 'k' => 'lokasi',   't' => 'text', 'w' => 22, 'xlsx' => true],   // koordinat teks, hanya di Excel
        ],
        'rows'    => $rows,
        'total'   => ['jumlah' => $total],
        'catatan' => $catatan,
    ], $format);
} catch (Throwable $e) {
    error_log('export_tabungan: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));   // tanpa isi setoran
    export_galat(502, 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.');
}