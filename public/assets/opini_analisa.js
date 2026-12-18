(() => {
  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const tgl = v => { const s = String(v || '').slice(0, 10).split('-'); return s.length === 3 ? `${s[2]}/${s[1]}/${s[0]}` : '-'; };
  const id = Number(new URLSearchParams(location.search).get('id')) || 0;
  const galat = $('galat'), ok = $('ok');
  const ASPEK = [
    { k: 'character', judul: 'Character', ket: 'Informasi SLIK, karakter key person, dan informasi lainnya', opsi: { baik: 'Baik (terpercaya, tanpa catatan negatif)', cukup: 'Cukup (ada catatan ringan)', kurang: 'Kurang baik (ada catatan negatif)' } },
    { k: 'capacity', judul: 'Capacity', ket: 'Kemampuan bayar, sales, profit margin', opsi: { baik: 'Kuat (angsuran tertutup nyaman)', cukup: 'Cukup (ruang terbatas)', kurang: 'Lemah (angsuran memberatkan)' } },
    { k: 'collateral', judul: 'Collateral', ket: 'Kondisi dan nilai agunan, jenis pengikatan, asuransi', opsi: { baik: 'Memadai', cukup: 'Cukup memadai', kurang: 'Kurang memadai' } },
    { k: 'capital', judul: 'Capital', ket: 'Struktur modal debitur', opsi: { baik: 'Kuat', cukup: 'Cukup', kurang: 'Lemah' } },
    { k: 'condition', judul: 'Condition', ket: 'Kondisi usaha dan lingkungan', opsi: { baik: 'Mendukung', cukup: 'Netral', kurang: 'Kurang mendukung' } },
  ];
  const dariAi = {};   // aspek -> true bila narasi awalnya dari AI/templat

  function el(tag, props = {}, ...anak) { const e = Object.assign(document.createElement(tag), props); anak.forEach(a => e.append(a)); return e; }
  async function minta(aksi, data = {}) {
    const fd = new FormData(); fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    Object.entries(data).forEach(([k, v]) => fd.set(k, JSON.stringify(v)));
    const res = await fetch('api/api_wiz_analisa.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server. Coba lagi.' : e.message;
  const baris = (a, b) => el('tr', {}, el('td', { textContent: a }), el('td', { textContent: b, style: 'text-align:right' }));
  const td = t => el('td', { textContent: t === null || t === undefined ? '' : String(t) });

  // ---------- antrean ----------
  async function muatAntrean() {
    try {
      const r = await minta('daftar', { page: 1, status: '', antrean: true, q: '' });
      const rows = r.rows || [];
      $('info').textContent = rows.length ? `${r.total} analisa menunggu opini.` : 'Tidak ada analisa yang menunggu opini.';
      $('tabel').replaceChildren(el('thead', {}, el('tr', {}, ...['Kode', 'Nama', 'AO', 'Plafon', 'Tanggal', 'Aksi'].map(x => el('th', { textContent: x })))),
        el('tbody', {}, ...rows.map(x => el('tr', {}, td(x.kode), td(x.nama), td(x.ao || '-'), td(rp(x.plafon)), td(tgl(x.dibuat_pada)),
          el('td', {}, el('a', { href: 'opini_analisa.php?id=' + encodeURIComponent(x.id), textContent: 'Beri opini' }))))));
    } catch (x) { $('info').textContent = ''; galat.textContent = pesan(x); }
  }

  // ---------- form 5C ----------
  function kartuAspek(a) {
    const pilih = el('select', { id: 'pen-' + a.k }, el('option', { value: '', textContent: '- pilih penilaian -' }), ...Object.entries(a.opsi).map(([v, t]) => el('option', { value: v, textContent: t })));
    const catatan = el('input', { id: 'cat-' + a.k, type: 'text', maxLength: 300, placeholder: 'Catatan tambahan untuk AI (opsional, tanpa nama/NIK/alamat)', style: 'width:100%' });
    const narasi = el('textarea', { id: 'nar-' + a.k, rows: 4, maxLength: 1500, style: 'width:100%', placeholder: 'Narasi opini aspek ini. Tekan "Buat narasi" untuk draf, atau tulis sendiri.' });
    const lencana = el('span', { className: 'bantu', id: 'lencana-' + a.k });
    const tombol = el('button', { type: 'button', textContent: 'Buat narasi' });
    narasi.addEventListener('input', () => { if (dariAi[a.k]) lencana.textContent = 'Draf awal dari ' + dariAi[a.k] + ', sudah diedit.'; });
    tombol.addEventListener('click', async () => {
      galat.textContent = '';
      if (!pilih.value) { galat.textContent = 'Pilih penilaian ' + a.judul + ' dulu.'; return; }
      if (narasi.value.trim() && !confirm('Ganti narasi yang sudah ada dengan draf baru?')) return;
      tombol.disabled = true; tombol.textContent = 'Membuat...';
      try {
        const r = await minta('opini_narasi', { id, aspek: a.k, penilaian: pilih.value, catatan: catatan.value.trim() });
        narasi.value = r.narasi; dariAi[a.k] = r.sumber === 'ai' ? 'AI' : 'templat';
        //lencana.textContent = r.sumber === 'ai' ? 'Draf dari AI. Tinjau dan ubah sebelum dikirim.' : 'Draf dari templat (AI tidak tersedia). Tinjau dan ubah sebelum dikirim.';
      } catch (x) { galat.textContent = pesan(x); }
      tombol.disabled = false; tombol.textContent = 'Buat narasi';
    });
    return el('div', { className: 'kartu' }, el('h2', { textContent: a.judul }), el('p', { className: 'bantu', textContent: a.ket }),
      el('label', { textContent: 'Penilaian *', htmlFor: 'pen-' + a.k }), pilih,
      el('label', { textContent: 'Catatan tambahan', htmlFor: 'cat-' + a.k }), catatan,
      el('div', { className: 'aksi' }, tombol, ' ', lencana),
      el('label', { textContent: 'Narasi opini *', htmlFor: 'nar-' + a.k }), narasi);
  }

  async function bukaForm() {
    try {
      const r = await minta('ambil', { id }); const a = r.analisa, hak = r.hak;
      $('antrean').hidden = true; $('form').hidden = false; $('kode').textContent = '· ' + a.kode; $('link-detail').href = 'hasil_analisa.php?id=' + id;
      $('ringkas').replaceChildren(baris('Pemohon', a.nama), baris('AO', a.ao || '-'), baris('Produk', a.nm_skema || a.kd_skema), baris('Plafon', rp(a.plafon)), baris('Tenor / bunga', `${a.tenor} bulan / ${+(Number(a.bunga) / 12).toFixed(4)}% per bulan (${{ bullet: 'efektif, pokok di akhir', anuitas: 'anuitas' }[a.metode] || a.metode})`), baris('Status', a.status));
      const th = el('tr', {}, ...['Status', 'Parameter', 'Nilai', 'Syarat', 'Keterangan'].map(x => el('th', { textContent: x })));
      $('hasil-tabel').replaceChildren(el('thead', {}, th), el('tbody', {}, ...(a.hasil_param || []).map(x => el('tr', {},
        el('td', { textContent: x.status, style: 'font-weight:600;color:' + (x.status === 'PASS' ? '#1a7f4b' : '#b3261e') }), td(x.nama_param), td(x.nilai), td(x.kriteria), td(x.keterangan)))));
      $('aspek').replaceChildren(...ASPEK.map(kartuAspek));
      if (!hak.opini) { galat.textContent = 'Opini tidak dapat diisi: peran Anda bukan main risk atau status analisa bukan diperiksa.'; document.querySelectorAll('#form select, #form textarea, #form input, #form button').forEach(e => e.disabled = true); }
    } catch (x) { galat.textContent = pesan(x); }
  }

  // satu tombol: lengkapi narasi yang kosong, lalu buat tingkat, kesimpulan, dan mitigasi
  $('btn-simpul').addEventListener('click', async () => {
    galat.textContent = ''; ok.textContent = '';
    const belum = ASPEK.filter(a => !$('pen-' + a.k).value).map(a => a.judul);
    if (belum.length) { galat.textContent = 'Pilih penilaian dulu: ' + belum.join(', ') + '.'; return; }
    if ($('kesimpulan').value.trim() && !confirm('Ganti kesimpulan yang sudah ada dengan draf baru?')) return;
    const tombol = $('btn-simpul'); tombol.disabled = true; $('kirim').disabled = true;
    try {
      const aspek = [];
      for (const a of ASPEK) {
        const pen = $('pen-' + a.k).value;
        if ($('nar-' + a.k).value.trim().length < 10) {
          tombol.textContent = `Membuat narasi ${a.judul}...`;
          const n = await minta('opini_narasi', { id, aspek: a.k, penilaian: pen, catatan: $('cat-' + a.k).value.trim() });
          $('nar-' + a.k).value = n.narasi; dariAi[a.k] = n.sumber === 'ai' ? 'AI' : 'templat';
        }
        aspek.push({ aspek: a.k, penilaian: pen, narasi: $('nar-' + a.k).value.trim() });
      }
      tombol.textContent = 'Menyusun kesimpulan...';
      const r = await minta('opini_kesimpulan', { id, data: { aspek } });
      $('tingkat').value = r.tingkat; $('kesimpulan').value = r.kesimpulan; $('mitigasi').value = r.mitigasi;
      ok.textContent = r.sumber === 'ai' ? 'Draf dari AI. Tinjau sebelum dikirim.' : 'Draf dari templat (AI tidak tersedia). Tinjau sebelum dikirim.';
    } catch (x) { galat.textContent = pesan(x); }
    tombol.disabled = false; $('kirim').disabled = false; tombol.textContent = 'Buat kesimpulan dari 5C';
  });

  $('kirim').addEventListener('click', async () => {
    galat.textContent = ''; ok.textContent = '';
    const aspek = [];
    for (const a of ASPEK) {
      const pen = $('pen-' + a.k).value, nar = $('nar-' + a.k).value.trim();
      if (!pen || nar.length < 10) { galat.textContent = `${a.judul}: penilaian dan narasi (min. 10 karakter) wajib diisi.`; return; }
      aspek.push({ aspek: a.k, penilaian: pen, narasi: nar, dari_ai: !!dariAi[a.k] });
    }
    const kes = $('kesimpulan').value.trim();
    if (kes.length < 10) { galat.textContent = 'Kesimpulan minimal 10 karakter.'; return; }
    if (!$('tingkat').value) { galat.textContent = 'Tingkat risiko belum ditentukan.'; return; }
    if (!confirm('Kirim opini? Opini tidak dapat diubah setelah dikirim.')) return;
    $('kirim').disabled = true;
    try {
      await minta('opini', { id, tingkat: $('tingkat').value, narasi: kes, mitigasi: $('mitigasi').value.trim(), data: { aspek } });
      ok.textContent = 'Opini terkirim.'; setTimeout(() => { location.href = 'opini_analisa.php'; }, 1200);
    } catch (x) { galat.textContent = pesan(x); $('kirim').disabled = false; }
  });

  if (id) bukaForm(); else muatAntrean();
})();
