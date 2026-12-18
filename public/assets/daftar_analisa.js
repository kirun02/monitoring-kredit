(() => {
  const $ = id => document.getElementById(id);
  const PER = 20;
  const uid = Number($('uid').value) || 0;
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const tgl = v => { const s = String(v || '').slice(0, 10).split('-'); return s.length === 3 ? `${s[2]}/${s[1]}/${s[0]}` : '-'; };
  const LABEL = { diajukan: 'Diajukan (belum final)', diperiksa: 'Diperiksa (menunggu opini/komite)', diterima: 'Diterima', ditolak: 'Ditolak', dibatalkan: 'Dibatalkan' };
  const WARNA = { diajukan: '#8a6d00', diperiksa: '#0b5cad', diterima: '#1a7f4b', ditolak: '#b3261e', dibatalkan: '#666' };
  let halaman = 1, total = 0, sibuk = false;

  function el(tag, props = {}, ...anak) {
    const e = Object.assign(document.createElement(tag), props);
    anak.forEach(a => e.append(a));
    return e;
  }
  async function minta(aksi, data = {}) {
    const fd = new FormData();
    fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    Object.entries(data).forEach(([k, v]) => fd.set(k, JSON.stringify(v)));
    const res = await fetch('api/api_wiz_analisa.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server. Coba lagi.' : e.message;

  function tampil(rows) {
    const th = el('tr', {}, ...['Kode', 'Nama', 'AO', 'Plafon', 'Tanggal', 'Status', 'Langkah', 'Aksi'].map(x => el('th', { textContent: x })));
    const isi = rows.map(r => {
      const milik = Number(r.id_user) === uid;
      const aksi = el('td', {});
      const lanjut = r.status === 'diajukan' && milik;
      aksi.append(el('a', { href: (lanjut ? 'wizard_analisa.php?id=' : 'hasil_analisa.php?id=') + encodeURIComponent(r.id), textContent: lanjut ? 'Lanjutkan' : 'Lihat', className: 'tombol-aksi' }));
      const hak = r.hak || {}, id = encodeURIComponent(r.id);
      const tombol = (teks, href) => aksi.append(' ', el('a', { href, textContent: teks, className: 'tombol-aksi' }));
      if (hak.opini) tombol('Opini Risiko', 'opini_analisa.php?id=' + id);
      if (hak.opini_kepatuhan) tombol('Opini Kepatuhan', 'kepatuhan_analisa.php?id=' + id);
      if (hak.putus_akhir) tombol('Keputusan', 'keputusan_analisa.php?id=' + id);
      if (hak.menunggu_opini) aksi.append(' ', el('button', { type: 'button', textContent: 'Keputusan', disabled: true, title: 'Menunggu opini main risk' }));
      const tr = el('tr', {},
        el('td', { textContent: r.kode }), el('td', { textContent: r.nama }), el('td', { textContent: r.ao || '-' }),
        el('td', { textContent: rp(r.plafon), style: 'text-align:right' }), el('td', { textContent: tgl(r.dibuat_pada) }),
        el('td', { textContent: LABEL[r.status] || r.status, style: 'font-weight:600;color:' + (WARNA[r.status] || 'inherit') }),
        el('td', { textContent: r.status === 'diajukan' ? `${r.langkah_selesai}/6` : '-' }), aksi);
      return tr;
    });
    $('tabel').replaceChildren(el('thead', {}, th), el('tbody', {}, ...isi));
  }

  async function muat() {
    if (sibuk) return; sibuk = true; $('galat').textContent = ''; $('info').textContent = 'Memuat...';
    ['prev', 'next'].forEach(i => $(i).disabled = true);
    try {
      const r = await minta('daftar', { page: halaman, status: $('filter-status').value, antrean: $('antrean').checked, q: $('cari').value.trim() });
      total = Number(r.total) || 0;
      const rows = r.rows || [];
      tampil(rows);
      const dari = total ? (halaman - 1) * PER + 1 : 0, sampai = (halaman - 1) * PER + rows.length;
      $('info').textContent = total ? `Menampilkan ${dari}-${sampai} dari ${total} pengajuan.` : 'Belum ada pengajuan yang cocok.';
      $('hal').textContent = total ? `Halaman ${halaman} dari ${Math.ceil(total / PER)}` : '';
      $('prev').disabled = halaman <= 1; $('next').disabled = sampai >= total;
    } catch (x) { $('info').textContent = ''; $('tabel').replaceChildren(); $('galat').textContent = pesan(x); }
    sibuk = false;
  }

  const cari = () => { halaman = 1; muat(); };
  $('btn-cari').addEventListener('click', cari);
  $('cari').addEventListener('keydown', e => { if (e.key === 'Enter') cari(); });
  $('filter-status').addEventListener('change', cari);
  $('antrean').addEventListener('change', cari);
  $('prev').addEventListener('click', () => { if (halaman > 1) { halaman--; muat(); } });
  $('next').addEventListener('click', () => { halaman++; muat(); });
  muat();
})();