<?php
// Daftar debitur hapus buku. Menu: web_hapus_buku. Data diambil dari API backend (Hapus_buku_api, action daftar); tidak menyentuh database.
// Datanya diisi lewat menu Upload hapus buku (upload_hapus_buku.php).
require __DIR__ . '/lib.php';

if (($_GET['data'] ?? '') === '1') {
    require_once __DIR__ . '/api/api_client.php';
    akses_atau_403('web_hapus_buku');

    $keluar = function ($data, $kode = 200) {
        http_response_code($kode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    };

    $u   = function_exists('auth_user') ? (array)(auth_user() ?? []) : [];
    $uid = (int)($u['id'] ?? $u['id_user'] ?? $u['user_id'] ?? 0);      // dari sesi, bukan dari browser
    if ($uid < 1) $keluar(['error' => 'Akun tidak valid. Silakan masuk ulang.'], 403);

    $tahun = (string)($_GET['tahun'] ?? '');
    if (!preg_match('/^\d{4}$/', $tahun)) $tahun = '';

    try {
        $path = (string)(api_cfg()['path_hapus_buku'] ?? '');
        if ($path === '') throw new RuntimeException("'path_hapus_buku' belum diisi di config.api.php");
        $r = api_call('daftar', ['id_user' => (string)$uid, 'tahun' => $tahun], $path, 60);
        if (($r['status'] ?? '') !== 'success') $keluar(['error' => (string)($r['message'] ?? 'Daftar tidak dapat dimuat.')], 502);
        $keluar([
            'rows' => $r['rows'] ?? [], 'total' => $r['total'] ?? ['n' => 0, 'baki' => '0'], 'tahun' => $r['tahun'] ?? [],
            'terpotong' => !empty($r['terpotong']), 'batas' => (int)($r['batas'] ?? 0), 'sel' => ['tahun' => $tahun],
        ]);
    } catch (Throwable $e) {
        error_log('hapus_buku: ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 200));
        $keluar(['error' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat lagi.'], 502);
    }
}

page_head('Hapus buku', 'hapus_buku');
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.11/css/jquery.dataTables.min.css">
<div>
    <h1>Hapus buku</h1>
    <div class="sub">Daftar debitur kredit hapus buku. Pilih tahun hapus buku, atau cari lewat kotak Cari.</div>
</div>

<div id="msg" aria-live="polite"></div>

<div class="card" style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end">
    <label class="f">Tahun hapus buku<select id="fTahun"></select></label>
    <button type="button" class="btn" id="fReset">Reset filter</button>
</div>

<div class="card">
    <div id="ringkas" class="muted" style="margin-bottom:8px">Memuat…</div>
    <div class="scroll">
        <table id="tblHb" style="width:100%">
            <thead>
                <tr>
                    <th>Debitur</th>
                    <th>Alamat</th>
                    <th>Plafon</th>
                    <th>Baki</th>
                    <th>Tgl cair</th>
                    <th>Jatuh tempo</th>
                    <th>Jangka</th>
                    <th>Tgl hapus buku</th>
                </tr>
            </thead>
        </table>
    </div>
    <div class="muted" style="margin-top:8px">Semua angka dalam Rupiah. Kosong (–) berarti kolomnya tidak ada di file yang diupload. Urutan awal: tanggal hapus buku terbaru. Kotak Cari bisa mencari nama, norek, atau alamat.</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.11/js/jquery.dataTables.min.js"></script>
<script src="assets/dt-id.js"></script>
<script>
    $(function() {
        var fTahun = document.getElementById('fTahun'),
            msgBox = document.getElementById('msg'),
            ringkas = document.getElementById('ringkas'),
            nf = new Intl.NumberFormat('id-ID'),
            seq = 0;

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        var KOSONG = '<span class="muted">–</span>';

        function uang(k) {
            return function(d, t, r) {
                var v = r[k];
                if (t === 'sort' || t === 'type') return v == null || v === '' ? -1 : Number(v);
                return v == null || v === '' ? KOSONG : esc(nf.format(Number(v)));
            };
        }

        function tgl(k) {
            return function(d, t, r) {
                var v = r[k];
                if (t === 'sort' || t === 'type') return v || '';
                if (!v) return KOSONG;
                var p = String(v).split('-');
                return p.length === 3 ? esc(p[2] + '-' + p[1] + '-' + p[0]) : esc(v);
            };
        }

        $.fn.dataTable.ext.errMode = 'none';
        var table = $('#tblHb').DataTable({
            data: [],
            order: [[7, 'desc']],
            pageLength: 25,
            lengthMenu: [25, 50, 100, 250],
            language: window.DT_ID,
            columns: [
                {
                    data: 'nama',
                    render: function(d, t, r) {
                        if (t !== 'display') return (r.nama + ' ' + r.norek).trim();            // urut & cari: nama, norek
                        return '<b>' + esc(r.nama) + '</b><br><span class="muted">' + esc(r.norek) + '</span>';
                    }
                },
                { data: 'alamat', render: function(d) { return d ? esc(d) : KOSONG; } },
                { data: 'plafon', render: uang('plafon') },
                { data: 'baki', render: uang('baki') },
                { data: 'tgl_cair', render: tgl('tgl_cair') },
                { data: 'tgl_tempo', render: tgl('tgl_tempo') },
                {
                    data: 'jangka',
                    render: function(d, t) {
                        if (t === 'sort' || t === 'type') return d == null ? -1 : Number(d);
                        return d == null ? KOSONG : esc(d) + ' bln';
                    }
                },
                { data: 'tgl_hapus', render: tgl('tgl_hapus') }
            ]
        });

        function fillTahun(list, val) {
            fTahun.innerHTML = '<option value="">Semua</option>' + list.map(function(t) {
                return '<option value="' + esc(t) + '"' + (String(t) === val ? ' selected' : '') + '>' + esc(t) + '</option>';
            }).join('');
        }

        function query() { return fTahun.value ? 'tahun=' + encodeURIComponent(fTahun.value) : ''; }

        function load(qs, push) {
            var n = ++seq;
            ringkas.textContent = 'Memuat…';
            fetch('hapus_buku.php?data=1&' + qs, { credentials: 'same-origin' })
                .then(function(r) {
                    if (r.status === 401) { location.href = 'login.php'; throw new Error(401); }
                    return r.json().then(function(d) {
                        if (!r.ok || d.error) throw new Error(d.error || r.status);
                        return d;
                    });
                })
                .then(function(d) {
                    if (n !== seq) return;
                    msgBox.innerHTML = '';
                    fillTahun(d.tahun, d.sel.tahun);
                    table.clear().rows.add(d.rows).draw();
                    if (!d.total.n) {
                        ringkas.textContent = d.sel.tahun ? 'Tidak ada data untuk tahun ini.' : 'Belum ada data. Upload dulu lewat menu Upload hapus buku.';
                        return;
                    }
                    ringkas.innerHTML = '<b>' + esc(nf.format(d.total.n)) + ' debitur</b> · Total baki ' + esc(nf.format(Math.round(Number(d.total.baki)))) +
                        (d.terpotong ? ' · <span class="bad">hanya ' + esc(nf.format(d.batas)) + ' baris pertama yang ditampilkan, pilih tahun untuk mempersempit</span>' : '');
                    if (push) history.pushState(null, '', '?' + query());
                })
                .catch(function(e) {
                    if (n !== seq) return;
                    ringkas.textContent = '';
                    msgBox.innerHTML = '<div class="flash err">' + esc(e && e.message && isNaN(e.message) ? e.message : 'Gagal memuat daftar hapus buku.') + '</div>';
                });
        }

        fTahun.addEventListener('change', function() { load(query(), true); });
        document.getElementById('fReset').addEventListener('click', function() { fTahun.value = ''; load('', true); });
        window.addEventListener('popstate', function() { load(location.search.slice(1), false); });
        load(location.search.slice(1), false);
    });
</script>
<?php page_foot();
