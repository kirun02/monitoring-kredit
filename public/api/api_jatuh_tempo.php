<?php
require __DIR__ . '/jatuh_tempo_ambil.php';
[$d, $galat, $kode] = jt_ambil();
http_response_code($kode);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($galat === null ? $d : ['error' => $galat], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);