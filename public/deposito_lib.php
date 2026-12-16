<?php
/**
 * Pembaca Excel nominatif deposito + pengirim ke API Deposito_api.php (HOSTING, letak: root, sejajar tabungan_lib.php).
 * Dipakai api/api_deposito_upload.php. Isi file TIDAK disimpan di hosting dan TIDAK dicatat di log.
 *
 * Memakai ulang pembaca xlsx dan normalisasi nilai dari tabungan_lib.php (tab_baca_xlsx, tab_id, tab_teks, tab_uang, tab_tanggal, tab_angka).
 *
 * Format Excel:
 *   wajib   : nrd  nama  nominal
 *   opsional: no_cif tgbuka tgtempo waktu pbunga namapro alamat bunga pajak bbunga norek bl1..bl7 kdpro produk swaktu
 *             cara_byrbg dnolama kantor kdpro2 saldo_pembukuan sawal kota tglmulai tgltempo ao dino
 * config.api.php: 'path_deposito' => '/api_monitoring/Deposito_api'
 */
require_once __DIR__ . '/tabungan_lib.php';

const DEP_MAKS_BARIS = 100000;
const DEP_KIRIM      = 200;      // baris per kiriman ke API

/** header Excel (huruf kecil) => [kolom tabel tbl_deposito, jenis nilai] ; jenis: id, teks, uang, tgl, int, persen */
function dep_peta()
{
    return [
        'no_cif'          => ['no_cif',          'id'],
        'nrd'             => ['nrd',             'id'],
        'nama'            => ['nama',            'teks'],
        'tgbuka'          => ['tgbuka',          'tgl'],
        'tgtempo'         => ['tgtempo',         'tgl'],
        'waktu'           => ['waktu',           'int'],
        'pbunga'          => ['pbunga',          'persen'],
        'nominal'         => ['nominal',         'uang'],
        'namapro'         => ['namapro',         'teks'],
        'alamat'          => ['alamat',          'teks'],
        'bunga'           => ['bunga',           'uang'],
        'pajak'           => ['pajak',           'uang'],
        'bbunga'          => ['bbunga',          'uang'],
        'norek'           => ['norek',           'id'],
        'bl1'             => ['bl1',             'uang'],
        'bl2'             => ['bl2',             'uang'],
        'bl3'             => ['bl3',             'uang'],
        'bl4'             => ['bl4',             'uang'],
        'bl5'             => ['bl5',             'uang'],
        'bl6'             => ['bl6',             'uang'],
        'bl7'             => ['bl7',             'uang'],
        'kdpro'           => ['kdpro',           'teks'],
        'produk'          => ['produk',          'teks'],
        'swaktu'          => ['swaktu',          'int'],
        'cara_byrbg'      => ['cara_byrbg',      'teks'],
        'dnolama'         => ['dnolama',         'id'],
        'kantor'          => ['kantor',          'teks'],
        'kdpro2'          => ['kdpro2',          'teks'],
        'saldo_pembukuan' => ['saldo_pembukuan', 'uang'],
        'sawal'           => ['sawal',           'uang'],
        'kota'            => ['kota',            'teks'],
        'tglmulai'        => ['tglmulai',        'tgl'],
        'tgltempo'        => ['tgltempo',        'tgl'],
        'ao'              => ['ao',              'teks'],
        'dino'            => ['dino',            'int'],
    ];
}
function dep_kolom_wajib() { return ['nrd', 'nama', 'nominal']; }

function dep_int($v)
{
    $s = trim((string)$v);
    if ($s === '' || !preg_match('/\d/', $s)) return null;
    return (string)(int)round(tab_angka($s));
}

function dep_persen($v)
{
    $s = trim((string)$v);
    if ($s === '' || !preg_match('/\d/', $s)) return null;
    return number_format(tab_angka($s), 4, '.', '');
}

function dep_nilai($jenis, $v)
{
    switch ($jenis) {
        case 'int':    return dep_int($v);
        case 'persen': return dep_persen($v);
        default:       return tab_nilai($jenis, $v);
    }
}

// =====================================================================================================
// hosting: baca + periksa
// =====================================================================================================
/**
 * Baca file dan periksa semua baris. Mengembalikan: rows (kolom tabel => nilai, siap kirim), baris_file, dobel, gagal (maks 500 untuk ditampilkan),
 * gagal_n, total_saldo (total nominal), kolom_ada, kolom_tidak_ada. Melempar RuntimeException berpesan aman.
 */
function dep_muat($path)
{
    $peta = dep_peta(); $wajib = dep_kolom_wajib();
    $idx = null; $no = 0; $lihat = []; $rows = []; $gagal = []; $gagal_n = 0; $dobel = 0; $baca = 0; $total = 0.0; $adaFile = [];

    foreach (tab_baca_xlsx($path) as $r) {
        $no++;
        if ($idx === null) {
            if ($no > 15) break;                                   // baris judul harus ada di 15 baris pertama
            $kandidat = []; $ada = []; $kandidat_k = [];
            foreach ($r as $i => $teks) {
                $k = strtolower(preg_replace('/[^a-z0-9_]/', '', preg_replace('/\s+/', '_', trim((string)$teks))));
                if ($k !== '' && isset($peta[$k]) && !isset($kandidat_k[$k])) { $kandidat[$i] = $k; $ada[] = $k; $kandidat_k[$k] = true; }
            }
            if (!in_array('nrd', $ada, true)) continue;            // bukan baris judul
            $kurang = array_diff($wajib, $ada);
            if ($kurang) throw new RuntimeException('Kolom wajib tidak ada di file: ' . implode(', ', $kurang) . '.');
            $idx = $kandidat; $adaFile = $ada;
            continue;
        }
        $baris = [];
        foreach ($idx as $i => $k) $baris[$k] = $r[$i] ?? '';
        $rek = tab_id($baris['nrd'] ?? '');
        if ($rek === '') continue;                                 // baris kosong / total
        $baca++;
        if ($baca > DEP_MAKS_BARIS) throw new RuntimeException('Baris terlalu banyak (maksimal ' . number_format(DEP_MAKS_BARIS, 0, ',', '.') . ' baris).');

        $alasan = null;
        $nama = tab_teks($baris['nama'] ?? '');
        $nraw = trim((string)($baris['nominal'] ?? ''));
        if (!preg_match('/^[0-9A-Za-z.\-\/ ]{1,30}$/', $rek))      $alasan = 'No. deposito (nrd) berisi karakter tidak valid';
        elseif ($nama === null)                                     $alasan = 'Nama kosong';
        elseif ($nraw === '' || !preg_match('/\d/', $nraw))         $alasan = 'Nominal kosong atau bukan angka (' . mb_substr($nraw, 0, 20) . ')';
        if ($alasan !== null) {
            $gagal_n++;
            if (count($gagal) < 500) $gagal[] = ['baris' => $no, 'rek' => $rek, 'nama' => (string)$nama, 'alasan' => $alasan];
            continue;
        }
        if (isset($lihat[$rek])) { $dobel++; continue; }           // baris pertama yang dipakai
        $lihat[$rek] = true;
        $out = [];
        foreach ($idx as $i => $k) $out[$peta[$k][0]] = dep_nilai($peta[$k][1], $baris[$k]);
        $rows[] = $out;
        $total += (float)($out['nominal'] ?? 0);
    }
    if ($idx === null) throw new RuntimeException('Baris judul tidak ditemukan (harus ada kolom nrd di 15 baris pertama).');
    if ($baca === 0)   throw new RuntimeException('Tidak ada baris data (kolom nrd kosong semua).');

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
function dep_api($jenis, array $isi)
{
    $path = (string)(api_cfg()['path_deposito'] ?? '');
    if ($path === '') throw new RuntimeException("'path_deposito' belum diisi di config.api.php");
    $r = api_call($jenis, $isi, $path, 120);
    if (($r['status'] ?? '') !== 'success') throw new RuntimeException((string)($r['message'] ?? 'Permintaan ditolak.'));
    return $r;
}

/** Uji hak akun (admin/pimpinan) tanpa mengubah data. */
function dep_cek_hak($uid) { dep_api('cek', ['id_user' => (string)$uid]); }

/** Berapa dari $rows yang SUDAH ada di tbl_deposito (akan diperbarui); sisanya akan ditambahkan. */
function dep_cek_ada(array $rows, $uid)
{
    $ada = 0;
    foreach (array_chunk($rows, 500) as $blk) {
        $nrds = array_map(function ($x) { return (string)$x['nrd']; }, $blk);
        $r = dep_api('cek', ['id_user' => (string)$uid, 'nrds' => $nrds]);
        $ada += (int)($r['ada'] ?? 0);
    }
    return $ada;
}

/** Simpan semua baris (tambah yang baru, perbarui yang ada). Aman diulang. */
function dep_impor(array $rows, $uid)
{
    $baru = 0; $upd = 0; $lewat = 0; $kiriman = 0;
    foreach (array_chunk($rows, DEP_KIRIM) as $blk) {
        $r = dep_api('impor', ['id_user' => (string)$uid, 'rows' => $blk]);
        $baru += (int)($r['inserted'] ?? 0); $upd += (int)($r['updated'] ?? 0); $lewat += (int)($r['skipped'] ?? 0); $kiriman++;
    }
    return ['baru' => $baru, 'diperbarui' => $upd, 'dilewati' => $lewat, 'kiriman' => $kiriman];
}
