// Lonceng notifikasi: rencana kunjungan mendatang, hari ini, dan yang terlambat (backend menghapusnya setelah 7 hari tanpa kunjungan).
// Data dari api/api_notifikasi.php -> { hari_ini: "YYYY-MM-DD", rows: [{ id, tanggal, nasabah, keterangan }] }
// Angka merah = jumlah yang belum pernah dilihat di browser ini (disimpan di localStorage per pengguna).
// ES5, jalan baik dengan maupun tanpa defer.
function mulaiLonceng() {
    var wadah = document.getElementById('lonceng');
    if (!wadah) return;

    var tombol = wadah.querySelector('.lc-btn'),
        badge  = wadah.querySelector('.lc-badge'),
        panel  = wadah.querySelector('.lc-panel'),
        daftar = wadah.querySelector('.lc-list'),
        url    = wadah.getAttribute('data-url'),
        link   = wadah.getAttribute('data-link') || '',
        kunci  = 'lc_dilihat_' + (wadah.getAttribute('data-uid') || ''),
        BULAN  = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        rows = [], hariIni = '', sudahMuat = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function idRow(r) { return String(r.id != null && r.id !== '' ? r.id : (r.tanggal + '|' + (r.nasabah || ''))); }
    function bacaDilihat() { try { return JSON.parse(localStorage.getItem(kunci) || '{}') || {}; } catch (e) { return {}; } }
    function simpanDilihat(o) { try { localStorage.setItem(kunci, JSON.stringify(o)); } catch (e) {} }

    function utc(tgl) {
        var p = String(tgl || '').split('-');
        return p.length === 3 ? Date.UTC(+p[0], +p[1] - 1, +p[2]) : NaN;
    }
    function hariIniUtc() {
        if (hariIni) return utc(hariIni);
        var n = new Date();
        return Date.UTC(n.getFullYear(), n.getMonth(), n.getDate());
    }
    function selisih(tgl) { return Math.round((utc(tgl) - hariIniUtc()) / 86400000); }
    function labelTgl(tgl) {
        var p = String(tgl || '').split('-');
        if (p.length !== 3) return esc(tgl);
        var t = p[2].replace(/^0/, '') + ' ' + BULAN[+p[1] - 1] + ' ' + p[0];
        var s = selisih(tgl);
        if (s === 0) return t + ' · hari ini';
        if (s === 1) return t + ' · besok';
        if (s > 1) return t + ' · ' + s + ' hari lagi';
        if (s < 0) return t + ' · terlambat ' + (-s) + ' hari';
        return t;
    }

    function jumlahBaru() {
        var d = bacaDilihat(), n = 0;
        rows.forEach(function(r) { if (!d[idRow(r)]) n++; });
        return n;
    }
    function gambarBadge() {
        var n = jumlahBaru();
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.hidden = n === 0;
        tombol.setAttribute('aria-label', 'Notifikasi rencana kunjungan' + (n ? ', ' + n + ' baru' : ''));
    }
    function gambarDaftar(dilihat) {
        if (!sudahMuat) { daftar.innerHTML = '<div class="lc-kosong">Memuat…</div>'; return; }
        if (!rows.length) { daftar.innerHTML = '<div class="lc-kosong">Belum ada rencana kunjungan.</div>'; return; }
        daftar.innerHTML = rows.map(function(r) {
            var tag = link ? 'a' : 'div';
            return '<' + tag + ' class="lc-item' + (dilihat[idRow(r)] ? '' : ' baru') + '"' + (link ? ' href="' + esc(link) + '"' : '') + '>' +
                '<b>' + esc(r.nasabah || 'Rencana kunjungan') + '</b>' +
                '<span class="lc-tgl' + (selisih(r.tanggal) < 0 ? ' telat' : '') + '">' + labelTgl(r.tanggal) + (r.ao ? ' · ' + esc(r.ao) : '') + '</span>' +
                (r.keterangan ? '<span class="lc-ket">' + esc(r.keterangan) + '</span>' : '') + '</' + tag + '>';
        }).join('');
    }

    function muat() {
        if (!window.fetch) return;
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' } })
            .then(function(r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function(d) {
                rows = (d && d.rows) || [];
                hariIni = (d && d.hari_ini) || '';
                sudahMuat = true;
                gambarBadge();
                if (!panel.hidden) gambarDaftar(bacaDilihat());
            })
            .catch(function() {
                if (!sudahMuat && !panel.hidden) daftar.innerHTML = '<div class="lc-kosong">Notifikasi belum bisa dimuat.</div>';
            });
    }

    function buka() {
        panel.hidden = false;
        tombol.setAttribute('aria-expanded', 'true');
        var dilihat = bacaDilihat();
        gambarDaftar(dilihat);            // titik merah ditampilkan dari keadaan SEBELUM ditandai
        var baru = {};
        rows.forEach(function(r) { baru[idRow(r)] = 1; });   // sekaligus membersihkan id lama
        simpanDilihat(baru);
        gambarBadge();
        muat();
    }
    function tutup() {
        if (panel.hidden) return;
        panel.hidden = true;
        tombol.setAttribute('aria-expanded', 'false');
    }

    tombol.addEventListener('click', function() { if (panel.hidden) buka(); else tutup(); });
    document.addEventListener(window.PointerEvent ? 'pointerdown' : 'touchstart', function(e) {
        if (!wadah.contains(e.target)) tutup();
    }, { passive: true });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && !panel.hidden) { tutup(); tombol.focus(); }
    });
    panel.addEventListener('click', function(e) {
        if (e.target.closest && e.target.closest('a')) tutup();
    });

    document.addEventListener('visibilitychange', function() { if (document.visibilityState === 'visible') muat(); });
    setInterval(function() { if (document.visibilityState !== 'hidden') muat(); }, 300000);   // tiap 5 menit
    window.addEventListener('pageshow', function(e) { if (e.persisted) { tutup(); muat(); } });

    muat();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulaiLonceng);
else mulaiLonceng();