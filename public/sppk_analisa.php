<?php
/** SPPK: isi biaya, lalu cetak PDF. Hanya untuk analisa yang sudah disetujui komite. Isian TIDAK disimpan. */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/api/api_client.php';
require_once __DIR__ . '/../vendor/autoload.php';

if (!boleh('web_daftar_analisa')) { http_response_code(403); exit('Tidak punya akses.'); }
$id = (int)($_GET['id'] ?? 0);
$r  = api_call('ambil', ['id' => $id, 'id_user' => (int)((auth_user() ?? [])['id'] ?? 0)], api_cfg()['path_analisa']);
if (($r['status'] ?? '') !== 'success') { http_response_code(403); exit(h((string)($r['message'] ?? 'Data tidak dapat diambil.'))); }
$a = $r['analisa'];
if ($a['status'] !== 'diterima') exit('SPPK hanya untuk analisa yang sudah disetujui komite.');

$P = (float)($a['plafon_disetujui'] ?: $a['plafon']);
$n = (int)($a['tenor_disetujui'] ?: $a['tenor']);
$pa = (float)($a['bunga_disetujui'] ?? $a['bunga']);
$i = $pa / 100 / 12;
$metode = strtolower(trim((string)$a['metode'])) ?: 'flat';
$bullet = $metode === 'bullet';
if ($bullet) $angsuran = $P * $i;                       // bunga tetap tiap bulan, pokok dilunasi di akhir
elseif (strpos($metode, 'anuitas') !== false && $i > 0) $angsuran = $P * $i / (1 - pow(1 + $i, -$n));
else $angsuran = $P / $n + $P * $i;                      // flat; efektif menurun = angsuran pertama
$angsuran = ceil(round($angsuran, 2) / 100) * 100;       // dibulatkan ke atas per Rp100

$jaminan = [];
foreach ($a['agunan'] ?? [] as $g) {
    $jaminan[] = 'ASLI ' . (($g['jenis_nama'] ?? '') ?: $g['jenis']) . ' No. ' . ($g['nomor_agunan'] ?: '........')
        . ', atas nama ' . ($g['nama_pemilik'] ?: $a['nama']) . (!empty($g['lokasi']) ? ', lokasi ' . $g['lokasi'] : '');
}
$syarat = "Pencairan tunai.\nDebitur harus membuka rekening tabungan PT BPR Delta Artha Kencana.\n"
    . "Angsuran dibayar tepat setiap tanggal 15; bila pencairan melebihi tanggal 25, paling lambat tanggal 25 setiap bulan.\n"
    . "Angsuran dapat disetor ke: BNI 8318310006 a/n PT. BPR Delta Artha Kencana; BCA 4488498884 a/n Teguh atau Erlyana H.; "
    . "Mandiri 144.00.12623697 a/n PT. BPR Delta Artha Kencana; BRI 1175-01-000282-56-5 a/n PT. BPR Delta Artha Kencana.\n"
    . "Denda keterlambatan 6% x angsuran x hari keterlambatan : 30 hari (0,20% per hari dari total angsuran).\n"
    . "Pelunasan sebelum jatuh tempo dikenakan penalti 6% x sisa pinjaman.";
if (!empty($a['syarat_khusus'])) $syarat .= "\n" . $a['syarat_khusus'];

$biaya = [];
foreach ($a['keputusan'] ?? [] as $k) if ($k['jenis'] === 'setuju') $biaya = $k['detail']['biaya'] ?? [];

// [label, nilai awal, tipe]
$isian = [
    'nomor' => ['Nomor surat', '', 'text'], 'tanggal' => ['Tanggal surat', date('Y-m-d'), 'date'],
    'ttl' => ['Tempat, tanggal lahir debitur', '', 'text'], 'pasangan' => ['Nama istri/suami (kosongkan bila tidak ada)', '', 'text'],
    'bentuk' => ['Bentuk kredit', 'ANGSURAN', 'text'], 'jenis' => ['Jenis kredit', 'KONSUMTIF', 'text'],
    'provisi' => ['Provisi (%)', '', 'number'], 'admin' => ['Administrasi (%)', '', 'number'],
    'pengikatan' => ['Pengikatan kredit', 'SKMHT', 'text'], 'akta' => ['Akta SKMHT (Rp)', '0', 'number'],
    'waarmerking' => ['Waarmerking (Rp)', '0', 'number'], 'cek' => ['Cek (Rp)', '0', 'number'], 'materai' => ['Materai (Rp)', '0', 'number'],
    'angsuran' => ['Angsuran per bulan (Rp)', (string)$angsuran, 'number'], 'direktur' => ['Nama direktur', 'Drs. Ec. TEGUH', 'text'],
    'jaminan' => ['Jaminan', implode("\n", $jaminan), 'area'], 'syarat' => ['Syarat-syarat lain (satu per baris)', $syarat, 'area'],
];

// biaya yang diputus komite tidak bisa diubah di sini
foreach ($biaya as $k => $x) if (isset($isian[$k])) { $isian[$k][1] = (string)$x; $isian[$k][3] = true; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    page_head('SPPK', 'daftar_analisa');
    echo '<link rel="stylesheet" href="assets/wizard_riplay.css?v=10"><div class="wiz"><h1>SPPK <small>' . h($a['kode'] . ' · ' . $a['nama']) . '</small></h1>';
    echo '<p class="bantu">Metode ' . h($metode) . ', bunga ' . h((string)round($pa / 12, 4)) . '% per bulan. Isian tidak disimpan.</p>';
    echo '<form method="post" target="_blank" class="kartu"><input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
    foreach ($isian as $k => $f) {
        echo '<label for="' . $k . '">' . h($f[0]) . '</label>';
        echo $f[2] === 'area' ? '<textarea id="' . $k . '" name="' . $k . '" rows="6" style="width:100%">' . h($f[1]) . '</textarea>'
                              : '<input id="' . $k . '" name="' . $k . '" type="' . $f[2] . '" step="any" style="width:100%"' . (empty($f[3]) ? '' : ' readonly') . ' value="' . h($f[1]) . '">';
    }
    echo '<div class="aksi"><button type="submit" class="utama">Cetak SPPK (PDF)</button></div></form></div>';
    page_foot();
    exit;
}

$v = [];
foreach ($isian as $k => $f) $v[$k] = trim((string)(empty($f[3]) ? ($_POST[$k] ?? $f[1]) : $f[1]));
function terbilang($x) {
    $x = (int)$x;
    $s = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if ($x < 12) return $s[$x];
    if ($x < 20) return terbilang($x - 10) . ' belas';
    if ($x < 100) return trim(terbilang(intdiv($x, 10)) . ' puluh ' . terbilang($x % 10));
    if ($x < 200) return trim('seratus ' . terbilang($x - 100));
    if ($x < 1000) return trim(terbilang(intdiv($x, 100)) . ' ratus ' . terbilang($x % 100));
    if ($x < 2000) return trim('seribu ' . terbilang($x - 1000));
    foreach ([1000000000 => 'miliar', 1000000 => 'juta', 1000 => 'ribu'] as $d => $nama)
        if ($x >= $d) return trim(terbilang(intdiv($x, $d)) . " $nama " . terbilang($x % $d));
}
$e  = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$rp = function ($x) { return 'Rp. ' . number_format((float)$x, 0, ',', '.') . ',-' . ((float)$x > 0 ? ' (' . terbilang(round((float)$x)) . ' rupiah)' : ''); };
$bln = [1 => 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
$t = strtotime($v['tanggal']) ?: time();
$persen = function ($x) { return str_replace('.', ',', (string)round($x, 4)); };

$kop = [];
foreach ([__DIR__ . '/config_kop.php', __DIR__ . '/../config_kop.php'] as $f) if (is_file($f)) { $kop = (array)require $f; break; }
$logo = (string)($kop['logo'] ?? '');
$logo = ($logo !== '' && is_file($logo)) ? file_get_contents($logo) : null;

$html = '<style>body{font-family:sans-serif;font-size:10pt;line-height:1.35} td{vertical-align:top}</style>';
if (!empty($kop['nama'])) {
    $html .= '<table width="100%" style="border-bottom:2px solid #000"><tr>' . ($logo ? '<td width="18%"><img src="var:logo" style="max-height:20mm;max-width:28mm"></td>' : '')
           . '<td style="text-align:center"><b style="font-size:14pt">' . $e($kop['nama']) . '</b><br>' . implode('<br>', array_map($e, (array)($kop['baris'] ?? []))) . '</td></tr></table>';
}
$html .= ($v['nomor'] !== '' ? '<p>Nomor : ' . $e($v['nomor']) . '</p>' : '')
    . '<p>Kepada Yth.<br>Nama : <b>' . $e($a['nama']) . '</b>, Tempat Tanggal Lahir : ' . $e($v['ttl'] ?: '........') . ', NO KTP : ' . $e($a['nik']) . ' yang beralamat di ' . $e($a['alamat'])
    . '<br>Perihal : <b>Surat Persetujuan Pemberian Kredit</b></p>'
    . '<p>Sehubungan dengan pengajuan permohonan fasilitas kredit saudara, bersama ini kami sampaikan bahwa PT. BPR "DELTA ARTHA KENCANA" telah menyetujui permohonan kredit saudara dengan ketentuan sebagai berikut :</p><table width="100%">';
$baris = [
    'Bentuk Kredit' => $v['bentuk'], 'Jenis Kredit' => $v['jenis'], 'Penggunaan' => $a['tujuan'], 'Usaha' => $a['pekerjaan'], 'Jumlah Kredit' => $rp($P),
    'Bunga' => $persen($pa / 12) . '% ' . ($bullet ? 'efektif (bunga tetap)' : $metode) . ' per bulan', 'Jangka Waktu' => "$n (" . terbilang($n) . ') bulan',
    'Provisi (' . $persen((float)$v['provisi']) . '%)' => $rp($P * (float)$v['provisi'] / 100), 'Administrasi (' . $persen((float)$v['admin']) . '%)' => $rp($P * (float)$v['admin'] / 100),
    'Pengikatan Kredit' => $v['pengikatan'], 'Akta SKMHT' => $rp($v['akta']), 'Waarmerking' => $rp($v['waarmerking']), 'Cek' => $rp($v['cek']),
    'Angsuran per bulan' => $rp($v['angsuran']) . ($bullet ? ' (bunga saja)' : ''), 'Biaya Materai' => $rp($v['materai']),
];
// biaya kosong / nol tidak dicetak
foreach (['provisi' => 'Provisi', 'admin' => 'Administrasi', 'akta' => 'Akta SKMHT', 'waarmerking' => 'Waarmerking', 'cek' => 'Cek', 'materai' => 'Biaya Materai', 'pengikatan' => 'Pengikatan Kredit'] as $k => $awal) {
    if ($k === 'pengikatan' ? $v[$k] !== '' : (float)$v[$k] > 0) continue;
    foreach (array_keys($baris) as $l) if (strpos($l, $awal) === 0) unset($baris[$l]);
}
if ($bullet) $baris['Pembayaran pokok'] = 'Sekaligus pada akhir jangka waktu (bulan ke-' . $n . ')';
foreach ($baris as $l => $x) $html .= '<tr><td width="32%">- ' . $e($l) . '</td><td width="2%">:</td><td>' . $e($x) . '</td></tr>';
$daftar = function ($s) use ($e) { return '<ul>' . implode('', array_map(function ($x) use ($e) { return '<li>' . $e($x) . '</li>'; }, array_filter(array_map('trim', explode("\n", $s))))) . '</ul>'; };
$ttd = ['<b>' . $e($v['direktur']) . '</b><br>Direktur Utama', '<b>' . $e($a['nama']) . '</b><br>Peminjam/Debitur'];
if ($v['pasangan'] !== '') $ttd[] = '<b>' . $e($v['pasangan']) . '</b><br>Istri/Suami Debitur';
$html .= '</table><p>- Jaminan :</p>' . $daftar($v['jaminan']) . '<p>Syarat-syarat lain :</p>' . $daftar($v['syarat'])
    . '<div style="page-break-inside:avoid"><p>Demikian kami sampaikan, apabila Saudara menyetujui harap menandatangani surat ini sebagai tanda persetujuan. Atas perhatian dan kepercayaannya disampaikan terima kasih.</p>'
    . '<p>MALANG, ' . date('j', $t) . ' ' . $bln[(int)date('n', $t)] . ' ' . date('Y', $t) . '<br>PT. BPR "DELTA ARTHA KENCANA"</p><table width="100%"><tr><td style="height:25mm"></td></tr><tr>';
foreach ($ttd as $x) $html .= '<td style="text-align:center">' . $x . '</td>';
$html .= '</tr></table></div>';

$pdf = new \Mpdf\Mpdf(['format' => 'A4']);
if ($logo) $pdf->imageVars['logo'] = $logo;
$pdf->WriteHTML($html);
$pdf->Output('SPPK-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$a['kode']) . '.pdf', 'I');
