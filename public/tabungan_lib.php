<?php
/**
 * Pembaca Excel tabungan + pengirim ke API Tabungan_api.php (HOSTING, letak: root, sejajar agunan_lib.php).
 * Dipakai api/api_tabungan_upload.php. Isi file TIDAK disimpan di hosting dan TIDAK dicatat di log.
 *
 * Format Excel SAMA dengan halaman mobile/upload_tabungan (tabungan_import_helper.php di backend):
 *   wajib   : nrt  nama  saldo_ak
 *   opsional: saldo_aw debet kredit nmpro kota alamat nrt_lama tgl_buka kantor bunga pajak adm kode_ao nama_ao jnstab
 * Fungsi tab_peta, tab_baca_xlsx, dan normalisasi nilai di bawah disalin dari helper itu (tanpa bagian CodeIgniter) supaya hasil bacanya identik.
 * Butuh ekstensi PHP zip dan xmlreader. config.api.php: 'path_tabungan' => '/api_monitoring/Tabungan_api'
 */
require_once __DIR__ . '/api/api_client.php';

const TAB_MAKS_BARIS = 100000;
const TAB_KIRIM      = 200;      // baris per kiriman ke API

/** header Excel (huruf kecil) => [kolom tabel tbl_info, jenis nilai] */
function tab_peta()
{
    return [
        'nrt'      => ['rek',       'id'],
        'nama'     => ['nama',      'teks'],
        'saldo_ak' => ['saldo',     'uang'],     // saldo akhir = saldo yang dipakai aplikasi
        'saldo_aw' => ['saldo_aw',  'uang'],
        'debet'    => ['debet',     'uang'],
        'kredit'   => ['kredit',    'uang'],
        'nmpro'    => ['produk',    'teks'],
        'kota'     => ['kota',      'teks'],
        'alamat'   => ['alamat',    'teks'],
        'nrt_lama' => ['rek_lama',  'id'],
        'tgl_buka' => ['tgl_buka',  'tgl'],
        'kantor'   => ['kantor',    'teks'],
        'bunga'    => ['bunga',     'uang'],
        'pajak'    => ['pajak',     'uang'],
        'adm'      => ['adm',       'uang'],
        'kode_ao'  => ['kode_ao',   'teks'],
        'nama_ao'  => ['nama_ao',   'teks'],
        'jnstab'   => ['jnstab',    'teks'],
    ];
}
function tab_kolom_wajib() { return ['nrt', 'nama', 'saldo_ak']; }


// ---------------- pembaca .xlsx (sheet pertama), satu baris per iterasi ----------------
function tab_kolom_ke_indeks($ref)
{
    preg_match('/^[A-Za-z]+/', (string)$ref, $m);
    $s = strtoupper($m[0] ?? 'A');
    $n = 0;
    for ($i = 0, $l = strlen($s); $i < $l; $i++) $n = $n * 26 + (ord($s[$i]) - 64);
    return $n - 1;
}

/** Generator: tiap iterasi menghasilkan array [indeksKolom => teks] untuk satu baris. */
function tab_baca_xlsx($path)
{
    if (!class_exists('ZipArchive'))  throw new RuntimeException('ekstensi PHP zip belum aktif (aktifkan extension=zip di php.ini)');
    if (!class_exists('XMLReader'))   throw new RuntimeException('ekstensi PHP xmlreader belum aktif');

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('file bukan .xlsx yang valid');

    // lokasi sheet pertama
    $lokasi = 'xl/worksheets/sheet1.xml';
    $wb   = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb !== false && $rels !== false) {
        $x = @simplexml_load_string($wb);
        $r = @simplexml_load_string($rels);
        if ($x && $r && isset($x->sheets->sheet[0])) {
            $rid = (string)$x->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($r->Relationship as $rel) {
                if ((string)$rel['Id'] === $rid) {
                    $t = (string)$rel['Target'];
                    $lokasi = ($t !== '' && $t[0] === '/') ? ltrim($t, '/') : 'xl/' . $t;
                    break;
                }
            }
        }
    }
    if ($zip->locateName($lokasi) === false) throw new RuntimeException('sheet pertama tidak ditemukan di file');
    $stat = $zip->statName($lokasi);
    if ($stat && $stat['size'] > 800 * 1024 * 1024) throw new RuntimeException('isi sheet terlalu besar');

    // tabel teks bersama
    $ss  = [];
    $xml = $zip->getFromName('xl/sharedStrings.xml');
    if ($xml !== false) {
        $z = new XMLReader();
        $z->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $cur = null;
        while ($z->read()) {
            if ($z->nodeType === XMLReader::ELEMENT) {
                if ($z->localName === 'si') {
                    if ($z->isEmptyElement) { $ss[] = ''; } else { $cur = ''; }
                } elseif ($z->localName === 't' && $cur !== null) {
                    $cur .= $z->readString();
                }
            } elseif ($z->nodeType === XMLReader::END_ELEMENT && $z->localName === 'si' && $cur !== null) {
                $ss[] = $cur;
                $cur  = null;
            }
        }
        $z->close();
        unset($xml);
    }

    // sheet: dibaca bertahap supaya hemat memori
    $z = new XMLReader();
    if (!@$z->open('zip://' . $path . '#' . $lokasi, null, LIBXML_NONET | LIBXML_COMPACT)) {
        $data = $zip->getFromName($lokasi);
        if ($data === false) throw new RuntimeException('sheet tidak bisa dibaca');
        $z->XML($data, null, LIBXML_NONET | LIBXML_COMPACT);
        unset($data);
    }

    $row = null; $col = 0; $tipe = ''; $val = null; $dalamC = false;
    while ($z->read()) {
        if ($z->nodeType === XMLReader::ELEMENT) {
            $n = $z->localName;
            if ($n === 'row') {
                $row = [];
            } elseif ($n === 'c') {
                $col    = tab_kolom_ke_indeks($z->getAttribute('r'));
                $tipe   = (string)$z->getAttribute('t');
                $val    = null;
                $dalamC = !$z->isEmptyElement;
            } elseif ($n === 'v' && $dalamC) {
                $val = $z->readString();
            } elseif ($n === 't' && $dalamC) {                 // inlineStr
                $val = ($val ?? '') . $z->readString();
            }
        } elseif ($z->nodeType === XMLReader::END_ELEMENT) {
            $n = $z->localName;
            if ($n === 'c' && $row !== null) {
                if ($val !== null) {
                    if ($tipe === 's')      $val = $ss[(int)$val] ?? '';
                    elseif ($tipe === 'b')  $val = ($val === '1') ? 'TRUE' : 'FALSE';
                    elseif ($tipe === 'e')  $val = null;        // sel galat (#N/A dsb.)
                    if ($val !== null) $row[$col] = $val;
                }
                $dalamC = false;
            } elseif ($n === 'row' && $row !== null) {
                yield $row;
                $row = null;
            }
        }
    }
    $z->close();
    $zip->close();
}

// ---------------- normalisasi nilai ----------------
function tab_teks($v)
{
    $s = trim(preg_replace('/\s+/u', ' ', (string)$v));
    return $s === '' ? null : $s;
}

/** no. rekening: tetap teks (nol di depan dipertahankan); angka ilmiah dikembalikan ke digit penuh. */
function tab_id($v)
{
    $s = trim((string)$v);
    if ($s === '') return '';
    if (preg_match('/^-?\d+(\.\d+)?[eE][+-]?\d+$/', $s)) return sprintf('%.0f', (float)$s);
    if (preg_match('/^(\d+)\.0+$/', $s, $m)) return $m[1];
    return $s;
}

function tab_angka($v)
{
    $s = trim((string)$v);
    if ($s === '') return 0.0;
    if (is_numeric($s)) return (float)$s;
    $s = preg_replace('/[^\d,.\-]/', '', $s);                  // buang "Rp", spasi, dll.
    if ($s === '' || $s === '-') return 0.0;
    if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s))      { $s = str_replace(',', '.', str_replace('.', '', $s)); }   // 1.234.567,89
    elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s))  { $s = str_replace(',', '', $s); }                          // 1,234,567.89
    else                                                       { $s = str_replace(',', '.', $s); }
    return is_numeric($s) ? (float)$s : 0.0;
}

/** Angka rupiah sebagai teks 2 desimal (aman untuk kolom DECIMAL / numeric). */
function tab_uang($v) { return number_format(tab_angka($v), 2, '.', ''); }

/** Tanggal ke Y-m-d. Mengerti nomor seri Excel, 2026-06-02, 02/06/2026, dan 02-Jun-26 (nama bulan Inggris atau Indonesia). */
function tab_tanggal($v)
{
    $s = trim((string)$v);
    if ($s === '' || $s === '0') return null;
    if (is_numeric($s)) {
        $n = (float)$s;
        return ($n >= 20000 && $n <= 80000) ? gmdate('Y-m-d', (int)round(($n - 25569) * 86400)) : null;
    }
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    }
    $bulan = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'agt' => 8,
              'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12];
    if (preg_match('/^(\d{1,2})[\s\-\/.]([A-Za-z]{3})[A-Za-z]*[\s\-\/.](\d{2,4})$/', $s, $m)) {
        $mo = $bulan[strtolower($m[2])] ?? 0; $d = (int)$m[1]; $y = (int)$m[3];
        if ($y < 100) $y += ($y <= 69 ? 2000 : 1900);
        return ($mo && checkdate($mo, $d, $y)) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})#', $s, $m)) {      // hari/bulan/tahun
        $d = (int)$m[1]; $mo = (int)$m[2]; $y = (int)$m[3];
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
    return null;
}

function tab_nilai($jenis, $v)
{
    switch ($jenis) {
        case 'id':   $s = tab_id($v); return $s === '' ? null : $s;
        case 'uang': return tab_uang($v);
        case 'tgl':  return tab_tanggal($v);
        default:     return tab_teks($v);
    }
}


// =====================================================================================================
// hosting: baca + periksa
// =====================================================================================================
/**
 * Baca file dan periksa semua baris. Mengembalikan: rows (kolom tabel => nilai, siap kirim), baris_file, dobel, gagal (maks 500 untuk ditampilkan),
 * gagal_n, total_saldo, kolom_ada, kolom_tidak_ada. Melempar RuntimeException berpesan aman.
 */
function tab_muat($path)
{
    $peta = tab_peta(); $wajib = tab_kolom_wajib();
    $idx = null; $no = 0; $lihat = []; $rows = []; $gagal = []; $gagal_n = 0; $dobel = 0; $baca = 0; $total = 0.0; $adaFile = [];

    foreach (tab_baca_xlsx($path) as $r) {
        $no++;
        if ($idx === null) {
            if ($no > 15) break;                                   // baris judul harus ada di 15 baris pertama
            $kandidat = []; $ada = [];
            foreach ($r as $i => $teks) {
                $k = strtolower(preg_replace('/[^a-z0-9_]/', '', preg_replace('/\s+/', '_', trim((string)$teks))));
                if ($k !== '' && isset($peta[$k])) { $kandidat[$i] = $k; $ada[] = $k; }
            }
            if (!in_array('nrt', $ada, true)) continue;            // bukan baris judul
            $kurang = array_diff($wajib, $ada);
            if ($kurang) throw new RuntimeException('Kolom wajib tidak ada di file: ' . implode(', ', $kurang) . '.');
            $idx = $kandidat; $adaFile = $ada;
            continue;
        }
        $baris = [];
        foreach ($idx as $i => $k) $baris[$k] = $r[$i] ?? '';
        $rek = tab_id($baris['nrt'] ?? '');
        if ($rek === '') continue;                                 // baris kosong / total
        $baca++;
        if ($baca > TAB_MAKS_BARIS) throw new RuntimeException('Baris terlalu banyak (maksimal ' . number_format(TAB_MAKS_BARIS, 0, ',', '.') . ' baris).');

        $alasan = null;
        $nama = tab_teks($baris['nama'] ?? '');
        $sraw = trim((string)($baris['saldo_ak'] ?? ''));
        if (!preg_match('/^[0-9A-Za-z.\-\/ ]{1,30}$/', $rek))      $alasan = 'No. rekening berisi karakter tidak valid';
        elseif ($nama === null)                                     $alasan = 'Nama kosong';
        elseif ($sraw === '' || !preg_match('/\d/', $sraw))         $alasan = 'Saldo akhir kosong atau bukan angka (' . mb_substr($sraw, 0, 20) . ')';
        if ($alasan !== null) {
            $gagal_n++;
            if (count($gagal) < 500) $gagal[] = ['baris' => $no, 'rek' => $rek, 'nama' => (string)$nama, 'alasan' => $alasan];
            continue;
        }
        if (isset($lihat[$rek])) { $dobel++; continue; }           // sama seperti halaman mobile: baris pertama yang dipakai
        $lihat[$rek] = true;
        $out = [];
        foreach ($idx as $i => $k) $out[$peta[$k][0]] = tab_nilai($peta[$k][1], $baris[$k]);
        $rows[] = $out;
        $total += (float)($out['saldo'] ?? 0);
    }
    if ($idx === null) throw new RuntimeException('Baris judul tidak ditemukan (harus ada kolom nrt di 15 baris pertama).');
    if ($baca === 0)   throw new RuntimeException('Tidak ada baris data (kolom nrt kosong semua).');

    $opsional = array_diff(array_keys($peta), $wajib);
    return [
        'rows' => $rows, 'baris_file' => $baca, 'dobel' => $dobel, 'gagal' => $gagal, 'gagal_n' => $gagal_n, 'total_saldo' => round($total, 2),
        'kolom_ada'       => array_values(array_intersect($opsional, $adaFile)),
        'kolom_tidak_ada' => array_values(array_diff($opsional, $adaFile)),
    ];
}

// =====================================================================================================
// hosting: bicara dengan API
// =====================================================================================================
function tab_api($jenis, array $isi)
{
    $path = (string)(api_cfg()['path_tabungan'] ?? '');
    if ($path === '') throw new RuntimeException("'path_tabungan' belum diisi di config.api.php");
    $r = api_call($jenis, $isi, $path, 120);
    if (($r['status'] ?? '') !== 'success') throw new RuntimeException((string)($r['message'] ?? 'Permintaan ditolak.'));
    return $r;
}

/** Uji hak akun (admin/pimpinan) tanpa mengubah data. */
function tab_cek_hak($uid) { tab_api('cek', ['id_user' => (string)$uid]); }

/** Berapa dari $rows yang SUDAH ada di tbl_info (akan diperbarui); sisanya akan ditambahkan. */
function tab_cek_ada(array $rows, $uid)
{
    $ada = 0;
    foreach (array_chunk($rows, 500) as $blk) {
        $reks = array_map(function ($x) { return (string)$x['rek']; }, $blk);
        $r = tab_api('cek', ['id_user' => (string)$uid, 'reks' => $reks]);
        $ada += (int)($r['ada'] ?? 0);
    }
    return $ada;
}

/** Simpan semua baris (tambah yang baru, perbarui yang ada). Aman diulang: kiriman yang sudah masuk hanya diperbarui lagi. */
function tab_impor(array $rows, $uid)
{
    $baru = 0; $upd = 0; $lewat = 0; $kiriman = 0;
    foreach (array_chunk($rows, TAB_KIRIM) as $blk) {
        $r = tab_api('impor', ['id_user' => (string)$uid, 'rows' => $blk]);
        $baru += (int)($r['inserted'] ?? 0); $upd += (int)($r['updated'] ?? 0); $lewat += (int)($r['skipped'] ?? 0); $kiriman++;
    }
    return ['baru' => $baru, 'diperbarui' => $upd, 'dilewati' => $lewat, 'kiriman' => $kiriman];
}
