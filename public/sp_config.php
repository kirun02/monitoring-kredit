<?php
/**
 * Pengaturan surat peringatan (sisi frontend). Ubah di sini, tidak perlu menyentuh backend.
 * - bank, kota        : isian bawaan di form (tetap bisa diubah per surat; nilainya tersimpan di riwayat_sp.snapshot)
 * - batas_hari        : jarak hari bawaan dari tanggal surat ke batas waktu, per SP (bisa diubah di form)
 * - pejabat           : daftar penandatangan yang bisa dipilih saat terbit
 * - path_sp           : path API backend (dipakai bila api_cfg() belum punya kunci 'path_sp')
 */
return [
    'bank'       => 'PT BPR DELTA ARTHA KENCANA',
    'kota'       => 'Malang',
    'batas_hari_pemberitahuan' => 7,
    'tempat' => 'PT BPR Delta Artha Kencana, Jl. Raya Kebonagung No. 23, Pakisaji, Kabupaten Malang',
    'kontak' => 'Telp. (0341) 831831',
    'batas_hari' => [1 => 5, 2 => 7, 3 => 7],
    'pejabat'    => [
        ['nama' => 'Drs. Ec. Teguh',    'jabatan' => 'Direktur Utama'],
        ['nama' => 'Erlyana H, A.Md',   'jabatan' => 'Direktur'],
    ],
    'path_sp'    => '/api_monitoring/Surat_peringatan',
];
