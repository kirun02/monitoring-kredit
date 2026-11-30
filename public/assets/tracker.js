/*
 * Tracker lokasi AO. Letak: assets/tracker.js (dimuat lib.php hanya untuk akun ber-kode_ao).
 * - Mengirim lokasi tiap ~30 menit selama halaman aplikasi terbuka, hanya pada jam kerja.
 * - Mode WAJIB (data-wajib="1"): pada jam kerja layar ditutup "Lokasi Harus Aktif" sampai izin diberikan dan GPS menyala.
 * - Mode HANYA MOBILE (data-mobile="1"): PC/laptop tidak dilacak dan tidak diblokir.
 * Konfigurasi dari atribut data-* pada tag <script> (lihat tracker_script_html() di lib.php).
 * Tidak pernah mengarahkan ke login: bila sesi habis, tracker berhenti dan layar tidak diblokir.
 */
(function () {
    'use strict';

    var tag = document.currentScript || document.querySelector('script[src*="tracker.js"]');
    if (!tag || !window.fetch) return;

    function attr(n, d) { var v = tag.getAttribute('data-' + n); return (v === null || v === '') ? d : v; }

    var URL_API      = attr('url', 'api/api_tracking.php'),
        CSRF         = attr('csrf', ''),
        UID          = attr('uid', '0'),
        INTERVAL     = (parseInt(attr('interval', '1800'), 10) || 1800) * 1000,
        JAM          = attr('jam', '6-20').split('-').map(Number),
        HARI         = attr('hari', '1,2,3,4,5,6').split(',').map(Number),
        WAJIB        = attr('wajib', '1') === '1',
        HANYA_MOBILE = attr('mobile', '1') === '1',
        LOGOUT       = attr('logout', ''),
        KEY          = 'trk_last_' + UID,       // waktu kirim terakhir; dibagi antar tab dan antar halaman
        CEK_MS       = 60 * 1000,               // cek tiap menit apakah sudah waktunya (tahan terhadap timer yang ditahan peramban)
        ULANG_MS     = 5 * 60 * 1000,           // jeda bila kiriman gagal sementara
        AKURASI_BURUK = 250,                    // meter; di atas ini dicoba ulang 2x, lalu dikirim apa adanya
        OPSI         = { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 };

    var sibuk = false, berhenti = false, badge = null, blok = null, bodyOverflow = '', statusIzin = null;

    var LANGKAH =
        '<b>Cara mengaktifkan:</b><br>' +
        '1. Nyalakan <b>Lokasi/GPS</b> di pengaturan cepat ponsel<br>' +
        '2. Ketuk ikon 🔒 di address bar, pilih <b>Izin → Lokasi → Izinkan</b><br>' +
        '3. iPhone: Pengaturan → Privasi → Layanan Lokasi → aktif, lalu Safari → Lokasi → Izinkan<br>' +
        '4. Ketuk <b>Coba Lagi</b>';

    // ---------- perangkat ----------
    function isMobile() {
        if (navigator.userAgentData && navigator.userAgentData.mobile !== undefined) return navigator.userAgentData.mobile;
        var ua = (navigator.userAgent || navigator.vendor || '').toLowerCase();
        if (ua.indexOf('windows nt') >= 0 || (ua.indexOf('macintosh') >= 0 && !('ontouchstart' in window)) ||
            ua.indexOf('linux x86_64') >= 0 || ua.indexOf('linux i686') >= 0) return false;
        return /android|iphone|ipad|ipod|blackberry|iemobile|opera mini/i.test(ua);
    }

    // ---------- waktu ----------
    function baca() { try { return parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) { return 0; } }
    function tulis(v) { try { localStorage.setItem(KEY, String(v)); } catch (e) {} }
    function jamStr(t) { var d = new Date(t); return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
    function jatuhTempo() { return Date.now() - baca() >= INTERVAL - 15000; }
    function tunda() { tulis(Date.now() - INTERVAL + ULANG_MS); }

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

    // ---------- keterangan kecil (selalu tampil agar AO tahu pelacakan sedang jalan) ----------
    function badgeTeks(teks, masalah) {
        if (!badge) {
            badge = document.createElement('div');
            badge.setAttribute('role', 'status');
            badge.style.cssText = 'position:fixed;left:8px;bottom:8px;z-index:9990;font:12px/1.2 system-ui,sans-serif;padding:5px 9px;' +
                                  'border-radius:999px;color:#fff;pointer-events:none;opacity:.9';
            document.body.appendChild(badge);
        }
        badge.textContent = teks;
        badge.style.background = masalah ? 'rgba(179,38,30,.92)' : 'rgba(20,40,35,.85)';
    }

    // ---------- layar blokir (mode WAJIB) ----------
    function pasangCss() {
        if (document.getElementById('trk-css')) return;
        var s = document.createElement('style');
        s.id = 'trk-css';
        s.textContent =
            '#trk-ov{position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;' +
            '-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px);font-family:system-ui,sans-serif}' +
            '#trk-box{background:#fff;border-radius:20px;padding:30px 26px;max-width:360px;width:90%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:92vh;overflow:auto}' +
            '#trk-box .trk-ic{width:72px;height:72px;border-radius:50%;background:#fde8e8;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;font-size:36px}' +
            '#trk-box h2{font-size:18px;font-weight:700;color:#1a1a1a;margin:0 0 8px}' +
            '#trk-box .trk-pesan{font-size:13px;color:#666;line-height:1.6;margin:0 0 16px}' +
            '#trk-box .trk-langkah{background:#f8f9fa;border-radius:10px;padding:12px 14px;text-align:left;margin-bottom:16px;font-size:12px;color:#555;line-height:1.8}' +
            '#trk-box button{width:100%;padding:13px;border-radius:10px;border:0;font-size:15px;font-weight:700;cursor:pointer}' +
            '#trk-coba{background:#1976D2;color:#fff}#trk-coba:disabled{background:#aaa;cursor:not-allowed}' +
            '#trk-keluar{background:transparent;color:#666;margin-top:6px;font-size:13px!important;font-weight:600!important}';
        document.head.appendChild(s);
    }

    function tampilBlok(pesan, langkahHtml) {
        if (!WAJIB) return;
        pasangCss();
        if (blok) { blok.querySelector('.trk-pesan').textContent = pesan; return; }
        bodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        blok = document.createElement('div');
        blok.id = 'trk-ov';
        blok.setAttribute('role', 'alertdialog');
        blok.setAttribute('aria-modal', 'true');
        blok.setAttribute('aria-labelledby', 'trk-jdl');
        blok.innerHTML = '<div id="trk-box"><div class="trk-ic">📍</div><h2 id="trk-jdl">Lokasi Harus Aktif</h2>' +
            '<p class="trk-pesan"></p><div class="trk-langkah">' + (langkahHtml || LANGKAH) + '</div>' +
            '<button type="button" id="trk-coba">Coba Lagi</button>' +
            (LOGOUT ? '<button type="button" id="trk-keluar">Keluar</button>' : '') + '</div>';
        blok.querySelector('.trk-pesan').textContent = pesan;
        document.body.appendChild(blok);
        document.getElementById('trk-coba').addEventListener('click', cobaLagi);
        var k = document.getElementById('trk-keluar');
        if (k) k.addEventListener('click', keluar);
    }

    function sembunyiBlok() {
        if (!blok) return;
        blok.parentNode.removeChild(blok);
        blok = null;
        document.body.style.overflow = bodyOverflow;
    }

    function cobaLagi() {
        var b = document.getElementById('trk-coba');
        if (b) { b.disabled = true; b.textContent = 'Mengecek lokasi…'; }
        cekIzin();
        setTimeout(function () {
            var x = document.getElementById('trk-coba');
            if (x) { x.disabled = false; x.textContent = 'Coba Lagi'; }
        }, 8000);
    }

    /** AO yang lokasinya tidak bisa dihidupkan tetap bisa keluar (POST + CSRF, sama dengan tombol Keluar di header). */
    function keluar() {
        var f = document.createElement('form'), i = document.createElement('input');
        f.method = 'post'; f.action = LOGOUT;
        i.type = 'hidden'; i.name = '_csrf'; i.value = CSRF;
        f.appendChild(i); document.body.appendChild(f); f.submit();
    }

    // ---------- izin dan posisi ----------
    function tolak(pesan) { tampilBlok(pesan, null); badgeTeks('Lokasi: izin ditolak', true); }

    function galatPosisi(err) {
        if (err && err.code === 1) {
            tolak('Izin lokasi ditolak. Lokasi wajib aktif untuk memakai aplikasi pada jam kerja.');
        } else if (err && err.code === 2) {
            tampilBlok('Lokasi/GPS perangkat belum aktif. Nyalakan lokasi untuk melanjutkan.', null);
            badgeTeks('Lokasi: GPS mati', true);
        } else {
            badgeTeks('Lokasi: belum bisa didapat', true);      // timeout: dicoba lagi otomatis
        }
    }

    function izinOk() { sembunyiBlok(); badgeTeks('Lokasi aktif'); tick(); }

    function cobaPosisi() {                                       // memunculkan permintaan izin browser bila belum pernah ditanya
        navigator.geolocation.getCurrentPosition(function () { izinOk(); }, galatPosisi, OPSI);
    }

    function cekIzin() {
        if (berhenti) return;
        if (!dalamJamKerja()) { sembunyiBlok(); badgeTeks('Lokasi: di luar jam kerja'); return; }
        if (!('geolocation' in navigator)) {
            tampilBlok('Browser ini tidak mendukung lokasi. Gunakan Chrome atau Safari versi terbaru.', '<b>Browser yang didukung:</b><br>Chrome, Firefox, Safari, Edge versi terbaru.');
            return;
        }
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (r) {
                if (!statusIzin) { statusIzin = r; r.onchange = function () { cekIzin(); }; }     // pantau izin dicabut / diberikan
                if (r.state === 'granted') izinOk();
                else if (r.state === 'prompt') cobaPosisi();
                else tolak('Izin lokasi ditolak. Aktifkan lokasi di pengaturan browser untuk melanjutkan.');
            }).catch(cobaPosisi);
        } else {
            cobaPosisi();                                         // browser lama
        }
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

    function ambil(percobaan, sebelum) {
        navigator.geolocation.getCurrentPosition(function (pos) {
            sembunyiBlok();                                       // posisi berhasil didapat: lokasi jelas aktif
            if (pos.coords.accuracy > AKURASI_BURUK && percobaan < 2) {
                setTimeout(function () { ambil(percobaan + 1, sebelum); }, 10000);
                return;
            }
            kirim(pos).then(function (h) {
                if (h.s === 401 || h.s === 403 || h.s === 419) {  // sesi habis / bukan akun AO / CSRF: berhenti, jangan ke login
                    berhenti = true; tulis(sebelum); badgeTeks('Lokasi: sesi berakhir', true); return;
                }
                if (h.s >= 200 && h.s < 300 && h.d && h.d.ok) { badgeTeks('Lokasi aktif · terkirim ' + jamStr(Date.now())); return; }
                tunda(); badgeTeks('Lokasi: gagal kirim, dicoba lagi', true);
            }).catch(function () {
                tunda(); badgeTeks('Lokasi: gagal kirim, dicoba lagi', true);
            }).then(function () { sibuk = false; });
        }, function (err) {
            sibuk = false;
            tulis(sebelum);                                       // izin/GPS bermasalah: tetap jatuh tempo, kirim begitu pulih
            if (!(err && (err.code === 1 || err.code === 2))) tunda();   // timeout: ulangi sekitar 5 menit
            galatPosisi(err);
        }, OPSI);
    }

    function tick() {
        if (berhenti || sibuk || document.hidden) return;
        if (!dalamJamKerja()) { sembunyiBlok(); badgeTeks('Lokasi: di luar jam kerja'); return; }
        if (!jatuhTempo()) return;
        sibuk = true;
        var sebelum = baca();
        tulis(Date.now());                                        // tandai dulu supaya tab lain tidak ikut mengirim
        ambil(0, sebelum);
    }

    // ---------- mulai ----------
    if (HANYA_MOBILE && !isMobile()) return;                      // PC/laptop: tidak dilacak dan tidak diblokir

    cekIzin();
    setInterval(tick, CEK_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) cekIzin(); });   // tab aktif lagi: cek izin dan susul kiriman
    window.addEventListener('focus', tick);
    window.addEventListener('online', tick);
})();
