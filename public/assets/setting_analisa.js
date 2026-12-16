(() => {
  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const galat = $('galat'), ok = $('ok');
  let produk = [], satuanBoleh = [], paramRows = [], paramProduk = null, kdAsal = null;

  function el(tag, props = {}, ...anak) { const e = Object.assign(document.createElement(tag), props); anak.forEach(a => e.append(a)); return e; }
  async function minta(aksi, data = {}) {
    const fd = new FormData(); fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    Object.entries(data).forEach(([k, v]) => fd.set(k, JSON.stringify(v)));
    const res = await fetch('api/api_setting.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server.' : e.message;
  const bersih = () => { galat.textContent = ''; ok.textContent = ''; };

  // ---------- tab ----------
  function bukaTab(nama) {
    bersih();
    document.querySelectorAll('[role=tab]').forEach(b => b.classList.toggle('utama', b.dataset.tab === nama));
    document.querySelectorAll('#setting section').forEach(s => s.hidden = s.dataset.tab !== nama);
    if (nama === 'param' && !paramProduk && produk.length) muatParam();
    if (nama === 'riwayat') muatLog();
  }
  document.querySelectorAll('[role=tab]').forEach(b => b.addEventListener('click', () => bukaTab(b.dataset.tab)));

  // ---------- produk ----------
  const BIDANG = ['plaf_min', 'plaf_max', 'skbg_min', 'skbg_max', 'jkwt_min', 'jkwt_max', 'rpc'];
  const num = v => { const n = Number(v); return Number.isInteger(n) ? String(n) : String(+n.toFixed(2)); };
  function tabelProduk() {
    const th = el('tr', {}, ...['Kode', 'Produk', 'Plafon', 'Bunga p.a', 'Tenor', 'RPC', 'BMPK', ''].map(x => el('th', { textContent: x })));
    const rows = produk.map(p => el('tr', {}, el('td', { textContent: p.kd_skema }), el('td', { textContent: p.alias || p.nm_skema }),
      el('td', { textContent: rp(p.plaf_min) + ' - ' + (Number(p.plaf_max) > 0 ? rp(p.plaf_max) : 'tanpa batas') }), el('td', { textContent: num(p.skbg_min) + ' - ' + num(p.skbg_max) + '%' }),
      el('td', { textContent: num(p.jkwt_min) + ' - ' + num(p.jkwt_max) + ' bln' }), el('td', { textContent: num(p.rpc) }), el('td', { textContent: p.bmpk === null ? '-' : rp(p.bmpk) }),
      el('td', {}, el('button', { type: 'button', textContent: 'Ubah', onclick: () => formProduk(p) }))));
    $('produk-tabel').replaceChildren(el('thead', {}, th), el('tbody', {}, ...rows));
  }
  function formProduk(p) {
    bersih(); kdAsal = p ? p.kd_skema : null;
    $('produk-judul').textContent = p ? 'Ubah produk ' + p.kd_skema : 'Tambah produk';
    [['p-kd', 'kd_skema'], ['p-id', 'id_skema'], ['p-nm', 'nm_skema']].forEach(([i, k]) => { $(i).value = p ? p[k] || '' : ''; $(i).disabled = !!p; });
    $('p-alias').value = p ? p.alias || '' : ''; $('p-bid').value = p ? p.bid_usaha || '' : '';
    BIDANG.forEach(k => { $('p-' + k).value = p ? num(p[k]) : '0'; });
    $('p-bmpk').textContent = p && p.bmpk !== null ? rp(p.bmpk) : '-';
    $('produk-form').hidden = false; $('p-alias').focus();
  }
  $('produk-baru').addEventListener('click', () => formProduk(null));
  $('produk-batal').addEventListener('click', () => { $('produk-form').hidden = true; bersih(); });
  $('produk-simpan').addEventListener('click', async () => {
    bersih(); const data = { alias: $('p-alias').value, bid_usaha: $('p-bid').value };
    BIDANG.forEach(k => { data[k] = $('p-' + k).value; });
    if (!kdAsal) Object.assign(data, { kd_skema: $('p-kd').value, id_skema: $('p-id').value, nm_skema: $('p-nm').value });
    const b = $('produk-simpan'); b.disabled = true;
    try { produk = (await minta('produk_simpan', { kd_asal: kdAsal || '', data })).produk; tabelProduk(); isiPilihanProduk(); $('produk-form').hidden = true; ok.textContent = 'Produk tersimpan.'; paramProduk = null; }
    catch (x) { galat.textContent = pesan(x); }
    b.disabled = false;
  });

  // ---------- parameter ----------
  function isiPilihanProduk() {
    const sel = $('param-produk'), lama = sel.value;
    sel.replaceChildren(...produk.map(p => el('option', { value: p.kd_skema, textContent: `${p.kd_skema} - ${p.alias || p.nm_skema}` })));
    if (lama && produk.some(p => p.kd_skema === lama)) sel.value = lama;
  }
  $('param-produk').addEventListener('change', muatParam);
  async function muatParam() {
    bersih(); const kd = $('param-produk').value; if (!kd) return;
    $('param-tabel').replaceChildren(el('tr', {}, el('td', { textContent: 'Memuat...' })));
    try { const r = await minta('param_daftar', { kd_skema: kd }); paramRows = r.rows; paramProduk = r.produk; satuanBoleh = r.satuan; tabelParam(); }
    catch (x) { galat.textContent = pesan(x); $('param-tabel').replaceChildren(); }
  }
  function ringkasProduk(kode, p) {
    return { plafon: rp(p.plaf_min) + ' - ' + (Number(p.plaf_max) > 0 ? rp(p.plaf_max) : 'tanpa batas'), suku_bunga: num(p.skbg_min) + ' - ' + num(p.skbg_max) + '% p.a',
      jangka_waktu: num(p.jkwt_min) + ' - ' + num(p.jkwt_max) + ' bulan', rpc: '>= ' + num(p.rpc), bmpk: p.bmpk === null ? 'belum diisi (menu Data Bank)' : '<= ' + rp(p.bmpk) + ' (menu Data Bank)' }[kode];
  }
  function nilaiSel(r, tipe) {   // sel isian nilai menurut tipe; mengembalikan {node, ambil}
    const inp = v => el('input', { value: v === null || v === undefined ? '' : num(v), inputMode: 'decimal', size: 8 });
    if (tipe === 'minimal' || tipe === 'maksimal') { const i = inp(tipe === 'minimal' ? r.nilai_min : r.nilai_max); return { node: i, ambil: () => ({ nilai: i.value }) }; }
    if (tipe === 'rentang') { const a = inp(r.nilai_min), b = inp(r.nilai_max); return { node: el('span', {}, a, ' s/d ', b), ambil: () => ({ min: a.value, max: b.value }) }; }
    if (tipe === 'pilihan') {
      const cb = r.opsi.map(o => { const c = el('input', { type: 'checkbox', checked: r.pilihan.includes(o) }); return [o, c]; });
      return { node: el('span', {}, ...cb.map(([o, c]) => el('label', { style: 'margin-right:10px' }, c, ' ' + o))), ambil: () => ({ pilihan: cb.filter(([, c]) => c.checked).map(([o]) => o) }) };
    }
    return { node: el('span', { textContent: '-' }), ambil: () => ({}) };
  }
  function tabelParam() {
    const th = el('tr', {}, ...['Parameter', 'Aktif', 'Tipe', 'Nilai', 'Satuan'].map(x => el('th', { textContent: x })));
    const rows = paramRows.map(r => {
      const aktif = el('input', { type: 'checkbox', checked: r.aktif || r.kunci_aktif, disabled: r.kunci_aktif, ariaLabel: 'Aktif ' + r.nama_param });
      const nama = el('td', {}, r.nama_param, ...(r.diatur ? [] : [el('small', { textContent: ' (belum diatur)', style: 'color:#b3261e' })]));
      const tr = el('tr', {}, nama, el('td', {}, aktif)); tr.dataset.kode = r.kode_param;
      if (r.dari_produk) {
        tr.append(el('td', { colSpan: 3, textContent: 'Dari data produk: ' + ringkasProduk(r.kode_param, paramProduk) }));
        tr._ambil = () => ({ aktif: aktif.checked }); return tr;
      }
      const tipe = el('select', {}, ...r.tipe_boleh.map(t => el('option', { value: t, textContent: t }))); tipe.value = r.tipe;
      const satuan = el('select', {}, el('option', { value: '', textContent: '-' }), ...satuanBoleh.map(s => el('option', { value: s, textContent: s }))); satuan.value = r.satuan || '';
      const nilai = el('td'); let n = nilaiSel(r, r.tipe); nilai.append(n.node);
      const sisihkan = () => { satuan.disabled = ['pilihan', 'ada', 'otomatis'].includes(tipe.value); if (satuan.disabled) satuan.value = ''; };
      tipe.addEventListener('change', () => { n = nilaiSel(r, tipe.value); nilai.replaceChildren(n.node); sisihkan(); });
      sisihkan();
      tr.append(el('td', {}, r.tipe_boleh.length > 1 ? tipe : el('span', { textContent: r.tipe }) ), nilai, el('td', {}, satuan));
      if (r.tipe_boleh.length <= 1) tipe.hidden = true;
      tr._ambil = () => ({ aktif: aktif.checked, tipe: tipe.value, satuan: satuan.value, ...n.ambil() });
      return tr;
    });
    $('param-tabel').replaceChildren(el('thead', {}, th), el('tbody', {}, ...rows));
  }
  $('param-simpan').addEventListener('click', async () => {
    bersih(); const b = $('param-simpan'); b.disabled = true;
    const rows = [...document.querySelectorAll('#param-tabel tbody tr')].map(tr => ({ kode_param: tr.dataset.kode, ...tr._ambil() }));
    try { const r = await minta('param_simpan', { kd_skema: $('param-produk').value, rows }); ok.textContent = r.diubah ? `${r.diubah} parameter diperbarui.` : 'Tidak ada perubahan.'; await muatParam(); }
    catch (x) { galat.textContent = pesan(x); }
    b.disabled = false;
  });

  // ---------- riwayat ----------
  const fmtVal = v => { try { const o = typeof v === 'string' ? JSON.parse(v) : v; return o ? Object.entries(o).map(([k, x]) => `${k}: ${x === null ? '-' : x}`).join(', ') : '-'; } catch (e) { return String(v); } };
  async function muatLog() {
    bersih();
    try {
      const log = (await minta('log_daftar', { tabel: $('log-tabel').value })).log || [];
      const th = el('tr', {}, ...['Waktu', 'Oleh', 'Data', 'Kunci', 'Aksi', 'Sebelum', 'Sesudah'].map(x => el('th', { textContent: x })));
      $('log-tabel-isi').replaceChildren(el('thead', {}, th), el('tbody', {}, ...log.map(l => el('tr', {}, el('td', { textContent: new Date(l.waktu).toLocaleString('id-ID') }), el('td', { textContent: l.oleh || '-' }),
        el('td', { textContent: l.tabel }), el('td', { textContent: l.kunci }), el('td', { textContent: l.aksi }), el('td', { textContent: fmtVal(l.sebelum) }), el('td', { textContent: fmtVal(l.sesudah) })))));
    } catch (x) { galat.textContent = pesan(x); }
  }
  $('log-tabel').addEventListener('change', muatLog);

  // ---------- mulai ----------
  (async () => {
    try { produk = (await minta('produk_daftar')).produk || []; tabelProduk(); isiPilihanProduk(); }
    catch (x) { galat.textContent = pesan(x); }
  })();
})();
