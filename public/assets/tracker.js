/*
 * Tracker lokasi AO. Letak: assets/tracker.js (dimuat lib.php hanya untuk akun ber-kode_ao).
 * Mengirim lokasi tiap ~30 menit selama halaman aplikasi terbuka dan layar menyala, hanya pada jam kerja.
 * Konfigurasi dari atribut data-* pada tag <script> (lihat tracker_script_html() di lib.php).
 *
 * Aturan: tidak pernah mengarahkan ke halaman login. Bila sesi habis atau izin lokasi ditolak, tracker berhenti
 * diam-diam dan menampilkan keterangan kecil di pojok kiri bawah.
 */
(function () {
    'use strict';

    var tag = document.currentScript || document.querySelector('script[src*="tracker.js"]');
    if (!tag || !('geolocation' in navigator) || !window.fetch) return;

    var URL_API  = tag.getAttribute('data-url') || 'api/api_tracking.php',
        CSRF     = tag.getAttribute('data-csrf') || '',
        UID      = tag.getAttribute('data-uid') || '0',
        INTERVAL = (parseInt(tag.getAttribute('data-interval'), 10) || 1800) * 1000,
        JAM      = (tag.getAttribute('data-jam') || '7-18').split('-').map(Number),
        HARI     = (tag.getAttribute('data-hari') || '1,2,3,4,5,6').split(',').map(Number),
        KEY      = 'trk_last_' + UID,          // waktu kirim terakhir; dibagi antar tab dan antar halaman
        CEK_MS   = 60 * 1000,                  // cek tiap menit apakah sudah waktunya (tahan terhadap timer yang ditahan peramban)
        ULANG_MS = 5 * 60 * 1000;              // jeda bila kiriman gagal sementara

    var sibuk = false, berhenti = false, badge = null;

    // ---------- keterangan kecil di layar ----------
    function badgeTeks(teks, masalah) {
        if (!badge) {
            badge = document.createElement('div');
            badge.setAttribute('role', 'status');
            badge.style.cssText = 'position:fixed;left:8px;bottom:8px;z-index:40;font:12px/1.2 system-ui,sans-serif;padding:5px 9px;' +
                                  'border-radius:999px;color:#fff;pointer-events:none;opacity:.9';
            document.body.appendChild(badge);
        }
        badge.textContent = teks;
        badge.style.background = masalah ? 'rgba(179,38,30,.92)' : 'rgba(20,40,35,.85)';
    }

    // ---------- waktu ----------
    function baca() { try { return parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) { return 0; } }
    function tulis(v) { try { localStorage.setItem(KEY, String(v)); } catch (e) {} }
    function jamStr(t) { var d = new Date(t); return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
    function jatuhTempo() { return Date.now() - baca() >= INTERVAL - 15000; }

    function dalamJamKerja() {
        var jam = 0, hari = '';
        try {
            new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Jakarta', hour: 'numeric', hour12: false, weekday: 'short' })
                .formatToParts(new Date()).forEach(function (x) {
                    if (x.type === 'hour') jam = parseInt(x.value, 10) % 24;
                    if (x.type === 'weekday') hari = x.value;
                });
        } catch (e) { var d = new Date(); jam = d.getHours(); hari = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][d.getDay()]; }
        var no = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }[hari];
        return HARI.indexOf(no) >= 0 && jam >= JAM[0] && jam < JAM[1];
    }

    // ---------- kirim ----------
    function kirim(pos) {
        var c = pos.coords, fd = new FormData();
        fd.append('_csrf', CSRF);
        fd.append('lat', c.latitude);
        fd.append('lng', c.longitude);
        fd.append('accuracy', Math.round(c.accuracy || 0));
        return fetch(URL_API, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': CSRF }
        }).then(function (r) {
            return r.text().then(function (t) {
                var d = null; try { d = JSON.parse(t); } catch (e) {}
                return { s: r.status, d: d };
            });
        });
    }

    function tunda(sebelumnya) { tulis(Date.now() - INTERVAL + ULANG_MS); }

    function tick() {
        if (berhenti || sibuk || document.hidden) return;
        if (!dalamJamKerja()) { badgeTeks('Lokasi: di luar jam kerja'); return; }
        if (!jatuhTempo()) return;

        sibuk = true;
        var sebelum = baca();
        tulis(Date.now());                                   // tandai dulu supaya tab lain tidak ikut mengirim

        navigator.geolocation.getCurrentPosition(function (pos) {
            kirim(pos).then(function (h) {
                if (h.s === 401 || h.s === 403 || h.s === 419) {      // sesi habis / bukan akun AO / CSRF: berhenti, jangan ke login
                    berhenti = true; tulis(sebelum); badgeTeks('Lokasi: sesi berakhir', true); return;
                }
                if (h.s >= 200 && h.s < 300 && h.d && h.d.ok) { badgeTeks('Lokasi aktif · terkirim ' + jamStr(Date.now())); return; }
                tunda(); badgeTeks('Lokasi: gagal kirim, dicoba lagi', true);
            }).catch(function () {
                tunda(); badgeTeks('Lokasi: gagal kirim, dicoba lagi', true);
            }).then(function () { sibuk = false; });
        }, function (err) {
            sibuk = false;
            if (err && err.code === 1) { berhenti = true; tulis(sebelum); badgeTeks('Lokasi: izin ditolak', true); return; }
            tunda(); badgeTeks('Lokasi: belum bisa didapat', true);
        }, { enableHighAccuracy: true, timeout: 25000, maximumAge: 120000 });
    }

    // ---------- mulai ----------
    badgeTeks(dalamJamKerja() ? 'Lokasi aktif' : 'Lokasi: di luar jam kerja');
    setInterval(tick, CEK_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });   // susul setelah layar menyala lagi
    window.addEventListener('focus', tick);
    window.addEventListener('online', tick);
    tick();
})();
