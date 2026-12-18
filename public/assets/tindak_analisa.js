(() => {
  const $ = id => document.getElementById(id);
  const komite = $('tindak').dataset.mode === 'komite';
  const halaman = komite ? 'keputusan_analisa.php' : 'kepatuhan_analisa.php';
  const id = Number(new URLSearchParams(location.search).get('id')) || 0;
  const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const KEP = { sesuai: 'sesuai ketentuan', sesuai_bersyarat: 'sesuai bersyarat', tidak_sesuai: 'tidak sesuai' };
  let a = null;

  function el(tag, props = {}, ...anak) { const e = Object.assign(document.createElement(tag), props); anak.forEach(x => e.append(x)); return e; }
  const baris = (...sel) => el('tr', {}, ...sel.map(t => el('td', { textContent: t ?? '' })));
  async function minta(aksi, data = {}) {
    const fd = new FormData(); fd.set('aksi', aksi); fd.set('_csrf', $('csrf').value);
    Object.entries(data).forEach(([k, v]) => fd.set(k, JSON.stringify(v)));
    const res = await fetch('api/api_wiz_analisa.php', { method: 'POST', body: fd });
    const j = await res.json();
    if (!res.ok || j.error) throw new Error(j.error || 'Permintaan gagal.');
    return j;
  }
  const pesan = e => (e instanceof SyntaxError || e instanceof TypeError) ? 'Gagal menghubungi server. Coba lagi.' : e.message;

  async function muatAntrean() {
    const rows = [];
    for (let p = 1; p <= 10; p++) {
      const r = await minta('daftar', { page: p, status: 'diperiksa', q: '' });
      rows.push(...(r.rows || []));
      if (p * 20 >= r.total) break;
    }
    const perlu = rows.filter(x => x.hak && (komite ? x.hak.putus_akhir || x.hak.menunggu_opini : x.hak.opini_kepatuhan));
    $('info').textContent = perlu.length ? `${perlu.length} analisa di antrean.` : 'Tidak ada analisa di antrean.';
    $('tabel').replaceChildren(el('tbody', {}, ...perlu.map(x => {
      const tr = baris(x.kode, x.nama, x.ao || '-', rp(x.plafon));
      tr.append(el('td', {}, komite && x.hak.menunggu_opini ? 'Menunggu opini main risk'
        : el('a', { href: `${halaman}?id=${encodeURIComponent(x.id)}`, textContent: komite ? 'Putuskan' : 'Beri opini' })));
      return tr;
    })));
  }

  async function bukaForm() {
    const r = await minta('ambil', { id }); a = r.analisa;
    $('antrean').hidden = true; $('form').hidden = false; $('kode').textContent = '· ' + a.kode; $('link-detail').href = 'hasil_analisa.php?id=' + id;
    $('ringkas').replaceChildren(baris('Pemohon', a.nama), baris('AO', a.ao || '-'), baris('Produk', a.nm_skema || a.kd_skema), baris('Plafon', rp(a.plafon)), baris('Tenor / bunga', `${a.tenor} bulan / ${+(Number(a.bunga) / 12).toFixed(4)}% per bulan`));
    $('hasil-tabel').replaceChildren(el('tbody', {}, ...(a.hasil_param || []).map(x => baris(x.status, x.nama_param, x.nilai, x.kriteria))));
    const opini = [...(a.opini_risiko || []).map(o => `Main risk (${o.oleh || '-'}), risiko ${o.tingkat}: ${o.narasi}${o.mitigasi ? ' Mitigasi: ' + o.mitigasi : ''}`),
                   ...(a.opini_kepatuhan || []).map(o => `Kepatuhan (${o.oleh || '-'}), ${KEP[o.hasil] || o.hasil}: ${o.narasi}`)];
    $('opini').replaceChildren(...(opini.length ? opini : ['Belum ada opini.']).map(t => el('p', { textContent: t })));
    if (komite) { $('plafon').value = Math.round(Number(a.plafon)); $('tenor').value = a.tenor; $('bunga').value = +(Number(a.bunga) / 12).toFixed(4); }
    if (!(komite ? r.hak.putus_akhir : r.hak.opini_kepatuhan)) {
      $('galat').textContent = komite && r.hak.menunggu_opini ? 'Menunggu opini main risk.' : 'Anda tidak dapat mengisi analisa ini (cek peran dan status).';
      document.querySelectorAll('#form select, #form textarea, #form input, #form button').forEach(e => e.disabled = true);
      if (komite && r.hak.kembalikan) ['kembali-alasan', 'btn-kembali'].forEach(k => $(k).disabled = false);
    }
  }

  // draf disusun dari data analisa saja, tanpa AI; pengguna wajib meninjau
  function draf(arah) {
    const uji = (a.hasil_param || []).filter(x => x.nama_param !== 'Status Penilaian');
    const gagal = uji.filter(x => x.status !== 'PASS').map(x => x.nama_param);
    let s = `Hasil penilaian sistem: ${uji.length - gagal.length} dari ${uji.length} parameter memenuhi syarat.` + (gagal.length ? ` Belum memenuhi: ${gagal.join(', ')}.` : '');
    if (!komite) {
      if (arah === 'sesuai') return s + ' Berdasarkan data tersebut, permohonan dinilai sesuai ketentuan.';
      if (arah === 'sesuai_bersyarat') return s + ' Permohonan dinilai sesuai dengan syarat: [isi syarat yang harus dipenuhi].';
      return s + ' Permohonan dinilai tidak sesuai karena: [sebutkan ketentuan yang tidak terpenuhi].';
    }
    const mr = (a.opini_risiko || []).at(-1), kp = (a.opini_kepatuhan || []).at(-1);
    if (mr) s += ` Main risk menilai tingkat risiko ${mr.tingkat}.`;
    if (kp) s += ` Kepatuhan menilai ${KEP[kp.hasil] || kp.hasil}.`;
    if (arah === 'tolak') return s + ' Komite menolak permohonan dengan pertimbangan: [isi alasan utama penolakan].';
    return s + ` Komite menyetujui plafon ${rp($('plafon').value)}, tenor ${$('tenor').value} bulan, bunga ${$('bunga').value}% per bulan.` + ($('syarat').value.trim() ? ' dengan syarat khusus terlampir.' : '');
  }

  $('arah').addEventListener('change', () => {
    if (!komite) return;
    $('blok-setuju').hidden = $('arah').value !== 'setuju';
    $('lbl-narasi').textContent = $('arah').value === 'tolak' ? 'Alasan penolakan *' : 'Pertimbangan / alasan keputusan *';
  });
  if (komite) $('btn-kembali').addEventListener('click', async () => {
    const alasan = $('kembali-alasan').value.trim();
    $('galat').textContent = '';
    if (alasan.length < 10) { $('galat').textContent = 'Alasan dikembalikan minimal 10 karakter.'; return; }
    if (!confirm('Kembalikan analisa ini ke AO? Status kembali menjadi DIAJUKAN.')) return;
    $('btn-kembali').disabled = true;
    try { await minta('kembalikan', { id, alasan }); $('ok').textContent = 'Dikembalikan ke AO.'; setTimeout(() => { location.href = halaman; }, 1200); }
    catch (x) { $('galat').textContent = pesan(x); $('btn-kembali').disabled = false; }
  });
  $('btn-narasi').addEventListener('click', () => {
    const arah = $('arah').value;
    $('galat').textContent = arah ? '' : 'Pilih keputusan / hasil dulu.';
    if (!arah || ($('narasi').value.trim() && !confirm('Ganti narasi yang sudah ada?'))) return;
    if (arah === 'setuju' && !$('syarat').value.trim()) $('syarat').value = (a.opini_risiko || []).at(-1)?.mitigasi || '';
    $('narasi').value = draf(arah).slice(0, 1000);
  });

  $('kirim').addEventListener('click', async () => {
    const arah = $('arah').value, narasi = $('narasi').value.trim();
    $('galat').textContent = '';
    if (!arah || narasi.length < 10) { $('galat').textContent = arah === 'tolak' ? 'Alasan penolakan wajib diisi (min. 10 karakter).' : 'Pilihan dan narasi (min. 10 karakter) wajib diisi.'; return; }
    if (/\[.*?\]/.test(narasi)) { $('galat').textContent = 'Lengkapi dulu bagian dalam kurung [ ] pada narasi.'; return; }
    const biaya = {};
    document.querySelectorAll('[data-biaya]').forEach(e => biaya[e.dataset.biaya] = e.value.trim());
    if (!confirm('Simpan? Tidak dapat diubah setelah dikirim.')) return;
    $('kirim').disabled = true;
    try {
      if (komite) await minta('putus_akhir', { id, setuju: arah === 'setuju', alasan: narasi, syarat: $('syarat').value.trim(), anggota: $('anggota').value.trim(), no_risalah: $('risalah').value.trim(),
        ...(arah === 'setuju' ? { plafon_setuju: Number($('plafon').value), tenor_setuju: Number($('tenor').value), bunga_setuju: Math.round(Number($('bunga').value) * 12 * 10000) / 10000, biaya } : {}) });
      else await minta('opini_kepatuhan', { id, hasil_kepatuhan: arah, narasi });
      $('ok').textContent = 'Tersimpan.'; setTimeout(() => { location.href = halaman; }, 1200);
    } catch (x) { $('galat').textContent = pesan(x); $('kirim').disabled = false; }
  });

  (id ? bukaForm() : muatAntrean()).catch(x => { $('info').textContent = ''; $('galat').textContent = pesan(x); });
})();
