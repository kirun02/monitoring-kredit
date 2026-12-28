<?php
/** Nota Usulan Kredit + Laporan Penilaian Jaminan (HTML untuk mPDF). Dipanggil dari cetak_analisa.php (jenis=nota). Semua isian tambahan opsional; yang kosong dicetak "-". */

if (!function_exists('nota_terbilang')) {
    function nota_terbilang($x)
    {
        $x = (int)$x;
        $s = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($x < 12) return $s[$x];
        if ($x < 20) return nota_terbilang($x - 10) . ' belas';
        if ($x < 100) return trim(nota_terbilang(intdiv($x, 10)) . ' puluh ' . nota_terbilang($x % 10));
        if ($x < 200) return trim('seratus ' . nota_terbilang($x - 100));
        if ($x < 1000) return trim(nota_terbilang(intdiv($x, 100)) . ' ratus ' . nota_terbilang($x % 100));
        if ($x < 2000) return trim('seribu ' . nota_terbilang($x - 1000));
        foreach ([1000000000000 => 'triliun', 1000000000 => 'miliar', 1000000 => 'juta', 1000 => 'ribu'] as $d => $nama)
            if ($x >= $d) return trim(nota_terbilang(intdiv($x, $d)) . " $nama " . nota_terbilang($x % $d));
        return '';
    }
}

/** Angsuran per bulan, dibulatkan ke atas per Rp1.000 (sama dengan SPPK). bullet = bunga saja; anuitas = PMT; selain itu flat. */
function nota_angsuran($metode, $P, $n, $i)
{
    if ($metode === 'bullet') $a = $P * $i;
    elseif (strpos($metode, 'anuitas') !== false && $i > 0) $a = $P * $i / (1 - pow(1 + $i, -$n));
    else $a = $P / max(1, $n) + $P * $i;
    return ceil(round($a, 2) / 1000) * 1000;
}

function nota_usulan_html(array $a)
{
    $e   = function ($v) { return nl2br(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8')); };
    $rp  = function ($v) { return 'Rp. ' . number_format((float)$v, 0, ',', '.') . ',-'; };
    $ada = function ($v) { return $v !== null && trim((string)$v) !== ''; };
    $isi = function ($v) use ($ada, $e) { return $ada($v) ? $e($v) : '-'; };
    $bln = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tgl = function ($t) use ($bln) { return date('j', $t) . ' ' . $bln[(int)date('n', $t)] . ' ' . date('Y', $t); };
    $kv  = function (array $baris, $w = 32) use ($e) {
        $h = '<table width="100%" style="border-collapse:collapse">';
        foreach ($baris as $l => $v) $h .= '<tr><td width="' . $w . '%" style="padding:2px">' . $e($l) . '</td><td width="2%">:</td><td style="padding:2px">' . $v . '</td></tr>';
        return $h . '</table>';
    };
    $tbl = function (array $baris, array $kepala) use ($e) {
        $h = '<table width="100%" style="border-collapse:collapse"><tr>';
        foreach ($kepala as $k) $h .= '<th style="border:0.5px solid #888;padding:3px;background:#eee">' . $e($k) . '</th>';
        $h .= '</tr>';
        foreach ($baris as $b) { $h .= '<tr>'; foreach ($b as $c) $h .= '<td style="border:0.5px solid #888;padding:3px;vertical-align:top">' . $e($c) . '</td>'; $h .= '</tr>'; }
        return $h . '</table>';
    };
    $judul = function ($no, $t) { return '<p style="margin:10px 0 3px"><b>' . $no . '. ' . $t . '</b></p>'; };

    $n8 = is_array($a['nota'] ?? null) ? $a['nota'] : [];
    $P  = (float)(($a['plafon_disetujui'] ?? null) ?: $a['plafon']);
    $n  = (int)(($a['tenor_disetujui'] ?? null) ?: $a['tenor']);
    $bp = (float)(($a['bunga_disetujui'] ?? null) ?? $a['bunga']);        // % per tahun (disimpan)
    $i  = $bp / 1200; $bulanan = round($bp / 12, 4);
    $metode = strtolower(trim((string)$a['metode']));
    $ang = nota_angsuran($metode, $P, $n, $i);
    $bullet = $metode === 'bullet';

    // biaya: keputusan komite bila ada, jika tidak usulan AO
    $bb = []; $putus = false;
    foreach ($a['keputusan'] ?? [] as $k) if ($k['jenis'] === 'setuju') { $bb = $k['detail']['biaya'] ?? []; $putus = true; }
    $provPct = $putus ? ($bb['provisi'] ?? null) : ($n8['usulan_provisi'] ?? null);
    $admPct  = $putus ? ($bb['admin'] ?? null) : ($n8['usulan_admin'] ?? null);

    // keuangan
    $omset = (float)$a['omset']; $hpp = $omset * (float)$a['hpp_persen'] / 100; $gross = $omset - $hpp;
    $lain = (float)$a['penghasilan_lain']; $blain = (float)$a['biaya_lain'];
    $totPend = $gross + $lain - $blain;
    $rh = is_array($n8['rincian_hidup'] ?? null) ? $n8['rincian_hidup'] : [];
    $hidup = (float)$a['biaya_hidup'];
    $net = $totPend - $hidup;
    $slik = array_values(array_filter($a['slik_fasilitas'] ?? [], function ($f) { return in_array($f['dihitung'], [true, 't', 'true', 1, '1'], true); }));
    $cicSlik = 0.0; foreach ($slik as $f) $cicSlik += (float)$f['cicilan'];
    if (!$slik && (float)$a['cicilan_lain'] > 0) $cicSlik = (float)$a['cicilan_lain'];
    $sisa = $net - $cicSlik - $ang;

    $param = function ($kode) use ($a) { foreach ($a['hasil_param'] ?? [] as $r) if (($r['kode_param'] ?? '') === $kode) return $r; return null; };
    $lendTot = 0.0; $nilaiTot = 0.0;
    foreach ($a['agunan'] ?? [] as $g) { $nilaiTot += (float)$g['nilai']; $lendTot += (float)$g['nilai'] * (float)$g['safety_margin_pct'] / 100; }

    $h = '<h2 style="text-align:center;margin:6px 0">NOTA USULAN KREDIT</h2><p style="text-align:center;margin:0">' . $e($a['kode']) . '</p>';
    $h .= '<p>' . $kv(['Kepada Yth.' => 'Direktur Utama / Komite Kredit', 'Dari' => 'Account Officer' . (($a['ao'] ?? '') !== '' ? ' (' . $e($a['ao']) . ')' : ''),
                      'Tanggal' => $tgl(time()), 'Perihal' => 'Usulan kredit a.n. <b>' . $e($a['nama']) . '</b>'], 18) . '</p>';

    $h .= $judul(1, 'TUJUAN')
        . '<p>Sehubungan dengan permohonan kredit dari <b>' . $e($a['nama']) . '</b> sejumlah ' . $rp($P) . ' (' . nota_terbilang(round($P)) . ' rupiah)'
        . ($ada($a['tujuan']) ? ' yang akan dipergunakan untuk ' . $e($a['tujuan']) : '') . ', diperlukan analisa kredit untuk memperkecil risiko kredit bermasalah.</p>';

    $ttl = trim(($n8['tempat_lahir'] ?? '') . (!empty($n8['tgl_lahir']) ? ', ' . $tgl(strtotime($n8['tgl_lahir'])) : ''), ', ');
    $kontak = $ada($a['kontak_nama'] ?? '') ? $e($a['kontak_nama']) . ($ada($a['kontak_hubungan'] ?? '') ? ' (' . $e($a['kontak_hubungan']) . ')' : '') . ' - ' . $e($a['kontak_hp']) : '-';
    $h .= $judul(2, 'DATA DEBITUR') . $kv(['Nama' => $isi($a['nama']), 'Tempat, tanggal lahir' => $isi($ttl), 'NIK' => $isi($a['nik']), 'Alamat' => $isi($a['alamat']),
        'Nama usaha / pekerjaan' => $isi(($n8['nama_usaha'] ?? '') !== '' ? $n8['nama_usaha'] : $a['pekerjaan']), 'No. HP' => $isi($a['hp']), 'Kontak darurat' => $kontak]);

    $h .= $judul(3, 'ASPEK USAHA DAN KELUARGA');
    foreach (['aspek_usaha' => 'Aspek usaha', 'aspek_keluarga' => 'Aspek keluarga', 'trade_checking' => 'Trade checking'] as $k => $l)
        if ($ada($n8[$k] ?? '')) $h .= '<p style="margin:2px 0"><i>' . $l . ':</i> ' . $e($n8[$k]) . '</p>';
    if (!$ada($n8['aspek_usaha'] ?? '') && !$ada($n8['aspek_keluarga'] ?? '') && !$ada($n8['trade_checking'] ?? '')) $h .= '<p>-</p>';

    $h .= $judul(4, 'HUBUNGAN DENGAN BANK');
    $hb = ['baru' => 'Nasabah baru', 'lama' => 'Nasabah lama'][$n8['hubungan_bank'] ?? ''] ?? '-';
    $h .= '<p style="margin:2px 0">Status: ' . $hb . '. Kolektibilitas terburuk SLIK: ' . ($a['slik_ada'] ?? false ? 'Kol ' . (int)$a['slik_kol'] : 'tidak ada data SLIK') . '.</p>';
    if ($a['slik_fasilitas'] ?? []) {
        $baris = []; $no = 0;
        foreach ($a['slik_fasilitas'] as $f) {
            $jt = (string)($f['jatuh_tempo'] ?? '');
            $baris[] = [++$no, $f['ljk'], $f['jenis'], $rp($f['plafon']), strlen($jt) === 8 ? substr($jt, 6, 2) . '/' . substr($jt, 4, 2) . '/' . substr($jt, 0, 4) : '-', $rp($f['baki_debet']), 'Kol ' . $f['kualitas'],
                        $rp($f['cicilan']), in_array($f['dihitung'], [true, 't', 'true', 1, '1'], true) ? 'Ya' : 'Tidak'];
        }
        $h .= $tbl($baris, ['No', 'Bank', 'Jenis', 'Plafon', 'Jatuh tempo', 'Baki debet', 'Kol', 'Cicilan/bln', 'Dihitung']);
    }

    $h .= $judul(5, 'KONDISI KEUANGAN (PER BULAN)');
    $k = [['Pendapatan usaha', $rp($omset)], ['Harga pokok (' . (float)$a['hpp_persen'] . '%)', $rp($hpp)], ['Laba kotor', $rp($gross)]];
    if ($lain > 0) $k[] = ['Penghasilan lain', $rp($lain)];
    if ($blain > 0) $k[] = ['Biaya lain-lain (operasional)', $rp($blain)];
    $k[] = ['Total pendapatan', $rp($totPend)];
    $lab = ['hp' => 'Biaya HP', 'listrik' => 'Listrik', 'makan' => 'Makan sehari-hari', 'pendidikan' => 'Pendidikan', 'wifi' => 'Wifi', 'bbm' => 'Transportasi (BBM)', 'lain' => 'Biaya lain-lain'];
    if ($rh) { foreach ($rh as $kk => $v) $k[] = ['Biaya rumah tangga: ' . ($lab[$kk] ?? $kk), $rp($v)]; }
    $k[] = ['Total biaya rumah tangga', $rp($hidup)]; $k[] = ['Pendapatan bersih', $rp($net)];
    $h .= $tbl($k, ['Uraian', 'Jumlah']);

    $h .= $judul(6, 'DATA JAMINAN');
    foreach ($a['agunan'] ?? [] as $g) {
        $ll = isset($g['penilaian']['hasil']['lending_limit']) ? (float)$g['penilaian']['hasil']['lending_limit'] : floor((float)$g['nilai'] * (float)$g['safety_margin_pct'] / 100);
        $h .= '<p style="margin:2px 0">- ' . $e((($g['jenis_nama'] ?? '') ?: $g['jenis']) . ' ' . ($g['bukti_milik'] ?? '') . ' No. ' . ($g['nomor_agunan'] ?: '-') . ', a.n. ' . ($g['nama_pemilik'] ?: $a['nama']) . ($ada($g['lokasi'] ?? '') ? ', ' . $g['lokasi'] : ''))
            . '<br>Nilai ' . $rp($g['nilai']) . ' x ' . (float)$g['safety_margin_pct'] . '% (lending limit) = <b>' . $rp($ll) . '</b></p>';
    }
    if (!($a['agunan'] ?? [])) $h .= '<p>-</p>';

    $h .= $judul(7, 'KEBUTUHAN KREDIT');
    $mod = (float)($n8['kebutuhan_modal'] ?? 0); $dana = (float)($n8['dana_sendiri'] ?? 0);
    $h .= $mod > 0 ? $kv(['Kebutuhan modal' => $rp($mod), 'Dana sendiri' => $rp($dana), 'Kekurangan kebutuhan' => $rp(max($mod - $dana, 0)), 'Plafon diusulkan' => $rp($P)]) : '<p>-</p>';

    $h .= $judul(8, 'SUMBER PEMBAYARAN KEMBALI');
    $s = [['Pendapatan bersih', $rp($net)]];
    if ($slik) foreach ($slik as $f) $s[] = ['Angsuran ' . $f['ljk'] . ' (' . $f['jenis'] . ')', '(' . $rp($f['cicilan']) . ')'];
    elseif ($cicSlik > 0) $s[] = ['Angsuran kredit lain', '(' . $rp($cicSlik) . ')'];
    $s[] = ['Angsuran BPR (usulan)' . ($bullet ? ', bunga saja' : ''), '(' . $rp($ang) . ')']; $s[] = ['Sisa pendapatan', $rp($sisa)];
    $h .= $tbl($s, ['Uraian', 'Jumlah']);
    $h .= '<p style="margin:3px 0">Sumber kedua: agunan dengan lending limit ' . $rp($lendTot) . ' terhadap plafon ' . $rp($P) . '.' . ($bullet ? ' Pokok kredit dilunasi sekaligus pada akhir jangka waktu.' : '') . '</p>';

    $h .= $judul(9, 'KESIMPULAN');
    $b = [];
    $b[] = ($a['slik_ada'] ?? false) ? 'Riwayat kredit: kolektibilitas terburuk Kol ' . (int)$a['slik_kol'] . ((int)$a['slik_kol'] <= 2 ? ' (baik).' : ' (perlu perhatian).') : 'Tidak terdapat data SLIK.';
    if ($r = $param('rpc')) $b[] = 'Kemampuan bayar: RPC ' . $r['nilai'] . ' (' . $r['kriteria'] . ') ' . ($r['status'] === 'PASS' ? 'memenuhi' : 'belum memenuhi') . ' syarat. Sisa pendapatan setelah angsuran ' . $rp($sisa) . '.';
    if ($r = $param('cra_total')) $b[] = 'Agunan: CRA ' . $r['nilai'] . ' (' . $r['kriteria'] . ') ' . ($r['status'] === 'PASS' ? 'memenuhi' : 'belum memenuhi') . ' syarat.';
    if (!empty($a['keputusan_sistem'])) $b[] = 'Hasil penilaian sistem: ' . strtoupper($a['keputusan_sistem']) . '.';
    foreach ($b as $x) $h .= '<p style="margin:2px 0">- ' . $e($x) . '</p>';
    if ($ada($a['rekomendasi_ao'] ?? '')) $h .= '<p style="margin:4px 0"><i>Rekomendasi AO:</i> ' . $e($a['rekomendasi_ao']) . '</p>';

    $h .= $judul(10, 'USULAN');
    $jam = []; foreach ($a['agunan'] ?? [] as $g) $jam[] = (($g['jenis_nama'] ?? '') ?: $g['jenis']) . ' No. ' . ($g['nomor_agunan'] ?: '-');
    $ikat = $putus && $ada($bb['pengikatan'] ?? '') ? $bb['pengikatan'] : (($a['agunan'][0]['jenis_ikat'] ?? '') ?: '');
    $u = ['Besar kredit' => $rp($P) . ' (' . $e(nota_terbilang(round($P))) . ' rupiah)', 'Bunga' => $bulanan . '% per bulan' . ($bullet ? ' (efektif, bunga tetap)' : ' (' . $e($metode) . ')'),
          'Bentuk kredit' => $bullet ? 'Berjangka tetap, pokok dibayar di akhir' : 'Angsuran', 'Jenis kredit' => $isi(($a['nm_skema'] ?? '') ?: $a['kd_skema']), 'Penggunaan' => $isi($a['tujuan']),
          'Jangka waktu' => $n . ' bulan (' . nota_terbilang($n) . ' bulan)', 'Angsuran per bulan' => $rp($ang) . ($bullet ? ' (bunga saja)' : ''),
          'Provisi' => $ada($provPct) && (float)$provPct > 0 ? (float)$provPct . '% = ' . $rp($P * (float)$provPct / 100) : '-',
          'Administrasi' => $ada($admPct) && (float)$admPct > 0 ? (float)$admPct . '% = ' . $rp($P * (float)$admPct / 100) : '-',
          'Pengikatan' => $isi($ikat), 'Jaminan' => $jam ? $e(implode('; ', $jam)) : '-'];
    $h .= $kv($u) . ($putus ? '' : '<p style="margin:2px 0;font-size:8pt">Provisi dan administrasi adalah usulan AO; ditetapkan final oleh komite.</p>');

    $analis = ($a['opini_risiko'][0]['oleh'] ?? '');
    $ttd = function ($peran, $nama) use ($e) { return '<td style="text-align:center;width:33%">' . $peran . '<br><br><br><br>( ' . $e($nama ?: '....................') . ' )</td>'; };
    $h .= '<div style="page-break-inside:avoid"><p style="text-align:right;margin-top:14px">Malang, ' . $tgl(time()) . '</p><table width="100%"><tr>'
        . $ttd('Account Officer', $a['ao'] ?? '') . $ttd('Analis Kredit', $analis) . $ttd('Direktur Utama', '') . '</tr></table></div>';

    // ---------- Laporan Penilaian Jaminan ----------
    foreach ($a['agunan'] ?? [] as $g) {
        $p = $g['penilaian'] ?? null; if (!is_array($p) || empty($p['hasil'])) continue;
        $hs = $p['hasil']; $pct = (float)$hs['pasar_pct'];
        $uraian = function ($l, $pasar, $njop) use ($rp, $pct) {
            return $l > 0 ? '(' . $rp($pasar) . ' x ' . $l . ' m2) + (' . $rp($pasar * $pct / 100) . ' x ' . $l . ' m2) + (' . $rp($njop) . ' x ' . $l . ' m2), dibagi 3' : '-';
        };
        $h .= '<pagebreak /><h2 style="text-align:center;margin:6px 0">LAPORAN PENILAIAN JAMINAN</h2>'
            . $kv(['Debitur' => $isi($a['nama']), 'Alamat debitur' => $isi($a['alamat']), 'Account Officer' => $isi($a['ao'] ?? '')], 22)
            . $judul('A', 'KETERANGAN AGUNAN')
            . $kv(['Jenis / bukti kepemilikan' => $isi((($g['jenis_nama'] ?? '') ?: $g['jenis']) . ' ' . ($g['bukti_milik'] ?? '')), 'Nomor' => $isi($g['nomor_agunan']), 'Atas nama' => $isi($g['nama_pemilik'] ?: $a['nama']),
                   'Lokasi' => $isi($g['lokasi'] ?? ''), 'Luas tanah' => $p['luas_tanah'] > 0 ? $p['luas_tanah'] . ' m2' : '-', 'Luas bangunan' => $p['luas_bangunan'] > 0 ? $p['luas_bangunan'] . ' m2' : '-',
                   'Bentuk tanah' => $isi($p['bentuk_tanah']), 'Bentuk bangunan' => $isi($p['bentuk_bangunan']), 'Digunakan sebagai' => $isi($p['penggunaan']), 'Penghuni' => $isi($p['penghuni']),
                   'Konstruksi' => $isi($p['konstruksi']), 'Dinding / atap / lantai' => $isi(trim($p['dinding'] . ' / ' . $p['atap'] . ' / ' . $p['lantai'], ' /')), 'Rangka / plafon' => $isi(trim($p['rangka'] . ' / ' . $p['plafon'], ' /')),
                   'Listrik / air / gas' => $isi(trim($p['listrik'] . ' / ' . $p['air'] . ' / ' . $p['gas'], ' /')),
                   'Batas persil' => 'Depan: ' . $isi($p['batas_depan']) . '; belakang: ' . $isi($p['batas_belakang']) . '; kiri: ' . $isi($p['batas_kiri']) . '; kanan: ' . $isi($p['batas_kanan'])], 30)
            . $judul('B', 'PENILAIAN AGUNAN')
            . $tbl([['Tanah', $rp($p['pasar_tanah']), $rp($p['pasar_tanah'] * $pct / 100), $rp($p['njop_tanah'])], ['Bangunan', $rp($p['pasar_bangunan']), $rp($p['pasar_bangunan'] * $pct / 100), $rp($p['njop_bangunan'])]],
                    ['Objek (per m2)', 'Harga pasar', $pct . '% harga pasar', 'NJOP'])
            . '<p style="margin:4px 0">Harga tanah = ' . $e($uraian($p['luas_tanah'], $p['pasar_tanah'], $p['njop_tanah'])) . ' = <b>' . $rp($hs['tanah']) . '</b></p>'
            . '<p style="margin:4px 0">Harga bangunan = ' . $e($uraian($p['luas_bangunan'], $p['pasar_bangunan'], $p['njop_bangunan'])) . ' = <b>' . $rp($hs['bangunan']) . '</b></p>'
            . '<p style="margin:4px 0">Lending limit = ' . $rp($hs['tanah']) . ' + ' . $rp($hs['bangunan']) . ' = ' . $rp($hs['total']) . ' x ' . (float)$hs['safety_margin'] . '% = <b>' . $rp($hs['lending_limit']) . '</b></p>'
            . '<p style="margin:4px 0">Market value agunan: ' . $isi($p['market_value']) . '</p>'
            . $judul('C', 'ASURANSI') . '<p>' . $isi($g['asuransi'] ?? '') . '</p>'
            . $judul('D', 'KESIMPULAN DAN SARAN') . '<p>' . $isi($p['kesimpulan']) . '</p>'
            . '<table width="100%" style="margin-top:14px"><tr>' . $ttd('Account Officer', $a['ao'] ?? '') . $ttd('Analis Kredit', $analis) . $ttd('Direktur Utama', '') . '</tr></table>';
    }
    return $h;
}
