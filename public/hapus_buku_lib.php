<?php
/**
 * Pembaca Excel hapus buku + pengirim ke API Hapus_buku_api.php (HOSTING, letak: root, sejajar tabungan_lib.php).
 * Dipakai api/api_hapus_buku_upload.php. Isi file TIDAK disimpan di hosting dan TIDAK dicatat di log.
 *
 * Pembaca .xlsx dan normalisasi nilai (tab_baca_xlsx, tab_id, tab_teks, tab_uang, tab_tanggal, tab_nilai) dipakai ulang dari tabungan_lib.php.
 *
 * Kolom Excel (baris judul di 15 baris pertama, urutan bebas, huruf besar/kecil bebas, kolom lain diabaikan):
 *   wajib   : jnrk  jnama  jbaki
 *   opsional: jalamat jplaf_awl jtgreal jtgjat jw tglmulai
 * config.api.php: 'path_hapus_buku' => '/api_monitoring/Hapus_buku_api'
 */
require_once __DIR__ . '/tabungan_lib.php';

/** header Excel (huruf kecil) => [kolom tabel hapus_buku, jenis nilai] */
function hb_peta()
{
    return [
        'jnrk'      => ['norek',     'id'],      // no. rekening (kunci)
        'jnama'     => ['nama',      'teks'],
        'jbaki'     => ['baki',      'uang'],
        'jalamat'   => ['alamat',    'teks'],
        'jplaf_awl' => ['plafon',    'uang'],
        'jtgreal'   => ['tgl_cair',  'tgl'],     // tanggal pencairan
        'jtgjat'    => ['tgl_tempo', 'tgl'],     // tanggal jatuh tempo
        'jw'        => ['jangka',    'teks'],    // jangka (bulan)
        'tglmulai'  => ['tgl_hapus', 'tgl'],     // tanggal hapus buku
    ];
}
function hb_kolom_wajib() { return ['jnrk', 'jnama', 'jbaki']; }

// =====================================================================================================
// hosting: baca + periksa
// =====================================================================================================
/**
 * Baca file dan periksa semua baris. Bentuk hasilnya sama dengan tab_muat():
 * rows (kolom tabel => nilai, siap kirim), baris_file, dobel, gagal (maks 500 untuk ditampilkan), gagal_n,
 * total_saldo (jumlah baki), kolom_ada, kolom_tidak_ada. Melempar RuntimeException berpesan aman.
 *
 * Baris keterangan (kolom rekening berisi nama kolom seperti "jnrk", "jnama") dilewati tanpa dihitung.
 */
function hb_muat($path)
{
    $peta = hb_peta(); $wajib = hb_kolom_wajib();
    $idx = null; $no = 0; $lihat = []; $rows = []; $gagal = []; $gagal_n = 0; $dobel = 0; $baca = 0; $total = 0.0; $adaFile = [];
    $tglKolom = ['jtgreal' => 'Tanggal pencairan', 'jtgjat' => 'Tanggal jatuh tempo', 'tglmulai' => 'Tanggal hapus buku'];

    foreach (tab_baca_xlsx($path) as $r) {
        $no++;
        if ($idx === null) {
            if ($no > 15) break;                                   // baris judul harus ada di 15 baris pertama
            $kandidat = []; $ada = [];
            foreach ($r as $i => $teks) {
                $k = strtolower(preg_replace('/[^a-z0-9_]/', '', preg_replace('/\s+/', '_', trim((string)$teks))));
                if ($k !== '' && isset($peta[$k])) { $kandidat[$i] = $k; $ada[] = $k; }
            }
            if (!in_array('jnrk', $ada, true)) continue;           // bukan baris judul
            $kurang = array_diff($wajib, $ada);
            if ($kurang) throw new RuntimeException('Kolom wajib tidak ada di file: ' . implode(', ', $kurang) . '.');
            $idx = $kandidat; $adaFile = $ada;
            continue;
        }
        $baris = [];
        foreach ($idx as $i => $k) $baris[$k] = $r[$i] ?? '';
        $rek = tab_id($baris['jnrk'] ?? '');
        if ($rek === '') continue;                                 // baris kosong / total
        if (isset($peta[strtolower($rek)])) continue;              // baris keterangan (legenda kolom), bukan data
        $baca++;
        if ($baca > TAB_MAKS_BARIS) throw new RuntimeException('Baris terlalu banyak (maksimal ' . number_format(TAB_MAKS_BARIS, 0, ',', '.') . ' baris).');

        $alasan = null;
        $nama = tab_teks($baris['jnama'] ?? '');
        $sraw = trim((string)($baris['jbaki'] ?? ''));
        if (!preg_match('/^\d{1,15}$/', $rek))                      $alasan = 'No. rekening harus berupa angka, maksimal 15 digit';
        elseif ($nama === null)                                      $alasan = 'Nama kosong';
        elseif ($sraw === '' || !preg_match('/\d/', $sraw))          $alasan = 'Baki kosong atau bukan angka (' . mb_substr($sraw, 0, 20) . ')';
        if ($alasan === null) {
            foreach ($tglKolom as $k => $label) {                    // tanggal yang diisi tapi tidak terbaca = baris gagal (bukan diam-diam kosong)
                if (!in_array($k, $adaFile, true)) continue;
                $mentah = trim((string)($baris[$k] ?? ''));
                if ($mentah !== '' && tab_tanggal($mentah) === null) { $alasan = $label . ' tidak terbaca (' . mb_substr($mentah, 0, 20) . ')'; break; }
            }
        }
        if ($alasan !== null) {
            $gagal_n++;
            if (count($gagal) < 500) $gagal[] = ['baris' => $no, 'rek' => $rek, 'nama' => (string)$nama, 'alasan' => $alasan];
            continue;
        }
        if (isset($lihat[$rek])) { $dobel++; continue; }           // baris pertama yang dipakai
        $lihat[$rek] = true;
        $out = [];
        foreach ($idx as $i => $k) $out[$peta[$k][0]] = tab_nilai($peta[$k][1], $baris[$k]);
        $rows[] = $out;
        $total += (float)($out['baki'] ?? 0);
    }
    if ($idx === null) throw new RuntimeException('Baris judul tidak ditemukan (harus ada kolom jnrk di 15 baris pertama).');
    if ($baca === 0)   throw new RuntimeException('Tidak ada baris data (kolom jnrk kosong semua).');

    $opsional = array_diff(array_keys($peta), $wajib);
    return [
        'rows' => $rows, 'baris_file' => $baca, 'dobel' => $dobel, 'gagal' => $gagal, 'gagal_n' => $gagal_n, 'total_saldo' => round($total, 2),
        'kolom_ada'       => array_values(array_intersect($opsional, $adaFile)),
        'kolom_tidak_ada' => array_values(array_diff($opsional, $adaFile)),
    ];
}

// =====================================================================================================
// hosting: bicara dengan API (jenis: cek, impor; pola sama dengan Tabungan_api)
// =====================================================================================================
function hb_api($jenis, array $isi)
{
    $path = (string)(api_cfg()['path_hapus_buku'] ?? '');
    if ($path === '') throw new RuntimeException("'path_hapus_buku' belum diisi di config.api.php");
    $r = api_call($jenis, $isi, $path, 120);
    if (($r['status'] ?? '') !== 'success') throw new RuntimeException((string)($r['message'] ?? 'Permintaan ditolak.'));
    return $r;
}

/** Uji hak akun (admin/pimpinan) tanpa mengubah data. */
function hb_cek_hak($uid) { hb_api('cek', ['id_user' => (string)$uid]); }

/** Berapa dari $rows yang SUDAH ada di hapus_buku (akan diperbarui); sisanya akan ditambahkan. */
function hb_cek_ada(array $rows, $uid)
{
    $ada = 0;
    foreach (array_chunk($rows, 500) as $blk) {
        $reks = array_map(function ($x) { return (string)$x['norek']; }, $blk);
        $r = hb_api('cek', ['id_user' => (string)$uid, 'reks' => $reks]);
        $ada += (int)($r['ada'] ?? 0);
    }
    return $ada;
}

/** Simpan semua baris (tambah yang baru, perbarui yang ada). Aman diulang. */
function hb_impor(array $rows, $uid)
{
    $baru = 0; $upd = 0; $lewat = 0; $kiriman = 0;
    foreach (array_chunk($rows, TAB_KIRIM) as $blk) {
        $r = hb_api('impor', ['id_user' => (string)$uid, 'rows' => $blk]);
        $baru += (int)($r['inserted'] ?? 0); $upd += (int)($r['updated'] ?? 0); $lewat += (int)($r['skipped'] ?? 0); $kiriman++;
    }
    return ['baru' => $baru, 'diperbarui' => $upd, 'dilewati' => $lewat, 'kiriman' => $kiriman];
}
