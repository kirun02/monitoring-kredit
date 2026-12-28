<?php
/** Cetak PDF satu analisa. ?id=1&jenis=hasil|risiko|kepatuhan|keputusan. Hak lihat ditegakkan backend (aksi 'ambil'). */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/api/api_client.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/cetak_nota.php';
if (is_file(__DIR__ . '/foto_lib.php')) require_once __DIR__ . '/foto_lib.php';

// Folder foto agunan. Isi bila foto tidak muncul (lihat foto_lib.php), contoh: 'D:/xampp/htdocs/monitoring-kredit/storage/foto'
const CETAK_FOTO_DIR = '';

$JUDUL = ['nota' => 'Nota Usulan Kredit', 'hasil' => 'Hasil Analisa Kredit', 'risiko' => 'Opini Main Risk', 'kepatuhan' => 'Opini Kepatuhan', 'keputusan' => 'Keputusan Komite Kredit'];
$jenis = (string)($_GET['jenis'] ?? 'hasil');
$id    = (int)($_GET['id'] ?? 0);
$uid   = (int)((auth_user() ?? [])['id'] ?? 0);
if (!boleh('web_daftar_analisa') && !boleh('web_wizard_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
if (!isset($JUDUL[$jenis]) || $id < 1 || $uid < 1) { http_response_code(400); exit('Permintaan tidak valid.'); }

$r = api_call('ambil', ['id' => $id, 'id_user' => $uid], api_cfg()['path_analisa']);
if (($r['status'] ?? '') !== 'success') { http_response_code(403); exit(h((string)($r['message'] ?? 'Data tidak dapat diambil.'))); }
$a = $r['analisa'];

$e   = function ($v) { return nl2br(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8')); };
$rp  = function ($v) { return 'Rp ' . number_format((float)$v, 0, ',', '.'); };
$tgl = function ($v) { return $v ? date('d/m/Y H:i', strtotime($v)) : '-'; };
$tabel = function (array $baris, array $kepala = []) use ($e) {
    $h = '<table class="t">';
    if ($kepala) $h .= '<thead><tr><th>' . implode('</th><th>', $kepala) . '</th></tr></thead>';
    foreach ($baris as $b) $h .= '<tr><td>' . implode('</td><td>', array_map($e, $b)) . '</td></tr>';
    return $h . '</table>';
};

$html = '<style>body{font-family:sans-serif;font-size:10pt} h2{text-align:center;font-size:13pt} h3{font-size:11pt;margin-bottom:4px}
.t{width:100%;border-collapse:collapse} .t td,.t th{border:0.5px solid #888;padding:4px;vertical-align:top;text-align:left}</style>';
// kop surat: pakai config yang sama dengan laporan lain
$kop = [];
foreach ([__DIR__ . '/config_kop.php', __DIR__ . '/config.kop.php', __DIR__ . '/../config_kop.php', __DIR__ . '/../config.kop.php'] as $f) {
    if (is_file($f)) { $kop = (array)require $f; break; }
}
$logo = (string)($kop['logo'] ?? '');
$logo = ($logo !== '' && is_file($logo) && filesize($logo) <= 1048576) ? file_get_contents($logo) : null;
if (trim((string)($kop['nama'] ?? '')) !== '') {
    $html .= '<table width="100%" style="border-collapse:collapse;border-bottom:2px solid #000;margin-bottom:8px"><tr>';
    if ($logo) $html .= '<td width="18%" style="padding-bottom:6px;vertical-align:middle"><img src="var:logo" style="max-height:20mm;max-width:28mm"></td>';
    $html .= '<td style="text-align:center;padding-bottom:6px;vertical-align:middle"><div style="font-size:14pt;font-weight:bold">' . $e(mb_strtoupper($kop['nama'])) . '</div>';
    foreach (array_slice((array)($kop['baris'] ?? []), 0, 3) as $b) $html .= '<div style="font-size:9pt">' . $e($b) . '</div>';
    $html .= '</td>' . ($logo ? '<td width="18%"></td>' : '') . '</tr></table>';
}

if ($jenis !== 'nota') $html .= '<h2>' . $JUDUL[$jenis] . '</h2>' . $tabel([
    ['Kode', $a['kode']], ['Pemohon', $a['nama']], ['AO', $a['ao'] ?? '-'], ['Produk', ($a['nm_skema'] ?? '') ?: $a['kd_skema']],
    ['Plafon', $rp($a['plafon'])], ['Tenor / bunga', $a['tenor'] . ' bulan / ' . round((float)$a['bunga'] / 12, 4) . '% per bulan'], ['Lokasi pemohon', ($a['latitude'] ?? '') !== '' ? $a['latitude'] . ', ' . $a['longitude'] : '-'], ['Kontak darurat', ($a['kontak_nama'] ?? '') !== '' ? $a['kontak_nama'] . (($a['kontak_hubungan'] ?? '') !== '' ? ' (' . $a['kontak_hubungan'] . ')' : '') . ' - ' . $a['kontak_hp'] : '-'], ['Status', strtoupper($a['status'])],
]);

$ttd = [];
$lampiran = '';
$gambar = [];
if ($jenis === 'nota') {
    $html .= nota_usulan_html($a);
} elseif ($jenis === 'hasil') {
    $html .= '<h3>Hasil penilaian sistem</h3>' . $tabel(array_map(function ($x) { return [$x['status'], $x['nama_param'], $x['nilai'], $x['kriteria']]; }, $a['hasil_param'] ?? []), ['Status', 'Parameter', 'Nilai', 'Syarat']);
    $html .= '<h3>Rekomendasi AO</h3><p>' . $e($a['rekomendasi_ao'] ?? '-') . '</p>';
    $html .= '<h3>Wawancara</h3>' . $tabel(array_map(function ($k) { return [$k['aspek'], $k['parameter'], $k['jawaban'], (float)$k['nilai']]; }, $a['kualitatif'] ?? []), ['Aspek', 'Kriteria', 'Jawaban', 'Nilai']);

    $slik = $a['slik_fasilitas'] ?? [];
    $html .= '<h3>SLIK</h3>' . ($slik ? $tabel(array_map(function ($x) use ($rp) {
        return [$x['ljk'], $x['jenis'], $rp($x['baki_debet']), 'Kol ' . $x['kualitas'], in_array($x['dihitung'], [true, 't', 'true', 1, '1'], true) ? 'Ya' : 'Tidak', $rp($x['cicilan'])];
    }, $slik), ['Bank', 'Jenis', 'Baki debet', 'Kualitas', 'Dihitung', 'Cicilan/bulan']) : '<p>Tidak ada data SLIK.</p>');

    $html .= '<h3>Agunan</h3>' . $tabel(array_map(function ($g) use ($rp) {
        return [($g['jenis_nama'] ?? '') ?: $g['jenis'], $g['nomor_agunan'] ?: '-', $g['nama_pemilik'] ?: '-', $g['kepemilikan'] ?: '-', $rp($g['nilai']), ($g['latitude'] ?? '') !== '' ? $g['latitude'] . ', ' . $g['longitude'] : '-'];
    }, $a['agunan'] ?? []), ['Jenis', 'Nomor', 'Pemilik', 'Kepemilikan', 'Nilai', 'Koordinat']);

    $uang = ['omset' => 'Omset / penghasilan utama', 'penghasilan_lain' => 'Penghasilan lain', 'biaya_hidup' => 'Biaya hidup', 'biaya_lain' => 'Biaya lain', 'piutang' => 'Piutang',
             'persediaan' => 'Persediaan', 'aset_lancar_lain' => 'Kas, bank & aset lancar lain', 'aset_tetap' => 'Aset tetap', 'total_kewajiban' => 'Total kewajiban', 'ekuitas' => 'Ekuitas'];
    $baris = [];
    foreach ($uang as $k => $label) {
        $baris[] = [$label, $rp($a[$k] ?? 0)];
        if ($k === 'omset') $baris[] = ['Harga pokok', (float)($a['hpp_persen'] ?? 0) . '%'];
    }
    $html .= '<h3>Penghasilan &amp; neraca</h3>' . $tabel($baris);

    // jadwal angsuran: memakai ketentuan yang disetujui komite bila sudah ada.
    // Kredit flat/efektif: angsuran TETAP = P/n + P x bunga/12 (sama dengan SPPK). Pokok dan bunga dipisah seperti kartu jadwal bank,
    // yaitu anuitas dengan bunga tagihan yang dicari dari angsuran (RATE). Anuitas murni: PMT dengan bunga kontrak.
    $P = (float)(($a['plafon_disetujui'] ?? null) ?: $a['plafon']);
    $n = (int)(($a['tenor_disetujui'] ?? null) ?: $a['tenor']);
    $i = (float)(($a['bunga_disetujui'] ?? null) ?? $a['bunga']) / 100 / 12;
    $metode = strtolower(trim((string)$a['metode']));
    if ($P > 0 && $n > 0) {
        $anuitas = strpos($metode, 'anuitas') !== false; $bullet = $metode === 'bullet';
        $ang = $bullet ? $P * $i : ($anuitas && $i > 0 ? $P * $i / (1 - pow(1 + $i, -$n)) : $P / $n + $P * $i);   // bullet: bunga tetap per bulan
        $ang = ceil(round($ang, 2) / 1000) * 1000;                       // dibulatkan ke atas per Rp1.000, seperti SPPK
        $ib = $i;
        if (!$anuitas && !$bullet) {                                                 // bunga tagihan implisit (bisection)
            $lo = 0.0; $hi = 1.0;
            for ($k = 0; $k < 200; $k++) { $m = ($lo + $hi) / 2; $pv = $m > 0 ? $ang * (1 - pow(1 + $m, -$n)) / $m : $ang * $n; if ($pv > $P) $lo = $m; else $hi = $m; }
            $ib = ($lo + $hi) / 2;
        }
        $sisa = $P; $jadwal = []; $tp = $tb = 0; $arus = [];
        for ($ke = 1; $ke <= $n; $ke++) {
            $bunga = $bullet ? $ang : $sisa * $ib;
            $pokok = $bullet ? ($ke === $n ? $sisa : 0) : ($ke === $n ? $sisa : $ang - $bunga);   // bullet: pokok lunas di bulan terakhir
            $sisa -= $pokok; $tp += $pokok; $tb += $bunga; $arus[] = $pokok + $bunga;
            $jadwal[] = [$ke, $rp($pokok), $rp($bunga), $rp($pokok + $bunga), $rp(max($sisa, 0))];
        }
        $jadwal[] = ['Total', $rp($tp), $rp($tb), $rp($tp + $tb), ''];
        $html .= '<h3>Jadwal angsuran (' . $e($metode ?: 'flat') . ', simulasi)</h3><p>' . $rp($P) . ', ' . $n . ' bulan, bunga ' . round($i * 100, 4) . '% per bulan, angsuran ' . $rp($ang) . ' per bulan' . ($bullet ? ', pokok dilunasi di bulan terakhir' : '') . '.</p>'
               . $tabel($jadwal, ['Ke', 'Pokok', 'Bunga', 'Angsuran', 'Sisa pokok']);

        // EIR: bunga efektif sesungguhnya setelah provisi dan administrasi (kas diterima = plafon - biaya)
        $biaya = 0.0;
        foreach ($a['keputusan'] ?? [] as $k) if ($k['jenis'] === 'setuju') {
            $bb = $k['detail']['biaya'] ?? [];
            $biaya = $P * ((float)($bb['provisi'] ?? 0) + (float)($bb['admin'] ?? 0)) / 100;
        }
        $lo = 0.0; $hi = 1.0;
        for ($k = 0; $k < 200; $k++) {
            $m = ($lo + $hi) / 2; $v = -($P - $biaya);
            foreach ($arus as $t => $c) $v += $c / pow(1 + $m, $t + 1);
            if ($v > 0) $lo = $m; else $hi = $m;
        }
        $eir = ($lo + $hi) / 2; $pct = function ($x) { return number_format($x * 100, 2, ',', '.') . '%'; };
        $html .= '<h3>Bunga efektif (EIR)</h3>' . $tabel([
            ['Total biaya (provisi + administrasi)', $rp($biaya)], ['Kas diterima debitur', $rp($P - $biaya)],
            ['Bunga tagihan per bulan', $pct($ib)],
            ['EIR per bulan', $pct($eir)], ['EIR per tahun (nominal)', $pct($eir * 12)], ['EIR per tahun (efektif)', $pct(pow(1 + $eir, 12) - 1)],
        ]);
    }
    $ttd = ['Account Officer' => $a['ao'] ?? ''];

    // lampiran foto agunan, mulai di halaman baru
    $dirs = [CETAK_FOTO_DIR];
    foreach (get_defined_constants(true)['user'] ?? [] as $v) if (is_string($v) && $v !== '' && is_dir($v)) $dirs[] = $v;
    array_push($dirs, __DIR__ . '/../storage/foto', __DIR__ . '/../uploads/foto', __DIR__ . '/../foto', __DIR__ . '/../../foto_agunan');
    foreach ($a['agunan'] ?? [] as $g) {
        if (empty($g['foto'])) continue;
        $sel = [];
        foreach ($g['foto'] as $f) {
            $rel = (string)$f['path'];
            if (!preg_match('~^\d{6}/u\d{1,5}_[a-f0-9]{16}\.jpg$~', $rel)) continue;
            $isi = null;
            foreach ($dirs as $d) if ($d !== '' && is_file(rtrim($d, '/\\') . '/' . $rel)) { $isi = file_get_contents(rtrim($d, '/\\') . '/' . $rel); break; }
            if ($isi === null) { error_log('cetak_analisa: foto tidak ditemukan ' . $rel); $sel[] = 'Berkas foto tidak ditemukan'; continue; }
            $nama = 'foto' . count($gambar);
            $gambar[$nama] = $isi;
            $sel[] = '<img src="var:' . $nama . '" style="max-width:85mm;max-height:75mm">';
        }
        $lampiran .= '<h3>' . $e((($g['jenis_nama'] ?? '') ?: $g['jenis']) . ' ' . ($g['nomor_agunan'] ?? '')) . '</h3><table width="100%">';
        foreach (array_chunk($sel, 2) as $duo) $lampiran .= '<tr><td width="50%" style="padding:4px">' . $duo[0] . '</td><td width="50%" style="padding:4px">' . ($duo[1] ?? '') . '</td></tr>';
        $lampiran .= '</table>';
    }
    $lampiran = '<pagebreak /><h2>Daftar Foto Agunan</h2>' . ($lampiran ?: '<p>Belum ada foto.</p>');
} elseif ($jenis === 'risiko') {
    foreach ($a['opini_risiko'] ?? [] as $o) {
        $html .= '<h3>' . $e(($o['oleh'] ?? '-') . ', ' . $tgl($o['waktu'])) . '</h3>'
               . $tabel(array_map(function ($x) { return [ucfirst($x['aspek']), ucfirst($x['penilaian']), $x['narasi']]; }, $o['aspek'] ?? []), ['Aspek', 'Penilaian', 'Narasi'])
               . '<p><b>Tingkat risiko:</b> ' . $e(ucfirst($o['tingkat'])) . '</p><p><b>Kesimpulan:</b><br>' . $e($o['narasi']) . '</p><p><b>Mitigasi:</b><br>' . $e($o['mitigasi'] ?: '-') . '</p>';
        $ttd = ['Main Risk' => $o['oleh'] ?? ''];
    }
} elseif ($jenis === 'kepatuhan') {
    foreach ($a['opini_kepatuhan'] ?? [] as $o) {
        $html .= '<h3>' . $e(($o['oleh'] ?? '-') . ', ' . $tgl($o['waktu'])) . '</h3><p><b>Hasil:</b> ' . $e(ucfirst(str_replace('_', ' ', $o['hasil']))) . '</p><p>' . $e($o['narasi']) . '</p>';
        $ttd = ['Kepatuhan' => $o['oleh'] ?? ''];
    }
} else {
    foreach ($a['keputusan'] ?? [] as $k) {
        if (!in_array($k['jenis'], ['setuju', 'tolak'], true)) continue;
        $d = $k['detail'] ?? [];
        $baris = [['Keputusan', $k['jenis'] === 'setuju' ? 'DISETUJUI' : 'DITOLAK'], ['Tanggal', $tgl($k['waktu'])], ['Pertimbangan', $k['alasan']]];
        if ($k['jenis'] === 'setuju') array_push($baris, ['Plafon disetujui', $rp($a['plafon_disetujui'])], ['Tenor / bunga', $a['tenor_disetujui'] . ' bulan / ' . round((float)$a['bunga_disetujui'] / 12, 4) . '% per bulan'], ['Syarat khusus', ($a['syarat_khusus'] ?? '') ?: '-']);
        foreach (['provisi' => 'Provisi (%)', 'admin' => 'Administrasi (%)', 'pengikatan' => 'Pengikatan', 'akta' => 'Akta', 'waarmerking' => 'Waarmerking', 'cek' => 'Cek', 'materai' => 'Materai'] as $bk => $label)
            if (!empty($d['biaya'][$bk])) $baris[] = [$label, in_array($bk, ['provisi', 'admin', 'pengikatan'], true) ? $d['biaya'][$bk] : $rp($d['biaya'][$bk])];
        array_push($baris, ['Anggota hadir', ($d['anggota'] ?? '') ?: '-'], ['No. risalah', ($d['no_risalah'] ?? '') ?: '-']);
        $html .= '<h3>Keputusan dewan komite</h3>' . $tabel($baris);
        $ttd = ['Pemutus' => $k['oleh'] ?? ''];
    }
}
if (!$ttd && $jenis !== 'nota') { $html .= '<p>Belum ada data untuk dicetak.</p>'; }
foreach ($ttd as $peran => $nama) $html .= '<p style="margin-top:30px;text-align:right">' . $e($peran) . '<br><br><br><br>( ' . $e($nama ?: '....................') . ' )</p>';

$html .= $lampiran;

$pdf = new \Mpdf\Mpdf(['format' => 'A4']);
foreach ($gambar as $k => $v) $pdf->imageVars[$k] = $v;
if ($logo) $pdf->imageVars['logo'] = $logo;
$pdf->SetFooter('Dicetak ' . date('d/m/Y H:i') . '||Halaman {PAGENO}/{nbpg}');
$pdf->WriteHTML($html);
$pdf->Output($jenis . '-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$a['kode']) . '.pdf', 'I');