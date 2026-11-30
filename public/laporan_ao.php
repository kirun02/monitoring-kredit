<?php
// Laporan kegiatan AO harian: kunjungan, promosi/survey, dan setoran tabungan, lengkap dengan rute AO di peta. Menu: web_lap_kegiatan_ao.
// Tidak menyentuh database: data lewat api/api_laporan_ao.php (proxy ke API Tracking, jenis "kegiatan").
// Role ao hanya melihat kegiatannya sendiri; admin/pimpinan memilih AO (diputuskan di API).
require __DIR__ . '/lib.php';
date_default_timezone_set('Asia/Jakarta');

// Titik awal rute (kantor). Isi lat dan lng (angka desimal, mis. -7.9797 dan 112.6304); biarkan null untuk menonaktifkan.
$KANTOR = ['nama' => 'Kantor', 'lat' => -8.02463, 'lng' => 112.61752];
$kantorAda = is_numeric($KANTOR['lat']) && is_numeric($KANTOR['lng']);

page_head('Lap. kegiatan AO', 'kegiatanao');
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
    /* Kelas lokal diberi awalan "ka-" supaya tidak bertabrakan dengan CSS global. */
    #aoWrap[hidden], #kpis[hidden], #isi[hidden], #petunjuk[hidden] { display: none !important; }
    .ka-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
    .ka-aksi { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 16px; }
    .ka-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; }
    .ka-kp { display: flex; flex-direction: column; gap: 4px; }
    .ka-kp .jud { font-weight: 600; color: var(--ink); }
    .ka-kp .v { font-size: 22px; font-weight: 600; }
    .ka-kp .sm { font-size: 13px; color: #5b6b67; }

    .ka-dua { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 16px; align-items: start; }
    #ka-peta { height: 520px; border-radius: 12px; border: 1px solid #D5DEDB; z-index: 0; }
    .ka-legenda { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 8px; font-size: 13px; color: #5b6b67; }
    .ka-daftar { list-style: none; margin: 0; padding: 0; max-height: 560px; overflow: auto; }
    .ka-item { display: flex; gap: 10px; padding: 10px 6px; border-bottom: 1px solid #E3EAE7; cursor: pointer; border-radius: 8px; }
    .ka-item:hover, .ka-item.aktif { background: #F1F6F4; }
    .ka-isi { min-width: 0; flex: 1; }
    .ka-baris { display: flex; justify-content: space-between; gap: 8px; }
    .ka-jam { color: #5b6b67; font-size: 13px; white-space: nowrap; }
    .ka-extra { margin-top: 4px; display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; font-size: 13px; }
    .ka-thumb { width: 52px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid #D5DEDB; display: block; }

    .ka-no, .ka-pin {
        display: inline-grid; place-items: center; width: 26px; height: 26px; flex: none; border-radius: 50%;
        color: #fff; font-size: 12px; font-weight: 700; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.35); box-sizing: border-box;
    }
    .ka-pin.kantor, .ka-dot.kantor { background: #37474F; }
    .ka-no.kunjungan, .ka-pin.kunjungan, .ka-dot.kunjungan { background: #2F6FDB; }
    .ka-no.promosi,   .ka-pin.promosi,   .ka-dot.promosi   { background: #E8590C; }
    .ka-no.tabungan,  .ka-pin.tabungan,  .ka-dot.tabungan  { background: #1F6F5C; }
    .ka-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 4px; vertical-align: middle; }
    .ka-badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .ka-badge.kunjungan { background: #E4EDFC; color: #2F6FDB; }
    .ka-badge.promosi   { background: #FDEBDD; color: #B8470A; }
    .ka-badge.tabungan  { background: #DDF1EA; color: #1F6F5C; }
    .ka-badge.diterima  { background: #FFF4DB; color: #8A5A00; }
    .ka-badge.disetor   { background: #DDF1EA; color: #1F6F5C; }
    .ka-badge.ditolak   { background: #FBE4E2; color: #b3261e; }
    .ka-kosong { padding: 18px 6px; }

    @media (max-width: 900px) { .ka-dua { grid-template-columns: 1fr; } #ka-peta { height: 380px; } .ka-daftar { max-height: none; } }
</style>

<div>
    <h1>Lap. kegiatan AO harian</h1>
    <div class="sub">Kunjungan, promosi/survey, dan setoran tabungan jemput bola satu petugas pada satu hari, lengkap dengan rutenya di peta.</div>
</div>

<div id="msg" aria-live="polite"></div>

<form id="fKa" class="card" autocomplete="off" novalidate>
    <b style="display:block;margin-bottom:12px">Filter laporan</b>
    <div class="ka-grid">
        <label class="f">Tanggal<input type="date" name="tgl" value="<?= h(date('Y-m-d')) ?>"></label>
        <label class="f" id="aoWrap" hidden>Petugas (AO)<select name="ao"><option value="">- Pilih AO -</option></select></label>
    </div>
    <div class="ka-aksi">
        <button type="submit" class="btn primary" id="btnTampil">Tampilkan</button>
        <button type="button" class="btn" id="btnPrev">&lsaquo; Hari sebelumnya</button>
        <button type="button" class="btn" id="btnNext">Hari berikutnya &rsaquo;</button>
    </div>
</form>

<div class="ka-kpis" id="kpis" hidden></div>

<div class="card ka-dua" id="isi" hidden>
    <div>
        <b style="display:block;margin-bottom:8px">Rute <span class="muted" id="ruteNama"></span></b>
        <div id="ka-peta"></div>
        <div class="ka-legenda">
            <span><span class="ka-dot kunjungan"></span>Kunjungan</span>
            <span><span class="ka-dot promosi"></span>Promosi / survey</span>
            <span><span class="ka-dot tabungan"></span>Setoran tabungan</span>
            <?php if ($kantorAda): ?><span><span class="ka-dot kantor"></span><?= h($KANTOR['nama']) ?> (titik awal)</span><?php endif; ?>
            <span>Titik kecil abu-abu = posisi GPS tiap 15 menit</span>
        </div>
        <div class="muted" id="petaCatatan" style="margin-top:6px"></div>
    </div>
    <div>
        <b style="display:block;margin-bottom:8px">Daftar kegiatan</b>
        <ol class="ka-daftar" id="daftar"></ol>
    </div>
</div>

<div class="card muted ka-kosong" id="petunjuk">Memuat…</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
    (function() {
        var g = function(id) { return document.getElementById(id); },
            form = g('fKa'), f = form.elements, nf = new Intl.NumberFormat('id-ID'),
            JENIS = { kunjungan: 'Kunjungan', promosi: 'Promosi / survey', tabungan: 'Setoran tabungan' },
            LABEL_ST = { diterima: 'Belum disetor', disetor: 'Disetor', ditolak: 'Ditolak' },
            KANTOR = <?= $kantorAda ? json_encode(['nama' => (string)$KANTOR['nama'], 'lat' => (float)$KANTOR['lat'], 'lng' => (float)$KANTOR['lng']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) : 'null' ?>,
            peta = null, lapis = null, pin = {}, seq = 0;

        // ---------- util ----------
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function msg(ok, t) { g('msg').innerHTML = t ? '<div class="flash ' + (ok ? 'ok' : 'err') + '">' + esc(t) + '</div>' : ''; if (t) g('msg').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function rp(n) { return 'Rp ' + nf.format(Math.round(Number(n) || 0)); }
        function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
        function jam(s) { return String(s || '').slice(11, 16); }
        function jfetch(url) {
            return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function(r) {
                if (r.status === 401) { location.href = 'login.php'; throw new Error('401'); }
                return r.text().then(function(t) {
                    var d = null; try { d = JSON.parse(t); } catch (e) {}
                    if (!d) throw new Error('Respons server tidak terbaca (kode ' + r.status + '). Muat ulang halaman lalu coba lagi.');
                    if (!r.ok || d.error) throw new Error(d.error || 'Gagal (kode ' + r.status + ').');
                    return d;
                });
            });
        }
        // jarak garis lurus antar dua titik (km)
        function km(a, b) {
            var rad = Math.PI / 180, dl = (b.lat - a.lat) * rad, dg = (b.lng - a.lng) * rad,
                x = Math.sin(dl / 2) * Math.sin(dl / 2) + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(dg / 2) * Math.sin(dg / 2);
            return 2 * 6371 * Math.asin(Math.sqrt(x));
        }

        // ---------- peta ----------
        function mulaiPeta() {
            peta = L.map('ka-peta').setView([-7.98, 112.63], 12);
            // referrerPolicy 'origin': server tile OSM menolak (403 "Access blocked") permintaan tanpa Referer, dan situs ini
            // kemungkinan mengirim "Referrer-Policy: no-referrer"; atribut ini hanya berlaku untuk gambar tile peta.
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, referrerPolicy: 'origin', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(peta);
            lapis = L.layerGroup().addTo(peta);
        }

        function sorot(i, geser) {
            var els = g('daftar').children;
            for (var n = 0; n < els.length; n++) els[n].classList.toggle('aktif', Number(els[n].getAttribute('data-i')) === i);
            var el = g('daftar').querySelector('[data-i="' + i + '"]');
            if (el && geser) el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        // ---------- tampilan ----------
        function kartu(judul, nilai, kecil) {
            return '<div class="card ka-kp"><div class="jud">' + esc(judul) + '</div><span class="v">' + nilai + '</span><span class="sm">' + kecil + '</span></div>';
        }

        function itemHtml(k, i) {
            var judul = k.judul || '(tanpa nama)', sub = k.detail, extra = '';
            if (k.jenis === 'promosi') { judul = k.judul || 'Kegiatan'; extra = '<span>' + nf.format(k.jumlah || 0) + ' prospek</span>'; }
            if (k.jenis === 'tabungan') {
                sub = k.detail ? 'Rek ' + k.detail : '';
                extra = '<b>' + rp(k.jumlah) + '</b><span class="ka-badge ' + (LABEL_ST[k.status] ? esc(k.status) : 'diterima') + '">' + esc(LABEL_ST[k.status] || k.status) + '</span>';
            }
            var foto = k.foto ? '<a href="' + esc(k.foto) + '" target="_blank" rel="noopener"><img class="ka-thumb" src="' + esc(k.foto) + '" alt="Foto" loading="lazy"></a>' : '',
                lok = (k.lat != null && k.lng != null) ? '<a href="https://www.google.com/maps?q=' + encodeURIComponent(k.lat + ',' + k.lng) + '" target="_blank" rel="noopener">Peta</a>' : '<span class="muted">tanpa lokasi</span>';
            return '<li class="ka-item" data-i="' + i + '"><span class="ka-no ' + esc(k.jenis) + '">' + (i + 1) + '</span><div class="ka-isi">' +
                '<div class="ka-baris"><b>' + esc(judul) + '</b><span class="ka-jam">' + esc(jam(k.jam)) + '</span></div>' +
                '<div><span class="ka-badge ' + esc(k.jenis) + '">' + esc(JENIS[k.jenis] || k.jenis) + '</span></div>' +
                (sub ? '<div class="muted">' + esc(sub) + '</div>' : '') +
                (k.ket ? '<div class="muted">' + esc(k.ket) + '</div>' : '') +
                '<div class="ka-extra">' + extra + lok + foto + '</div></div></li>';
        }

        function render(d) {
            var keg = d.kegiatan || [], rute = d.rute || [], titik = [], semuaWaktu = [];

            // ringkasan
            var n = { kunjungan: 0, promosi: 0, tabungan: 0 }, prospek = 0, setor = 0, nSetor = 0;
            keg.forEach(function(k) {
                n[k.jenis]++;
                if (k.jenis === 'promosi') prospek += Number(k.jumlah) || 0;
                if (k.jenis === 'tabungan' && k.status !== 'ditolak') { setor += Number(k.jumlah) || 0; nSetor++; }
                semuaWaktu.push(k.jam);
            });
            rute.forEach(function(r) { semuaWaktu.push(r.waktu); });
            semuaWaktu.sort();

            // titik gabungan (posisi GPS + lokasi kegiatan) urut waktu = jalur perjalanan
            rute.forEach(function(r) { titik.push({ t: r.waktu, lat: r.lat, lng: r.lng }); });
            keg.forEach(function(k, i) { if (k.lat != null && k.lng != null) titik.push({ t: k.jam, lat: k.lat, lng: k.lng, i: i }); });
            if (KANTOR && titik.length) titik.push({ t: '', lat: KANTOR.lat, lng: KANTOR.lng, kantor: true });   // rute dimulai dari kantor (waktu kosong = paling awal)
            titik.sort(function(a, b) { return a.t < b.t ? -1 : (a.t > b.t ? 1 : 0); });
            var jarak = 0;
            for (var m = 1; m < titik.length; m++) jarak += km(titik[m - 1], titik[m]);

            g('kpis').hidden = false;
            g('kpis').innerHTML =
                kartu('Total kegiatan', nf.format(keg.length), 'kunjungan, promosi/survey, setoran') +
                kartu('Kunjungan', nf.format(n.kunjungan), 'nasabah dikunjungi') +
                kartu('Promosi / survey', nf.format(n.promosi), nf.format(prospek) + ' prospek') +
                kartu('Setoran tabungan', rp(setor), nf.format(nSetor) + ' transaksi (tanpa ditolak)') +
                kartu('Perkiraan jarak', (titik.length > 1 ? jarak.toFixed(1).replace('.', ',') : '0') + ' km', 'garis lurus antar titik' + (KANTOR ? ', dari ' + esc(KANTOR.nama.toLowerCase()) : '')) +
                kartu('Aktif', semuaWaktu.length ? jam(semuaWaktu[0]) + ' – ' + jam(semuaWaktu[semuaWaktu.length - 1]) : '–', nf.format(rute.length) + ' titik GPS');

            // daftar
            g('isi').hidden = false; g('petunjuk').hidden = true;
            g('ruteNama').textContent = d.ao ? '· ' + d.ao.nama : '';
            g('daftar').innerHTML = keg.length ? keg.map(itemHtml).join('') : '<li class="muted ka-kosong">Tidak ada kegiatan tercatat pada tanggal ini.</li>';

            // peta
            if (!peta) mulaiPeta();
            setTimeout(function() { peta.invalidateSize(); }, 0);
            lapis.clearLayers(); pin = {};
            if (titik.length) {
                L.polyline(titik.map(function(p) { return [p.lat, p.lng]; }), { color: '#1F6F5C', weight: 3, opacity: .7 }).addTo(lapis);
                rute.forEach(function(r) {
                    L.circleMarker([r.lat, r.lng], { radius: 3, color: '#7a8a86', weight: 1, fillColor: '#9aa8a4', fillOpacity: .9 })
                        .bindTooltip(esc(jam(r.waktu)) + ' · posisi GPS').addTo(lapis);
                });
                keg.forEach(function(k, i) {
                    if (k.lat == null || k.lng == null) return;
                    var ic = L.divIcon({ className: '', html: '<span class="ka-pin ' + esc(k.jenis) + '">' + (i + 1) + '</span>', iconSize: [26, 26], iconAnchor: [13, 13] });
                    pin[i] = L.marker([k.lat, k.lng], { icon: ic, zIndexOffset: 500 })
                        .bindPopup('<b>' + esc(k.judul || JENIS[k.jenis]) + '</b><br>' + esc(JENIS[k.jenis]) + ' · ' + esc(jam(k.jam)))
                        .on('click', function() { sorot(i, true); }).addTo(lapis);
                });
                if (KANTOR) {
                    var ik = L.divIcon({ className: '', html: '<span class="ka-pin kantor">K</span>', iconSize: [26, 26], iconAnchor: [13, 13] });
                    L.marker([KANTOR.lat, KANTOR.lng], { icon: ik, zIndexOffset: 400 }).bindPopup('<b>' + esc(KANTOR.nama) + '</b><br>Titik awal rute').addTo(lapis);
                }
                peta.fitBounds(L.latLngBounds(titik.map(function(p) { return [p.lat, p.lng]; })), { padding: [30, 30], maxZoom: 16 });
            }
            var tanpa = keg.filter(function(k) { return k.lat == null; }).length;
            g('petaCatatan').textContent = !titik.length ? 'Belum ada titik lokasi pada tanggal ini.' :
                (tanpa ? tanpa + ' kegiatan tidak punya koordinat sehingga tidak tampil di peta.' : '');
        }

        function kosongkan(teks) {
            g('kpis').hidden = true; g('isi').hidden = true;
            g('petunjuk').hidden = false; g('petunjuk').textContent = teks;
        }

        function isiAo(list) {
            var pilih = f.ao, cur = pilih.value;
            g('aoWrap').hidden = !list.length;
            if (!list.length) { pilih.value = ''; return; }
            pilih.innerHTML = '<option value="">- Pilih AO -</option>' + list.map(function(a) { return '<option value="' + esc(a.id) + '">' + esc(a.nama) + '</option>'; }).join('');
            pilih.value = cur; if (pilih.selectedIndex < 0) pilih.selectedIndex = 0;
        }

        // ---------- muat data ----------
        function muat() {
            var ini = ++seq, q = new URLSearchParams({ tgl: f.tgl.value, ao: f.ao.value });
            msg(true, '');
            g('btnTampil').disabled = true; g('btnTampil').textContent = 'Memuat…';
            jfetch('api/api_laporan_ao.php?' + q.toString()).then(function(d) {
                if (ini !== seq) return;
                isiAo(d.daftar_ao || []);
                if (!d.ao) { kosongkan('Pilih petugas (AO) untuk melihat kegiatan dan rutenya.'); return; }
                render(d);
            }).catch(function(e) {
                if (ini !== seq) return;
                kosongkan('Laporan tidak tampil.');
                if (e.message !== '401') msg(false, e.message);
            }).then(function() {
                if (ini !== seq) return;
                g('btnTampil').disabled = false; g('btnTampil').textContent = 'Tampilkan';
            });
        }

        function geser(hari) {
            if (!f.tgl.value) return;
            var d = new Date(f.tgl.value + 'T00:00:00');
            d.setDate(d.getDate() + hari);
            f.tgl.value = ymd(d);
            muat();
        }

        g('daftar').addEventListener('click', function(e) {
            var li = e.target.closest ? e.target.closest('.ka-item') : null;
            if (!li || e.target.closest('a')) return;
            var i = Number(li.getAttribute('data-i'));
            sorot(i, false);
            if (pin[i]) { peta.setView(pin[i].getLatLng(), Math.max(peta.getZoom(), 16)); pin[i].openPopup(); }
        });
        form.addEventListener('submit', function(e) { e.preventDefault(); if (!f.tgl.value) { msg(false, 'Isi tanggal.'); return; } muat(); });
        f.tgl.addEventListener('change', function() { if (f.tgl.value) muat(); });
        f.ao.addEventListener('change', muat);
        g('btnPrev').addEventListener('click', function() { geser(-1); });
        g('btnNext').addEventListener('click', function() { geser(1); });
        muat();
    })();
</script>
<?php page_foot();