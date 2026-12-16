<?php
/**
 * Isi Surat Pemberitahuan Tunggakan (pra-SP) dan Surat Panggilan (HTML untuk mPDF).
 * Redaksi mengikuti "Contoh Surat Pemberitahuan Tunggakan-Pra Surat Peringatan" dan "Contoh Surat Panggilan".
 * Memakai fungsi bantu dari sp_template.php (kop, format tanggal, angka). Fungsi yang diubah bila redaksi berubah:
 * sl_isi_pemberitahuan() dan sl_isi_panggilan().
 *
 * Bentuk $s (sama dengan 'surat' dari API terbit/cetak_ulang di Surat_lain):
 *   jenis, urutan, nomor, tgl_surat, tgl_batas, tgl_hadir, tgl_posisi, pokok, bunga, denda, lain, total,
 *   pejabat, jabatan, nama, alamat, bank, kota,
 *   pemberitahuan: no_pk, tung_dari, tung_sampai
 *   panggilan    : jam_hadir, tempat, pic, kontak, ref_nomor, ref_tgl
 */
require_once __DIR__ . '/sp_template.php';

/** Bilangan bulat -> kata, "Satu Juta Dua Ratus Ribu" (tanpa kata "Rupiah"). 0 -> "Nol". */
function sl_terbilang($n)
{
    $n = (int)round(abs((float)$n));   // dibulatkan sama dengan angka di sp_rp()
    if ($n === 0) return 'Nol';
    return trim(sl_kata($n));
}

function sl_kata($n)
{
    static $s = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    if ($n < 12)   return $s[$n];
    if ($n < 20)   return sl_kata($n - 10) . ' Belas';
    if ($n < 100)  return sl_kata(intdiv($n, 10)) . ' Puluh' . ($n % 10 ? ' ' . sl_kata($n % 10) : '');
    if ($n < 200)  return 'Seratus' . ($n > 100 ? ' ' . sl_kata($n - 100) : '');
    if ($n < 1000) return sl_kata(intdiv($n, 100)) . ' Ratus' . ($n % 100 ? ' ' . sl_kata($n % 100) : '');
    if ($n < 2000) return 'Seribu' . ($n > 1000 ? ' ' . sl_kata($n - 1000) : '');
    foreach ([[1000000000000, 'Triliun'], [1000000000, 'Miliar'], [1000000, 'Juta'], [1000, 'Ribu']] as $t) {
        if ($n >= $t[0]) {
            $q = intdiv($n, $t[0]);
            $r = $n % $t[0];
            return sl_kata($q) . ' ' . $t[1] . ($r ? ' ' . sl_kata($r) : '');
        }
    }
    return '';
}

/** 1250000 -> "Rp 1.250.000,- (Satu Juta Dua Ratus Lima Puluh Ribu Rupiah)" */
function sl_rupiah_huruf($n)
{
    return 'Rp ' . sp_rp($n) . ',- (' . sl_terbilang($n) . ' Rupiah)';
}

/** 2026-12-14 -> "Senin, 14 Desember 2026" */
function sl_hari_tanggal($ymd)
{
    static $h = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$ymd, $m)) return '';
    $w = (int)date('w', mktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]));
    return $h[$w] . ', ' . sp_tgl_panjang($ymd);
}

/** "09:00" -> "09.00 WIB" */
function sl_jam($hhmm)
{
    return preg_match('/^(\d{2}):(\d{2})/', (string)$hhmm, $m) ? $m[1] . '.' . $m[2] . ' WIB' : '';
}

function sl_isi_pemberitahuan(array $s)
{
    // "posisi tanggal" di surat = tanggal surat (bukan tanggal data nominatif)
    $bank  = sp_e($s['bank']);
    $total = sl_rupiah_huruf($s['total']);
    $batas = (string)($s['tgl_batas'] ?? '');

    $h  = '<p class="j">Berdasarkan catatan administrasi pinjaman Saudara, Saudara <b>' . sp_e($s['nama']) . '</b> memiliki tunggakan kewajiban kepada '
        . $bank . ' berdasarkan Perjanjian Kredit Nomor ' . sp_e($s['no_pk']) . '.</p>';
    $h .= '<p class="j">Adapun jumlah kewajiban Saudara yang tertunggak pada posisi tanggal ' . sp_e(sp_tgl_panjang($s['tgl_surat']))
        . ' adalah sebesar <b>' . sp_e($total) . '</b>, yaitu tunggakan angsuran tanggal ' . sp_e(sp_tgl_panjang($s['tung_dari']))
        . ' sampai dengan tanggal ' . sp_e(sp_tgl_panjang($s['tung_sampai'])) . '.</p>';
    $h .= '<p class="j">Maka sehubungan dengan adanya tunggakan kewajiban dimaksud, mohon agar Saudara menyelesaikannya '
        . ($batas !== '' ? 'pada tanggal ' . sp_e(sp_tgl_panjang($batas)) : 'segera') . '.</p>';
    $h .= '<p class="j">Demikian Surat Pemberitahuan ini kami sampaikan. Atas perhatian Saudara, kami ucapkan terima kasih.</p>';
    return $h;
}

function sl_isi_panggilan(array $s)
{
    $bertemu = sp_e($s['pic']) . (trim((string)$s['kontak']) !== '' ? ', ' . sp_e($s['kontak']) : '');
    $baris = [['Hari', sl_hari_tanggal($s['tgl_hadir'])], ['Waktu', 'Pukul ' . sl_jam($s['jam_hadir'])],
              ['Tempat', sp_e($s['tempat'])], ['Bertemu dengan', $bertemu]];

    $h  = '<p class="j">Pada tanggal ' . sp_e(sp_tgl_panjang($s['ref_tgl'])) . ', kami telah mengirim Surat Pemberitahuan Tunggakan dengan surat Nomor '
        . sp_e($s['ref_nomor']) . ', dengan permintaan agar Saudara menyelesaikan tunggakan kewajiban Saudara. '
        . 'Namun sampai penerbitan Surat ini, Saudara belum menyelesaikan tunggakan kewajiban dimaksud.</p>';
    $h .= '<p class="j">Oleh karena itu, melalui surat ini, kami mengundang Saudara untuk hadir di kantor kami untuk membicarakan permasalahan '
        . 'dan penyelesaian kewajiban Saudara, yaitu pada:</p>';
    $h .= '<table width="100%" cellpadding="2" cellspacing="0" style="margin:0 0 7pt 24pt;">';
    foreach ($baris as $b) {
        $h .= '<tr><td width="105" valign="top">' . sp_e($b[0]) . '</td><td width="12" valign="top">:</td><td valign="top">' . $b[1] . '</td></tr>';
    }
    $h .= '</table>';
    $h .= '<p class="j">Demikian Surat Panggilan ini kami sampaikan. Atas perhatian Saudara, kami ucapkan terima kasih.</p>';
    return $h;
}

function sl_html(array $s)
{
    $pb     = ($s['jenis'] ?? '') === 'pemberitahuan';
    $perihal = $pb ? 'Surat Pemberitahuan Tunggakan' : 'Surat Panggilan';
    $bank   = sp_e($s['bank']);
    $isi    = $pb ? sl_isi_pemberitahuan($s) : sl_isi_panggilan($s);

    $css = 'body{font-family:freesans;font-size:10.5pt;line-height:1.45;}'
         . 'p{margin:0 0 7pt 0;} .j{text-align:justify;}'
         . '.ttd{page-break-inside:avoid;}';

    return '<html><head><meta charset="utf-8"><style>' . $css . '</style></head><body>'
        . sp_kop_html()
        . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
        . '<td valign="top">Nomor : ' . sp_e($s['nomor']) . '</td>'
        . '<td valign="top" align="right">' . sp_e($s['kota']) . ', ' . sp_e(sp_tgl_panjang($s['tgl_surat'])) . '</td></tr></table>'
        . '<p style="margin-top:12pt">Kepada Yth:<br><b>' . sp_e($s['nama']) . '</b><br>' . sp_e($s['alamat']) . '</p>'
        . '<p>Perihal : <b>' . sp_e($perihal) . '</b></p>'
        . '<p>Dengan hormat,</p>'
        . $isi
        . '<div class="ttd"><p style="margin-top:10pt">Hormat kami,<br>' . $bank . '</p>'
        . '<p style="margin-top:56pt;margin-bottom:0"><b><u>' . sp_e($s['pejabat']) . '</u></b><br>' . sp_e($s['jabatan']) . '</p>'
        . '<p style="margin-top:12pt;font-size:9pt">Tembusan: - pertinggal</p></div>'
        . '</body></html>';
}