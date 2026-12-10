<?php
/**
 * RIPLAY Personal TABARA, TANARU, SIJANGKUNG. Letak: sejajar export_lib.php. Butuh export_lib_riplay.php.
 * Teks tetap disalin dari formulir resmi masing-masing produk; ubah di program_profil() bila formulir berubah.
 */
function program_profil(string $k): array
{
    $paket = [1 => 250000, 2 => 350000, 3 => 600000, 4 => 900000, 5 => 1200000, 6 => 1500000];
    $p = [
        'tabara' => [
            'sub' => 'TABARA – Informasi Produk untuk Nasabah', 'bulan' => '10 (sepuluh) bulan', 'kali' => 10, 'paket' => $paket,
            'sesuai' => 'Produk TABARA sesuai untuk nasabah yang ingin mempersiapkan kebutuhan Lebaran melalui tabungan rutin selama 10 bulan dan memahami bahwa terdapat kewajiban penyetoran sesuai jadwal program.',
            'simulasi' => 'SIMULASI NASABAH', 'l_setor' => 'Setoran bulanan', 'l_total' => 'Total setoran',
            'cat' => 'Dana yang diterima pada akhir program mengikuti saldo tabungan dan ketentuan yang berlaku.',
            'catatan' => 'Hadiah bingkisan dan kesempatan mengikuti undian bukan merupakan bagian dari pokok tabungan dan diberikan sesuai syarat, ketentuan, serta periode program yang berlaku.',
            'j_risiko' => 'RISIKO YANG TELAH DIJELASKAN', 'pengantar' => 'Nasabah telah memperoleh penjelasan dan memahami bahwa:',
            'risiko' => [
                'Nasabah wajib melakukan setoran rutin sesuai paket yang dipilih.',
                'Keterlambatan lebih dari 2 (dua) bulan dapat menyebabkan diskualifikasi sesuai ketentuan program.',
                'Penarikan dana sebelum program berakhir mengikuti ketentuan PT BPR Delta Artha Kencana.',
                'Ketentuan bingkisan dan undian dapat mengikuti persyaratan program yang berlaku.',
                'Produk memiliki biaya, bunga, pajak, dan ketentuan lain sesuai kebijakan dan peraturan yang berlaku.'],
            'pernyataan' => 'Saya menyatakan telah menerima dan memahami penjelasan mengenai produk TABARA, termasuk karakteristik produk, manfaat, risiko, biaya, serta syarat dan ketentuan. Saya telah menerima RIPLAY Umum sebelum memutuskan untuk menggunakan produk ini dan memilih produk secara sukarela sesuai kebutuhan serta kemampuan saya.',
            'saksi' => 'SAKSI*', 'kaki' => '*Jika dipersyaratkan sesuai prosedur internal bank.',
        ],
        'tanaru' => [
            'sub' => 'TANARU – Informasi Produk untuk Nasabah', 'bulan' => '10 (sepuluh) bulan', 'kali' => 10, 'paket' => $paket,
            'sesuai' => 'Produk TANARU sesuai bagi nasabah yang ingin mempersiapkan kebutuhan Natal dan Tahun Baru dengan melakukan setoran rutin selama 10 (sepuluh) bulan serta memahami risiko keterlambatan dan ketentuan program.',
            'simulasi' => 'SIMULASI NASABAH', 'l_setor' => 'Setoran per bulan', 'l_total' => 'Total setoran',
            'cat' => 'Catatan: hadiah bingkisan diberikan sesuai ketentuan program dan bukan merupakan pokok saldo tabungan.',
            'catatan' => '',
            'j_risiko' => 'RISIKO YANG TELAH DIJELASKAN KEPADA NASABAH', 'pengantar' => 'Nasabah telah memperoleh penjelasan dan memahami bahwa:',
            'risiko' => [
                'Setoran dilakukan rutin sesuai paket yang dipilih selama 10 bulan.',
                'Tabungan dan hadiah bingkisan dapat diambil pada akhir program (awal bulan Desember) sesuai ketentuan.',
                'Keterlambatan melebihi 2 bulan dapat menyebabkan diskualifikasi.',
                'Peserta yang didiskualifikasi dapat mengambil tabungan setelah program berakhir, tidak menerima hadiah bingkisan, dan tidak dapat melanjutkan program pada periode tersebut.',
                'Informasi biaya, bunga, pajak dan ketentuan lain mengikuti ketentuan produk yang berlaku di PT BPR Delta Artha Kencana.'],
            'pernyataan' => 'Saya menyatakan telah menerima penjelasan mengenai produk TANARU dan telah membaca serta memahami karakteristik, manfaat, risiko, persyaratan, tata cara pembayaran, pencairan, dan ketentuan keterlambatan sebagaimana dijelaskan dalam RIPLAY Umum dan RIPLAY Personal. Saya memilih produk sesuai kebutuhan dan kemampuan saya.',
            'saksi' => 'MENGETAHUI / SAKSI*', 'kaki' => '*Diisi apabila dipersyaratkan sesuai prosedur internal PT BPR Delta Artha Kencana.',
        ],
        'sijangkung' => [
            'sub' => 'SIJANGKUNG – Simpanan Berjangka Pasti Untung', 'bulan' => '12 (dua belas) bulan', 'kali' => 12,
            'paket' => [50000 => 18000, 100000 => 36000, 200000 => 71500, 300000 => 107000, 400000 => 143000, 500000 => 179000, 1000000 => 357500],
            'sesuai' => 'Produk sesuai bagi nasabah yang memiliki tujuan keuangan dan mampu melakukan setoran rutin selama 12 bulan sesuai paket yang dipilih.',
            'simulasi' => 'SIMULASI PERSONAL', 'l_setor' => 'Setoran per bulan', 'l_total' => 'Total simpanan',
            'cat' => '', 'catatan' => '',
            'j_risiko' => 'POIN YANG TELAH DIJELASKAN',
            'pengantar' => 'Nasabah telah memperoleh penjelasan mengenai karakteristik produk, pilihan nominal simpanan, jangka waktu 12 bulan, total simpanan, bonus sesuai paket, manfaat, kewajiban pembayaran rutin, serta risiko keterlambatan pembayaran yang menyebabkan bonus tidak diperoleh.',
            'risiko' => [],
            'pernyataan' => 'Saya menyatakan telah menerima dan membaca RIPLAY Umum serta memperoleh penjelasan RIPLAY Personal sebelum memutuskan menggunakan produk SIJANGKUNG. Saya telah memahami karakteristik, manfaat, risiko, dan ketentuan produk serta memilih paket berdasarkan kebutuhan dan kemampuan keuangan saya.',
            'saksi' => 'MENGETAHUI / SAKSI*', 'kaki' => '*Diisi apabila dipersyaratkan sesuai prosedur internal bank.',
        ],
    ];
    return $p[$k];
}

function program_baca(array $in, string $k): array
{
    $p = program_profil($k);
    $d = ['kode' => $k];
    foreach (['nama' => 100, 'cif' => 40, 'rekening' => 40, 'petugas' => 100, 'pencairan' => 100] as $f => $n) $d[$f] = riplay_in_teks($in, $f, $n);
    if ($d['nama'] === '') export_galat(422, 'Nama nasabah wajib diisi.');
    $d['tgl']     = riplay_in_tgl($in, 'tgl');
    $d['paket']   = riplay_in_pilih($in, 'paket', array_map('strval', array_keys($p['paket'])));
    $d['setoran'] = riplay_in_angka($in, 'setoran');
    $d['total']   = riplay_in_angka($in, 'total') ?: $d['setoran'] * $p['kali'];
    $d['bonus']   = riplay_in_angka($in, 'bonus');
    return $d;
}

function program_html(array $d): string
{
    $k = $d['kode'];
    $p = program_profil($k);
    $titik = '________________________________';
    $isi = function (string $v) use ($titik): string { return $v === '' ? $titik : h_e($v); };
    $rp  = function (int $v) use ($titik): string { return $v > 0 ? 'Rp ' . number_format($v, 0, ',', '.') : 'Rp ' . $titik; };
    $baris = function (string $l, string $v): string { return '<tr><td class="l">' . $l . '</td><td>' . $v . '</td></tr>'; };

    $h  = '<h1>RIPLAY PERSONAL</h1><div class="ts">' . h_e($p['sub']) . '</div>';
    $h .= '<h2>IDENTITAS NASABAH</h2><table class="f">' . $baris('Nama Nasabah', $isi($d['nama'])) . $baris('Nomor CIF', $isi($d['cif']))
        . ($k !== 'tabara' ? $baris('Nomor Rekening', $isi($d['rekening'])) : '')
        . $baris('Tanggal Penjelasan', $d['tgl'] !== '' ? date('d/m/Y', strtotime($d['tgl'])) : $titik)
        . $baris('Nama Petugas', $isi($d['petugas'])) . '</table>';
    $h .= '<h2>KESESUAIAN PRODUK</h2><p>' . h_e($p['sesuai']) . '</p>';

    $h .= '<div class="jaga"><h2>PAKET YANG DIPILIH NASABAH</h2>';
    foreach ($p['paket'] as $no => $n) {
        $label = $k === 'sijangkung'
            ? 'Rp' . number_format($no, 0, ',', '.') . '/bulan | Bonus Rp' . number_format($n, 0, ',', '.')
            : 'Paket ' . $no . ' Rp' . number_format($n, 0, ',', '.') . '/bulan';
        $h .= '<div><span class="kb">' . ($d['paket'] === (string)$no ? '☒' : '☐') . '</span> ' . h_e($label) . '</div>';
    }
    $h .= '</div>';

    $h .= '<div class="jaga"><h2>' . $p['simulasi'] . '</h2><table class="f">' . $baris($p['l_setor'], $rp($d['setoran']))
        . $baris('Jangka waktu', $p['bulan']) . $baris($p['l_total'], $rp($d['total']));
    if ($k === 'tanaru')     $h .= $baris('Perkiraan waktu akhir program/pencairan', $isi($d['pencairan']));
    if ($k === 'sijangkung') $h .= $baris('Bonus simpanan*', $rp($d['bonus']));
    $h .= '</table>' . ($p['cat'] !== '' ? '<p>' . h_e($p['cat']) . '</p>' : '') . '</div>';
    if ($p['catatan'] !== '') $h .= '<div class="jaga"><h2>CATATAN</h2><p>' . h_e($p['catatan']) . '</p></div>';

    $h .= '<div class="jaga"><h2>' . $p['j_risiko'] . '</h2><p>' . h_e($p['pengantar']) . '</p>';
    if ($p['risiko']) {
        $h .= '<ol>';
        foreach ($p['risiko'] as $r) $h .= '<li>' . h_e($r) . '</li>';
        $h .= '</ol>';
    }
    $h .= '</div>';

    $kosong = '……………………………';
    $h .= '<div class="jaga"><h2>PERNYATAAN NASABAH</h2><p>' . h_e($p['pernyataan']) . '</p><table class="tt"><tr>'
        . '<td>NASABAH<br><br><br><br><br>(' . h_e($d['nama']) . ')</td>'
        . '<td>PETUGAS BANK<br><br><br><br><br>(' . ($d['petugas'] !== '' ? h_e($d['petugas']) : $kosong) . ')</td>'
        . '<td>' . $p['saksi'] . '<br><br><br><br><br>(' . $kosong . ')</td></tr></table>'
        . '<div class="cat">' . h_e($p['kaki']) . '</div></div>';
    return $h;
}

function tabara_baca(array $in): array { return program_baca($in, 'tabara'); }
function tanaru_baca(array $in): array { return program_baca($in, 'tanaru'); }
function sijangkung_baca(array $in): array { return program_baca($in, 'sijangkung'); }
function tabara_html(array $d): string { return program_html($d); }
function tanaru_html(array $d): string { return program_html($d); }
function sijangkung_html(array $d): string { return program_html($d); }
