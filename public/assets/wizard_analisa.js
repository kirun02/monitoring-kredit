(() => {
  // Aturan PRATINJAU di browser. CONTOH: samakan dengan SOP dan backend (backend yang menentukan saat Simpan).
  const RPC_MIN = 1.5, LTV_MAKS = 70;
  const WINDOW_BULAN = 24; // riwayat kolektibilitas yang dilihat (12 atau 24). Kebijakan kantor.
  const JENIS_AGUNAN = ['Tanah / bangunan', 'Kendaraan', 'Deposito / tabungan', 'Emas', 'Lainnya'];

  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const angka = id => Number($(id).value.replace(/\D/g, '')) || 0;
  const num = id => Number($(id).value) || 0;
  const seksi = [...document.querySelectorAll('#wizard [data-langkah]')];
  const tanda = [...document.querySelectorAll('#wizard .langkah > div')];
  const galat = $('galat'), lanjut = $('lanjut'), kembali = $('kembali'), baru = $('baru');
  let langkah = 1, tersimpan = false, slik = null, kriteria = null, kualitasMuat = false;
  let draftId = 0, antrean = Promise.resolve(), jawabanTertunda = {};

  function el(tag, props = {}, ...anak) {
    const e = Object.assign(document.createElement(tag), props);
    anak.forEach(a => e.append(a));
    return e;
  }
  async function minta(aksi, data) {
    const fd = new FormData();
    fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    Object.entries(data || {}).forEach(([k, v]) => fd.set(k, JSON.stringify(v)));
    const res = await fetch('api/api_wiz_analisa.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server.' : e.message;

  // ---------- format Rupiah ----------
  document.addEventListener('input', e => {
    if (!e.target.classList.contains('rp')) return;
    const a = e.target.value.replace(/\D/g, '').slice(0, 15);
    e.target.value = a ? Number(a).toLocaleString('id-ID') : '';
  });

  // ---------- SLIK (IDEB) ----------
  const bln6 = v => (v && String(v).length >= 6) ? String(v).slice(0, 6) : '';
  const fmtBln = v => v.slice(4, 6) + '/' + v.slice(0, 4);
  function tglIdeb(v) { v = String(v || ''); return v.length >= 8 ? new Date(+v.slice(0, 4), +v.slice(4, 6) - 1, +v.slice(6, 8)) : null; }

  function parseIdeb(teks, namaFile) {
    const d = JSON.parse(teks), ind = d.individual;
    if (!ind || !ind.dataPokokDebitur || !ind.dataPokokDebitur.length) throw new Error('Struktur JSON tidak sesuai (dataPokokDebitur tidak ditemukan)');
    const m = [...ind.dataPokokDebitur].sort((a, b) => b.tanggalUpdate.localeCompare(a.tanggalUpdate))[0];
    const mentah = (ind.fasilitas && ind.fasilitas.kreditPembiayan) || [];
    const batas = new Date(); batas.setMonth(batas.getMonth() - WINDOW_BULAN);
    const batasStr = batas.getFullYear() + String(batas.getMonth() + 1).padStart(2, '0');
    const histori = [];
    const fasilitas = mentah.map(f => {
      const aktif = (f.kondisi || '') === '00';
      for (let i = 1; i <= 24; i++) {
        const n = String(i).padStart(2, '0'), bln = bln6(f['tahunBulan' + n]), kol = Number(f['tahunBulan' + n + 'Kol']);
        if (bln && bln >= batasStr && kol >= 2) histori.push({ ljk: f.ljkKet || '', bulan: bln, kol, hari: Number(f['tahunBulan' + n + 'Ht']) || 0 });
      }
      return { ljk: f.ljkKet || '', jenis: f.jenisKreditPembiayaanKet || '', no_akad: f.noAkadAwal || '',
        plafon: Number(f.plafonAwal) || 0, baki: Number(f.bakiDebet) || 0, bunga: Number(f.sukuBungaImbalan) || 0,
        jatuh_tempo: String(f.tanggalJatuhTempo || ''), kualitas: Number(f.kualitas) || 1, hari: Number(f.jumlahHariTunggakan) || 0,
        aktif, dihitung: aktif, cicilan: perkiraanCicilan(f) };
    });
    histori.sort((x, y) => y.kol - x.kol || y.hari - x.hari || y.bulan.localeCompare(x.bulan));
    return { nik: m.noIdentitas, nama: m.namaDebitur, file: namaFile, nomor_laporan: ind.nomorLaporan || '',
      posisi_data: ind.posisiDataTerakhir || '', fasilitas, terjelek: histori.slice(0, 5) };
  }
  // Perkiraan angsuran FLAT: plafon awal / tenor + plafon awal x bunga / 12 (tenor = tanggal mulai sampai jatuh tempo).
  // Tanpa data tanggal yang valid: baki / sisa bulan + bunga bulanan. Jatuh tempo lewat: bunga bulanan saja. AO bisa mengoreksi.
  function perkiraanCicilan(f) {
    const baki = Number(f.bakiDebet) || 0, plafon = Number(f.plafonAwal) || 0, suku = (Number(f.sukuBungaImbalan) || 0) / 100;
    const mulai = tglIdeb(f.tanggalAwalKredit), jt = tglIdeb(f.tanggalJatuhTempo), now = new Date();
    if (!jt || jt <= now) return Math.round(baki * suku / 12);
    const bulan = (a, b) => (b.getFullYear() - a.getFullYear()) * 12 + b.getMonth() - a.getMonth();
    const tenor = mulai ? bulan(mulai, jt) : 0;
    if (tenor > 0 && plafon > 0) return Math.round(plafon / tenor + plafon * suku / 12);
    return Math.round(baki / Math.max(1, bulan(now, jt)) + baki * suku / 12);
  }
  function hitungTotalSlik() {
    if (!slik) return;
    let total = 0;
    document.querySelectorAll('#slik-tabel tr[data-i]').forEach(tr => {
      const f = slik.fasilitas[tr.dataset.i];
      f.dihitung = tr.querySelector('input[type=checkbox]').checked;
      f.cicilan = Number(tr.querySelector('.rp').value.replace(/\D/g, '')) || 0;
      if (f.dihitung) total += f.cicilan;
    });
    $('cicilan-lain').value = total.toLocaleString('id-ID');
  }
  function tampilSlik() {
    const th = (...t) => el('tr', {}, ...t.map(x => el('th', { textContent: x })));
    const rows = slik.fasilitas.map((f, i) => {
      const cb = el('input', { type: 'checkbox', checked: f.dihitung, ariaLabel: 'Hitung fasilitas ' + f.ljk });
      const ci = el('input', { className: 'rp', inputMode: 'numeric', value: f.cicilan.toLocaleString('id-ID') });
      const tr = el('tr', {}, el('td', {}, cb), el('td', { textContent: f.ljk }), el('td', { textContent: f.jenis }),
        el('td', { textContent: rp(f.baki), style: 'text-align:right' }),
        el('td', { textContent: f.jatuh_tempo.length >= 8 ? f.jatuh_tempo.slice(6, 8) + '/' + f.jatuh_tempo.slice(4, 6) + '/' + f.jatuh_tempo.slice(0, 4) : '-' }),
        el('td', { textContent: 'Kol ' + f.kualitas + (f.aktif ? '' : ' (nonaktif)') }), el('td', {}, ci));
      tr.dataset.i = i; return tr;
    });
    $('slik-tabel').replaceChildren(el('thead', {}, th('Hitung', 'Bank', 'Jenis', 'Baki debet', 'Jatuh tempo', 'Kualitas', 'Cicilan/bulan')), el('tbody', {}, ...rows));
    $('slik-terjelek').replaceChildren(
      el('b', { textContent: `5 riwayat kolektibilitas terburuk (${WINDOW_BULAN} bulan terakhir)` }),
      ...(slik.terjelek.length ? slik.terjelek.map(t => el('div', { textContent: `${t.ljk} · ${fmtBln(t.bulan)} · Kol ${t.kol} · ${t.hari} hari` }))
                              : [el('div', { textContent: 'Tidak ada riwayat dengan kolektibilitas di atas 1.' })]));
    $('kol').value = String(slik.terjelek.length ? slik.terjelek[0].kol : 1);
    $('cicilan-lain').readOnly = true;
    hitungTotalSlik();
  }
  $('slik-tabel').addEventListener('input', hitungTotalSlik);
  $('slik-tabel').addEventListener('change', hitungTotalSlik);
  $('tanpa-slik').addEventListener('change', e => {
    $('slik-area').hidden = e.target.checked;
    if (e.target.checked) {
      slik = null; $('slik-file').value = ''; $('slik-info').textContent = '';
      $('slik-tabel').replaceChildren(); $('slik-terjelek').replaceChildren();
      $('kol').value = '1'; $('cicilan-lain').value = '0'; $('cicilan-lain').readOnly = false;
    }
  });
  $('slik-file').addEventListener('change', e => {
    const f = e.target.files[0]; if (!f) return;
    const info = $('slik-info'); slik = null;
    const r = new FileReader();
    r.onload = () => {
      try {
        const p = parseIdeb(r.result, f.name);
        if ($('nik').value && p.nik !== $('nik').value) throw new Error('NIK di file SLIK (' + p.nik + ') berbeda dengan NIK pemohon.');
        slik = p; info.textContent = `${p.nama} · ${p.fasilitas.length} fasilitas · posisi data ${p.posisi_data}`;
        tampilSlik();
      } catch (x) { info.textContent = 'Gagal membaca file: ' + x.message; $('slik-tabel').replaceChildren(); $('slik-terjelek').replaceChildren(); }
    };
    r.onerror = () => info.textContent = 'Gagal membaca file.';
    r.readAsText(f);
  });

  // ---------- Kualitas ----------
  function skorKualitas() {
    let t = 0;
    document.querySelectorAll('#kualitas select').forEach(s => { t += Number(s.selectedOptions[0]?.dataset.nilai || 0); });
    $('skor-kualitas').textContent = t; return t;
  }
  async function muatKualitas() {
    const box = $('kualitas'); box.textContent = 'Memuat kriteria...'; kualitasMuat = false;
    try {
      kriteria = (await minta('kriteria')).kriteria || [];
      if (!kriteria.length) { box.textContent = 'Belum ada kriteria kualitas di backend.'; return; }
      box.replaceChildren();
      const grup = {};
      kriteria.forEach(k => (grup[k.section] = grup[k.section] || []).push(k));
      Object.entries(grup).forEach(([sec, list]) => {
        box.append(el('h3', { textContent: sec }));
        list.forEach(k => {
          const s = el('select', { id: 'kr' + k.id }, el('option', { value: '', textContent: '- Pilih -' }));
          s.dataset.id = k.id;
          k.pilihan.forEach(p => { const o = el('option', { value: p.id, textContent: p.label }); o.dataset.nilai = p.nilai; s.append(o); });
          s.addEventListener('change', skorKualitas);
          box.append(el('label', { htmlFor: s.id, textContent: k.parameter }), s);
        });
      });
      Object.entries(jawabanTertunda).forEach(([idK, idN]) => { const sel = $('kr' + idK); if (sel) sel.value = String(idN); });
      skorKualitas();
      kualitasMuat = true;
    } catch (x) {
      box.replaceChildren(el('span', { textContent: pesan(x) + ' ' }), el('button', { type: 'button', textContent: 'Coba lagi', onclick: muatKualitas }));
    }
  }

  // ---------- Agunan (boleh lebih dari satu) ----------
  function tambahAgunan(v = {}) {
    const jenis = el('select', {}, ...JENIS_AGUNAN.map(j => el('option', { value: j, textContent: j })));
    const ket = el('input', { maxLength: 150, placeholder: 'Keterangan (No. sertifikat, plat, dll.)' });
    const nilai = el('input', { className: 'rp', inputMode: 'numeric', maxLength: 19, placeholder: 'Nilai taksiran (Rp)' });
    const hapus = el('button', { type: 'button', textContent: 'Hapus' });
    const baris = el('div', { className: 'grid agunan-baris' }, jenis, ket, nilai, hapus);
    if (v.jenis) jenis.value = v.jenis;
    if (v.keterangan) ket.value = v.keterangan;
    if (v.nilai) nilai.value = v.nilai;
    nilai.addEventListener('input', totalAgunan);
    hapus.addEventListener('click', () => { baris.remove(); totalAgunan(); });
    $('agunan-list').append(baris);
  }
  const dataAgunan = () => [...document.querySelectorAll('.agunan-baris')].map(b => {
    const [j, k, n] = b.querySelectorAll('select, input');
    return { jenis: j.value, keterangan: k.value.trim(), nilai: Number(n.value.replace(/\D/g, '')) || 0 };
  }).filter(a => a.nilai > 0);
  function totalAgunan() { const t = dataAgunan().reduce((s, a) => s + a.nilai, 0); $('agunan-total').textContent = t.toLocaleString('id-ID'); return t; }
  $('agunan-tambah').addEventListener('click', () => tambahAgunan());

  // ---------- Perhitungan ----------
  function hitung() {
    const P = angka('plafon'), n = num('tenor'), i = num('bunga') / 1200;
    const angsuran = ($('metode').value === 'anuitas' && i > 0) ? P * i / (1 - Math.pow(1 + i, -n)) : P / n + P * i;
    const omset = angka('omset'), gross = omset - omset * num('hpp') / 100;
    const kewajiban = angka('cicilan-lain');
    const net = gross + angka('lain') - angka('hidup') - angka('biaya-lain') - kewajiban;
    const rpc = angsuran > 0 ? net / angsuran : 0;
    const agunan = totalAgunan(), kol = Number($('kol').value);
    const ltv = agunan > 0 ? P / agunan * 100 : null;
    const tolak = [], cek = [];
    if (kol >= 3) tolak.push('SLIK kolektibilitas ' + kol);
    if (kol === 2) cek.push('SLIK kolektibilitas 2');
    if (rpc < RPC_MIN) tolak.push(`Kemampuan bayar kurang (RPC ${rpc.toFixed(2)}, minimal ${RPC_MIN})`);
    if (ltv === null) cek.push('Tanpa agunan');
    else if (ltv > LTV_MAKS) cek.push(`Plafon ${Math.round(ltv)}% dari nilai agunan`);
    return { P, angsuran, gross, kewajiban, net, rpc, agunan, ltv, kol, sisa: net - angsuran,
      hasil: tolak.length ? 'TIDAK LAYAK' : (cek.length ? 'PERTIMBANGKAN' : 'LAYAK'),
      alasan: tolak.concat(cek).join('; ') || 'Semua syarat terpenuhi' };
  }
  function isiTabel(id, baris) {
    $(id).replaceChildren(...baris.map(([a, b]) => el('tr', {}, el('td', { textContent: a }), el('td', { textContent: b, style: 'text-align:right' }))));
  }
  function tabelPenghasilan() {
    const h = hitung();
    isiTabel('hitung-ph', [['Laba kotor', rp(h.gross)], ['Cicilan kredit berjalan (SLIK)', rp(h.kewajiban)],
      ['Penghasilan bersih setelah semua pengeluaran', rp(h.net)], ['Angsuran pengajuan baru', rp(h.angsuran)],
      ['RPC (minimal ' + RPC_MIN + ')', h.rpc.toFixed(2)], ['Sisa setelah angsuran baru', rp(h.sisa)]]);
  }
  document.querySelector('[data-langkah="5"]').addEventListener('input', tabelPenghasilan);


  // ---------- Draft: simpan tiap Lanjut, bisa dilanjutkan bila koneksi putus / logout ----------
  const ID_ISIAN = ['nik', 'nama', 'hp', 'pekerjaan', 'alamat', 'plafon', 'tenor', 'bunga', 'metode', 'tujuan',
    'cicilan-lain', 'kol', 'omset', 'hpp', 'lain', 'hidup', 'biaya-lain', 'rekom'];
  function snapshot() {
    const f = {}; ID_ISIAN.forEach(id => f[id] = $(id).value);
    const kual = {}; document.querySelectorAll('#kualitas select').forEach(sl => { if (sl.value) kual[sl.dataset.id] = Number(sl.value); });
    const agunan = [...document.querySelectorAll('.agunan-baris')].map(b => {
      const [j, k, n] = b.querySelectorAll('select, input'); return { jenis: j.value, keterangan: k.value, nilai: n.value };
    });
    return { f, tanpa_slik: $('tanpa-slik').checked, slik, kual, agunan };
  }
  function pulihkan(d, langkahTujuan) {
    Object.entries(d.f || {}).forEach(([id, v]) => { if ($(id)) $(id).value = v; });
    jawabanTertunda = d.kual || {};
    $('tanpa-slik').checked = !!d.tanpa_slik; $('slik-area').hidden = !!d.tanpa_slik;
    slik = d.slik || null;
    if (slik) {
      $('slik-info').textContent = `${slik.nama} · ${slik.fasilitas.length} fasilitas · posisi data ${slik.posisi_data}`;
      const kolTersimpan = $('kol').value, cicTersimpan = $('cicilan-lain').value;
      tampilSlik(); $('kol').value = kolTersimpan || $('kol').value; $('cicilan-lain').value = cicTersimpan || $('cicilan-lain').value;
    }
    $('agunan-list').replaceChildren(); (d.agunan || []).forEach(a => tambahAgunan(a)); totalAgunan();
    muatKualitas();                                  // kriteria dimuat ulang, jawaban diterapkan setelah termuat
    tampil(langkahTujuan);
  }
  const infoDraft = t => { $('draft-info').textContent = t; };
  function simpanDraft(langkahTujuan) {
    const data = snapshot();                         // diambil sekarang, dikirim berurutan agar tidak balapan
    antrean = antrean.then(async () => {
      try {
        const r = await minta('draft_simpan', { draft_id: draftId, langkah: langkahTujuan, data });
        draftId = r.draft_id;
        infoDraft('Draft tersimpan ' + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }));
      } catch (x) { infoDraft('Draft BELUM tersimpan (' + pesan(x) + '). Isian tetap di layar; akan dicoba lagi saat Lanjut berikutnya.'); }
    });
    return antrean;
  }
  async function muatDaftarDraft() {
    try {
      const rows = (await minta('draft_daftar')).rows || [];
      if (!rows.length) return;
      const box = $('draft-list');
      box.replaceChildren(...rows.map(r => el('div', {},
        el('span', { textContent: `${r.nama || '(tanpa nama)'} · langkah ${r.langkah} · ${new Date(r.updated_at).toLocaleString('id-ID')} ` }),
        el('button', { type: 'button', textContent: 'Lanjutkan', onclick: () => lanjutkanDraft(r.id) }),
        el('button', { type: 'button', textContent: 'Hapus', onclick: async () => {
          if (!confirm('Hapus draft ini?')) return;
          try { await minta('draft_hapus', { draft_id: r.id }); muatDaftarDraft(); } catch (x) { galat.textContent = pesan(x); }
        } }))));
      $('draft-box').hidden = false;
    } catch (x) { /* daftar draft tidak wajib; abaikan bila gagal */ }
  }
  async function lanjutkanDraft(id) {
    try {
      const r = await minta('draft_buka', { draft_id: id });
      draftId = id; $('draft-box').hidden = true;
      pulihkan(r.data, r.langkah);
      infoDraft('Draft dilanjutkan.');
    } catch (x) { galat.textContent = pesan(x); }
  }

  // ---------- Navigasi & validasi ----------
  function periksa() {
    const s = seksi[langkah - 1];
    for (const e of s.querySelectorAll('input, select, textarea')) {
      if (e.closest('[hidden]') && e.closest('[hidden]') !== s) continue;
      const lbl = e.labels && e.labels[0] ? e.labels[0].textContent.replace(' *', '') : 'Isian';
      if (e.hasAttribute('data-wajib') && e.value.trim() === '') return lbl + ' wajib diisi.';
      if (e.type !== 'file' && !e.checkValidity()) return lbl + ' tidak valid.';
    }
    if (langkah === 1) {
      if (!/^\d{16}$/.test($('nik').value)) return 'NIK harus 16 digit.';
      if (!angka('plafon')) return 'Plafon harus lebih dari 0.';
    }
    if (langkah === 2 && !$('tanpa-slik').checked && !slik) return 'Upload file SLIK, atau centang "Tidak ada data SLIK".';
    if (langkah === 3) {
      if (!kualitasMuat) return 'Kriteria kualitas belum termuat.';
      if ([...document.querySelectorAll('#kualitas select')].some(s => !s.value)) return 'Masih ada kriteria yang belum dipilih.';
    }
    if (langkah === 4 && document.querySelectorAll('.agunan-baris').length !== dataAgunan().length) return 'Lengkapi nilai taksiran semua agunan, atau hapus barisnya.';
    if (langkah === 6 && !$('rekom').value.trim()) return 'Narasi rekomendasi belum diisi.';
    return '';
  }
  function tampil(n) {
    langkah = n; galat.textContent = '';
    seksi.forEach((s, i) => s.hidden = i !== n - 1);
    tanda.forEach((t, i) => t.classList.toggle('on', i === n - 1));
    if (n !== 1) $('draft-box').hidden = true;
    kembali.hidden = n === 1 || tersimpan; lanjut.hidden = tersimpan; baru.hidden = !tersimpan;
    lanjut.textContent = n === 7 ? 'Simpan analisa' : 'Lanjut';
    if (n === 3 && !kualitasMuat) muatKualitas();
    if (n === 4 && !document.querySelector('.agunan-baris')) tambahAgunan();
    if (n === 5) tabelPenghasilan();
    if (n === 7) tampilHasil();
    window.scrollTo(0, 0);
  }
  function tampilHasil() {
    const h = hitung();
    $('hasil-judul').textContent = h.hasil; $('hasil-alasan').textContent = h.alasan;
    isiTabel('hasil-rinci', [['Pemohon', $('nama').value], ['Plafon / tenor', `${rp(h.P)} / ${num('tenor')} bln`],
      ['SLIK kolektibilitas terburuk', h.kol], ['Cicilan berjalan', rp(h.kewajiban)], ['Skor kualitas', skorKualitas()],
      ['Total agunan', rp(h.agunan) + (h.ltv === null ? '' : ` (plafon ${Math.round(h.ltv)}%)`)],
      ['Penghasilan bersih', rp(h.net)], ['Angsuran baru', rp(h.angsuran)], ['RPC', h.rpc.toFixed(2)]]);
  }
  function payload() {
    const h = hitung();
    return {
      pokok: { nik: $('nik').value, nama: $('nama').value.trim(), hp: $('hp').value.trim(), pekerjaan: $('pekerjaan').value.trim(),
        alamat: $('alamat').value.trim(), plafon: h.P, tenor: num('tenor'), bunga: num('bunga'), metode: $('metode').value, tujuan: $('tujuan').value.trim() },
      slik: { ada: !!slik, file: slik ? slik.file : null, nomor_laporan: slik ? slik.nomor_laporan : null, posisi_data: slik ? slik.posisi_data : null,
        fasilitas: slik ? slik.fasilitas : [], terjelek: slik ? slik.terjelek : [], cicilan_berjalan: h.kewajiban, kol: h.kol },
      kualitas: [...document.querySelectorAll('#kualitas select')].map(s => ({ id_kriteria: Number(s.dataset.id), id_narasi: Number(s.value), nilai: Number(s.selectedOptions[0].dataset.nilai) })),
      agunan: dataAgunan(),
      keuangan: { omset: angka('omset'), hpp_persen: num('hpp'), penghasilan_lain: angka('lain'), biaya_hidup: angka('hidup'), biaya_lain: angka('biaya-lain') },
      rekomendasi: $('rekom').value.trim(),
      hasil_pratinjau: { hasil: h.hasil, angsuran: Math.round(h.angsuran), rpc: Math.round(h.rpc * 100) / 100, net: Math.round(h.net) },
    };
  }

  lanjut.addEventListener('click', async () => {
    const salah = periksa();
    if (salah) { galat.textContent = salah; return; }
    if (langkah < 7) { const tujuan = langkah + 1; tampil(tujuan); simpanDraft(tujuan); return; }
    lanjut.disabled = kembali.disabled = true; galat.textContent = '';
    try {
      const r = await minta('simpan', { draft_id: draftId, data: payload() });
      tersimpan = true; draftId = 0; infoDraft(''); tampil(7);
      $('hasil-judul').textContent = r.hasil || $('hasil-judul').textContent;
      if (r.alasan) $('hasil-alasan').textContent = r.alasan;
      $('hasil-alasan').textContent += '\nTersimpan' + (r.kode ? ' dengan nomor ' + r.kode : '') + '.';
    } catch (x) { galat.textContent = pesan(x); }
    lanjut.disabled = kembali.disabled = false;
  });
  kembali.addEventListener('click', () => tampil(langkah - 1));
  baru.addEventListener('click', () => location.reload());
  muatDaftarDraft();
})();