<?php
/**
 * Pembuat PDF surat peringatan (mPDF). POST saja (CSRF dicek lib.php).
 *
 *   mode=preview   rekening, + isian form          -> PDF ber-watermark PREVIEW (tidak menyimpan apa pun)
 *                  id (opsional)                   -> preview koreksi: SP yang sedang dikoreksi, isian form menimpa isi tersimpan
 *   mode=terbit    rekening, sp_ke, + isian form    -> simpan ke riwayat_sp lewat API, lalu PDF
 *   mode=cetak     id                               -> PDF dari surat yang sudah terbit (jumlah cetak bertambah)
 *   mode=koreksi   id, alasan, + isian form         -> ubah SP yang sudah terbit (akun non-AO), lalu PDF baru
 *   mode=batal     id, alasan                       -> batalkan SP terakhir yang salah terbit (akun non-AO); jawaban JSON {ok:true}
 *
 * Sukses : Content-Type application/pdf (header X-SP-Nomor = nomor surat).
 * Gagal  : JSON {"error": "..."} dengan kode 4xx/5xx.
 *
 * Perlu mPDF lewat composer (mpdf/mpdf ^8.2). Autoloader dicari di ./vendor lalu ../vendor.
 */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/api/api_client.php';
require_once __DIR__ . '/sp_template.php';
date_default_timezone_set('Asia/Jakarta');
akses_atau_403('web_surat_peringatan');          // hanya pengguna yang diberi menu Surat peringatan

function galat($pesan, $kode = 422)
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => $pesan], JSON_UNESCAPED_UNICODE);
    exit;
}

function kirim_pdf($biner, $namaFile, $nomor)
{
    http_response_code(200);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $namaFile . '"');
    header('Cache-Control: no-store');
    header('X-SP-Nomor: ' . preg_replace('/[^\x20-\x7E]/', '', (string)$nomor));
    header('Access-Control-Expose-Headers: X-SP-Nomor');
    echo $biner;
    exit;
}

function render_pdf($html, $preview, $judul)
{
    foreach ([__DIR__ . '/vendor/autoload.php', dirname(__DIR__) . '/vendor/autoload.php'] as $a) {
        if (is_file($a)) { require_once $a; break; }
    }
    if (!class_exists('\Mpdf\Mpdf')) {
        error_log('sp_pdf: mPDF tidak ditemukan (composer require mpdf/mpdf).');
        galat('Pembuat PDF belum terpasang di server.', 500);
    }
    $tmp = sys_get_temp_dir() . '/mpdf_sp';
    if (!is_dir($tmp)) @mkdir($tmp, 0775, true);

    $m = new \Mpdf\Mpdf([
        'mode' => 'utf-8', 'format' => 'A4',
        'margin_left' => 25, 'margin_right' => 20, 'margin_top' => 20, 'margin_bottom' => 18,
        'default_font' => 'freesans', 'default_font_size' => 10.5,
        'tempDir' => $tmp,
    ]);
    $m->SetTitle($judul);
    if ($preview) {
        $m->SetWatermarkText('PREVIEW', 0.08);
        $m->showWatermarkText = true;
    }
    $m->WriteHTML($html);
    return $m->Output('', \Mpdf\Output\Destination::STRING_RETURN);
}

function nama_file($nama, $sp, $preview)
{
    $n = trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string)$nama), '_');
    return ($preview ? 'PREVIEW_' : '') . 'SP' . (int)$sp . '_' . ($n !== '' ? substr($n, 0, 40) : 'debitur') . '.pdf';
}

/** Angka dari isian form (boleh koma desimal); kosong atau tidak valid -> nilai asal dari nominatif. */
function angka_atau($v, $asal)
{
    $v = str_replace(',', '.', trim((string)$v));
    return preg_match('/^\d{1,15}(\.\d{1,2})?$/', $v) ? (float)$v : (float)$asal;
}

/** Ambil teks dari POST (rapikan spasi, batasi panjang). */
function pt($k, $maks)
{
    $v = isset($_POST[$k]) && is_scalar($_POST[$k]) ? (string)$_POST[$k] : '';
    $v = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v)));
    return mb_substr($v, 0, $maks);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') galat('Permintaan tidak dikenal.', 405);

$u     = auth_user() ?? [];
$sp    = require __DIR__ . '/sp_config.php';
$cfg   = api_cfg();
$path  = $cfg['path_sp'] ?? $sp['path_sp'];
$mode  = (string)($_POST['mode'] ?? '');
$oleh  = (string)($u['nama'] ?? ($u['username'] ?? ''));

$ao = '';
if (($u['staff'] ?? '') === 'ao') {
    $ao = trim((string)($u['kode_ao'] ?? ''));
    if ($ao === '') galat('Akun AO ini belum memiliki kode AO.', 403);
}

$rek = pt('rekening', 15);
if (($mode === 'terbit' || ($mode === 'preview' && (int)($_POST['id'] ?? 0) < 1)) && !preg_match('/^[0-9A-Za-z]{1,15}$/', $rek)) galat('Nomor rekening tidak valid.');

// isian form yang diteruskan ke API (backend memvalidasi ulang semuanya)
$isian = [
    'nomor_surat' => pt('nomor_surat', 60), 'tgl_surat' => pt('tgl_surat', 10), 'batas' => pt('batas', 10),
    'pk_nomor' => pt('pk_nomor', 60), 'pk_tgl' => pt('pk_tgl', 10), 'lain' => pt('lain', 20),
    'bank' => pt('bank', 100), 'kota' => pt('kota', 50), 'pejabat' => pt('pejabat', 100), 'jabatan' => pt('jabatan', 100),
    'hari_bayar' => pt('hari_bayar', 2),
    'pokok' => pt('pokok', 20), 'bunga' => pt('bunga', 20), 'denda' => pt('denda', 20), 'alasan' => pt('alasan', 200),
];

try {
    // ---------- cetak ulang ----------
    if ($mode === 'cetak') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1) galat('id wajib diisi.');
        $r = api_call('cetak_ulang', ['id' => $id, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat tidak dapat dimuat.'));
        $s = $r['surat'];
        kirim_pdf(render_pdf(sp_html($s), false, 'SP' . $s['sp_ke'] . ' ' . $s['nomor']), nama_file($s['nama'], $s['sp_ke'], false), $s['nomor']);
    }

    // ---------- koreksi ----------
    if ($mode === 'koreksi') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1) galat('id wajib diisi.');
        $r = api_call('koreksi', array_merge($isian, ['id' => $id, 'oleh' => $oleh, 'ao' => $ao]), $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Koreksi gagal disimpan.'));
        $s = $r['surat'];
        // perubahan sudah tersimpan; kalau PDF gagal dibuat, masih bisa diambil lewat cetak ulang
        kirim_pdf(render_pdf(sp_html($s), false, 'SP' . $s['sp_ke'] . ' ' . $s['nomor']), nama_file($s['nama'], $s['sp_ke'], false), $s['nomor']);
    }

    // ---------- batal ----------
    if ($mode === 'batal') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1) galat('id wajib diisi.');
        if ($isian['alasan'] === '') galat('Alasan pembatalan wajib diisi.');
        $r = api_call('batal', ['id' => $id, 'alasan' => $isian['alasan'], 'oleh' => $oleh, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Pembatalan gagal.'));
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => true, 'message' => (string)($r['message'] ?? 'SP dibatalkan.')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ---------- terbit ----------
    if ($mode === 'terbit') {
        $spKe = (int)($_POST['sp_ke'] ?? 0);
        if ($spKe < 1 || $spKe > 3) galat('sp_ke tidak valid.');
        $r = api_call('terbit', array_merge($isian, ['rekening' => $rek, 'sp_ke' => $spKe, 'oleh' => $oleh, 'ao' => $ao]), $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat gagal diterbitkan.'));
        $s = $r['surat'];
        // surat sudah tercatat; kalau PDF gagal dibuat, masih bisa diambil lewat cetak ulang
        kirim_pdf(render_pdf(sp_html($s), false, 'SP' . $s['sp_ke'] . ' ' . $s['nomor']), nama_file($s['nama'], $s['sp_ke'], false), $s['nomor']);
    }

    // ---------- preview koreksi (SP yang sudah terbit, belum disimpan) ----------
    if ($mode === 'preview' && (int)($_POST['id'] ?? 0) > 0) {
        $r = api_call('ambil', ['id' => (int)$_POST['id'], 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat tidak dapat dimuat.'));
        $s = $r['surat'];
        $tgl = function ($v, $asal) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $asal; };
        $pokok = angka_atau($isian['pokok'], $s['pokok']); $bunga = angka_atau($isian['bunga'], $s['bunga']);
        $denda = angka_atau($isian['denda'], $s['denda']); $lain = angka_atau($isian['lain'], $s['lain']);
        $s = array_merge($s, [
            'nomor' => $isian['nomor_surat'] !== '' ? $isian['nomor_surat'] : $s['nomor'],
            'tgl_surat' => $tgl($isian['tgl_surat'], $s['tgl_surat']), 'tgl_batas' => $tgl($isian['batas'], $s['tgl_batas']),
            'pokok' => $pokok, 'bunga' => $bunga, 'denda' => $denda, 'lain' => $lain, 'total' => $pokok + $bunga + $denda + $lain,
            'pejabat' => $isian['pejabat'] !== '' ? $isian['pejabat'] : $s['pejabat'], 'jabatan' => $isian['jabatan'] !== '' ? $isian['jabatan'] : $s['jabatan'],
            'no_pk' => $isian['pk_nomor'] !== '' ? $isian['pk_nomor'] : $s['no_pk'], 'tgl_pk' => $tgl($isian['pk_tgl'], $s['tgl_pk']),
            'hari_bayar' => (int)($isian['hari_bayar'] !== '' ? $isian['hari_bayar'] : $s['hari_bayar']),
            'bank' => $isian['bank'] !== '' ? $isian['bank'] : $s['bank'], 'kota' => $isian['kota'] !== '' ? $isian['kota'] : $s['kota'],
        ]);
        kirim_pdf(render_pdf(sp_html($s), true, 'PREVIEW SP' . $s['sp_ke']), nama_file($s['nama'], $s['sp_ke'], true), $s['nomor']);
    }

    // ---------- preview ----------
    if ($mode === 'preview') {
        $r = api_call('siapkan', ['rekening' => $rek, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Data tidak dapat dimuat.'));
        $d = $r['debitur'];
        $tglSurat = preg_match('/^\d{4}-\d{2}-\d{2}$/', $isian['tgl_surat']) ? $isian['tgl_surat'] : date('Y-m-d');
        $hari = preg_match('/^\d{4}-\d{2}-(\d{2})/', (string)$d['tgl_pinjam'], $m) ? (int)$m[1] : (int)$isian['hari_bayar'];
        $lain = (float)str_replace(',', '.', $isian['lain'] !== '' ? $isian['lain'] : '0');
        $pokok = angka_atau($isian['pokok'], $d['pokok']); $bunga = angka_atau($isian['bunga'], $d['bunga']); $denda = angka_atau($isian['denda'], $d['denda']);
        $s = [
            'sp_ke' => (int)$r['sp_ke'], 'nomor' => $isian['nomor_surat'] !== '' ? $isian['nomor_surat'] : '___/___',
            'tgl_surat' => $tglSurat, 'tgl_batas' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $isian['batas']) ? $isian['batas'] : $tglSurat,
            'tgl_posisi' => $d['tgl_posisi'], 'hari_tung' => (int)$d['hari'], 'xnunggak' => (int)$d['xnunggak'],
            'pokok' => $pokok, 'bunga' => $bunga, 'denda' => $denda, 'lain' => $lain, 'total' => $pokok + $bunga + $denda + $lain,
            'pejabat' => $isian['pejabat'], 'jabatan' => $isian['jabatan'],
            'nama' => $d['nama'], 'alamat' => $d['alamat'],
            'no_pk' => $isian['pk_nomor'] !== '' ? $isian['pk_nomor'] : '___', 'tgl_pk' => $isian['pk_tgl'] !== '' ? $isian['pk_tgl'] : $d['tgl_pinjam'],
            'tgl_bayar' => $d['tgl_bayar'], 'hari_bayar' => $hari,
            'bank' => $isian['bank'], 'kota' => $isian['kota'],
            'sebelumnya' => $r['sebelumnya'] ?? null,
        ];
        kirim_pdf(render_pdf(sp_html($s), true, 'PREVIEW SP' . $s['sp_ke']), nama_file($s['nama'], $s['sp_ke'], true), $s['nomor']);
    }

    galat('mode tidak valid.', 400);
} catch (Throwable $e) {
    error_log('sp_pdf: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 300) . ' @' . basename($e->getFile()) . ':' . $e->getLine());
    galat('Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502);
}