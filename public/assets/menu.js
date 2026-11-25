// Dropdown menu utama (induk > anak). Markup dari menu_nav_html() di akses_lib.php.
// Panel memakai position:fixed supaya tidak terpotong oleh nav yang bisa digeser di layar kecil;
// posisinya dihitung saat dibuka. Desktop: buka saat disorot atau diklik. Layar sentuh: ketuk.
//
// Perbaikan untuk Safari (terutama iPhone/iPad):
//  - Event scroll/resize akibat address bar Safari yang naik-turun tidak lagi menutup menu sesaat setelah dibuka.
//  - Ketuk di luar menu memakai pointerdown (Safari iOS tidak mengirim 'click' ke elemen non-interaktif).
//  - Posisi fixed dan z-index panel dipaksa lewat JS supaya tidak bergantung pada CSS lain.
//  - Menu ditutup saat halaman dipulihkan dari cache back/forward (pageshow).
(function() {
    var nav = document.querySelector('.top nav');
    if (!nav) return;
    var dds = Array.prototype.slice.call(nav.querySelectorAll('.dd'));
    if (!dds.length) return;

    var bisaSorot = !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    var timer = null;
    var lebarAwal = window.innerWidth;     // untuk membedakan resize sungguhan dari perubahan tinggi (toolbar Safari)
    var scrollYAwal = window.pageYOffset || 0;
    var navLeftAwal = nav.scrollLeft;
    var bukaPada = 0;                      // waktu menu terakhir dibuka (ms)

    function adaTerbuka() {
        return dds.some(function(d) { return d.classList.contains('buka'); });
    }

    function tutup(kecuali) {
        dds.forEach(function(d) {
            if (d === kecuali) return;
            d.classList.remove('buka');
            var t = d.querySelector('.dd-t');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    }

    function buka(d) {
        clearTimeout(timer);
        tutup(d);
        var t = d.querySelector('.dd-t'), m = d.querySelector('.dd-m');
        if (!t || !m) return;
        var r = t.getBoundingClientRect();
        bukaPada = Date.now();
        scrollYAwal = window.pageYOffset || 0;
        navLeftAwal = nav.scrollLeft;
        m.style.position = 'fixed';                    // jangan bergantung pada CSS
        m.style.zIndex = '1000';
        d.classList.add('buka');                       // tampilkan dulu supaya lebarnya bisa diukur
        t.setAttribute('aria-expanded', 'true');
        m.style.top = Math.round(r.bottom) + 'px';
        m.style.left = Math.max(8, Math.min(Math.round(r.left), window.innerWidth - m.offsetWidth - 8)) + 'px';
    }

    dds.forEach(function(d) {
        var t = d.querySelector('.dd-t');
        if (!t) return;
        t.style.cursor = 'pointer';                    // Safari iOS mengabaikan ketukan pada elemen tanpa cursor:pointer
        if (!t.hasAttribute('aria-expanded')) t.setAttribute('aria-expanded', 'false');

        t.addEventListener('click', function() {
            if (d.classList.contains('buka')) {
                if (!bisaSorot) tutup();               // di desktop sudah terbuka karena disorot: biarkan
            } else {
                buka(d);
            }
        });

        if (bisaSorot) {
            d.addEventListener('mouseenter', function() { buka(d); });
            d.addEventListener('mouseleave', function() { timer = setTimeout(function() { tutup(); }, 150); });
        }

        d.addEventListener('keydown', function(e) {
            var item = Array.prototype.slice.call(d.querySelectorAll('.dd-m a'));
            if (!item.length) return;
            var i = item.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!d.classList.contains('buka')) buka(d);
                item[(i + 1) % item.length].focus();
            } else if (e.key === 'ArrowUp' && i >= 0) {
                e.preventDefault();
                item[(i - 1 + item.length) % item.length].focus();
            } else if (e.key === 'Escape') {
                tutup();
                t.focus();
            }
        });
    });

    // Ketuk/klik di luar menu. pointerdown jalan di Safari iOS; touchstart sebagai cadangan untuk Safari lama.
    function luar(e) { if (!e.target.closest || !e.target.closest('.dd')) tutup(); }
    if (window.PointerEvent) {
        document.addEventListener('pointerdown', luar);
    } else {
        document.addEventListener('touchstart', luar, { passive: true });
        document.addEventListener('mousedown', luar);
    }

    // Scroll halaman: abaikan scroll kecil / yang terjadi tepat setelah menu dibuka (toolbar Safari naik-turun).
    window.addEventListener('scroll', function() {
        if (!adaTerbuka()) return;
        if (Date.now() - bukaPada < 400) return;
        if (Math.abs((window.pageYOffset || 0) - scrollYAwal) < 12) return;
        tutup();
    }, { passive: true });

    // Resize: tutup hanya bila LEBAR berubah (rotasi/ubah ukuran jendela). Perubahan tinggi dari address bar Safari diabaikan.
    window.addEventListener('resize', function() {
        if (window.innerWidth === lebarAwal) return;
        lebarAwal = window.innerWidth;
        tutup();
    });
    window.addEventListener('orientationchange', function() { tutup(); });

    // Geser nav ke samping: tutup hanya kalau benar-benar tergeser.
    nav.addEventListener('scroll', function() {
        if (!adaTerbuka()) return;
        if (Math.abs(nav.scrollLeft - navLeftAwal) < 6) return;
        tutup();
    }, { passive: true });

    // Halaman dipulihkan dari bfcache Safari (tombol back): pastikan tidak ada menu yang tertinggal terbuka.
    window.addEventListener('pageshow', function(e) {
        lebarAwal = window.innerWidth;
        if (e.persisted) tutup();
    });
})();