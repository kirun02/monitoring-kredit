<?php
/**
 * Isi surat peringatan (HTML untuk mPDF). Teks mengikuti Surat_Peringatan_Template_Multi_Debitur.xlsx.
 * Satu-satunya fungsi yang perlu diubah bila redaksi surat berubah: sp_html().
 *
 * Bentuk $s (sama dengan 'surat' dari API terbit/cetak_ulang):
 *   sp_ke, nomor, tgl_surat, tgl_batas, tgl_posisi, hari_tung, xnunggak, pokok, bunga, denda, lain, total,
 *   pejabat, jabatan, nama, alamat, no_pk, tgl_pk, tgl_bayar, hari_bayar, bank, kota,
 *   sebelumnya: null | {sp_ke, nomor, tgl_surat, tgl_batas}
 */

function sp_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function sp_bulan($n)
{
    static $b = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $b[(int)$n] ?? '';
}

/** 2026-11-27 -> "27 November 2026" */
function sp_tgl_panjang($ymd)
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$ymd, $m) ? ((int)$m[3]) . ' ' . sp_bulan($m[2]) . ' ' . $m[1] : '';
}

/** 2026-11-27 -> "27-11-2026" */
function sp_tgl_pendek($ymd)
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$ymd, $m) ? $m[3] . '-' . $m[2] . '-' . $m[1] : '';
}

/** 2026-12-02 -> "02 Desember 2026" (bentuk batas waktu di template) */
function sp_tgl_batas($ymd)
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$ymd, $m) ? $m[3] . ' ' . sp_bulan($m[2]) . ' ' . $m[1] : '';
}

function sp_rp($n)
{
    return number_format((float)$n, 0, ',', '.');
}

/** Angka 0 tampil sebagai "-" di tabel. */
function sp_rp_tabel($n)
{
    return ((float)$n) == 0 ? '-' : sp_rp($n);
}

/** 1..31 -> "Dua Puluh Tujuh" */
function sp_terbilang($n)
{
    $n = (int)$n;
    $s = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan'];
    if ($n < 10)  return $s[max(0, $n)];
    if ($n == 10) return 'Sepuluh';
    if ($n == 11) return 'Sebelas';
    if ($n < 20)  return $s[$n - 10] . ' Belas';
    $p = (int)($n / 10);
    $r = $n % 10;
    return $s[$p] . ' Puluh' . ($r ? ' ' . $s[$r] : '');
}

/** Tanggal bayar tiap bulan: hari pada tgl_pinjam, dipendekkan ke akhir bulan surat bila bulannya lebih pendek (31 -> 28/30). */
function sp_hari_bayar($hari, $tglSurat)
{
    $hari = (int)$hari;
    if ($hari < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$tglSurat)) return $hari;
    return min($hari, (int)date('t', strtotime($tglSurat)));
}

/**
 * Kop surat dari config kop yang sama dengan laporan Excel/PDF (nama, baris[], logo).
 * Berkas dicari di beberapa lokasi umum; bila tidak ada, surat dicetak tanpa kop.
 * Logo disisipkan sebagai data URI supaya mPDF tidak perlu akses berkas lokal.
 */
function sp_kop_html()
{
    $kop = null;
    foreach (['config.kop.php', 'config_kop.php', 'config/config.kop.php', 'config/config_kop.php'] as $f) {
        foreach ([__DIR__ . '/' . $f, dirname(__DIR__) . '/' . $f] as $p) {
            if (is_file($p)) { $kop = require $p; break 2; }
        }
    }
    if (!is_array($kop) || trim((string)($kop['nama'] ?? '')) === '') return '';

    $logo = '';
    $berkas = (string)($kop['logo'] ?? '');
    if ($berkas !== '' && is_file($berkas) && filesize($berkas) <= 1048576) {
        $info = @getimagesize($berkas);
        if ($info && in_array($info['mime'], ['image/png', 'image/jpeg'], true)) {
            $logo = '<img src="data:' . $info['mime'] . ';base64,' . base64_encode((string)file_get_contents($berkas)) . '" height="52">';
        }
    }
    $teks = '<div style="font-size:14pt;font-weight:bold;">' . sp_e($kop['nama']) . '</div>';
    foreach (array_slice((array)($kop['baris'] ?? []), 0, 3) as $b) {
        $teks .= '<div style="font-size:8.5pt;">' . sp_e($b) . '</div>';
    }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:1.5pt solid #000;margin-bottom:10pt;padding-bottom:4pt;"><tr>'
         . ($logo !== '' ? '<td width="64" valign="middle">' . $logo . '</td>' : '')
         . '<td align="center" valign="middle">' . $teks . '</td>'
         . ($logo !== '' ? '<td width="64"></td>' : '')
         . '</tr></table>';
}

function sp_tabel(array $s)
{
    $baris = [['Tunggakan Pokok', $s['pokok']], ['Tunggakan Bunga', $s['bunga']],
              ['Tunggakan Denda Sesuai Hari Keterlambatan', $s['denda']], ['Kewajiban Lainnya', $s['lain']]];
    $h = '<table class="grid" width="100%" cellpadding="4" cellspacing="0"><tr><th width="30">No</th><th>Kewajiban</th><th width="130" align="right">Jumlah (Rp)</th></tr>';
    foreach ($baris as $i => $b) {
        $h .= '<tr><td align="center">' . ($i + 1) . '</td><td>' . sp_e($b[0]) . '</td><td align="right">' . sp_rp_tabel($b[1]) . '</td></tr>';
    }
    $h .= '<tr><td></td><td><b>Total</b></td><td align="right"><b>' . sp_rp($s['total']) . '</b></td></tr></table>';
    return $h;
}

/** Butir bernomor: nomor di kolom sendiri supaya baris kedua rata dengan teks. */
function sp_butir($no, $isi)
{
    return '<table width="100%" cellpadding="0" cellspacing="0" class="butir"><tr><td width="24" valign="top">' . sp_e($no) . '</td><td class="j">' . $isi . '</td></tr></table>';
}

function sp_html(array $s)
{
    $sp    = (int)$s['sp_ke'];
    $bank  = sp_e($s['bank']);
    $b     = $s['sebelumnya'] ?? null;
    $hari  = sp_hari_bayar($s['hari_bayar'], $s['tgl_surat']);
    $posisi = sp_tgl_panjang($s['tgl_posisi']);
    $batas = sp_tgl_batas($s['tgl_batas']);
    $total = 'Rp ' . sp_rp($s['total']);
    $kali  = (int)$s['xnunggak'];
    $hrTung = (int)$s['hari_tung'];

    $perihal = [1 => 'Surat Peringatan Pertama', 2 => 'Surat Peringatan Kedua', 3 => 'Surat Peringatan Ketiga'][$sp] ?? 'Surat Peringatan';

    // ---- pembuka + butir-butir per jenis SP ----
    $isi = '';
    $rincian = sp_tabel($s) . '<p class="j">%s</p>';

    if ($sp === 1) {
        $terakhir = $s['tgl_bayar'] !== '' ? ', dihitung dari pembayaran terakhir pada tanggal ' . sp_e(sp_tgl_panjang($s['tgl_bayar'])) . ' atau ' . $hrTung . ' hari keterlambatan' : ' atau ' . $hrTung . ' hari keterlambatan';
        $isi .= '<p class="j">Berdasarkan Perjanjian Kredit Nomor ' . sp_e($s['no_pk']) . ' tanggal ' . sp_e(sp_tgl_pendek($s['tgl_pk'])) . ', dengan ini kami dari ' . $bank . ' menyampaikan hal-hal sebagai berikut:</p>';
        $isi .= sp_butir('1.', 'Bahwa sesuai ketentuan Pasal 05 Perjanjian Kredit, Saudara harus tertib menyetor bunga pinjaman setiap tanggal ' . $hari . ' (' . sp_terbilang($hari) . '). Namun sampai tanggal pengiriman surat ini, Saudara belum menyelesaikan kewajiban pembayaran Saudara, sebanyak ' . $kali . ' kali pembayaran' . $terakhir . ', dengan demikian Saudara telah wanprestasi akibat keterlambatan pembayaran dimaksud.');
        $isi .= sp_butir('2.', 'Bahwa rincian jumlah kewajiban Saudara kepada Bank pada perhitungan tanggal ' . sp_e($posisi) . ' adalah sebagai berikut:');
        $isi .= sp_tabel($s) . '<p class="j">Jumlah tersebut akan terus bertambah sampai Saudara menyelesaikan kewajiban Saudara.</p>';
        $isi .= sp_butir('3.', 'Bahwa sehubungan dengan adanya tunggakan kewajiban dimaksud, maka melalui surat ini, Bank meminta dan memperingatkan Saudara agar segera menyelesaikan kewajiban pinjaman Saudara yang tertunggak sebesar ' . sp_e($total) . ', paling lambat tanggal ' . sp_e($batas) . '.');
        $penutup = 'Demikian Peringatan ini kami sampaikan. Atas perhatian Saudara, kami mengucapkan terima kasih.';
    } elseif ($sp === 2) {
        $isi .= '<p class="j">Menunjuk Surat Peringatan kami Nomor ' . sp_e($b['nomor'] ?? '') . ' tanggal ' . sp_e(sp_tgl_pendek($b['tgl_surat'] ?? '')) . ' perihal Surat Peringatan Pertama, ' . $bank . ' dengan ini menyampaikan hal-hal sebagai berikut:</p>';
        $isi .= sp_butir('1.', 'Bahwa pada tanggal ' . sp_e(sp_tgl_panjang($b['tgl_surat'] ?? '')) . ', Bank telah mengirimkan Surat Peringatan Pertama kepada Saudara, agar segera menyelesaikan kewajiban kredit Saudara yang tertunggak, paling lambat tanggal ' . sp_e(sp_tgl_panjang($b['tgl_batas'] ?? '')) . '.');
        $isi .= sp_butir('2.', 'Bahwa ternyata sampai saat penerbitan Surat ini, Saudara belum menyelesaikan kewajiban dimaksud. Dengan demikian, saudara kembali telah wanprestasi karena tidak memenuhi permintaan Bank dalam surat Peringatan Pertama tersebut. Sampai saat ini Saudara telah menunggak selama ' . $kali . ' bulan atau terlambat selama ' . $hrTung . ' hari.');
        $isi .= sp_butir('3.', 'Bahwa rincian jumlah kewajiban Saudara kepada Bank pada perhitungan tanggal ' . sp_e($posisi) . ' adalah sebagai berikut:');
        $isi .= sp_tabel($s) . '<p class="j">Jumlah tersebut akan terus bertambah sampai Saudara menyelesaikan kewajiban Saudara.</p>';
        $isi .= sp_butir('4.', 'Bahwa untuk menghindari penyelesaian yang berlarut-larut dan pengenaan denda yang semakin membebani Saudara, maka melalui Surat Peringatan Kedua ini, kami kembali mengingatkan Saudara, agar Saudara segera menyelesaikan kewajiban pinjaman Saudara yang tertunggak, yaitu tunggakan bunga dan denda yang seluruhnya berjumlah ' . sp_e($total) . ', paling lambat tanggal ' . sp_e($batas) . '.');
        $penutup = 'Demikian Peringatan Kedua ini kami sampaikan untuk menjadi perhatian serius Saudara.';
    } else {
        $isi .= '<p class="j">Menunjuk Surat Peringatan kami Nomor ' . sp_e($b['nomor'] ?? '') . ' tanggal ' . sp_e(sp_tgl_pendek($b['tgl_surat'] ?? '')) . ' perihal Surat Peringatan Kedua, dengan ini ' . $bank . ' menyampaikan hal-hal sebagai berikut:</p>';
        $isi .= sp_butir('1.', 'Bahwa kami telah berkali-kali memperingatkan Saudara agar menyelesaikan kewajiban Saudara kepada ' . $bank . ', baik secara lisan maupun tertulis. Kami sudah mengirim surat peringatan kedua pada tanggal ' . sp_e(sp_tgl_panjang($b['tgl_surat'] ?? '')) . '. Namun sampai berakhirnya kesempatan yang diberikan pada Surat Peringatan Kedua tersebut, Saudara tidak juga melakukan pembayaran kewajiban yang sudah tertunggak sebanyak ' . $kali . ' bulan atau selama ' . $hrTung . ' hari keterlambatan. Dengan demikian, selain telah wanprestasi, pengabaian Saudara atas kedua Surat Peringatan kami tersebut menunjukkan bahwa Saudara telah beritikad buruk kepada Bank.');
        $isi .= sp_butir('2.', 'Bahwa karena Saudara telah berkali-kali diperingatkan namun tetap melakukan wanprestasi, maka dengan ini Bank menagih seluruh kewajiban Saudara yang terutang secara sekaligus dan tunai, baik pokok, bunga, maupun denda. Jumlah seluruh kewajiban Saudara kepada Bank pada posisi perhitungan tanggal ' . sp_e($posisi) . ' adalah sebagai berikut:');
        $isi .= sp_tabel($s) . '<p class="j">Jumlah tersebut akan terus bertambah sampai Saudara menyelesaikan kewajiban Saudara kepada Bank.</p>';
        $isi .= sp_butir('3.', 'Bahwa untuk menghindari penyelesaian yang berlarut-larut dan pengenaan denda yang semakin membebani Saudara, maka melalui Surat Peringatan Ketiga ini, kami kembali mengingatkan Saudara untuk Ketiga kali dan terakhir, agar Saudara segera menyelesaikan seluruh kewajiban pinjaman dimaksud, paling lambat tanggal ' . sp_e($batas) . '.');
        $isi .= sp_butir('4.', 'Bahwa apabila ternyata Saudara tidak melakukan penyelesaian pada tanggal yang ditetapkan dalam angka 3 (tiga), maka Bank akan melakukan tindakan, antara lain:');
        $isi .= sp_butir('', '<table width="100%" cellpadding="0" cellspacing="0" class="butir">'
              . '<tr><td width="20" valign="top">a.</td><td class="j">Bank akan menerakan atau memasang plang/spanduk/sticker pada Agunan dengan tulisan sekurang-kurangnya berbunyi &ldquo;Tanah dan Bangunan ini Merupakan Jaminan di ' . $bank . '. Dilarang Menjual/Menyewakan/Menyewa Tanpa Izin ' . $bank . '&rdquo;.</td></tr>'
              . '<tr><td valign="top">b.</td><td class="j">Bank akan mencatatkan status kredit Saudara sebagai kredit bermasalah pada Sistem Otoritas Jasa Keuangan;</td></tr>'
              . '<tr><td valign="top">c.</td><td class="j">Bank akan melaksanakan wewenangnya melakukan proses hukum terhadap kredit Saudara, antara lain namun tidak terbatas pada upaya hukum berupa permohonan penundaan kewajiban pembayaran utang atau kepailitan, gugatan melalui Pengadilan, atau mendaftarkan lelang ke Pengadilan atau Kantor Pelayanan Kekayaan Negara dan Lelang (KPKNL).</td></tr></table>');
        $isi .= sp_butir('5.', 'Selanjutnya, segala biaya yang muncul akibat upaya lelang atau likuidasi agunan dimaksud, antara lain tetapi tidak terbatas pada biaya eksekusi/lelang, serta biaya-biaya lainnya yang muncul sehubungan dengan penyelesaian kewajiban Saudara, akan menjadi beban Saudara. Perlu juga kami ingatkan, apabila jaminan tidak mencukupi, Bank akan melakukan upaya hukum lanjutan terhadap harta kekayaan Saudara lainnya.');
        $penutup = 'Demikian Peringatan Ketiga ini kami sampaikan untuk menjadi perhatian serius Saudara.';
    }

    $css = 'body{font-family:freesans;font-size:10.5pt;line-height:1.45;}'
         . 'p{margin:0 0 7pt 0;} .j{text-align:justify;} .butir{margin-bottom:6pt;}'
         . 'table.grid{margin:2pt 0 7pt 24pt;width:92%;border-collapse:collapse;} table.grid td,table.grid th{border:0.6pt solid #000;}'
         . 'table.grid th{background-color:#eeeeee;text-align:center;}'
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
        . '<p class="j" style="margin-top:6pt">' . sp_e($penutup) . '</p>'
        . '<div class="ttd"><p style="margin-top:10pt">Hormat kami,<br>' . $bank . '</p>'
        . '<p style="margin-top:56pt;margin-bottom:0"><b><u>' . sp_e($s['pejabat']) . '</u></b><br>' . sp_e($s['jabatan']) . '</p>'
        . '<p style="margin-top:12pt;font-size:9pt">Tembusan: - pertinggal</p></div>'
        . '</body></html>';
}