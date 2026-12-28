(() => {
  const $ = id => document.getElementById(id);
  const B = v => v === true || v === 't' || v === 'true' || v === '1' || v === 1;
  const el = (tag, props = {}, ...anak) => { const e = Object.assign(document.createElement(tag), props); anak.forEach(x => e.append(x)); return e; };
  async function minta(aksi, data = {}, kodeAsal) {
    const fd = new FormData(); fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    fd.set('data', JSON.stringify(data)); if (kodeAsal) fd.set('kode_asal', JSON.stringify(kodeAsal));
    const res = await fetch('api/api_setting_agunan.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server. Coba lagi.' : e.message;
  const info = (t, galat) => { $('galat').textContent = galat ? t : ''; $('ok').textContent = galat ? '' : t; };

  function gambar(rows) {
    const kepala = el('thead', {}, el('tr', {}, ...['Kode', 'Nama', 'Safety margin (%)', 'Pakai taksasi', 'Persen harga pasar (%)', ''].map(t => el('th', { textContent: t }))));
    const isi = rows.map(r => {
      const nama = el('input', { value: r.nama, maxLength: 100 }), sm = el('input', { type: 'number', min: 0, max: 100, step: 'any', value: Number(r.safety_margin_pct) });
      const tk = el('input', { type: 'checkbox', checked: B(r.pakai_taksasi) }), pct = el('input', { type: 'number', min: 0.01, max: 100, step: 'any', value: Number(r.pasar_pct) });
      const simpan = el('button', { type: 'button', textContent: 'Simpan' });
      simpan.addEventListener('click', async () => {
        simpan.disabled = true; info('');
        try { gambar((await minta('agunan_simpan', { nama: nama.value.trim(), safety_margin_pct: sm.value, pakai_taksasi: tk.checked, pasar_pct: pct.value }, r.kode)).rows); info(`${r.kode} tersimpan.`); }
        catch (x) { info(pesan(x), true); simpan.disabled = false; }
      });
      return el('tr', {}, el('td', { textContent: r.kode }), el('td', {}, nama), el('td', {}, sm), el('td', {}, tk), el('td', {}, pct), el('td', {}, simpan));
    });
    $('tabel').replaceChildren(kepala, el('tbody', {}, ...isi));
  }

  $('n-simpan').addEventListener('click', async () => {
    info('');
    try {
      const r = await minta('agunan_simpan', { kode: $('n-kode').value.trim(), nama: $('n-nama').value.trim(), safety_margin_pct: $('n-sm').value, pakai_taksasi: $('n-taksasi').checked, pasar_pct: $('n-pct').value });
      gambar(r.rows); info('Jenis agunan ditambahkan.'); ['n-kode', 'n-nama'].forEach(k => $(k).value = '');
    } catch (x) { info(pesan(x), true); }
  });
  minta('agunan_daftar').then(r => gambar(r.rows)).catch(x => info(pesan(x), true));
})();
