(() => {
  const WINDOW_BULAN = 24;   // riwayat kolektibilitas yang dilihat (12 atau 24). Kebijakan kantor.
  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const angka = id => Number($(id).value.replace(/\D/g, '')) || 0;
  const num = id => Number($(id).value) || 0;
  const B = v => v === true || v === 't' || v === 'true' || v === '1' || v === 1;   // boolean PostgreSQL bisa datang sebagai 't'/'f'
  const setRp = (id, v) => { const n = Number(v) || 0; $(id).value = n ? n.toLocaleString('id-ID') : ''; };
  const seksi = [...document.querySelectorAll('#wizard [data-langkah]')];
  const tanda = [...document.querySelectorAll('#wizard .langkah > div')];
  const galat = $('galat'), lanjut = $('lanjut'), kembali = $('kembali'), baru = $('baru');
  let langkah = 1, analisaId = 0, status = 'diajukan', master = { produk: [], jenis_agunan: [], hub_pemilik: [] };
  let slik = null, kriteriaMuat = false, jawaban = {};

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
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server. Isian tetap di layar, coba lagi.' : e.message;
  const terkunci = () => status !== 'diajukan';

  document.addEventListener('input', e => {
    if (!e.target.classList.contains('rp')) return;
    const a = e.target.value.replace(/\D/g, '').slice(0, 15);
    e.target.value = a ? Number(a).toLocaleString('id-ID') : '';
  });

  // ---------- Langkah 1: produk ----------
  function infoBatas() {
    const p = master.produk.find(x => x.kd_skema === $('produk').value);
    $('batas-info').textContent = p ? `Batas produk: plafon ${rp(p.plaf_min)} - ${Number(p.plaf_max) > 0 ? rp(p.plaf_max) : 'tanpa batas'}, bunga ${+(Number(p.skbg_min) / 12).toFixed(4)}-${+(Number(p.skbg_max) / 12).toFixed(4)}% per bulan, tenor ${parseInt(p.jkwt_min)}-${parseInt(p.jkwt_max)} bulan. Di luar batas = ditolak sistem.` : '';
  }
  $('produk').addEventListener('change', infoBatas);
  // ambil koordinat dari perangkat (opsional; wajib HTTPS dan izin lokasi)
  function ambilLokasi(latEl, lngEl, info) {
    if (!navigator.geolocation) { info.textContent = 'Peramban tidak mendukung lokasi. Boleh dikosongkan.'; return; }
    info.textContent = 'Mengambil lokasi...';
    navigator.geolocation.getCurrentPosition(p => {
      latEl.value = p.coords.latitude.toFixed(6); lngEl.value = p.coords.longitude.toFixed(6);
      info.textContent = `Lokasi terambil, akurasi sekitar ${Math.round(p.coords.accuracy)} m.`;
    }, e => { info.textContent = e.code === 1 ? 'Izin lokasi ditolak. Boleh dikosongkan.' : 'Lokasi tidak tersedia. Boleh dikosongkan.'; }, { enableHighAccuracy: true, timeout: 15000 });
  }
  $('lokasi-pemohon').addEventListener('click', () => ambilLokasi($('latitude'), $('longitude'), $('lokasi-pemohon-info')));

  // rincian biaya rumah tangga menentukan total Biaya hidup; kebutuhan kredit = modal - dana sendiri
  const RH = ['hp', 'listrik', 'makan', 'pendidikan', 'wifi', 'bbm', 'lain'];
  function syncHidup() {
    const s = RH.reduce((t, k) => t + angka('rh-' + k), 0);
    if (s > 0) { setRp('hidup', s); $('hidup').readOnly = true; } else $('hidup').readOnly = false;
    tabelPenghasilan();
  }
  function infoKebutuhan() {
    const m = angka('kebutuhan-modal'), d = angka('dana-sendiri');
    $('kebutuhan-info').textContent = m ? `Kekurangan kebutuhan kredit: ${rp(Math.max(m - d, 0))} (plafon pengajuan ${rp(angka('plafon'))})` : '';
  }
  RH.forEach(k => $('rh-' + k).addEventListener('input', syncHidup));
  ['kebutuhan-modal', 'dana-sendiri', 'plafon'].forEach(k => $(k).addEventListener('input', infoKebutuhan));

  // produk CBS mengunci metode bunga
  const METODE_CBS = { berjangka_tetap: 'bullet', angsuran_efektif: 'anuitas' };
  $('produk-cbs').addEventListener('change', () => { $('metode').value = METODE_CBS[$('produk-cbs').value] || ''; });

  // ---------- Langkah 2: SLIK (IDEB) ----------
  const bln6 = v => (v && String(v).length >= 6) ? String(v).slice(0, 6) : '';
  const fmtBln = v => v.slice(4, 6) + '/' + v.slice(0, 4);
  function tglIdeb(v) { v = String(v || ''); return v.length >= 8 ? new Date(+v.slice(0, 4), +v.slice(4, 6) - 1, +v.slice(6, 8)) : null; }
  function perkiraanCicilan(f) {   // flat: plafon awal / tenor + plafon awal x bunga / 12
    const baki = Number(f.bakiDebet) || 0, plafon = Number(f.plafonAwal) || 0, suku = (Number(f.sukuBungaImbalan) || 0) / 100;
    const mulai = tglIdeb(f.tanggalAwalKredit), jt = tglIdeb(f.tanggalJatuhTempo), now = new Date();
    if (!jt || jt <= now) return Math.round(baki * suku / 12);
    const bulan = (a, b) => (b.getFullYear() - a.getFullYear()) * 12 + b.getMonth() - a.getMonth();
    const tenor = mulai ? bulan(mulai, jt) : 0;
    if (tenor > 0 && plafon > 0) return Math.round(plafon / tenor + plafon * suku / 12);
    return Math.round(baki / Math.max(1, bulan(now, jt)) + baki * suku / 12);
  }
  function parseIdeb(teks, namaFile) {
    const d = JSON.parse(teks), ind = d.individual;
    if (!ind || !ind.dataPokokDebitur || !ind.dataPokokDebitur.length) throw new Error('Struktur JSON tidak sesuai (dataPokokDebitur tidak ditemukan)');
    const m = [...ind.dataPokokDebitur].sort((a, b) => b.tanggalUpdate.localeCompare(a.tanggalUpdate))[0];
    const batas = new Date(); batas.setMonth(batas.getMonth() - WINDOW_BULAN);
    const batasStr = batas.getFullYear() + String(batas.getMonth() + 1).padStart(2, '0');
    const histori = [];
    const fasilitas = ((ind.fasilitas && ind.fasilitas.kreditPembiayan) || []).map(f => {
      const aktif = (f.kondisi || '') === '00';
      for (let i = 1; i <= 24; i++) {
        const n = String(i).padStart(2, '0'), bln = bln6(f['tahunBulan' + n]), kol = Number(f['tahunBulan' + n + 'Kol']);
        if (bln && bln >= batasStr && kol >= 2) histori.push({ ljk: f.ljkKet || '', bulan: bln, kol, hari: Number(f['tahunBulan' + n + 'Ht']) || 0 });
      }
      return { ljk: f.ljkKet || '', jenis: f.jenisKreditPembiayaanKet || '', no_akad: f.noAkadAwal || '', plafon: Number(f.plafonAwal) || 0, baki: Number(f.bakiDebet) || 0,
        bunga: Number(f.sukuBungaImbalan) || 0, jatuh_tempo: String(f.tanggalJatuhTempo || ''), kualitas: Number(f.kualitas) || 1, hari: Number(f.jumlahHariTunggakan) || 0,
        aktif, dihitung: aktif && (Number(f.bakiDebet) || 0) > 0, cicilan: perkiraanCicilan(f) };
    });
    histori.sort((x, y) => y.kol - x.kol || y.hari - x.hari || y.bulan.localeCompare(x.bulan));
    return { ada: true, nik: m.noIdentitas, nama: m.namaDebitur, file: namaFile, nomor_laporan: ind.nomorLaporan || '', posisi_data: ind.posisiDataTerakhir || '', fasilitas, terjelek: histori.slice(0, 5) };
  }
  function hitungTotalSlik() {
    if (!slik) { $('cicilan-info').textContent = rp(0); $('baki-info').textContent = rp(0); $('kol-info').textContent = '1'; return; }
    document.querySelectorAll('#slik-tabel tr[data-i]').forEach(tr => {
      const f = slik.fasilitas[tr.dataset.i];
      f.dihitung = tr.querySelector('input[type=checkbox]').checked;
      f.cicilan = Number(tr.querySelector('.rp').value.replace(/\D/g, '')) || 0;
    });
    const dipakai = slik.fasilitas.filter(f => f.dihitung);
    $('cicilan-info').textContent = rp(dipakai.reduce((s, f) => s + f.cicilan, 0));
    $('baki-info').textContent = rp(dipakai.reduce((s, f) => s + f.baki, 0));
    $('kol-info').textContent = String(slik.terjelek.length ? Math.max(...slik.terjelek.map(t => t.kol)) : 1);
  }
  function tampilSlik() {
    const th = (...t) => el('tr', {}, ...t.map(x => el('th', { textContent: x })));
    const rows = slik.fasilitas.map((f, i) => {
      const cb = el('input', { type: 'checkbox', checked: f.dihitung, disabled: terkunci() });
      const ci = el('input', { className: 'rp', inputMode: 'numeric', value: f.cicilan.toLocaleString('id-ID'), disabled: terkunci() });
      const jt = f.jatuh_tempo.length >= 8 ? f.jatuh_tempo.slice(6, 8) + '/' + f.jatuh_tempo.slice(4, 6) + '/' + f.jatuh_tempo.slice(0, 4) : '-';
      const tr = el('tr', {}, el('td', {}, cb), el('td', { textContent: f.ljk }), el('td', { textContent: f.jenis }), el('td', { textContent: rp(f.baki), style: 'text-align:right' }),
        el('td', { textContent: jt }), el('td', { textContent: 'Kol ' + f.kualitas + (f.aktif ? '' : ' (nonaktif)') }), el('td', {}, ci));
      tr.dataset.i = i; return tr;
    });
    $('slik-tabel').replaceChildren(el('thead', {}, th('Hitung', 'Bank', 'Jenis', 'Baki debet', 'Jatuh tempo', 'Kualitas', 'Cicilan/bulan')), el('tbody', {}, ...rows));
    $('slik-terjelek').replaceChildren(el('b', { textContent: `5 riwayat kolektibilitas terburuk (${WINDOW_BULAN} bulan terakhir)` }),
      ...(slik.terjelek.length ? slik.terjelek.map(t => el('div', { textContent: `${t.ljk} · ${fmtBln(t.bulan)} · Kol ${t.kol} · ${t.hari} hari` })) : [el('div', { textContent: 'Tidak ada riwayat dengan kolektibilitas di atas 1.' })]));
    hitungTotalSlik();
  }
  $('slik-tabel').addEventListener('input', hitungTotalSlik);
  $('slik-tabel').addEventListener('change', hitungTotalSlik);
  $('tanpa-slik').addEventListener('change', e => {
    $('slik-area').hidden = e.target.checked;
    if (e.target.checked) { slik = null; $('slik-file').value = ''; $('slik-info').textContent = ''; $('slik-tabel').replaceChildren(); $('slik-terjelek').replaceChildren(); hitungTotalSlik(); }
  });
  $('slik-file').addEventListener('change', e => {
    const f = e.target.files[0]; if (!f) return;
    slik = null; const info = $('slik-info'); const r = new FileReader();
    r.onload = () => {
      try {
        const p = parseIdeb(r.result, f.name);
        if ($('nik').value && p.nik !== $('nik').value) throw new Error('NIK di file SLIK (' + p.nik + ') berbeda dengan NIK pemohon.');
        slik = p; info.textContent = `${p.nama} · ${p.fasilitas.length} fasilitas · posisi data ${p.posisi_data}`; tampilSlik();
      } catch (x) { info.textContent = 'Gagal membaca file: ' + x.message; $('slik-tabel').replaceChildren(); $('slik-terjelek').replaceChildren(); hitungTotalSlik(); }
    };
    r.onerror = () => info.textContent = 'Gagal membaca file.';
    r.readAsText(f);
  });

  // ---------- Langkah 3: wawancara ----------
  async function muatKriteria() {
    const box = $('kualitas'); box.textContent = 'Memuat kriteria...'; kriteriaMuat = false;
    try {
      const list = (await minta('kriteria', { id: analisaId })).kriteria || [];
      if (!list.length) { box.textContent = 'Template wawancara untuk produk ini belum diatur oleh Admin.'; return; }
      box.replaceChildren(); const grup = {};
      list.forEach(k => (grup[k.section] = grup[k.section] || []).push(k));
      Object.entries(grup).forEach(([sec, ks]) => {
        box.append(el('h3', { textContent: sec }));
        ks.forEach(k => {
          const s = el('select', { id: 'kr' + k.id, disabled: terkunci() }, el('option', { value: '', textContent: '- Pilih -' }));
          s.dataset.id = k.id;
          k.pilihan.forEach(p => s.append(el('option', { value: p.id, textContent: p.label })));
          if (jawaban[k.id]) s.value = String(jawaban[k.id]);
          box.append(el('label', { htmlFor: s.id, textContent: k.parameter }), s);
        });
      });
      kriteriaMuat = true;
    } catch (x) { box.replaceChildren(el('span', { textContent: pesan(x) + ' ' }), el('button', { type: 'button', textContent: 'Coba lagi', onclick: muatKriteria })); }
  }

  // ---------- Langkah 4: agunan ----------
  const URL_FOTO = p => 'foto.php?f=' + encodeURIComponent(p);
  const FOTO_MAKS = 10, FOTO_MAKS_BYTE = 12 * 1024 * 1024;
  function zonaFoto(baris, v) {   // dropzone per agunan; aktif setelah agunan tersimpan (punya id)
    const info = el('div', { className: 'bantu' }), thumbs = el('div');
    const input = el('input', { type: 'file', accept: 'image/*', multiple: true, hidden: true });
    const kotak = el('div', { className: 'dropzone', style: 'border:2px dashed #bbb;border-radius:8px;padding:12px;text-align:center;cursor:pointer' });
    const aktif = () => Number(baris.dataset.id) > 0 && !terkunci();
    const tambahThumb = f => {
      const s = el('span', { style: 'position:relative;display:inline-block;margin:4px' }, el('img', { src: URL_FOTO(f.path), width: 80, alt: 'Foto agunan' }));
      if (!terkunci()) {
        const x = el('button', { type: 'button', textContent: '×', title: 'Hapus foto', className: 'edit-only', style: 'position:absolute;top:0;right:0' });
        x.addEventListener('click', async () => {
          if (!confirm('Hapus foto ini?')) return;
          try { await minta('foto_hapus', { id: analisaId, id_foto: f.id }); s.remove(); } catch (e) { info.textContent = pesan(e); }
        });
        s.append(x);
      }
      thumbs.append(s);
    };
    (v.fotos || []).forEach(tambahThumb);
    kotak.textContent = terkunci() ? 'Foto agunan' : (Number(baris.dataset.id) > 0 ? 'Seret foto ke sini, atau klik untuk memilih (maks. ' + FOTO_MAKS + ')' : 'Simpan agunan dulu (tombol "Simpan agunan") untuk mengunggah foto.');
    kotak.style.opacity = aktif() ? 1 : 0.5;
    async function unggah(files) {
      if (!aktif()) return;
      for (const f of files) {
        if (!f.type.startsWith('image/')) { info.textContent = f.name + ': bukan gambar.'; continue; }
        if (f.size > FOTO_MAKS_BYTE) { info.textContent = f.name + ': lebih dari 12 MB.'; continue; }
        if (thumbs.children.length >= FOTO_MAKS) { info.textContent = 'Maksimal ' + FOTO_MAKS + ' foto per agunan.'; break; }
        info.textContent = 'Mengunggah ' + f.name + '...';
        const fd = new FormData(); fd.set('_csrf', $('csrf').value); fd.set('id', analisaId); fd.set('id_agunan', baris.dataset.id); fd.set('foto', f);
        try {
          const res = await fetch('api/api_foto_agunan.php', { method: 'POST', body: fd }); const j = await res.json();
          if (!res.ok || j.error) throw new Error(j.error || 'Gagal mengunggah.');
          tambahThumb(j.foto); info.textContent = '';
        } catch (e) { info.textContent = f.name + ': ' + pesan(e); }
      }
    }
    kotak.addEventListener('click', () => { if (aktif()) input.click(); });
    kotak.addEventListener('dragover', e => { e.preventDefault(); });
    kotak.addEventListener('drop', e => { e.preventDefault(); unggah([...(e.dataTransfer ? e.dataTransfer.files : [])]); });
    input.addEventListener('change', () => { unggah([...input.files]); input.value = ''; });
    return el('div', { style: 'grid-column:1/-1' }, kotak, input, info, thumbs);
  }
  const PEN_ANGKA = [['luas_tanah', 'Luas tanah (m²)'], ['pasar_tanah', 'Harga pasar tanah (Rp/m²)'], ['njop_tanah', 'NJOP tanah (Rp/m²)'],
                     ['luas_bangunan', 'Luas bangunan (m²)'], ['pasar_bangunan', 'Harga pasar bangunan (Rp/m²)'], ['njop_bangunan', 'NJOP bangunan (Rp/m²)']];
  const PEN_TEKS = [['bentuk_tanah', 'Bentuk tanah'], ['bentuk_bangunan', 'Bentuk bangunan'], ['penggunaan', 'Digunakan sebagai'], ['penghuni', 'Penghuni saat ini'], ['konstruksi', 'Konstruksi'],
                    ['dinding', 'Dinding'], ['atap', 'Atap'], ['lantai', 'Lantai'], ['rangka', 'Rangka'], ['plafon', 'Plafon'], ['listrik', 'Listrik'], ['air', 'Air'], ['gas', 'Gas'],
                    ['batas_depan', 'Batas depan'], ['batas_belakang', 'Batas belakang'], ['batas_kiri', 'Batas kiri'], ['batas_kanan', 'Batas kanan'],
                    ['market_value', 'Market value agunan'], ['kesimpulan', 'Kesimpulan dan saran']];
  // penilaian jaminan: hanya untuk jenis yang diaktifkan di Setting agunan. Hasil resmi dihitung server (di sini hanya perkiraan).
  function panelPenilaian(f, v) {
    const p = v.penilaian || {}, ip = {};
    const kotak = el('div', { className: 'grid' });
    [...PEN_ANGKA, ...PEN_TEKS].forEach(([k, label]) => {
      const angkaIn = PEN_ANGKA.some(x => x[0] === k);
      ip[k] = angkaIn ? el('input', { type: 'number', min: 0, step: 'any', value: p[k] || '' }) : el('input', { maxLength: k === 'kesimpulan' ? 600 : k === 'market_value' ? 400 : 120, value: p[k] || '' });
      kotak.append(el('div', {}, el('label', { textContent: label }), ip[k]));
    });
    const info = el('p', { className: 'bantu' });
    const panel = el('details', {}, el('summary', { textContent: 'Penilaian jaminan (tanah dan bangunan)' }), kotak, info);
    panel.style.gridColumn = '1 / -1';
    const jn = () => master.jenis_agunan.find(j => j.kode === f.jenis.value);
    const aktif = () => !!jn() && B(jn().pakai_taksasi);
    const val = k => Number(ip[k].value) || 0;
    function hitung() {
      panel.hidden = !aktif(); if (!aktif()) { f.nilai.readOnly = false; return; }
      const pct = Number(jn().pasar_pct) || 90, sm = Number(jn().safety_margin_pct) || 0;
      const h = (l, ps, nj) => Math.floor(l * (ps + ps * pct / 100 + nj) / 3);
      const t = h(val('luas_tanah'), val('pasar_tanah'), val('njop_tanah')), b = h(val('luas_bangunan'), val('pasar_bangunan'), val('njop_bangunan'));
      info.textContent = t + b > 0 ? `Taksasi ${rp(t + b)} (tanah ${rp(t)} + bangunan ${rp(b)}), rata-rata harga pasar, ${pct}% harga pasar, dan NJOP. Lending limit ${rp(Math.floor((t + b) * sm / 100))} (${sm}%). Nilai agunan terisi otomatis.` : `Isi luas dan harga untuk menghitung nilai agunan otomatis (pasar, ${pct}% pasar, NJOP). Boleh dikosongkan dan nilai diketik langsung.`;
      f.nilai.readOnly = t + b > 0; if (t + b > 0) { setRpEl(f.nilai, t + b); totalAgunan(); }
    }
    Object.values(ip).forEach(i => i.addEventListener('input', hitung)); f.jenis.addEventListener('change', hitung);
    if (terkunci()) Object.values(ip).forEach(i => i.disabled = true);
    panel._ambil = () => aktif() ? Object.fromEntries(Object.entries(ip).map(([k, i]) => [k, i.value.trim()])) : null;
    setTimeout(hitung, 0);
    return panel;
  }

  function tambahAgunan(v = {}) {
    const sel = (opsi, nilai) => { const s = el('select', {}, el('option', { value: '', textContent: '- Pilih -' }), ...opsi.map(o => el('option', { value: o.v, textContent: o.t }))); s.value = nilai || ''; return s; };
    const teks = (ph, nilai, maks) => el('input', { placeholder: ph, value: nilai || '', maxLength: maks });
    const f = {
      jenis: sel(master.jenis_agunan.map(j => ({ v: j.kode, t: j.nama })), v.jenis), bukti_milik: teks('Bukti kepemilikan (SHM, BPKB, ...)', v.bukti_milik, 100),
      nomor_agunan: teks('Nomor agunan', v.nomor_agunan, 100), nama_pemilik: teks('Nama pemilik', v.nama_pemilik, 100), lokasi: teks('Lokasi / keterangan', v.lokasi, 250),
      nilai: el('input', { className: 'rp', inputMode: 'numeric', maxLength: 19, placeholder: 'Nilai agunan (Rp)' }),
      latitude: teks('Latitude (opsional)', v.latitude, 12), longitude: teks('Longitude (opsional)', v.longitude, 12),
      kepemilikan: sel(master.hub_pemilik.map(o => ({ v: o, t: o })), v.kepemilikan), jenis_ikat: teks('Jenis pengikatan', v.jenis_ikat, 60), asuransi: teks('Asuransi', v.asuransi, 60),
    };
    if (v.nilai) setRpEl(f.nilai, v.nilai);
    const info = el('span', { className: 'bantu' });
    const lokasi = el('button', { type: 'button', className: 'edit-only', textContent: 'Ambil lokasi', disabled: terkunci() });
    lokasi.addEventListener('click', () => ambilLokasi(f.latitude, f.longitude, info));
    const hapus = el('button', { type: 'button', className: 'edit-only', textContent: 'Hapus agunan', disabled: terkunci() });
    const baris = el('div', { className: 'grid agunan-baris' }, ...Object.values(f), lokasi, info, hapus);
    baris.dataset.id = v.id || '';
    baris._f = f;
    const pnl = panelPenilaian(f, v); baris._pen = pnl._ambil; baris.append(pnl);
    baris.append(zonaFoto(baris, v));
    if (terkunci()) Object.values(f).forEach(x => x.disabled = true);
    f.nilai.addEventListener('input', totalAgunan);
    hapus.addEventListener('click', () => { baris.remove(); totalAgunan(); });
    $('agunan-list').append(baris);
    return baris;
  }
  const setRpEl = (e, v) => { const n = Number(v) || 0; e.value = n ? n.toLocaleString('id-ID') : ''; };
  const barisAgunan = () => [...document.querySelectorAll('.agunan-baris')].map(b => ({
    id: Number(b.dataset.id) || 0, jenis: b._f.jenis.value, bukti_milik: b._f.bukti_milik.value, nomor_agunan: b._f.nomor_agunan.value, nama_pemilik: b._f.nama_pemilik.value,
    lokasi: b._f.lokasi.value, nilai: Number(b._f.nilai.value.replace(/\D/g, '')) || 0, kepemilikan: b._f.kepemilikan.value, jenis_ikat: b._f.jenis_ikat.value, asuransi: b._f.asuransi.value, latitude: b._f.latitude.value.trim(), longitude: b._f.longitude.value.trim(), penilaian: b._pen ? b._pen() : null }));
  const kosong = a => !a.jenis && !a.nilai && !a.nomor_agunan && !a.nama_pemilik && !a.lokasi && !a.bukti_milik;
  function totalAgunan() { const t = barisAgunan().reduce((s, a) => s + a.nilai, 0); $('agunan-total').textContent = t.toLocaleString('id-ID'); return t; }
  $('agunan-tambah').addEventListener('click', () => tambahAgunan());
  $('agunan-simpan').addEventListener('click', async () => {
    galat.textContent = '';
    if (barisAgunan().some(a => !kosong(a) && (!a.jenis || !a.nilai))) { galat.textContent = 'Jenis dan nilai setiap agunan wajib diisi, atau hapus barisnya.'; return; }
    $('agunan-simpan').disabled = true;
    try { await simpanLangkah(4); galat.textContent = ''; } catch (x) { galat.textContent = pesan(x); }
    $('agunan-simpan').disabled = false;
  });

  // ---------- Langkah 5: perkiraan (hasil resmi dihitung server) ----------
  function isiTabel(id, baris) { $(id).replaceChildren(...baris.map(([a, b]) => el('tr', {}, el('td', { textContent: a }), el('td', { textContent: b, style: 'text-align:right' })))); }
  function tabelPenghasilan() {
    const P = angka('plafon'), n = Math.max(1, num('tenor')), i = num('bunga') / 100;   // bunga per bulan
    const angsuran = $('metode').value === 'bullet' ? P * i : ($('metode').value === 'anuitas' && i > 0) ? P * i / (1 - Math.pow(1 + i, -n)) : P / n + P * i;
    const omset = angka('omset'), gross = omset - omset * num('hpp') / 100;
    const cicilan = Number($('cicilan-info').textContent.replace(/\D/g, '')) || 0;
    const net = gross + angka('lain') - angka('hidup') - angka('biaya-lain') - cicilan;
    isiTabel('hitung-ph', [['Laba kotor', rp(gross)], ['Cicilan kredit berjalan (SLIK)', rp(cicilan)], ['Penghasilan bersih', rp(net)], ['Angsuran pengajuan baru', rp(angsuran)],
      ['RPC (penghasilan bersih / angsuran)', angsuran > 0 ? (net / angsuran).toFixed(2) : '-'], ['Sisa setelah angsuran baru', rp(net - angsuran)]]);
    const aset = angka('piutang') + angka('persediaan') + angka('asl') + angka('aset-tetap'), pasiva = angka('kewajiban') + angka('ekuitas');
    $('neraca-info').textContent = `Total aset ${rp(aset)} · kewajiban + ekuitas ${rp(pasiva)}` + (aset !== pasiva ? ` · selisih ${rp(aset - pasiva)} (neraca asumsi, tidak memblokir)` : ' · seimbang');
  }
  document.querySelector('[data-langkah="5"]').addEventListener('input', tabelPenghasilan);

  // ---------- Langkah 7: hasil dari server ----------
  async function muatHasil() {
    $('hasil-judul').textContent = 'Memuat hasil...'; $('hasil-ringkas').textContent = ''; $('hasil-tabel').replaceChildren(); $('deviasi-box').hidden = true;
    try { tampilHasil(await minta('hasil', { id: analisaId })); }
    catch (x) { $('hasil-judul').textContent = 'Hasil belum dapat dimuat'; galat.textContent = pesan(x); }
  }
  function tampilHasil(r) {
    const diterima = r.keputusan === 'diterima';
    $('hasil-judul').textContent = (diterima ? 'LOLOS PENILAIAN SISTEM (menunggu opini risiko dan keputusan komite)' : 'TIDAK LOLOS (DITOLAK SISTEM)') + (r.tersimpan ? '' : ' (pratinjau, belum disimpan)');
    const ks = r.ringkas ? `Angsuran ${rp(r.ringkas.angsuran)} · RPC ${r.ringkas.rpc ?? '-'} · IDIR ${r.ringkas.idir ?? '-'}%\n` : '';
    const kl = r.kelayakan && r.kelayakan.tersedia ? `Skor wawancara ${r.kelayakan.total_nilai} (rating ${r.kelayakan.rating || '-'}; makin tinggi makin baik)\n` : '';
    $('hasil-ringkas').textContent = ks + kl + (r.alasan || '');
    const th = el('tr', {}, ...['Status', 'Parameter', 'Nilai', 'Syarat', 'Keterangan'].map(x => el('th', { textContent: x })));
    const rows = (r.rows || []).map(x => el('tr', {}, el('td', { textContent: x.status, style: 'font-weight:600;color:' + (x.status === 'PASS' ? '#1a7f4b' : '#b3261e') }),
      el('td', { textContent: x.nama_param || x.nama }), el('td', { textContent: x.nilai }), el('td', { textContent: x.kriteria }), el('td', { textContent: x.keterangan || '' })));
    $('hasil-tabel').replaceChildren(el('thead', {}, th), el('tbody', {}, ...rows));
    $('deviasi-box').hidden = !(r.tersimpan && status === 'ditolak');
    ubahTombol();
  }
  $('deviasi-kirim').addEventListener('click', async () => {
    const alasan = $('deviasi-alasan').value.trim();
    if (alasan.length < 10) { galat.textContent = 'Alasan deviasi minimal 10 karakter.'; return; }
    $('deviasi-kirim').disabled = true; galat.textContent = '';
    try { await minta('deviasi_ajukan', { id: analisaId, alasan }); status = 'diperiksa'; $('deviasi-box').hidden = true; $('hasil-judul').textContent = 'DEVIASI DIAJUKAN (status: diperiksa)'; }
    catch (x) { galat.textContent = pesan(x); }
    $('deviasi-kirim').disabled = false;
  });

  // ---------- simpan per langkah ----------
  function payload(l) {
    if (l === 1) return { nik: $('nik').value.trim(), nama: $('nama').value.trim(), hp: $('hp').value.trim(), pekerjaan: $('pekerjaan').value.trim(), alamat: $('alamat').value.trim(),
      tujuan: $('tujuan').value.trim(), plafon: angka('plafon'), tenor: num('tenor'), bunga: Math.round(num('bunga') * 12 * 10000) / 10000, metode: $('metode').value, produk_cbs: $('produk-cbs').value,
      latitude: $('latitude').value.trim(), longitude: $('longitude').value.trim(), kontak_nama: $('kontak-nama').value.trim(), kontak_hubungan: $('kontak-hubungan').value.trim(), kontak_hp: $('kontak-hp').value.trim(),
      nota: { tempat_lahir: $('tempat-lahir').value.trim(), tgl_lahir: $('tgl-lahir').value, nama_usaha: $('nama-usaha').value.trim(), hubungan_bank: $('hubungan-bank').value } };
    if (l === 2) { hitungTotalSlik(); return slik ? { ada: true, file: slik.file, nomor_laporan: slik.nomor_laporan, posisi_data: slik.posisi_data, fasilitas: slik.fasilitas, terjelek: slik.terjelek } : { ada: false }; }
    if (l === 3) return { jawaban: [...document.querySelectorAll('#kualitas select')].map(s => ({ id_set_kualitatif: Number(s.dataset.id), id_narasi: Number(s.value) })) };
    if (l === 4) return { agunan: barisAgunan().filter(a => !kosong(a)) };
    if (l === 5) return { omset: angka('omset'), hpp_persen: num('hpp'), penghasilan_lain: angka('lain'), biaya_hidup: angka('hidup'), biaya_lain: angka('biaya-lain'),
      piutang: angka('piutang'), persediaan: angka('persediaan'), aset_lancar_lain: angka('asl'), aset_tetap: angka('aset-tetap'), total_kewajiban: angka('kewajiban'), ekuitas: angka('ekuitas'),
      nota: { kebutuhan_modal: angka('kebutuhan-modal'), dana_sendiri: angka('dana-sendiri'), rincian_hidup: Object.fromEntries(RH.map(k => [k, angka('rh-' + k)])) } };
    if (l === 6) return { rekomendasi: $('rekom').value.trim(), nota: { aspek_usaha: $('aspek-usaha').value.trim(), aspek_keluarga: $('aspek-keluarga').value.trim(), trade_checking: $('trade-checking').value.trim(), usulan_provisi: $('usulan-provisi').value, usulan_admin: $('usulan-admin').value } };
  }
  async function simpanLangkah(l) {
    if (l === 1 && !analisaId) {
      const r = await minta('buat', { kd_skema: $('produk').value, data: payload(1) });
      analisaId = r.id; $('kode-badge').textContent = '· ' + r.kode; $('produk').disabled = true;
    } else {
      await minta('simpan_langkah', { id: analisaId, langkah: l, data: payload(l) });
    }
    if (l === 4) await muatUlangAgunan();   // ambil id baris agunan agar simpan berikutnya memperbarui, bukan menggandakan
  }
  async function muatUlangAgunan() {
    const a = (await minta('ambil', { id: analisaId })).analisa;
    $('agunan-list').replaceChildren(); (a.agunan || []).forEach(g => tambahAgunan({ ...g })); totalAgunan();
  }

  // ---------- navigasi & validasi ----------
  function periksa() {
    const s = seksi[langkah - 1];
    for (const e of s.querySelectorAll('input:not([type=file]):not([type=checkbox]), select, textarea')) {
      if (e.closest('[hidden]') && e.closest('[hidden]') !== s) continue;
      if (e.closest('.agunan-baris') || e.closest('#slik-tabel') || e.closest('#kualitas')) continue;
      const lbl = e.labels && e.labels[0] ? e.labels[0].textContent.replace(' *', '') : 'Isian';
      if (e.hasAttribute('data-wajib') && e.value.trim() === '') return lbl + ' wajib diisi.';
      if (!e.checkValidity()) return lbl + ' tidak valid.';
    }
    if (langkah === 1) { if (!/^\d{16}$/.test($('nik').value)) return 'NIK harus 16 digit.'; if (!angka('plafon')) return 'Plafon harus lebih dari 0.'; }
    if (langkah === 2 && !$('tanpa-slik').checked && !slik) return 'Upload file SLIK, atau centang "Tidak ada data SLIK".';
    if (langkah === 3) {
      if (!kriteriaMuat) return 'Kriteria wawancara belum termuat.';
      if ([...document.querySelectorAll('#kualitas select')].some(x => !x.value)) return 'Masih ada kriteria yang belum dijawab.';
    }
    if (langkah === 4 && barisAgunan().some(a => !kosong(a) && (!a.jenis || !a.nilai))) return 'Jenis dan nilai setiap agunan wajib diisi, atau hapus barisnya.';
    if (langkah === 5 && !angka('omset')) return 'Omset / penghasilan utama wajib diisi.';
    if (langkah === 6 && $('rekom').value.trim().length < 10) return 'Narasi rekomendasi minimal 10 karakter.';
    return '';
  }
  function ubahTombol() {
    kembali.hidden = langkah === 1;
    lanjut.hidden = langkah === 7 && terkunci();
    baru.hidden = !(langkah === 7 && terkunci());
    lanjut.textContent = langkah === 7 ? 'Simpan & finalkan analisa' : (terkunci() ? 'Berikutnya' : 'Simpan & lanjut');
  }
  function tampil(n) {
    langkah = n; galat.textContent = '';
    seksi.forEach((s, i) => s.hidden = i !== n - 1); tanda.forEach((t, i) => t.classList.toggle('on', i === n - 1));
    if (n === 3 && !kriteriaMuat) muatKriteria();
    if (n === 4 && !document.querySelector('.agunan-baris') && !terkunci()) tambahAgunan();
    if (n === 5) tabelPenghasilan();
    if (n === 7) muatHasil();
    ubahTombol(); window.scrollTo(0, 0);
  }
  function kunciTampilan() {
    document.querySelectorAll('#wizard input, #wizard select, #wizard textarea, #wizard .edit-only').forEach(e => { if (e.id !== 'csrf' && e.id !== 'deviasi-alasan') e.disabled = true; });
  }
  lanjut.addEventListener('click', async () => {
    if (langkah === 7 && !terkunci()) return finalkan();
    if (terkunci()) return tampil(Math.min(7, langkah + 1));
    const salah = periksa(); if (salah) { galat.textContent = salah; return; }
    lanjut.disabled = kembali.disabled = true; galat.textContent = '';
    try { await simpanLangkah(langkah); tampil(langkah + 1); }
    catch (x) { galat.textContent = pesan(x); }
    lanjut.disabled = kembali.disabled = false;
  });
  async function finalkan() {
    lanjut.disabled = kembali.disabled = true; galat.textContent = '';
    try { const r = await minta('final', { id: analisaId }); status = r.status || r.keputusan; kunciTampilan(); tampilHasil(r); }
    catch (x) { galat.textContent = pesan(x); }
    lanjut.disabled = kembali.disabled = false;
  }
  kembali.addEventListener('click', () => tampil(langkah - 1));
  baru.addEventListener('click', () => location.reload());

  // ---------- lanjutkan analisa ----------
  async function bukaAnalisa(id) {
    try {
      const a = (await minta('ambil', { id })).analisa;
      analisaId = Number(a.id); status = a.status; $('kode-badge').textContent = '· ' + a.kode;
      $('produk').value = a.kd_skema; $('produk').disabled = true; infoBatas();
      ['nik', 'nama', 'hp', 'pekerjaan', 'alamat', 'tujuan'].forEach(k => $(k).value = a[k] || '');
      setRp('plafon', a.plafon); $('tenor').value = a.tenor; $('bunga').value = +(Number(a.bunga) / 12).toFixed(4); $('produk-cbs').value = a.produk_cbs || ''; $('metode').value = a.metode;
      $('latitude').value = a.latitude ?? ''; $('longitude').value = a.longitude ?? '';
      const kb = (a.keputusan || []).filter(k => k.jenis === 'kembalikan').pop();
      $('info-kembali').textContent = kb && a.status === 'diajukan' ? `Dikembalikan komite (${kb.oleh || '-'}): ${kb.alasan}` : '';
      $('kontak-nama').value = a.kontak_nama || ''; $('kontak-hubungan').value = a.kontak_hubungan || ''; $('kontak-hp').value = a.kontak_hp || '';
      if (B(a.slik_ada)) {
        slik = { ada: true, file: a.slik_file, nomor_laporan: a.slik_nomor_laporan, posisi_data: a.slik_posisi_data, nama: a.nama,
          fasilitas: (a.slik_fasilitas || []).map(f => ({ ljk: f.ljk, jenis: f.jenis, no_akad: f.no_akad, plafon: Number(f.plafon), baki: Number(f.baki_debet), bunga: Number(f.suku_bunga) || 0,
            jatuh_tempo: f.jatuh_tempo || '', kualitas: Number(f.kualitas) || 1, hari: Number(f.hari_tunggakan) || 0, aktif: B(f.aktif), dihitung: B(f.dihitung), cicilan: Number(f.cicilan) || 0 })),
          terjelek: (a.slik_terjelek || []).map(t => ({ ljk: t.ljk, bulan: t.tahun_bulan, kol: Number(t.kol), hari: Number(t.hari_tunggakan) || 0 })) };
        $('slik-info').textContent = `${a.slik_file || 'SLIK'} · ${slik.fasilitas.length} fasilitas · posisi data ${a.slik_posisi_data || '-'}`; tampilSlik();
      } else if ((Number(a.langkah_selesai) || 0) >= 2) { $('tanpa-slik').checked = true; $('slik-area').hidden = true; hitungTotalSlik(); }
      jawaban = {}; (a.kualitatif || []).forEach(k => { jawaban[k.id_set_kualitatif] = Number(k.id_narasi); });
      (a.agunan || []).forEach(g => tambahAgunan({ ...g })); totalAgunan();
      [['omset', a.omset], ['lain', a.penghasilan_lain], ['hidup', a.biaya_hidup], ['biaya-lain', a.biaya_lain], ['piutang', a.piutang], ['persediaan', a.persediaan], ['asl', a.aset_lancar_lain],
       ['aset-tetap', a.aset_tetap], ['kewajiban', a.total_kewajiban], ['ekuitas', a.ekuitas]].forEach(([id, v]) => setRp(id, v));
      $('hpp').value = Number(a.hpp_persen) || 0; $('rekom').value = a.rekomendasi_ao || '';
      const n = a.nota || {};
      $('tempat-lahir').value = n.tempat_lahir || ''; $('tgl-lahir').value = n.tgl_lahir || ''; $('nama-usaha').value = n.nama_usaha || ''; $('hubungan-bank').value = n.hubungan_bank || '';
      setRp('kebutuhan-modal', n.kebutuhan_modal); setRp('dana-sendiri', n.dana_sendiri); RH.forEach(k => setRp('rh-' + k, (n.rincian_hidup || {})[k]));
      $('aspek-usaha').value = n.aspek_usaha || ''; $('aspek-keluarga').value = n.aspek_keluarga || ''; $('trade-checking').value = n.trade_checking || '';
      $('usulan-provisi').value = n.usulan_provisi ?? ''; $('usulan-admin').value = n.usulan_admin ?? '';
      syncHidup(); infoKebutuhan();
      if (terkunci()) kunciTampilan();
      tampil(terkunci() ? 7 : Math.min(7, (Number(a.langkah_selesai) || 0) + 1));
    } catch (x) { galat.textContent = pesan(x); }
  }
  // ---------- mulai ----------
  (async () => {
    try {
      master = await minta('master');
      $('produk').replaceChildren(el('option', { value: '', textContent: 'Pilih' }), ...master.produk.map(p => el('option', { value: p.kd_skema, textContent: `${p.kd_skema} - ${p.nm_skema}` })));
    } catch (x) { $('produk').replaceChildren(el('option', { value: '', textContent: 'Gagal memuat produk, muat ulang halaman' })); galat.textContent = pesan(x); }
    const idAwal = Number(new URLSearchParams(location.search).get('id')) || 0;
    if (idAwal) await bukaAnalisa(idAwal);
  })();
})();