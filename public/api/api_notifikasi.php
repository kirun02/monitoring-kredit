<?php
declare(strict_types=1);
// Notifikasi lonceng: rencana kunjungan yang tanggalnya SETELAH hari ini.
// Untuk AO: hanya rencana milik kode_ao pengguna yang login. Tidak menyentuh database: data diambil dari API backend.
require __DIR__ . '/../lib.php';
$kodeAo = trim((string)($_SESSION['user']['kode_ao'] ?? ''));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$hariIni = date('Y-m-d');
$rows = [];

// ---------------------------------------------------------------------------------------------
// TODO (sambungkan ke API rencana yang sudah dipakai rencana.php):
//   ambil rencana kunjungan milik AO $kodeAo (jangan tampilkan milik AO lain), lalu isi $rows hanya dengan yang tanggalnya > $hariIni,
//   urut tanggal naik, maksimal 30 baris, dengan bentuk tiap baris:
//     ['id' => 123, 'tanggal' => '2026-12-01', 'nasabah' => 'Nama debitur', 'keterangan' => 'catatan singkat']
// ---------------------------------------------------------------------------------------------

// Contoh data untuk mencoba tampilan lonceng: buka api/api_notifikasi.php?demo=1
if ($kodeAo === '') {
    $rows = [];                                   // bukan akun AO: tidak ada rencana untuk ditampilkan
} elseif (($_GET['demo'] ?? '') === '1') {
    $rows = [
        ['id' => 'd1', 'tanggal' => date('Y-m-d', strtotime('+1 day')),  'nasabah' => 'Contoh Debitur A', 'keterangan' => 'Penagihan angsuran'],
        ['id' => 'd2', 'tanggal' => date('Y-m-d', strtotime('+3 days')), 'nasabah' => 'Contoh Debitur B', 'keterangan' => 'Survei lokasi'],
    ];
}

$rows = array_values(array_filter($rows, function ($r) use ($hariIni) {
    return isset($r['tanggal']) && (string)$r['tanggal'] > $hariIni;
}));
usort($rows, function ($a, $b) { return strcmp((string)$a['tanggal'], (string)$b['tanggal']); });

echo json_encode(['hari_ini' => $hariIni, 'rows' => array_slice($rows, 0, 30)], JSON_UNESCAPED_UNICODE);
