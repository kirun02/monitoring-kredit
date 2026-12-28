<?php
declare(strict_types=1);
/**
 * Hak akses menu per pengguna (sisi hosting). Dimuat dari lib.php.
 *
 * Daftar menu yang boleh dibuka dikirim backend saat login dan disimpan di $_SESSION['user']['menu'].
 * Perubahan hak akses berlaku saat pengguna yang bersangkutan masuk ulang.
 * Menu yang tidak ada di daftar tidak tampil di navigasi dan halamannya ditolak (403).
 */

// kunci $active di page_head() -> kode menu di m_menu
const AKTIF_KE_KODE = [
    'dash'              => 'web_dashboard',
    'gerak'             => 'web_pergerakan',
    'prioritas'         => 'web_prioritas',
    'debitur'           => 'web_debitur',
    'kunjungan'         => 'web_kunjungan',
    'lapkun'            => 'web_lap_kunjungan',
    'absensi'           => 'web_absensi',
    'lap_absensi'       => 'web_lap_absensi',
    'belum_bayar'       => 'web_belum_bayar',
    'karyawan'          => 'web_karyawan',
    'pengguna'          => 'web_pengguna',
    'akses'             => 'web_akses',
    'rencana'           => 'web_rencana',
    'laprencana'        => 'web_lap_rencana',
    'progres'           => 'web_progres',
    'artamas'           => 'web_kredit_arthamas',
    'ketepatan'         => 'web_ketepatan',
    'promosi'           => 'web_promosi',
    'lappromosi'        => 'web_lap_promosi',
    'telepon'           => 'web_telepon',
    'laptelepon'        => 'web_lap_telepon',
    'target'            => 'web_target_ao',
    'laptarget'         => 'web_lap_target',
    'upload'            => 'web_upload',
    'upload_nominatif'  => 'web_upload_nominatif',
    'upload_tabungan'   => 'web_upload_tabungan',
    'pickup'            => 'web_pickup',
    'lappickup'         => 'web_lap_pickup',
    'nomtab'            => 'web_nom_tabungan',
    'tabara'            => 'web_tabara',
    'tanaru'            => 'web_tanaru',
    'sijangkung'        => 'web_sijangkung',
    'kegiatanao'        => 'web_lap_kegiatan_ao',
    'undian'            => 'web_undian',
    'surat_peringatan'  => 'web_surat_peringatan',
    'wizard_riplay'     => 'web_wizard_riplay',
    'riwayat_riplay'    => 'web_riwayat_riplay',
    'jatuh_tempo'       => 'web_jatuh_tempo',
    'wizard_analisa'    => 'web_wizard_analisa',
    'surat_lain'        => 'web_surat_lain',
    'setting_analisa'   => 'web_setting_analisa',
    'daftar_analisa'    => 'web_daftar_analisa',
    'upload_deposito'   => 'web_upload_deposito',
    'upload_hapus_buku' => 'web_upload_hapus_buku',
    'hapus_buku'        => 'web_hapus_buku',
    'setting_analisa'   => 'web_setting_analisa',
    'tagihan'           => 'web_tagihan',
    'histori'           => 'web_histori',
    'neraca'            => 'web_neraca',
    'upload_neraca'     => 'web_upload_neraca',
    'neraca_banding'    => 'web_neraca_banding',
    'kpmm'              => 'web_kpmm',
];

function akses_kode_aktif(string $active): string
{
    return AKTIF_KE_KODE[$active] ?? $active;
}

/** Daftar menu di sesi; null bila sesi dibuat sebelum fitur hak akses ada. */
function akses_menu_sesi(): ?array
{
    $m = $_SESSION['user']['menu'] ?? null;
    return is_array($m) ? $m : null;
}

function boleh(string $kode): bool
{
    foreach (akses_menu_sesi() ?? [] as $x) {
        if (($x['kode'] ?? '') === $kode) return true;
    }
    return false;
}

/** Halaman dengan kunci dikenal (atau berawalan web_) wajib punya akses; selain itu dibiarkan. */
function akses_halaman_ok(string $kode, string $active): bool
{
    $dicek = isset(AKTIF_KE_KODE[$active]) || strpos($active, 'web_') === 0;
    return !$dicek || boleh($kode);
}

function akses_pesan(): string
{
    return akses_menu_sesi() === null
        ? 'Hak akses belum dimuat untuk sesi ini. Keluar, lalu masuk kembali.'
        : 'Kamu tidak punya akses ke halaman ini. Hubungi admin bila perlu.';
}

/** Untuk endpoint JSON (api/api_*.php): hentikan dengan 403 bila tidak punya akses menu. */
function akses_atau_403(string $kode): void
{
    if (boleh($kode)) return;
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => akses_pesan()], JSON_UNESCAPED_UNICODE);
    exit;
}

/** URL menu dari database hanya boleh berupa halaman .php relatif. */
function akses_url_aman(string $u): string
{
    return preg_match('~^[A-Za-z0-9_\-/]+\.php(\?[A-Za-z0-9_=&\-]*)?$~', $u) ? $u : '';
}

/** Menu di sesi disusun jadi pohon: [{..menu.., children:[...]}]. */
function akses_pohon(): array
{
    $anak = [];
    $top  = [];
    foreach (akses_menu_sesi() ?? [] as $x) {
        $pid = (int)($x['parent_id'] ?? 0);
        if ($pid > 0) $anak[$pid][] = $x; else $top[] = $x;
    }
    foreach ($top as &$t) {
        $t['children'] = $anak[(int)($t['id'] ?? 0)] ?? [];
    }
    unset($t);
    return $top;
}

/**
 * Isi <nav> dari menu yang boleh dibuka.
 * Menu tanpa anak = tautan biasa. Induk dengan anak = tombol dropdown (aria-expanded) berisi tautan anak;
 * buka/tutupnya diatur assets/menu.js. Induk menyala bila salah satu anaknya halaman aktif.
 */
function menu_nav_html(string $kodeAktif): string
{
    $out = '';
    $no  = 0;
    foreach (akses_pohon() as $t) {
        $label = h((string)($t['label'] ?? ''));

        // anak yang punya url aman saja
        $anak = array_values(array_filter($t['children'], function ($c) {
            return akses_url_aman((string)($c['url'] ?? '')) !== '';
        }));

        if ($anak) {
            $on = $kodeAktif === ($t['kode'] ?? '') || in_array($kodeAktif, array_column($anak, 'kode'), true);
            $id = 'ddm' . (++$no);
            $out .= '<div class="dd">'
                  . '<button type="button" class="dd-t' . ($on ? ' on' : '') . '" aria-expanded="false" aria-controls="' . $id . '">'
                  . $label . '<span class="car" aria-hidden="true"></span></button>'
                  . '<div class="dd-m" id="' . $id . '">';
            foreach ($anak as $c) {
                $aktif = $kodeAktif === ($c['kode'] ?? '');
                $out .= '<a href="' . h(akses_url_aman((string)$c['url'])) . '"'
                      . ($aktif ? ' class="on" aria-current="page"' : '') . '>' . h((string)($c['label'] ?? '')) . '</a>';
            }
            $out .= '</div></div>';
            continue;
        }

        $href = akses_url_aman((string)($t['url'] ?? ''));
        if ($href === '') continue;                      // induk tanpa anak yang boleh dibuka dan tanpa url: tidak ditampilkan
        $on = $kodeAktif === ($t['kode'] ?? '');
        $out .= '<a href="' . h($href) . '" class="' . ($on ? 'on' : '') . '">' . $label . '</a>';
    }
    return $out;
}

/**
 * Isi panel samping (<nav> di dalam <aside id="samping">) dari menu yang boleh dibuka.
 * Induk dengan anak = tombol akordeon (.sg-t) berisi tautan anak (.sl); menu tanpa anak = tautan biasa.
 * Grup yang berisi halaman aktif dibuka dari server. Buka/tutup diatur assets/sidebar.js.
 */
function menu_samping_html(string $kodeAktif): string
{
    $out = '';
    $no  = 0;
    foreach (akses_pohon() as $t) {
        $label = h((string)($t['label'] ?? ''));

        $anak = array_values(array_filter($t['children'], function ($c) {
            return akses_url_aman((string)($c['url'] ?? '')) !== '';
        }));

        if ($anak) {
            $on = $kodeAktif === ($t['kode'] ?? '') || in_array($kodeAktif, array_column($anak, 'kode'), true);
            $id = 'sgm' . (++$no);
            $out .= '<div class="sg' . ($on ? ' buka' : '') . '">'
                  . '<button type="button" class="sg-t' . ($on ? ' on' : '') . '" aria-expanded="' . ($on ? 'true' : 'false') . '" aria-controls="' . $id . '">'
                  . '<span>' . $label . '</span><span class="car" aria-hidden="true"></span></button>'
                  . '<div class="sg-m" id="' . $id . '">';
            foreach ($anak as $c) {
                $aktif = $kodeAktif === ($c['kode'] ?? '');
                $out .= '<a class="sl' . ($aktif ? ' on' : '') . '" href="' . h(akses_url_aman((string)$c['url'])) . '"'
                      . ($aktif ? ' aria-current="page"' : '') . '>' . h((string)($c['label'] ?? '')) . '</a>';
            }
            $out .= '</div></div>';
            continue;
        }

        $href = akses_url_aman((string)($t['url'] ?? ''));
        if ($href === '') continue;
        $on = $kodeAktif === ($t['kode'] ?? '');
        $out .= '<a class="sl' . ($on ? ' on' : '') . '" href="' . h($href) . '"' . ($on ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    }
    return $out;
}

/** Tab antar-menu satu induk (mis. Data Karyawan | Pengguna Aplikasi | Hak Akses); hanya yang boleh dibuka. */
function tabs_html(string $kode): void
{
    foreach (akses_pohon() as $t) {
        $anak = $t['children'];
        if (!in_array($kode, array_column($anak, 'kode'), true)) continue;
        if (count($anak) < 2) return;
        echo '<nav class="tabs" aria-label="' . h((string)($t['label'] ?? '')) . '">';
        foreach ($anak as $c) {
            $href = akses_url_aman((string)($c['url'] ?? ''));
            if ($href === '') continue;
            $on = ($c['kode'] ?? '') === $kode;
            echo '<a href="' . h($href) . '"' . ($on ? ' class="on" aria-current="page"' : '') . '>' . h((string)($c['label'] ?? '')) . '</a>';
        }
        echo '</nav>';
        return;
    }
}