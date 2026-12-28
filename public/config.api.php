<?php
require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../../env');
$dotenv->load();

return [
    'base_url'          => $_ENV['MON_API_URL'],
    'api_key'           => $_ENV['MON_API_KEY'],
    'secret_key'        => $_ENV['MON_API_SECRET'],
    'hmac_key'          => $_ENV['MON_API_HMAC'],
    'private_key'       => $_ENV['MON_PRIVATE_PEM'],
    'enc_key'           => $_ENV['MON_ENC_KEY'],
    'foto_dir'          => $_ENV['MON_ENC_FOTOK'],
    'path_token'        => '/api_monitoring/auth/access-token',  
    'path_data'         => '/api_monitoring/Login',              
    'path_monitoring'   => '/api_monitoring/Monitoring',
    'path_kunjungan'    => '/api_monitoring/kunjungan',
    'path_nasabah'      => '/api_monitoring/data_nasabah',
    'path_absensi'      => '/api_monitoring/absensi',
    'path_karyawan'     => '/api_monitoring/karyawan',
    'path_pengguna'     => '/api_monitoring/pengguna',
    'path_rencana'      => '/api_monitoring/Rencana_kunjungan',
    'path_agunan'       => '/api_monitoring/Agunan',
    'path_telepon'      => '/api_monitoring/telepon',
    'path_promosi'      => '/api_monitoring/promosi',
    'path_target'       => '/api_monitoring/Target_ao',
    'path_tabungan'     => '/api_monitoring/Tabungan_api',
    'path_setoran'      => '/api_monitoring/Setoran_tabungan',
    'path_lokasi'       => '/api_monitoring/Lokasi_ao',
    'path_tracking'     => '/api_monitoring/Tracking',
    'path_undian'       => '/api_monitoring/Undian',
    'path_sp'           => '/api_monitoring/Surat_peringatan',
    'path_riplay'       => '/api_monitoring/Riplay',
    'path_surat_lain'   => '/api_monitoring/Surat_lain',
    'path_analisa'      => '/api_monitoring/Analisa',
    'path_setting'      => '/api_monitoring/Setting',  
    'path_upload'       => '/api_monitoring/Upload_nominatif',
    'path_deposito'     => '/api_monitoring/deposito_api',
    'path_hapus_buku'   => '/api_monitoring/hapus_buku_api',
    'path_histori'      => '/api_monitoring/Histori',
    'path_neraca'       => '/api_monitoring/neraca',
    'timeout'           => 30,
    'timeout_upload'    => 300,   // detik; tahap "selesai" membaca Excel dan bisa lama 
];
