<?php
/**
 * Pembuat PDF surat pemberitahuan tunggakan dan surat panggilan (mPDF). POST saja (CSRF dicek lib.php).
 *
 *   mode=preview   rekening, tipe, + isian form  -> PDF ber-watermark PREVIEW (tidak menyimpan apa pun)
 *                  id (opsional)                 -> preview koreksi: surat yang sedang dikoreksi, isian form menimpa isi tersimpan
 *   mode=terbit    rekening, tipe, + isian form  -> simpan ke riwayat_surat_lain lewat API, lalu PDF
 *   mode=cetak     id                            -> PDF dari surat yang sudah terbit (jumlah cetak bertambah)
 *   mode=koreksi   id, alasan, + isian form      -> ubah surat yang sudah terbit (akun non-AO), lalu PDF baru
 *   mode=batal     id, alasan                    -> batalkan surat yang salah terbit (akun non-AO); jawaban JSON {ok:true}
 *
 * tipe = pemberitahuan | panggilan
 * Sukses : Content-Type application/pdf (header X-SP-Nomor = nomor surat).
 * Gagal  : JSON {"error": "..."} dengan kode 4xx/5xx.
 *
 * Perlu mPDF lewat composer (mpdf/mpdf ^8.2), sama dengan sp_pdf.php.
 */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/api/api_client.php';
require_once __DIR__ . '/sl_template.php';
date_default_timezone_set('Asia/Jakarta');
akses_atau_403('web_surat_peringatan');          // izin menu yang sama dengan Surat peringatan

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
        error_log('sl_pdf: mPDF tidak ditemukan (composer require mpdf/mpdf).');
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

function judul_surat(array $s)
{
    return ($s['jenis'] === 'panggilan' ? 'Surat Panggilan ' : 'Surat Pemberitahuan Tunggakan ') . $s['nomor'];
}

function nama_file($nama, $jenis, $preview)
{
    $n = trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string)$nama), '_');
    return ($preview ? 'PREVIEW_' : '') . ($jenis === 'panggilan' ? 'PANGGILAN_' : 'PEMBERITAHUAN_') . ($n !== '' ? substr($n, 0, 40) : 'debitur') . '.pdf';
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
$path  = $cfg['path_surat_lain'] ?? ($sp['path_lain'] ?? '/api_monitoring/Surat_lain');
$mode  = (string)($_POST['mode'] ?? '');
$tipe  = (string)($_POST['tipe'] ?? '');
$oleh  = (string)($u['nama'] ?? ($u['username'] ?? ''));

$ao = '';
if (($u['staff'] ?? '') === 'ao') {
    $ao = trim((string)($u['kode_ao'] ?? ''));
    if ($ao === '') galat('Akun AO ini belum memiliki kode AO.', 403);
}

$rek = pt('rekening', 15);
if ($mode === 'terbit' || ($mode === 'preview' && (int)($_POST['id'] ?? 0) < 1)) {
    if (!preg_match('/^[0-9A-Za-z]{1,15}$/', $rek)) galat('Nomor rekening tidak valid.');
    if ($tipe !== 'pemberitahuan' && $tipe !== 'panggilan') galat('Jenis surat tidak valid.');
}

// isian form yang diteruskan ke API (backend memvalidasi ulang semuanya)
$isian = [
    'nomor_surat' => pt('nomor_surat', 60), 'tgl_surat' => pt('tgl_surat', 10), 'batas' => pt('batas', 10),
    'pk_nomor' => pt('pk_nomor', 60), 'tung_dari' => pt('tung_dari', 10), 'tung_sampai' => pt('tung_sampai', 10), 'lain' => pt('lain', 20),
    'total' => pt('total', 20), 'tgl_hadir' => pt('tgl_hadir', 10), 'jam_hadir' => pt('jam_hadir', 5), 'tempat' => pt('tempat', 200),
    'pic' => pt('pic', 150), 'kontak' => pt('kontak', 100), 'ref_nomor' => pt('ref_nomor', 60), 'ref_tgl' => pt('ref_tgl', 10), 'alasan' => pt('alasan', 200),
    'bank' => pt('bank', 100), 'kota' => pt('kota', 50), 'pejabat' => pt('pejabat', 100), 'jabatan' => pt('jabatan', 100),
];

try {
    // ---------- cetak ulang ----------
    if ($mode === 'cetak') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1) galat('id wajib diisi.');
        $r = api_call('cetak_ulang', ['id' => $id, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat tidak dapat dimuat.'));
        $s = $r['surat'];
        kirim_pdf(render_pdf(sl_html($s), false, judul_surat($s)), nama_file($s['nama'], $s['jenis'], false), $s['nomor']);
    }

    // ---------- terbit ----------
    if ($mode === 'terbit') {
        $r = api_call('terbit', array_merge($isian, ['rekening' => $rek, 'tipe' => $tipe, 'oleh' => $oleh, 'ao' => $ao]), $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat gagal diterbitkan.'));
        $s = $r['surat'];
        // surat sudah tercatat; kalau PDF gagal dibuat, masih bisa diambil lewat cetak ulang
        kirim_pdf(render_pdf(sl_html($s), false, judul_surat($s)), nama_file($s['nama'], $s['jenis'], false), $s['nomor']);
    }

    // ---------- koreksi ----------
    if ($mode === 'koreksi') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1) galat('id wajib diisi.');
        $r = api_call('koreksi', array_merge($isian, ['id' => $id, 'oleh' => $oleh, 'ao' => $ao]), $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Koreksi gagal disimpan.'));
        $s = $r['surat'];
        // perubahan sudah tersimpan; kalau PDF gagal dibuat, masih bisa diambil lewat cetak ulang
        kirim_pdf(render_pdf(sl_html($s), false, judul_surat($s)), nama_file($s['nama'], $s['jenis'], false), $s['nomor']);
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
        echo json_encode(['ok' => true, 'message' => (string)($r['message'] ?? 'Surat dibatalkan.')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ---------- preview koreksi (surat yang sudah terbit, belum disimpan) ----------
    if ($mode === 'preview' && (int)($_POST['id'] ?? 0) > 0) {
        $r = api_call('ambil', ['id' => (int)$_POST['id'], 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Surat tidak dapat dimuat.'));
        $s = $r['surat'];
        $tgl  = function ($v, $asal) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $asal; };
        $isi  = function ($v, $asal) { return $v !== '' ? $v : $asal; };
        $lain = (float)str_replace(',', '.', $isian['lain'] !== '' ? $isian['lain'] : (string)$s['lain']);
        $tm   = str_replace(',', '.', $isian['total']);
        $hitung = (float)$s['pokok'] + (float)$s['bunga'] + (float)$s['denda'] + $lain;
        $pb = $s['jenis'] === 'pemberitahuan';
        $s = array_merge($s, [
            'nomor' => $isi($isian['nomor_surat'], $s['nomor']), 'tgl_surat' => $tgl($isian['tgl_surat'], $s['tgl_surat']),
            'tgl_batas' => $pb ? $tgl($isian['batas'], $s['tgl_batas']) : '', 'tgl_hadir' => $pb ? '' : $tgl($isian['tgl_hadir'], $s['tgl_hadir']),
            'lain' => $lain, 'total' => ($pb && preg_match('/^\d{1,15}(\.\d{1,2})?$/', $tm)) ? (float)$tm : $hitung,
            'pejabat' => $isi($isian['pejabat'], $s['pejabat']), 'jabatan' => $isi($isian['jabatan'], $s['jabatan']),
            'bank' => $isi($isian['bank'], $s['bank']), 'kota' => $isi($isian['kota'], $s['kota']),
            'no_pk' => $isi($isian['pk_nomor'], $s['no_pk']), 'tung_dari' => $tgl($isian['tung_dari'], $s['tung_dari']), 'tung_sampai' => $tgl($isian['tung_sampai'], $s['tung_sampai']),
            'jam_hadir' => $isi($isian['jam_hadir'], $s['jam_hadir']), 'tempat' => $isi($isian['tempat'], $s['tempat']),
            'pic' => $isi($isian['pic'], $s['pic']), 'kontak' => $isian['kontak'] !== '' ? $isian['kontak'] : $s['kontak'],
            'ref_nomor' => $isi($isian['ref_nomor'], $s['ref_nomor']), 'ref_tgl' => $tgl($isian['ref_tgl'], $s['ref_tgl']),
        ]);
        kirim_pdf(render_pdf(sl_html($s), true, 'PREVIEW ' . judul_surat($s)), nama_file($s['nama'], $s['jenis'], true), $s['nomor']);
    }

    // ---------- preview ----------
    if ($mode === 'preview') {
        $r = api_call('siapkan', ['rekening' => $rek, 'tipe' => $tipe, 'ao' => $ao], $path);
        if (($r['status'] ?? '') !== 'success') galat((string)($r['message'] ?? 'Data tidak dapat dimuat.'));
        $d = $r['debitur'];
        $sb = $r['sebelumnya'] ?? null;
        $tglSurat = preg_match('/^\d{4}-\d{2}-\d{2}$/', $isian['tgl_surat']) ? $isian['tgl_surat'] : date('Y-m-d');
        $lain  = (float)str_replace(',', '.', $isian['lain'] !== '' ? $isian['lain'] : '0');
        $pokok = (float)$d['pokok']; $bunga = (float)$d['bunga']; $denda = (float)$d['denda'];
        $tm = str_replace(',', '.', $isian['total']);   // total tunggakan yang diketik sendiri (pemberitahuan)
        $s = [
            'jenis' => $tipe, 'urutan' => (int)$r['urutan'], 'nomor' => $isian['nomor_surat'] !== '' ? $isian['nomor_surat'] : '___/___',
            'tgl_surat' => $tglSurat,
            'tgl_batas' => $tipe === 'pemberitahuan' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $isian['batas']) ? $isian['batas'] : '',
            'tgl_hadir' => $tipe === 'panggilan' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $isian['tgl_hadir']) ? $isian['tgl_hadir'] : '',
            'tgl_posisi' => $d['tgl_posisi'],
            'pokok' => $pokok, 'bunga' => $bunga, 'denda' => $denda, 'lain' => $lain,
            'total' => ($tipe === 'pemberitahuan' && preg_match('/^\d{1,15}(\.\d{1,2})?$/', $tm)) ? (float)$tm : $pokok + $bunga + $denda + $lain,
            'pejabat' => $isian['pejabat'], 'jabatan' => $isian['jabatan'],
            'nama' => $d['nama'], 'alamat' => $d['alamat'], 'bank' => $isian['bank'], 'kota' => $isian['kota'],
            'no_pk' => $isian['pk_nomor'] !== '' ? $isian['pk_nomor'] : '___',
            'tung_dari' => $isian['tung_dari'], 'tung_sampai' => $isian['tung_sampai'],
            'jam_hadir' => $isian['jam_hadir'], 'tempat' => $isian['tempat'], 'pic' => $isian['pic'], 'kontak' => $isian['kontak'],
            // rujukan: isian form bila terisi; selain itu otomatis dari pemberitahuan terakhir
            'ref_nomor' => $isian['ref_nomor'] !== '' ? $isian['ref_nomor'] : (string)($sb['nomor'] ?? ''),
            'ref_tgl' => $isian['ref_tgl'] !== '' ? $isian['ref_tgl'] : (string)($sb['tgl_surat'] ?? ''),
        ];
        kirim_pdf(render_pdf(sl_html($s), true, 'PREVIEW ' . judul_surat($s)), nama_file($s['nama'], $tipe, true), $s['nomor']);
    }

    galat('mode tidak valid.', 400);
} catch (Throwable $e) {
    error_log('sl_pdf: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 300) . ' @' . basename($e->getFile()) . ':' . $e->getLine());
    galat('Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.', 502);
}