// Menu samping: akordeon induk > anak. Desktop: panel tetap (bisa disembunyikan, pilihan diingat).
// Ponsel/tablet: laci geser dengan lapisan gelap; tutup lewat tombol X, ketuk lapisan, geser ke kiri, Escape, atau pilih menu.
// Ditulis ES5 supaya aman di Safari/iOS lama.
(function() {
    var body = document.body,
        side = document.getElementById('samping');
    if (!side) return;

    var tombol = document.querySelector('.sb-toggle'),
        lapis  = document.querySelector('.sb-lapis'),
        tutupX = side.querySelector('.sb-x'),
        header = document.querySelector('.top'),
        mobil  = window.matchMedia('(max-width: 900px)');

    function ukurHeader() {
        if (header) document.documentElement.style.setProperty('--hdr', header.offsetHeight + 'px');
    }

    function terbuka() {
        return mobil.matches ? body.classList.contains('sb-buka') : !body.classList.contains('sb-tutup');
    }

    function atur(buka) {
        if (mobil.matches) {
            body.classList.toggle('sb-buka', buka);
        } else {
            body.classList.toggle('sb-tutup', !buka);
            try { localStorage.setItem('sb_tutup', buka ? '0' : '1'); } catch (e) {}
        }
        if (tombol) {
            tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
            tombol.setAttribute('aria-label', buka ? 'Tutup menu' : 'Buka menu');
        }
    }

    // keadaan awal
    ukurHeader();
    if (!mobil.matches) {
        var simpan = null;
        try { simpan = localStorage.getItem('sb_tutup'); } catch (e) {}
        if (simpan === '1') body.classList.add('sb-tutup');
    }
    if (tombol) tombol.setAttribute('aria-expanded', terbuka() && !mobil.matches ? 'true' : 'false');

    if (tombol) tombol.addEventListener('click', function() { atur(!terbuka()); });
    if (tutupX) tutupX.addEventListener('click', function() { atur(false); });
    if (lapis)  lapis.addEventListener('click', function() { atur(false); });

    // akordeon: satu induk terbuka pada satu waktu
    var grup = Array.prototype.slice.call(side.querySelectorAll('.sg'));
    grup.forEach(function(g) {
        var t = g.querySelector('.sg-t');
        if (!t) return;
        t.addEventListener('click', function() {
            var mau = !g.classList.contains('buka');
            grup.forEach(function(x) {
                x.classList.remove('buka');
                var b = x.querySelector('.sg-t');
                if (b) b.setAttribute('aria-expanded', 'false');
            });
            if (mau) {
                g.classList.add('buka');
                t.setAttribute('aria-expanded', 'true');
            }
        });
    });

    // pilih menu di ponsel: tutup laci (halaman berpindah)
    side.addEventListener('click', function(e) {
        var a = e.target.closest ? e.target.closest('a') : null;
        if (a && mobil.matches) atur(false);
    });

    // Escape
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && mobil.matches && terbuka()) {
            atur(false);
            if (tombol) tombol.focus();
        }
    });

    // geser ke kiri untuk menutup (ponsel)
    var x0 = null, y0 = null;
    side.addEventListener('touchstart', function(e) {
        x0 = e.touches[0].clientX; y0 = e.touches[0].clientY;
    }, { passive: true });
    side.addEventListener('touchend', function(e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0, dy = Math.abs(e.changedTouches[0].clientY - y0);
        x0 = null;
        if (dx < -60 && dy < 40 && mobil.matches) atur(false);
    }, { passive: true });

    // ganti ukuran/orientasi: rapikan keadaan
    function berubah() {
        body.classList.remove('sb-buka');
        ukurHeader();
        if (tombol) tombol.setAttribute('aria-expanded', !mobil.matches && terbuka() ? 'true' : 'false');
    }
    if (mobil.addEventListener) mobil.addEventListener('change', berubah); else if (mobil.addListener) mobil.addListener(berubah);
    window.addEventListener('resize', ukurHeader);
    window.addEventListener('load', ukurHeader);
    window.addEventListener('pageshow', function(e) { if (e.persisted) { body.classList.remove('sb-buka'); ukurHeader(); } });

    // tampilkan menu aktif di panel
    var aktif = side.querySelector('.sl.on');
    if (aktif && aktif.scrollIntoView) {
        var top = aktif.offsetTop - side.clientHeight / 2;
        side.scrollTop = top > 0 ? top : 0;
    }
})();
