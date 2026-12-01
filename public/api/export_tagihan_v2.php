<?php
/**
 * Excel "Versi 2" untuk Tagihan AO: lembar "Ringkasan" (tabel uraian butir 1-4) dan satu lembar rincian per butir
 * (Rincian 1 Tagihan, Rincian 2 NPL, Rincian 3 Pelunasan, Rincian 4 Realisasi; satu baris per debitur).
 * Berdiri sendiri: export_tagihan.php yang lama TIDAK diubah. Letak: folder api/.
 *
 *   GET export_tagihan_v2.php?awal=YYYY-MM-DD&akhir=YYYY-MM-DD&ao=&urut=tgl|ao|hari
 *
 * Data diambil lewat API backend (jenis 'tagihan', terenkripsi), id pengguna dari SESI login (bukan dari alamat halaman),
 * jadi akun AO tetap terkunci ke kode_ao miliknya di backend.
 * Butuh monitoring_helper.php versi baru (mengembalikan kunci 'cetak').
 */
require __DIR__ . '/../lib.php';           // wajib login
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/../export_lib.php';   // autoload PhpSpreadsheet dan export_galat()
akses_atau_403('web_tagihan');
date_default_timezone_set('Asia/Jakarta');

if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {       // cadangan bila export_lib tidak memuat autoload
    foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $al) {
        if (is_file($al)) { require_once $al; break; }
    }
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

@ini_set('memory_limit', '512M');
@set_time_limit(150);
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log('export_tagihan_v2 FATAL: ' . $e['message'] . ' @' . basename($e['file']) . ':' . $e['line']);
        if (!headers_sent()) { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); }
        echo 'Excel v2 gagal dibuat (fatal): ' . substr($e['message'], 0, 200) . ' @' . basename($e['file']) . ':' . $e['line'];
    }
});

if ($_SERVER['REQUEST_METHOD'] !== 'GET') export_galat(405, 'Method tidak diizinkan.');

// ---------------------------------------------------------------- validasi (sama dengan api_tagihan.php)
$u   = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
$uid = (int)($u['id'] ?? $u['id_user'] ?? $u['user_id'] ?? 0);
if ($uid <= 0) export_galat(500, 'Sesi login tidak memuat id pengguna. Hubungi admin.');

$awal  = trim((string)($_GET['awal'] ?? ''));
$akhir = trim((string)($_GET['akhir'] ?? ''));
$ao    = trim((string)($_GET['ao'] ?? ''));
$urut  = trim((string)($_GET['urut'] ?? ''));
$tglOk = function (string $t): bool { $d = DateTime::createFromFormat('Y-m-d', $t); return $d && $d->format('Y-m-d') === $t; };
if (($awal === '') !== ($akhir === ''))                           export_galat(422, 'Isi tanggal awal dan tanggal akhir, atau kosongkan keduanya.');
if ($awal !== '' && (!$tglOk($awal) || !$tglOk($akhir)))           export_galat(422, 'Tanggal tidak valid.');
if ($awal !== '' && $akhir < $awal)                                export_galat(422, 'Tanggal akhir tidak boleh sebelum tanggal awal.');
if ($awal !== '' && substr($awal, 0, 7) !== substr($akhir, 0, 7))  export_galat(422, 'Tanggal awal dan akhir harus dalam bulan yang sama.');
if ($ao !== '' && !preg_match('/^[A-Za-z0-9_.\-]{1,20}$/', $ao))   export_galat(422, 'Kode AO tidak valid.');
if ($urut !== '' && !in_array($urut, ['tgl', 'ao', 'hari'], true)) export_galat(422, 'Urutan tidak valid.');

try {
    $p = ['uid' => (string)$uid];
    if ($awal !== '') { $p['awal'] = $awal; $p['akhir'] = $akhir; }
    if ($ao !== '')   $p['ao'] = $ao;
    if ($urut !== '') $p['urut'] = $urut;
    $p['semua'] = '1';                                       // semua debitur dalam rentang, termasuk yang sudah bayar penuh

    $r = api_call('tagihan', ['params' => $p], api_cfg()['path_monitoring'], 120);
    if (($r['status'] ?? '') !== 'success') export_galat(500, 'API data gagal: ' . (string)($r['message'] ?? 'tanpa pesan') . ' (cek error_log server API, cari "Monitoring/tagihan gagal")');
    $d = (array)($r['data'] ?? []);
    if (!empty($d['error'])) export_galat(422, (string)$d['error']);
    if (!empty($d['empty'])) export_galat(404, (string)($d['pesan'] ?? 'Belum ada data.'));
    if (!isset($d['cetak']) || !is_array($d['cetak'])) export_galat(500, 'Server data belum diperbarui (monitoring_helper.php belum memuat ringkasan cetak).');

    // ---------------------------------------------------------------- bahan
    $c      = (array)$d['cetak'];
    $R      = (array)$c['rentang'];
    $S      = (array)$c['sebelumnya'];
    $rk     = (array)$d['ringkas'];
    $rows   = (array)($d['rows'] ?? []);
    $tgOk   = !empty($d['tung_tersedia']);
    $tgAwal = !empty($c['tung_awal_tersedia']);
    $batas  = (int)($d['batas_npl'] ?? 90);
    $dari   = (int)$d['hari_dari'];
    $sampai = (int)$d['hari_sampai'];
    $rentangTxt = $dari . '–' . $sampai;
    $fmt    = function ($t): string { $x = strtotime((string)$t); return $x === false ? '–' : date('d/m/Y', $x); };
    $namaAo = (string)($d['ao']['nama'] ?? 'Semua AO');

    $HIJAU = '0E6B63';
    $FONT  = 'Arial';
    $garis = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D0D0D0']]]];
    $kepala = [
        'font' => ['name' => $FONT, 'size' => 10, 'bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HIJAU]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ];

    $ss = new Spreadsheet();
    $ss->getDefaultStyle()->getFont()->setName($FONT)->setSize(10);

    // ================================================================ LEMBAR 1: RINGKASAN
    $sh = $ss->getActiveSheet();
    $sh->setTitle('Ringkasan');
    $sh->setCellValue('A1', 'Ringkasan Tagihan AO');
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sh->setCellValue('A2', 'AO: ' . $namaAo . '   |   Tgl pinjam ' . $rentangTxt . ' (periode ' . $d['periode'] . ')');
    $sh->setCellValue('A3', 'Baseline ' . $fmt($d['posisi_baseline']) . '   |   Pembayaran sampai posisi ' . $fmt($d['posisi_akhir']) . '   |   Dicetak ' . date('d/m/Y H:i'));

    $H = 5;                                                  // baris judul tabel
    foreach (['A' => 'Uraian', 'B' => 'Debitur', 'C' => 'Pokok (Rp)', 'D' => 'Bunga (Rp)', 'E' => 'Total', 'F' => 'Daftar debitur di lembar'] as $col => $t) $sh->setCellValue($col . $H, $t);
    $sh->getStyle("A$H:F$H")->applyFromArray($kepala);

    // NPL dihitung dari baris rincian (debitur yang masih ditagih; hari tunggak di posisi terakhir)
    $npl = ['pot' => ['n' => 0, 'p' => 0.0, 'b' => 0.0], 'sdh' => ['n' => 0, 'p' => 0.0, 'b' => 0.0]];
    foreach ($rows as $x) {
        if (!empty($x['lunas'])) continue;
        $h = (int)($x['hari'] ?? 0);
        $k = $h > $batas ? 'sdh' : (($h >= $batas - 29) ? 'pot' : null);
        if ($k === null) continue;
        $npl[$k]['n']++;
        $npl[$k]['p'] += (float)($x['tung_sisa_pkk'] ?? 0);
        $npl[$k]['b'] += (float)($x['tung_sisa_bg'] ?? 0);
    }

    $RL = $d['realisasi'] ?? ['n' => 0, 'plafon' => 0.0, 'baki' => 0.0, 'rows' => [], 'gagal' => true];
    $tt = $tgOk ? null : '–';                                // tunggakan belum termuat di posisi terakhir: tampilkan "–"
    $ta = $tgAwal ? null : '–';
    // [label, debitur, pokok, bunga, tebal?, indent?, lembar rincian, kunci isi]  — null = baris kosong pemisah
    // Butir 1 digabung (tunggakan bulan lalu + kewajiban bulan ini; satu sisa kewajiban). Isinya diisi SETELAH lembar Rincian 1 dihitung,
    // supaya angkanya pasti sama dengan lembar itu (kunci isi: tag, tung, kw, byr, sisa).
    $baris = [
        ['1. Total tagihan (tunggakan bulan lalu + kewajiban bulan ini)', 0, '–', '–', true,  false, 'Rincian 1 Tagihan', 'tag'],
        ['Tunggakan bulan lalu (sisa kewajiban bulan sebelumnya)',        0, '–', '–', false, true,  '', 'tung'],
        ['Kewajiban bulan ini (tgl pinjam ' . $rentangTxt . ')',          0, '–', '–', false, true,  '', 'kw'],
        ['Total Pembayaran (pembayaran bulan ini)',                       0, '–', '–', false, false, '', 'byr'],
        ['Sisa Kewajiban',                                                0, '–', '–', false, false, '', 'sisa'],
        null,
        ['2. Berpotensi masuk NPL (hari tunggak ' . ($batas - 29) . '–' . $batas . ')', $npl['pot']['n'], $tgOk ? $npl['pot']['p'] : $tt, $tgOk ? $npl['pot']['b'] : $tt, true, false, 'Rincian 2 NPL'],
        ['Sudah NPL (lebih dari ' . $batas . ' hari)',                    $npl['sdh']['n'],    $tgOk ? $npl['sdh']['p'] : $tt, $tgOk ? $npl['sdh']['b'] : $tt, false, true],
        null,
        ['3. Pelunasan dalam rentang waktu',                              (int)$rk['lunas_keluar'], (float)$rk['lunas_baki'], '–', true, false, 'Rincian 3 Pelunasan'],
        null,
        ['4. Realisasi kredit baru (' . date('d/m/Y', strtotime($d['sel']['awal'])) . ' s/d ' . date('d/m/Y', strtotime($d['sel']['akhir'])) . ')', empty($RL['gagal']) ? (int)$RL['n'] : '–', empty($RL['gagal']) ? (float)$RL['plafon'] : '–', '–', true, false, 'Rincian 4 Realisasi'],
    ];
    $posRing = [];                                           // nomor baris Ringkasan untuk kunci isi butir 1
    $i = $H + 1;
    foreach ($baris as $b) {
        if ($b === null) { $i++; continue; }
        [$lbl, $deb, $pk, $bg, $tebal, $inden] = $b;
        $lbr = (string)($b[6] ?? '');
        $kunci = (string)($b[7] ?? '');
        $sh->setCellValue("A$i", $lbl);
        $sh->setCellValue("B$i", $deb);
        $sh->setCellValue("C$i", $pk);
        $sh->setCellValue("D$i", $bg);
        if (is_numeric($pk) && is_numeric($bg)) $sh->setCellValue("E$i", "=C$i+D$i");
        elseif (is_numeric($pk))                $sh->setCellValue("E$i", "=C$i");        // pelunasan: hanya baki debet
        else                                    $sh->setCellValue("E$i", '–');
        $sh->getStyle("A$i:F$i")->applyFromArray($garis);
        $sh->getStyle("B$i:E$i")->getNumberFormat()->setFormatCode('#,##0');
        $sh->getStyle("B$i:E$i")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        if ($tebal) $sh->getStyle("A$i:E$i")->getFont()->setBold(true);
        if ($inden) $sh->getStyle("A$i")->getAlignment()->setIndent(1);
        if ($lbr !== '') {                                       // tautan ke lembar rincian butir ini
            $sh->setCellValue("F$i", $lbr);
            $sh->getCell("F$i")->getHyperlink()->setUrl("sheet://'" . $lbr . "'!A1");
            $sh->getStyle("F$i")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF0563C1'))->setUnderline('single');
        }
        if ($kunci !== '') $posRing[$kunci] = $i;
        $i++;
    }
    $akhirTabel = $i - 1;

    $cat = [
        'Catatan:',
        '• Butir 1 = tagihan debitur yang punya tunggakan bulan lalu dan/atau kewajiban bulan ini (kewajiban: debitur dengan tanggal pinjam ' . $rentangTxt . ', dari baseline ' . $fmt($d['posisi_baseline']) . '). Keduanya digabung karena angka tunggakan di data nominatif sudah mencakup kewajiban bulan ini. Total tagihan = Tunggakan bulan lalu + Kewajiban bulan ini.',
        '• Tunggakan bulan lalu = tunggakan di posisi awal bulan dikurangi kewajiban bulan ini (pokok dan bunga masing-masing, tidak kurang dari 0). Debitur lancar (kolek 1) yang hanya punya kewajiban bulan ini tidak dianggap punya tunggakan bulan lalu.',
        '• Total Pembayaran = pembayaran pokok dan bunga bulan ini sampai posisi ' . $fmt($d['posisi_akhir']) . ' (kolom Sudah dibayar di lembar Rincian 1 Tagihan). Data nominatif hanya mencatat pembayaran bulan ini dan tidak memisahkan pembayaran untuk tunggakan atau kewajiban.',
        '• Sisa Kewajiban = Total tagihan dikurangi Total Pembayaran, dihitung per debitur dari total pokok + bunga, jadi hanya ditampilkan dalam Total. Pembayaran lebih pada satu debitur tidak mengurangi debitur lain. Debitur yang angsurannya belum jatuh tempo (setelah tanggal data terakhir ' . $fmt($d['posisi_akhir']) . ') ikut terhitung dan ditandai "Belum jatuh tempo" di lembar itu.',
        '• Debitur yang sudah lunas tidak masuk butir 1, tetapi masuk butir 3.',
        '• NPL (butir 2) dihitung dari sisa tunggakan debitur yang masih ditagih, menurut hari tunggak di posisi ' . $fmt($d['posisi_akhir']) . '. Butir 2 bukan tambahan tagihan: debitur yang sama bisa muncul juga di butir 1, hanya dilihat dari sisi hari tunggaknya.',
        '• Pelunasan (butir 3) = rekening yang baki debetnya nol atau sudah tidak ada di nominatif terakhir; kolom Pokok berisi baki debet baseline.',
        '• Realisasi kredit baru (butir 4) = kredit yang dicairkan dalam rentang tanggal di atas (menurut tanggal pinjam, sampai data posisi terakhir); kolom Pokok berisi plafon. Ini kredit baru, bukan tagihan, jadi tidak ikut dihitung di butir 1 sampai 3.',
        '• Daftar debitur tiap butir ada di lembar Rincian dengan nomor yang sama (klik tulisan di kolom paling kanan). Jumlah tiap lembar sama dengan angka butirnya di sini.',
    ];
    if (!$tgOk)  $cat[] = '• Data tunggakan belum ada di posisi terakhir, jadi sisa tunggakan dan nilai NPL ditampilkan "–".';
    if (!$tgAwal) $cat[] = '• Total tunggakan belum termuat di baseline, jadi Tunggakan bulan lalu ditampilkan "–" dan Total tagihan hanya berisi kewajiban bulan ini.';
    foreach ((array)($d['peringatan'] ?? []) as $w) $cat[] = '• ' . (string)$w;
    $i = $akhirTabel + 2;
    foreach ($cat as $n => $t) {
        $sh->setCellValue("A$i", $t);
        $sh->mergeCells("A$i:F$i");
        $sh->getStyle("A$i")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sh->getStyle("A$i")->getFont()->setSize(9)->setBold($n === 0);
        if ($n > 0) $sh->getRowDimension($i)->setRowHeight(max(14, 12.5 * (int)ceil(mb_strlen($t) / 120)));
        $i++;
    }
    foreach (['A' => 58, 'B' => 11, 'C' => 18, 'D' => 18, 'E' => 18, 'F' => 26] as $col => $w) $sh->getColumnDimension($col)->setWidth($w);
    $sh->getRowDimension($H)->setRowHeight(22);
    $sh->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
    $sh->setShowGridLines(false);

    // ================================================================ LEMBAR 2-5: RINCIAN PER BUTIR RINGKASAN (lembar Rincian 1-4 = butir 1-4)
    // Tiap butir 1-4 di Ringkasan punya lembar sendiri, jadi pembaca tinggal mencocokkan nomor butir dengan nama lembar.
    // Baris JUMLAH di tiap lembar = angka butir itu di Ringkasan.
    $adaKj = $d['kunjungan_tersedia'] !== false;
    $adaTp = $d['telepon_tersedia'] !== false;
    $akt = function ($v, bool $ada, string $belum) use ($fmt): string {
        if (!$ada) return '–';
        if (!$v)   return $belum;
        $t = (int)($v['n'] ?? 0) . '×, terakhir ' . $fmt($v['terakhir'] ?? '');
        if (!empty($v['ket']))   $t .= "\n" . $v['ket'];
        if (!empty($v['komit'])) $t .= "\nJanji bayar " . $fmt($v['komit']) . (!empty($v['komit_lewat']) ? ' (lewat)' : '');
        return $t;
    };
    $nz = function ($v) { return $v === null ? null : (float)$v; };
    $subJudul = 'AO: ' . $namaAo . '   |   Tgl pinjam ' . $rentangTxt . ' (periode ' . $d['periode'] . ')   |   Pembayaran sampai posisi ' . $fmt($d['posisi_akhir']) . '   |   Dicetak ' . date('d/m/Y H:i');

    $kolDasar = [
        ['t' => 'No',               'w' => 5,  'j' => 'tengah'],
        ['t' => 'Nama debitur',     'w' => 26, 'j' => 'teks'],
        ['t' => 'No. rekening',     'w' => 17, 'j' => 'str'],
        ['t' => 'AO',               'w' => 16, 'j' => 'teks'],
        ['t' => 'Alamat',           'w' => 34, 'j' => 'teks', 'wrap' => true],
        ['t' => "Tgl pinjam\n(hari)", 'w' => 9, 'j' => 'tengah'],
    ];
    $kolAkt = [
        ['t' => 'Telepon',   'w' => 34, 'j' => 'teks', 'wrap' => true],
        ['t' => 'Kunjungan', 'w' => 34, 'j' => 'teks', 'wrap' => true],
    ];
    $dasar = function (array $x, int $no): array {
        return [$no, (string)$x['nama'], (string)$x['norek'], (string)$x['ao'], (string)$x['alamat'], (int)$x['tgl_jt']];
    };
    $aktivitas = function (array $x) use ($akt, $adaTp, $adaKj): array {
        return [$akt($x['telepon'] ?? null, $adaTp, 'Belum ditelepon'), $akt($x['kunjungan'] ?? null, $adaKj, 'Belum dikunjungi')];
    };
    $kolek = function (array $x) { return $x['kolek'] === null ? '' : (int)$x['kolek']; };
    $xnung = function (array $x) { return $x['xnunggak'] === null ? '' : (int)$x['xnunggak']; };

    // pembuat lembar umum. kolom: t=judul, w=lebar, j=jenis (teks|str|tengah|angka|tgl), sum=true (jumlah), rumus=[kolA,kolB] (A+B) atau [kolA,kolB,'-'] (MAX(0, A-B))
    $buatLembar = function (string $nama, string $judul, array $kolom, array $data, array $catatan, array $warna = [], int $ekstra = 0) use ($ss, $kepala, $garis, $subJudul) {
        $ws = $ss->createSheet();
        $ws->setTitle($nama);
        $ws->setCellValue('A1', $judul);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', $subJudul);
        $n    = count($kolom);
        $last = Coordinate::stringFromColumnIndex($n);
        $HR   = 4;
        foreach ($kolom as $k => $c) {
            $col = Coordinate::stringFromColumnIndex($k + 1);
            $ws->setCellValue($col . $HR, $c['t']);
            $ws->getColumnDimension($col)->setWidth($c['w']);
        }
        $ws->getStyle("A$HR:$last$HR")->applyFromArray($kepala);
        $ws->getRowDimension($HR)->setRowHeight(48);

        $i = $HR + 1; $mulai = $i;
        foreach ($data as $baris) {
            foreach ($kolom as $k => $c) {
                $col = Coordinate::stringFromColumnIndex($k + 1);
                if (isset($c['rumus'])) {
                    [$a, $b] = $c['rumus']; $op = $c['rumus'][2] ?? '+';
                    if (($baris[$a] ?? null) !== null && $baris[$a] !== '' || ($baris[$b] ?? null) !== null && $baris[$b] !== '') {
                        $fa = Coordinate::stringFromColumnIndex($a + 1) . $i; $fb = Coordinate::stringFromColumnIndex($b + 1) . $i;
                        $ws->setCellValue($col . $i, $op === '-' ? "=MAX(0,$fa-$fb)" : "=$fa+$fb");
                    }
                    continue;
                }
                $v = $baris[$k] ?? null;
                if ($v === null || $v === '') continue;
                if ($c['j'] === 'str') {
                    $ws->setCellValueExplicit($col . $i, (string)$v, DataType::TYPE_STRING);
                } elseif ($c['j'] === 'tgl') {
                    $ts = strtotime((string)$v . ' 12:00:00');
                    if ($ts !== false) {
                        $ws->setCellValue($col . $i, XlDate::PHPToExcel($ts));
                        $ws->getStyle($col . $i)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    }
                } else {
                    $ws->setCellValue($col . $i, $v);
                }
            }
            $i++;
        }
        $akhirData = $i - 1;
        $hi = max($akhirData, $mulai);
        $j  = $akhirData + 1;                                    // baris JUMLAH (SUBTOTAL: ikut berubah bila difilter di Excel)

        $ws->getStyle("A$mulai:$last$hi")->applyFromArray($garis);
        $ws->getStyle("A$mulai:$last$hi")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        foreach ($kolom as $k => $c) {
            $col = Coordinate::stringFromColumnIndex($k + 1);
            if ($c['j'] === 'angka') {
                $ws->getStyle("$col$mulai:$col$j")->getNumberFormat()->setFormatCode('#,##0');
                $ws->getStyle("$col$mulai:$col$j")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } elseif ($c['j'] === 'tengah' || $c['j'] === 'tgl') {
                $ws->getStyle("$col$mulai:$col$hi")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            if (!empty($c['wrap'])) $ws->getStyle("$col$mulai:$col$hi")->getAlignment()->setWrapText(true);
        }
        foreach ($warna as $ix => $rgb) {
            $r = $mulai + $ix;
            $ws->getStyle("A$r:$last$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
        }

        if ($akhirData >= $mulai) {
            $ws->setCellValue("B$j", '="JUMLAH ("&SUBTOTAL(103,B' . $mulai . ':B' . $akhirData . ')&" debitur)"');
            foreach ($kolom as $k => $c) {
                if (empty($c['sum'])) continue;
                $col = Coordinate::stringFromColumnIndex($k + 1);
                $ws->setCellValue("$col$j", "=SUBTOTAL(9,$col$mulai:$col$akhirData)");
            }
        } else {
            $ws->setCellValue("B$j", 'JUMLAH (0 debitur)');
        }
        $ws->getStyle("A$j:$last$j")->getFont()->setBold(true);
        $ws->getStyle("A$j:$last$j")->applyFromArray($garis);
        $ws->getStyle("A$j:$last$j")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEEEEE');

        $k = $j + 2 + $ekstra;
        foreach ($catatan as $nn => $t) {
            $ws->setCellValue("A$k", $t);
            $ws->getStyle("A$k")->getFont()->setSize(9)->setBold($nn === 0);
            $k++;
        }
        $ws->freezePane('C' . ($HR + 1));
        $ws->setAutoFilter("A$HR:$last" . max($akhirData, $HR));
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($HR, $HR);
        $ws->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
        $ws->getHeaderFooter()->setOddFooter('&L&8Tagihan AO v2&R&8Halaman &P dari &N');
        return ['ws' => $ws, 'mulai' => $mulai, 'akhir' => $akhirData, 'jml' => $j];
    };

    // ---------------------------------------------------------------- Rincian 1: total tagihan (tunggakan bulan lalu + kewajiban bulan ini) dan pembayaran bulan ini, satu lembar
    // Satu debitur satu baris. Baris JUMLAH tiap kolom = angka butir 1 di Ringkasan (Ringkasan diisi dari hitungan loop ini).
    // Tunggakan bulan lalu dan Kewajiban bulan ini dijumlah jadi Total tagihan; Pembayaran = pembayaran bulan ini (posisi terakhir); Sisa = Total tagihan dikurangi Pembayaran
    $kol12 = array_merge($kolDasar, [
        ['t' => 'Kolek',                              'w' => 7,  'j' => 'tengah'],   // 7
        ['t' => "Nunggak\n(x)",                       'w' => 9,  'j' => 'tengah'],   // 8
        ['t' => "Tunggakan\nbulan lalu\n(Pokok+Bunga)",  'w' => 16, 'j' => 'angka', 'sum' => true],   // 8  (I)
        ['t' => "Kewajiban\nbulan ini\n(Pokok+Bunga)",   'w' => 16, 'j' => 'angka', 'sum' => true],   // 9  (J)
        ['t' => "Tunggakan +\nKewajiban\nTotal",         'w' => 16, 'j' => 'angka', 'sum' => true, 'rumus' => [8, 9]],   // 10 (K) = I + J
        ['t' => "Sudah dibayar\n(bln ini)", 'w' => 16, 'j' => 'angka', 'sum' => true],   // 12
        ['t' => "Sisa tunggakan\nTotal",              'w' => 15, 'j' => 'angka', 'sum' => true, 'rumus' => [10, 11, '-']],   // 12 = Tunggakan Total - Sudah dibayar (minimal 0)
        ['t' => 'Status',                             'w' => 26, 'j' => 'teks', 'wrap' => true],   // 14
        ['t' => "Tanggal bayar\nterakhir",            'w' => 12, 'j' => 'tgl'],      // 15
    ], $kolAkt);
    $dt12 = []; $w12 = []; $no = 0;
    $a12 = ['tag' => ['n' => 0, 'p' => 0.0, 'b' => 0.0], 'tung' => ['n' => 0, 'p' => 0.0, 'b' => 0.0], 'kw' => ['n' => 0, 'p' => 0.0, 'b' => 0.0], 'byr' => ['n' => 0, 'p' => 0.0, 'b' => 0.0], 'sisa' => ['n' => 0, 'v' => 0.0]];   // jumlah per butir untuk Ringkasan
    $hariPos = (int)substr((string)$d['posisi_akhir'], 8, 2);   // tanggal nominatif terakhir
    $hariBln = (int)date('t', strtotime($d['periode'] . '-01'));   // jumlah hari bulan ini (tgl pinjam 29-31 jatuh di akhir bulan bila bulannya lebih pendek)
    foreach ($rows as $x) {
        if (!empty($x['lunas'])) continue;
        $kwP = (float)$x['kw_pkk']; $kwB = (float)$x['kw_bg'];
        $in1 = ($x['grup'] ?? '') !== 'sebelumnya' && ($kwP + $kwB) > 0;                       // sama dengan syarat butir 1 di Ringkasan
        $taP = $nz($x['tung_awal_pkk'] ?? null); $taB = $nz($x['tung_awal_bg'] ?? null);
        $in2 = $tgAwal ? (($taP ?? 0.0) + ($taB ?? 0.0)) > 0 : (int)$x['hari'] > 0;            // punya tunggakan di baseline (berapa pun tanggal pinjamnya)
        if (!$in1 && !$in2) continue;

        $byP = (float)$x['byr_pkk']; $byB = (float)$x['byr_bg'];
        $sKw = 0.0;
        if ($in1) {
            $sP = max(0.0, $kwP - $byP); $sB = max(0.0, $kwB - $byB);
            $sKw = ($sP + $sB <= 0.5) ? 0.0 : $sP + $sB;
        }
        $tsP = $nz($x['tung_sisa_pkk'] ?? null); $tsB = $nz($x['tung_sisa_bg'] ?? null);
        if ($tsP !== null && $tsB !== null && $tsP + $tsB <= 0.5) { $tsP = 0.0; $tsB = 0.0; }
        $sisaTung = ($tsP ?? 0.0) + ($tsB ?? 0.0);

        // Status: pembayaran bulan ini (pokok + bunga) dibandingkan dengan total tunggakan di baseline (yang sudah mencakup kewajiban bulan ini bila belum dibayar).
        // Dibandingkan per TOTAL, jadi selisih pokok/bunga yang saling mengganti tidak dianggap Kurang bayar; angsuran yang dibayar lebih awal (tunggakan di baseline 0 tetapi ada pembayaran bulan ini) = Bayar lebih.
        $bayarIni  = $byP + $byB;
        $belumTempo = min((int)$x['tgl_jt'], $hariBln) > $hariPos;
        if ($tgAwal) {
            $tungAwalTot = ($taP ?? 0.0) + ($taB ?? 0.0);
            $wajibTot    = $tungAwalTot;                              // yang harus dibayar = total tunggakan di baseline (sudah mencakup kewajiban bulan ini bila belum dibayar)
            $selisihByr  = $bayarIni - $wajibTot;                    // dibandingkan TOTAL (pokok + bunga), bukan per komponen
            $hanyaKwBlnIni = $in1 && $tungAwalTot <= ($kwP + $kwB) + 0.5;      // tunggakan di data hanya kewajiban bulan ini (tidak ada tunggakan lama)
            // [FIX-STATUS] tunggakan baseline 0 (angsuran bulan ini sudah tertutup) lalu membayar sebesar satu angsuran = bayar di muka (pola normal debitur yang selalu bayar 1 bulan lebih awal).
            // 'Bayar lebih' dipakai bila melebihi satu angsuran, atau bila masih ada tunggakan baseline tetapi pembayaran melampauinya.
            $dimuka = $in1 && $tungAwalTot <= 0.5 && $bayarIni <= ($kwP + $kwB) + 0.5;
            if ($bayarIni > 0 && $selisihByr > 0.5)        $status = $dimuka ? 'Bayar di muka' : 'Bayar lebih';
            elseif ($bayarIni > 0 && $selisihByr >= -0.5)  $status = 'Sudah bayar';
            elseif ($bayarIni > 0)                         $status = 'Kurang bayar';
            elseif ($wajibTot <= 0.5)                      $status = 'Tidak ada tunggakan';
            else                                           $status = ($belumTempo && $hanyaKwBlnIni) ? 'Belum jatuh tempo' : 'Belum bayar';
        } else {   // data tunggakan awal bulan tidak ada: pakai penilaian kewajiban bulan ini
            $status = $in1 ? ($sKw <= 0 ? 'Sudah bayar' : ($belumTempo ? 'Belum jatuh tempo' : ($bayarIni > 0 ? 'Kurang bayar' : 'Belum bayar'))) : 'Menunggak';
        }

        // ttung di baseline sudah mencakup kewajiban bulan ini (lihat keterangan di bawah), jadi tunggakan "bulan lalu" = ttung dikurangi kewajiban (tidak kurang dari 0)
        $kwTot    = $in1 ? $kwP + $kwB : null;
        $tlP      = $taP === null ? null : ($in1 ? max(0.0, $taP - $kwP) : $taP);     // tunggakan bulan lalu = ttung pokok dikurangi kewajiban pokok (tidak kurang dari 0)
        $tlB      = $taB === null ? null : ($in1 ? max(0.0, $taB - $kwB) : $taB);     // idem untuk bunga
        $tungLama = ($tlP === null && $tlB === null) ? null : ($tlP ?? 0.0) + ($tlB ?? 0.0);

        // jumlah untuk Ringkasan butir 1 (sama dengan kolom lembar ini: Total = Tunggakan + Kewajiban; Sisa = MAX(0, Total - Sudah dibayar))
        $tpP = $tlP ?? 0.0; $tpB = $tlB ?? 0.0;                  // tunggakan bulan lalu (pokok, bunga)
        $kpP = $in1 ? $kwP : 0.0; $kpB = $in1 ? $kwB : 0.0;     // kewajiban bulan ini (pokok, bunga)
        $totTag  = $tpP + $tpB + $kpP + $kpB;
        $byrTot  = $byP + $byB;
        $sisaTag = max(0.0, $totTag - $byrTot);
        $a12['tag']['n']++;  $a12['tag']['p']  += $tpP + $kpP; $a12['tag']['b']  += $tpB + $kpB;
        $a12['tung']['p'] += $tpP; $a12['tung']['b'] += $tpB; if ($tpP + $tpB > 0.5) $a12['tung']['n']++;
        $a12['kw']['p']   += $kpP; $a12['kw']['b']   += $kpB; if ($kpP + $kpB > 0.5) $a12['kw']['n']++;
        $a12['byr']['p'] += $byP; $a12['byr']['b'] += $byB; if ($byrTot > 0) $a12['byr']['n']++;
        $a12['sisa']['v'] += $sisaTag; if ($sisaTag > 0.5) $a12['sisa']['n']++;

        $no++;
        if ($status === 'Belum jatuh tempo') $w12[$no - 1] = 'F2F2F2';
        $dt12[] = array_merge($dasar($x, $no), [
            $kolek($x), $xnung($x),
            $tungLama, $kwTot, null,                  // Tunggakan bulan lalu, Kewajiban bulan ini, Total = rumus (I+J)
            $byP + $byB, null,                        // Sudah dibayar (pembayaran pokok + bunga bulan ini), Sisa tunggakan Total = rumus
            $status, (string)($x['tgl_byr'] ?? ''),
        ], $aktivitas($x));
    }
    // isi baris butir 1 di Ringkasan dari jumlah lembar ini (satu sumber hitungan, jadi pasti sama)
    foreach ($a12 as $kk => $v) {
        $r = $posRing[$kk] ?? null;
        if ($r === null) continue;
        if ($kk === 'tung' && !$tgAwal) { $sh->setCellValue("B$r", '–'); continue; }   // Pokok, Bunga, Total tetap "–"
        $sh->setCellValue("B$r", $v['n']);
        if ($kk === 'sisa') {                                    // sisa dihitung per debitur dari TOTAL tagihan, jadi hanya kolom Total
            $sh->setCellValue("E$r", $v['v']);
        } else {
            $sh->setCellValue("C$r", $v['p']);
            $sh->setCellValue("D$r", $v['b']);
            $sh->setCellValue("E$r", "=C$r+D$r");
        }
    }
    $cat12 = [
        'Keterangan:',
        '• Lembar ini = butir 1 di Ringkasan. Satu debitur satu baris; tunggakan bulan lalu dan kewajiban bulan ini digabung karena angka tunggakan di data sudah mencakup kewajiban bulan ini.',
        '• Tunggakan bulan lalu = total tunggakan di posisi awal bulan ' . $fmt($d['posisi_baseline']) . ' dikurangi kewajiban bulan ini (angka tunggakan di data sudah mencakup kewajiban bulan ini). Kewajiban bulan ini = angsuran pokok + bunga debitur yang tanggal pinjamnya ' . $rentangTxt . '. Tunggakan + Kewajiban Total = jumlah keduanya.',
        '• Sudah dibayar (bln ini) = pembayaran pokok dan bunga bulan ini sampai posisi ' . $fmt($d['posisi_akhir']) . '. Sisa tunggakan Total = Tunggakan + Kewajiban Total dikurangi Sudah dibayar (tidak kurang dari 0).',
        '• Tanggal bayar terakhir hanya terisi bila debitur sudah membayar bulan ini.',
        '• Telepon dan Kunjungan = catatan aktivitas AO pada debitur tersebut.',
        '• Status (pembayaran bulan ini dibandingkan dengan Tunggakan Total di baseline; pokok dan bunga dijumlah): Sudah bayar = pembayaran sama dengan tunggakan. Bayar di muka = tunggakan 0 (angsuran bulan ini sudah tertutup) dan pembayaran bulan ini sebesar satu angsuran atau kurang, berarti yang dibayar adalah angsuran bulan berikutnya. Bayar lebih = pembayaran lebih besar dari tunggakan dan lebih dari satu angsuran di muka. Kurang bayar = ada pembayaran tetapi masih kurang dari tunggakan. Belum bayar = belum ada pembayaran. Tidak ada tunggakan = tunggakan 0 dan belum ada pembayaran. Belum jatuh tempo (abu-abu) = tunggakan di data hanya kewajiban bulan ini, angsuran jatuh tiap bulan pada tanggal yang sama dengan tanggal pinjam, tanggal itu masih setelah tanggal data terakhir (' . $fmt($d['posisi_akhir']) . '), dan belum ada pembayaran.',
        '• Debitur yang sudah lunas tidak ada di lembar ini, lihat Rincian 3 Pelunasan.',
    ];
    if (!$tgOk)   $cat12[] = '• Data tunggakan belum ada di posisi terakhir, jadi kolom Sisa tunggakan kosong.';
    if (!$tgAwal) $cat12[] = '• Data tunggakan belum ada di awal bulan, jadi kolom Tunggakan kosong dan daftar debitur dinilai dari hari tunggak.';
    $buatLembar('Rincian 1 Tagihan', 'Rincian 1 – Total tagihan (tunggakan bulan lalu + kewajiban bulan ini) dan pembayaran bulan ini', $kol12, $dt12, $cat12, $w12);

    // ---------------------------------------------------------------- Rincian 2: NPL (berpotensi dan sudah)
    // Sisa tunggakan = ttung_pkk / ttung_bg posisi terakhir
    $kol3 = array_merge($kolDasar, [
        ['t' => 'Kategori',                       'w' => 16, 'j' => 'teks'],     // 6
        ['t' => "Hari\ntunggak",                  'w' => 8,  'j' => 'tengah'],   // 7
        ['t' => 'Kolek',                          'w' => 7,  'j' => 'tengah'],   // 8
        ['t' => "Nunggak\n(x)",                   'w' => 9,  'j' => 'tengah'],   // 9
        ['t' => "Sisa tunggakan\nPokok",          'w' => 15, 'j' => 'angka', 'sum' => true],   // 10
        ['t' => "Sisa tunggakan\nBunga",          'w' => 15, 'j' => 'angka', 'sum' => true],   // 11
        ['t' => "Sisa tunggakan\nTotal",          'w' => 15, 'j' => 'angka', 'sum' => true, 'rumus' => [10, 11]],  // 12
    ], $kolAkt);
    $r3 = [];
    foreach ($rows as $x) {
        if (!empty($x['lunas'])) continue;
        $h = (int)($x['hari'] ?? 0);
        $kat = $h > $batas ? 'Sudah NPL' : (($h >= $batas - 29) ? 'Berpotensi NPL' : null);   // sama dengan butir 2 di Ringkasan
        if ($kat === null) continue;
        $x['_kat'] = $kat;
        $r3[] = $x;
    }
    usort($r3, function ($a, $b) { return ((int)$b['hari'] <=> (int)$a['hari']) ?: strcmp((string)$a['nama'], (string)$b['nama']); });
    $dt3 = []; $w3 = []; $no = 0;
    foreach ($r3 as $x) {
        $no++;
        $w3[$no - 1] = $x['_kat'] === 'Sudah NPL' ? 'FDECEA' : 'FFF8E1';
        $dt3[] = array_merge($dasar($x, $no), [$x['_kat'], (int)$x['hari'], $kolek($x), $xnung($x), $nz($x['tung_sisa_pkk'] ?? null), $nz($x['tung_sisa_bg'] ?? null), null], $aktivitas($x));
    }
    $L3 = $buatLembar('Rincian 2 NPL', 'Rincian 2 – Berpotensi masuk NPL dan sudah NPL', $kol3, $dt3, [
        'Keterangan:',
        '• Lembar ini = butir 2 di Ringkasan. Berpotensi NPL = hari tunggak ' . ($batas - 29) . '–' . $batas . ' (kuning); Sudah NPL = lebih dari ' . $batas . ' hari (merah muda). Hari tunggak menurut posisi ' . $fmt($d['posisi_akhir']) . '.',
        '• Lembar ini BUKAN tambahan tagihan: debitur yang sama juga bisa tampil di lembar Rincian 1 Tagihan. Di sini hanya dilihat dari sisi hari tunggaknya.',
        '• Sisa tunggakan = tunggakan pokok dan bunga yang masih ada di posisi ' . $fmt($d['posisi_akhir']) . '.',
        $tgOk ? '' : '• Total tunggakan belum termuat di posisi terakhir, jadi kolom Sisa tunggakan kosong.',
    ], $w3, 2);
    // dua baris pemisah per kategori (angkanya sama dengan baris butir 2 di Ringkasan; tidak ikut filter)
    $ws3 = $L3['ws']; $a3 = $L3['mulai']; $z3 = max($L3['akhir'], $L3['mulai']);
    $rr = $L3['jml'] + 1;
    foreach (['Berpotensi NPL', 'Sudah NPL'] as $kat) {
        $ws3->setCellValue("B$rr", '="' . $kat . ': "&COUNTIF(G' . $a3 . ':G' . $z3 . ',"' . $kat . '")&" debitur"');
        foreach (['K', 'L', 'M'] as $col) {
            $ws3->setCellValue("$col$rr", '=SUMIF($G$' . $a3 . ':$G$' . $z3 . ',"' . $kat . '",' . $col . $a3 . ':' . $col . $z3 . ')');
            $ws3->getStyle("$col$rr")->getNumberFormat()->setFormatCode('#,##0');
        }
        $ws3->getStyle("A$rr:O$rr")->getFont()->setBold(true);
        $ws3->getStyle("A$rr:O$rr")->applyFromArray($garis);
        $rr++;
    }

    // ---------------------------------------------------------------- Rincian 3: pelunasan
    $kol4 = array_merge($kolDasar, [
        ['t' => "Baki debet\nsaat baseline",      'w' => 17, 'j' => 'angka', 'sum' => true],   // 6
        ['t' => 'Keterangan',                     'w' => 32, 'j' => 'teks'],                    // 7
        ['t' => "Tanggal bayar\nterakhir",        'w' => 12, 'j' => 'tgl'],                     // 8
    ]);
    $dt4 = []; $no = 0;
    foreach ($rows as $x) {
        if (empty($x['lunas'])) continue;
        $no++;
        $ket = $x['baki_akhir'] === null ? 'Sudah tidak ada di nominatif terakhir' : 'Baki debet nol di nominatif terakhir';
        $dt4[] = array_merge($dasar($x, $no), [(float)$x['baki'], $ket, (string)($x['tgl_byr'] ?? '')]);
    }
    $buatLembar('Rincian 3 Pelunasan', 'Rincian 3 – Pelunasan dalam rentang waktu', $kol4, $dt4, [
        'Keterangan:',
        '• Lembar ini = butir 3 di Ringkasan. Isinya rekening yang sudah lunas: baki debetnya nol, atau sudah tidak ada lagi di nominatif posisi ' . $fmt($d['posisi_akhir']) . '.',
        '• Baki debet saat baseline = baki debet di nominatif posisi ' . $fmt($d['posisi_baseline']) . ' (angka ini yang tampil di kolom Pokok pada Ringkasan butir 3).',
        '• Debitur yang lunas tidak dihitung lagi di butir 1 dan 2.',
    ]);

    // ---------------------------------------------------------------- Rincian 4: realisasi kredit baru
    $kol5 = [
        ['t' => 'No',                          'w' => 5,  'j' => 'tengah'],
        ['t' => 'Nama debitur',                'w' => 26, 'j' => 'teks'],
        ['t' => 'No. rekening',                'w' => 17, 'j' => 'str'],
        ['t' => 'AO',                          'w' => 16, 'j' => 'teks'],
        ['t' => 'Alamat',                      'w' => 34, 'j' => 'teks', 'wrap' => true],
        ['t' => "Tanggal\npinjam",             'w' => 12, 'j' => 'tgl'],
        ['t' => 'Plafon',                      'w' => 17, 'j' => 'angka', 'sum' => true],
        ['t' => "Baki debet\nposisi terakhir", 'w' => 17, 'j' => 'angka', 'sum' => true],
    ];
    $dt5 = []; $no = 0;
    foreach (($RL['rows'] ?? []) as $x) {
        $no++;
        $dt5[] = [$no, (string)$x['nama'], (string)$x['norek'], (string)$x['ao'], (string)$x['alamat'], (string)$x['tgl'], (float)$x['plafon'], (float)$x['baki']];
    }
    $buatLembar('Rincian 4 Realisasi', 'Rincian 4 – Realisasi kredit baru', $kol5, $dt5, [
        'Keterangan:',
        '• Lembar ini = butir 4 di Ringkasan. Isinya kredit yang tanggal pinjamnya ' . date('d/m/Y', strtotime($d['sel']['awal'])) . ' s/d ' . date('d/m/Y', strtotime($d['sel']['akhir'])) . ', menurut data posisi ' . $fmt($d['posisi_akhir']) . '.',
        '• Plafon = jumlah kredit yang dicairkan. Baki debet = sisa pokok kredit di posisi terakhir (bisa lebih kecil dari plafon kalau sudah ada angsuran pokok).',
        !empty($RL['gagal']) ? '• Realisasi kredit baru tidak dapat dihitung saat laporan ini dibuat.' : '',
    ]);

    $sh->getHeaderFooter()->setOddFooter('&L&8Tagihan AO v2&R&8Halaman &P dari &N');

    $ss->setActiveSheetIndex(0);

    // ---------------------------------------------------------------- kirim
    $nama = 'tagihan_ao_v2_' . ($ao !== '' ? preg_replace('/[^A-Za-z0-9_.\-]/', '', $ao) . '_' : '') . $d['sel']['awal'] . '_' . $d['sel']['akhir'] . '.xlsx';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    header('Cache-Control: no-store');
    $w = new Xlsx($ss);
    $w->setPreCalculateFormulas(false);           // rumus dihitung Excel saat dibuka, bukan di server
    $w->save('php://output');
    exit;
} catch (Throwable $e) {
    $alasan = get_class($e) . ': ' . substr($e->getMessage(), 0, 200) . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    error_log('export_tagihan_v2: ' . $alasan);
    export_galat(500, 'Excel v2 gagal dibuat. ' . $alasan);
}