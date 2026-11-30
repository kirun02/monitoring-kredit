<?php
declare(strict_types=1);
// Notifikasi lonceng: rencana kunjungan mendatang, hari ini, dan terlambat sampai 7 hari (tenggang), selama belum dikunjungi.
// Rencana mendatang milik pengguna yang login (id_user dari sesi). Tidak menyentuh database: data diambil dari API backend (jenis_req 'notifikasi').
require __DIR__ . '/../lib.php';
$idUser = (int)($_SESSION['user']['id'] ?? 0);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$hariIni = date('Y-m-d');
$rows = [];

// ---------------------------------------------------------------------------------------------
// TODO (tinggal satu langkah): panggil backend dengan cara yang SAMA seperti api/api_rencana.php:
//   jenis_req = 'notifikasi', id_user = $idUser  ->  balasan: ['status'=>'success','hari_ini'=>..., 'rows'=>[{id,tanggal,nasabah,keterangan}]]
//   lalu isi $rows = $balasan['rows'];  Penyaringan (status 'belum', tenggang 7 hari, sudah dikunjungi) sudah dilakukan di backend.
// ---------------------------------------------------------------------------------------------

// Contoh data untuk mencoba tampilan lonceng: buka api/api_notifikasi.php?demo=1
if ($idUser <= 0) {
    $rows = [];                                   // sesi tanpa id pengguna: tidak ada yang ditampilkan
} elseif (($_GET['demo'] ?? '') === '1') {
    $rows = [
        ['id' => 'd1', 'tanggal' => date('Y-m-d', strtotime('+1 day')),  'nasabah' => 'Contoh Debitur A', 'keterangan' => 'Penagihan angsuran'],
        ['id' => 'd2', 'tanggal' => date('Y-m-d', strtotime('+3 days')), 'nasabah' => 'Contoh Debitur B', 'keterangan' => 'Survei lokasi'],
        ['id' => 'd3', 'tanggal' => date('Y-m-d', strtotime('-2 days')), 'nasabah' => 'Contoh Debitur C', 'keterangan' => 'Terlambat 2 hari'],
    ];
}

$batas = date('Y-m-d', strtotime($hariIni . ' -7 days'));
$rows = array_values(array_filter($rows, function ($r) use ($batas) {
    return isset($r['tanggal']) && (string)$r['tanggal'] >= $batas;
}));
usort($rows, function ($a, $b) { return strcmp((string)$a['tanggal'], (string)$b['tanggal']); });

echo json_encode(['hari_ini' => $hariIni, 'rows' => array_slice($rows, 0, 30)], JSON_UNESCAPED_UNICODE);