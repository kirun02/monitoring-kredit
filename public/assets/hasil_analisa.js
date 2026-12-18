(() => {
  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const B = v => v === true || v === 't' || v === 'true' || v === '1' || v === 1;
  const tgl = v => v ? new Date(v).toLocaleString('id-ID') : '-';
  const LABEL = { diajukan: 'DIAJUKAN (belum final)', diperiksa: 'DIPERIKSA (menunggu opini risiko dan keputusan komite)', diterima: 'DITERIMA', ditolak: 'DITOLAK', dibatalkan: 'DIBATALKAN' };
  const WARNA = { diajukan: '#8a6d00', diperiksa: '#0b5cad', diterima: '#1a7f4b', ditolak: '#b3261e', dibatalkan: '#666' };
  const JENIS = { deviasi_ajukan: 'Deviasi diajukan', deviasi_setuju: 'Deviasi disetujui', deviasi_tolak: 'Deviasi ditolak', batal: 'Dibatalkan', kembalikan: 'Dikembalikan ke AO', setuju: 'Kredit disetujui komite', tolak: 'Kredit ditolak komite' };
  const ASPEK = { character: 'Character', capacity: 'Capacity', collateral: 'Collateral', capital: 'Capital', condition: 'Condition' };
  const NILAI = { baik: 'baik', cukup: 'cukup', kurang: 'kurang' };
  const KEP = { sesuai: 'Sesuai', sesuai_bersyarat: 'Sesuai bersyarat', tidak_sesuai: 'Tidak sesuai' };
  // rincian keputusan komite (syarat, anggota, risalah) di bawah alasan
  const rinci = k => { const d = k.detail || {}; return [d.no_risalah ? el('div', { className: 'bantu', textContent: 'Risalah: ' + d.no_risalah }) : '', d.anggota ? el('div', { className: 'bantu', textContent: 'Anggota hadir: ' + d.anggota }) : '']; };
  const id = Number(new URLSearchParams(location.search).get('id')) || 0;
  const galat = $('galat'), ok = $('ok');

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
  const tabel = (head, rows) => [el('thead', {}, el('tr', {}, ...head.map(x => el('th', { textContent: x })))), el('tbody', {}, ...rows)];
  const td = t => el('td', { textContent: t === null || t === undefined ? '' : String(t) });

  function render(a, hak) {
    $('kode').textContent = '· ' + a.kode;
    $('status').textContent = LABEL[a.status] || a.status; $('status').style.color = WARNA[a.status] || 'inherit';
    $('alasan-sistem').textContent = a.alasan_sistem ? 'Alasan sistem: ' + a.alasan_sistem : '';
    $('ringkas').replaceChildren(baris('Pemohon', `${a.nama} (NIK ${a.nik})`), baris('AO', a.ao || '-'), baris('Produk', a.kd_skema), baris('Plafon', rp(a.plafon)),
      baris('Tenor / bunga', `${a.tenor} bulan / ${+(Number(a.bunga) / 12).toFixed(4)}% per bulan (${{ bullet: 'efektif, pokok di akhir', anuitas: 'anuitas' }[a.metode] || a.metode})`), baris('Tujuan', a.tujuan || '-'), baris('Lokasi pemohon', a.latitude != null && a.longitude != null ? `${a.latitude}, ${a.longitude}` : '-'), baris('Kontak darurat', a.kontak_nama ? `${a.kontak_nama}${a.kontak_hubungan ? ' (' + a.kontak_hubungan + ')' : ''} - ${a.kontak_hp}` : '-'), baris('Dibuat', tgl(a.dibuat_pada)), baris('Dihitung sistem', tgl(a.dihitung_pada)),
      ...(a.plafon_disetujui != null ? [baris('Disetujui komite: plafon', rp(a.plafon_disetujui)), baris('Disetujui komite: tenor / bunga', `${a.tenor_disetujui} bulan / ${+(Number(a.bunga_disetujui) / 12).toFixed(4)}% per bulan`), baris('Syarat khusus', a.syarat_khusus || '-')] : []));

    $('hasil-tabel').replaceChildren(...tabel(['Status', 'Parameter', 'Nilai', 'Syarat', 'Keterangan'], (a.hasil_param || []).map(x => el('tr', {},
      el('td', { textContent: x.status, style: 'font-weight:600;color:' + (x.status === 'PASS' ? '#1a7f4b' : '#b3261e') }), td(x.nama_param), td(x.nilai), td(x.kriteria), td(x.keterangan)))));
    $('rekom').textContent = a.rekomendasi_ao || '-';
    $('keputusan').replaceChildren(...((a.keputusan || []).length ? a.keputusan.map(k => el('p', {}, el('b', { textContent: `${JENIS[k.jenis] || k.jenis} · ${k.oleh || '-'} · ${tgl(k.waktu)}` }), el('br'), k.alasan, ...rinci(k))) : [el('span', { className: 'bantu', textContent: 'Belum ada.' })]));
    $('opini').replaceChildren(...((a.opini_risiko || []).length ? a.opini_risiko.map(o => el('div', { style: 'margin-bottom:12px' },
      el('b', { textContent: `Risiko ${o.tingkat} · ${o.oleh || '-'} · ${tgl(o.waktu)}` }),
      ...(o.aspek || []).map(x => el('p', {}, el('b', { textContent: `${ASPEK[x.aspek] || x.aspek} (${NILAI[x.penilaian] || x.penilaian}): ` }), x.narasi + (B(x.dari_ai) ? ' [draf dibantu AI]' : ''))),
      el('p', {}, el('b', { textContent: 'Kesimpulan: ' }), o.narasi), ...(o.mitigasi ? [el('p', {}, el('b', { textContent: 'Mitigasi: ' }), o.mitigasi)] : []))) : [el('span', { className: 'bantu', textContent: 'Belum ada.' })]));
    $('opini-kep').replaceChildren(...((a.opini_kepatuhan || []).length ? a.opini_kepatuhan.map(o => el('p', {}, el('b', { textContent: `${KEP[o.hasil] || o.hasil} · ${o.oleh || '-'} · ${tgl(o.waktu)}` }), el('br'), o.narasi)) : [el('span', { className: 'bantu', textContent: 'Belum ada.' })]));

    $('kualitatif').replaceChildren(...tabel(['Aspek', 'Kriteria', 'Jawaban', 'Nilai'], (a.kualitatif || []).map(k => el('tr', {}, td(k.aspek), td(k.parameter), td(k.jawaban), td(Number(k.nilai))))));
    $('slik-ringkas').textContent = B(a.slik_ada) ? `Kolektibilitas terburuk ${a.slik_kol} · cicilan berjalan ${rp(a.cicilan_lain)}/bulan · baki berjalan ${rp(a.baki_berjalan)} · ${a.slik_file || ''}` : 'Tidak ada data SLIK.';
    $('slik').replaceChildren(...tabel(['Bank', 'Jenis', 'Baki debet', 'Kualitas', 'Dihitung', 'Cicilan/bulan'], (a.slik_fasilitas || []).map(f => el('tr', {}, td(f.ljk), td(f.jenis), td(rp(f.baki_debet)), td('Kol ' + f.kualitas), td(B(f.dihitung) ? 'Ya' : 'Tidak'), td(rp(f.cicilan))))));
    $('terjelek').textContent = (a.slik_terjelek || []).length ? '5 riwayat terburuk: ' + a.slik_terjelek.map(t => `${t.ljk} ${t.tahun_bulan.slice(4)}/${t.tahun_bulan.slice(0, 4)} kol ${t.kol}`).join('; ') : '';
    $('agunan').replaceChildren(...tabel(['Jenis', 'Nomor', 'Pemilik', 'Kepemilikan', 'Nilai', 'Foto'], (a.agunan || []).map(g => el('tr', {}, td(g.jenis_nama || g.jenis), td(g.nomor_agunan), td(g.nama_pemilik), td(g.kepemilikan), td(rp(g.nilai)), el('td', {}, ...((g.fotos || []).length ? g.fotos.map(f => el('a', { href: 'foto.php?f=' + encodeURIComponent(f.path), target: '_blank', rel: 'noopener' }, el('img', { src: 'foto.php?f=' + encodeURIComponent(f.path), width: 60, alt: 'Foto agunan', style: 'margin:2px' }))) : ['-']))))));
    $('keuangan').replaceChildren(baris('Omset / penghasilan utama', rp(a.omset)), baris('Harga pokok', Number(a.hpp_persen) + '%'), baris('Penghasilan lain', rp(a.penghasilan_lain)), baris('Biaya hidup', rp(a.biaya_hidup)),
      baris('Biaya lain', rp(a.biaya_lain)), baris('Piutang', rp(a.piutang)), baris('Persediaan', rp(a.persediaan)), baris('Kas, bank & aset lancar lain', rp(a.aset_lancar_lain)),
      baris('Aset tetap', rp(a.aset_tetap)), baris('Total kewajiban', rp(a.total_kewajiban)), baris('Ekuitas', rp(a.ekuitas)));

    $('p-deviasi').hidden = !hak.ajukan_deviasi; $('p-batal').hidden = !hak.batalkan; $('p-opini').hidden = !hak.opini; $('link-opini').href = 'opini_analisa.php?id=' + id;
    $('p-kepatuhan').hidden = !hak.opini_kepatuhan; $('p-akhir').hidden = !hak.putus_akhir;
    if (hak.putus_akhir) {   // keputusan diisi di halaman sendiri, karena ada isian biaya
      const k = Object.assign(document.createElement('a'), { href: 'keputusan_analisa.php?id=' + a.id, textContent: 'Isi keputusan komite' });
      $('p-akhir').replaceChildren(k);
    }
    if (hak.menunggu_opini) ok.textContent = 'Menunggu opini main risk. Komite baru dapat memutus setelah ada opini.';
    $('panel').hidden = !(hak.ajukan_deviasi || hak.batalkan || hak.opini || hak.opini_kepatuhan || hak.putus_akhir);
    if (hak.lanjut) ok.replaceChildren(el('a', { href: 'wizard_analisa.php?id=' + id, textContent: 'Analisa ini masih dalam pengisian. Lanjutkan di wizard.' }));
  }

  async function muat() {
    try {
      const r = await minta('ambil', { id }); render(r.analisa, r.hak);
      const buka = new URLSearchParams(location.search).get('buka');   // dari tombol di daftar pengajuan
      if (['p-akhir', 'p-kepatuhan'].includes(buka) && !$(buka).hidden) $(buka).scrollIntoView({ behavior: 'smooth' });
    } catch (x) { galat.textContent = pesan(x); }
  }
  // satu tempat untuk semua tindakan: validasi alasan, konfirmasi, kirim, muat ulang
  async function tindak(aksi, data, alasanId, tombol, konfirmasi) {
    galat.textContent = ''; ok.textContent = '';
    if (alasanId && $(alasanId).value.trim().length < 10) { galat.textContent = 'Alasan minimal 10 karakter.'; return; }
    if (konfirmasi && !confirm(konfirmasi)) return;
    document.querySelectorAll('#panel button').forEach(b => b.disabled = true);
    try { await minta(aksi, { id, ...data }); ['deviasi-alasan', 'batal-alasan', 'kep-narasi', 'akhir-alasan', 'akhir-plafon', 'akhir-tenor', 'akhir-bunga', 'akhir-syarat', 'akhir-anggota', 'akhir-risalah'].forEach(i => $(i).value = ''); ok.textContent = 'Tersimpan.'; await muat(); }
    catch (x) { galat.textContent = pesan(x); }
    document.querySelectorAll('#panel button').forEach(b => b.disabled = false);
  }
  $('btn-deviasi').addEventListener('click', () => tindak('deviasi_ajukan', { alasan: $('deviasi-alasan').value.trim() }, 'deviasi-alasan', null, 'Ajukan deviasi? Hanya dapat diajukan satu kali.'));
  $('btn-batal').addEventListener('click', () => tindak('batalkan', { alasan: $('batal-alasan').value.trim() }, 'batal-alasan', null, 'Batalkan analisa yang sudah diterima? Tidak dapat dikembalikan.'));
  $('btn-kepatuhan').addEventListener('click', () => {
    if ($('kep-narasi').value.trim().length < 10) { galat.textContent = 'Opini kepatuhan minimal 10 karakter.'; return; }
    tindak('opini_kepatuhan', { hasil_kepatuhan: $('kep-hasil').value, narasi: $('kep-narasi').value.trim() }, null, null, null);
  });
  const dataAkhir = setuju => ({ alasan: $('akhir-alasan').value.trim(), setuju, syarat: $('akhir-syarat').value.trim(), anggota: $('akhir-anggota').value.trim(), no_risalah: $('akhir-risalah').value.trim(),
    ...(setuju ? { plafon_setuju: Number($('akhir-plafon').value), tenor_setuju: Number($('akhir-tenor').value), bunga_setuju: Number($('akhir-bunga').value) } : {}) });
  $('btn-akhir-setuju').addEventListener('click', () => {
    if (!($('akhir-plafon').value && $('akhir-tenor').value && $('akhir-bunga').value !== '')) { galat.textContent = 'Plafon, tenor, dan bunga yang disetujui wajib diisi.'; return; }
    tindak('putus_akhir', dataAkhir(true), 'akhir-alasan', null, 'SETUJUI kredit dengan ketentuan di atas? Status menjadi DITERIMA dan keputusan komite tidak dapat diubah.');
  });
  $('btn-akhir-tolak').addEventListener('click', () => tindak('putus_akhir', dataAkhir(false), 'akhir-alasan', null, 'TOLAK kredit ini? Status menjadi DITOLAK dan keputusan komite tidak dapat diubah.'));

  if (!id) galat.textContent = 'Analisa tidak ditentukan.'; else muat();
})();
