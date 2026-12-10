/* RIPLAY Personal: wizard (wizard_riplay.php) dan riwayat (wizard_riplay_riwayat.php). Komunikasi hanya ke api/api_wiz_riplay.php. */
(function () {
  'use strict';
  const API = 'api/api_wiz_riplay.php';
  const CFG = window.WIZ_RIPLAY || {};
  const $ = (s, r) => (r || document).querySelector(s);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rupiah = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  const hariIni = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

  /* ---------- definisi produk ----------
     k = nama field yang dibaca xxx_baca() di PHP (sama dengan form lama). pdf:1 = export PDF sudah ada. */
  const F = (k, l, t, x) => Object.assign({ k: k, l: l, t: t || 'text' }, x);
  const pilih = (k, l, o, x) => F(k, l, 'sel', Object.assign({ o: o }, x));
  const METODE = [['flat', 'Flat'], ['efektif', 'Efektif'], ['anuitas', 'Anuitas']];
  const REK = F('rekening', 'Nomor rekening'), BUKA = F('tgl_buka', 'Tanggal pembukaan', 'date');
  const SETOR = F('setoran', 'Setoran per bulan (Rp)', 'rp'), TOTAL = F('total', 'Total setoran (Rp)', 'rp');
  const PAKET = [250000, 350000, 600000, 900000, 1200000, 1500000];
  const BONUS_SJ = { 50000: 18000, 100000: 36000, 200000: 71500, 300000: 107000, 400000: 143000, 500000: 179000, 1000000: 357500 };
  const paketNo = pilih('paket', 'Paket', [['', 'Pilih']].concat(PAKET.map((n, i) => [String(i + 1), 'Paket ' + (i + 1) + ' - ' + rupiah(n) + '/bulan'])));
  const tabungan = [REK, BUKA, F('setoran', 'Setoran awal (Rp)', 'rp')];
  const PRODUK = {
    kredit: { n: 'Kredit Arthamas', pdf: 1, f: [
      F('plafon', 'Plafon (Rp)', 'rp', { r: 1 }), F('tenor', 'Jangka waktu (bulan)', 'num', { r: 1 }), F('bunga', 'Suku bunga (% per tahun)', 'num', { r: 1 }),
      pilih('metode_bunga', 'Perhitungan bunga', METODE, { r: 1 }),
      pilih('jenis', 'Jenis kredit', [['', 'Pilih'], ['konsumtif', 'Konsumtif'], ['modal', 'Modal Kerja/Usaha'], ['investasi', 'Investasi']]),
      F('provisi', 'Provisi / admin (Rp)', 'rp'), F('biaya_lain', 'Biaya lainnya (Rp)', 'rp'), F('ket_biaya', 'Keterangan biaya lainnya'),
      F('tujuan', 'Tujuan kredit', 'text', { w: 1 }), F('agunan', 'Agunan', 'text', { w: 1 })] },
    sikemas: { n: 'SikEMAS', pdf: 1, f: [
      F('usia', 'Usia (tahun)', 'num'), F('no_perjanjian', 'Nomor perjanjian'), F('jenis', 'Jenis emas', 'text', { d: 'Logam Mulia' }),
      F('berat', 'Berat emas (gram)', 'dec', { r: 1 }), F('harga_gram', 'Harga emas per gram (Rp)', 'rp', { r: 1 }), F('dp', 'Uang muka (Rp)', 'rp'),
      F('nilai', 'Nilai pembiayaan (Rp, kosong = otomatis)', 'rp'), F('bunga', 'Suku bunga (%)', 'dec', { r: 1 }),
      pilih('bunga_satuan', 'Satuan bunga', [['bulan', 'per bulan'], ['tahun', 'per tahun']]), pilih('metode_bunga', 'Perhitungan bunga', METODE),
      F('tenor', 'Tenor (bulan)', 'num', { r: 1 }), F('angsuran', 'Angsuran (Rp, kosong = otomatis)', 'rp'), F('tgl_akad', 'Tanggal akad', 'date')] },
    deposito: { n: 'Deposito Artha Mas', pdf: 1, f: [
      F('bilyet', 'Nomor bilyet'), F('nominal', 'Nominal deposito (Rp)', 'rp', { r: 1 }), F('tenor', 'Jangka waktu (bulan)', 'num', { r: 1 }),
      F('bunga', 'Suku bunga (% per tahun)', 'dec', { r: 1 }), BUKA, F('tgl_tempo', 'Jatuh tempo (kosong = otomatis)', 'date'),
      pilih('aro', 'Perpanjangan', [['', 'Pilih'], ['aro', 'ARO'], ['non_aro', 'Non-ARO']]),
      pilih('jaminan', 'Jaminan kredit', [['', 'Pilih'], ['ya', 'Ya'], ['tidak', 'Tidak']]), F('rek_sumber', 'Rekening sumber dana / pencairan bunga')] },
    tabungan: { n: 'Tabungan Arthamas', pdf: 1, f: tabungan },
    siswa: { n: 'Tabungan Siswa Arthamas', pdf: 1, f: tabungan },
    qurban: { n: 'Tabungan Pejuang Qurban (TPQ)', pdf: 1, f: [
      REK, BUKA, pilih('paket', 'Paket', [['', 'Pilih'], ['1', 'Paket 1'], ['2', 'Paket 2'], ['3', 'Paket 3'], ['4', 'Paket 4'], ['5', 'Paket 5'], ['6', 'Paket 6']]),
      F('nominal', 'Setoran per bulan (Rp)', 'rp', { r: 1 }), F('tgl_setor', 'Setoran pertama', 'date'), F('tgl_selesai', 'Estimasi berakhir', 'date'),
      F('tgl_cair', 'Estimasi pencairan', 'date'), pilih('metode', 'Metode pembayaran', [['', 'Pilih'], ['tunai', 'Tunai'], ['transfer', 'Transfer']]),
      F('bonus', 'Bonus (Rp)', 'rp')] },
    tabara: { n: 'TABARA', pdf: 1, f: [paketNo, SETOR, TOTAL] },
    tanaru: { n: 'TANARU', pdf: 1, f: [REK, paketNo, SETOR, TOTAL, F('pencairan', 'Perkiraan waktu pencairan')] },
    sijangkung: { n: 'SIJANGKUNG', pdf: 1, f: [REK,
      pilih('paket', 'Paket', [['', 'Pilih']].concat(Object.keys(BONUS_SJ).map(n => [n, rupiah(n) + '/bulan']))), SETOR, TOTAL, F('bonus', 'Bonus (Rp)', 'rp')] }
  };

  /* paket mengisi setoran, total, dan bonus (sama dengan form lama) */
  document.addEventListener('input', e => {
    const id = e.target.id, k = ($('#produk') || {}).value;
    if (['tabara', 'tanaru', 'sijangkung'].indexOf(k) < 0 || (id !== 'p_paket' && id !== 'p_setoran')) return;
    const isi = (n, v) => { const el = $('#p_' + n); if (el) el.value = v ? Number(v).toLocaleString('id-ID') : ''; };
    if (id === 'p_paket') {
      const v = e.target.value;
      isi('setoran', k === 'sijangkung' ? v : PAKET[v - 1]);
      if (k === 'sijangkung') isi('bonus', BONUS_SJ[v]);
    }
    isi('total', angka($('#p_setoran')) * (k === 'sijangkung' ? 12 : 10));
  });
  const STATUS = { draft: 'Draft', menunggu_pimpinan: 'Menunggu pimpinan', disetujui: 'Selesai' };
  const FOTO_NAMA = { ktp: 'Foto KTP', wajah: 'Foto wajah', wajah_ktp: 'Nasabah memegang KTP', ttd_nasabah: 'TTD nasabah', ttd_petugas: 'TTD petugas', ttd_pimpinan: 'TTD pimpinan' };

  /* ---------- komunikasi ---------- */
  async function baca(res) {
    if (res.status === 401) { location.href = 'login.php'; throw new Error('Sesi berakhir. Silakan masuk ulang.'); }
    let j;
    try { j = await res.json(); } catch (e) { throw new Error('Respons server tidak dapat dibaca.'); }
    if (!res.ok || j.error) throw new Error(j.error || (res.status === 419 ? 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.' : 'Terjadi kesalahan.'));
    return j;
  }
  function kirim(data) {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data).forEach(k => fd.append(k, data[k]));
    fd.append('_csrf', CFG.csrf || '');            // sama seperti kunjungan.php: field _csrf dari csrf_token()
    return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' } }).then(baca);
  }
  const ambil = p => fetch(API + '?' + new URLSearchParams(p), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' } }).then(baca);

  /* ---------- tanda tangan ---------- */
  function Pad(canvas) {
    const x = canvas.getContext('2d'), kotak = canvas.parentElement;
    let gambar = false, terisi = false;
    function atur() {
      const r = canvas.getBoundingClientRect(), d = window.devicePixelRatio || 1;
      canvas.width = Math.max(1, r.width * d); canvas.height = Math.max(1, r.height * d);
      x.setTransform(d, 0, 0, d, 0, 0); x.lineWidth = 2.4; x.lineCap = 'round'; x.lineJoin = 'round'; x.strokeStyle = '#111';
      terisi = false; kotak.classList.remove('terisi');
    }
    const pos = e => { const r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
    canvas.addEventListener('pointerdown', e => {
      e.preventDefault(); canvas.setPointerCapture(e.pointerId); gambar = true;
      const p = pos(e); x.beginPath(); x.moveTo(p[0], p[1]); x.lineTo(p[0] + .01, p[1]); x.stroke();
      terisi = true; kotak.classList.add('terisi');
    });
    canvas.addEventListener('pointermove', e => { if (!gambar) return; const p = pos(e); x.lineTo(p[0], p[1]); x.stroke(); });
    ['pointerup', 'pointercancel'].forEach(n => canvas.addEventListener(n, () => { gambar = false; }));
    return { atur: atur, hapus: atur, kosong: () => !terisi, blob: () => new Promise(r => canvas.toBlob(r, 'image/png')) };
  }

  /* ---------- cetak PDF lewat api/export_riplay.php (POST, buka di tab baru) ----------
     Nama field mengikuti kunci data di sini; sesuaikan dengan riplay_baca() / xxx_baca() di export_lib_riplay.php bila beda. */
  function cetakPdf(kode, nas, prod, tgl) {
    if (!PRODUK[kode] || !PRODUK[kode].pdf) return false;
    const isi = Object.assign({}, nas, nas.data_lain || {}, prod, { tanggal: tgl || hariIni(), _csrf: CFG.csrf || '' });
    delete isi.data_lain;
    isi.nik = isi.identitas = nas.no_identitas || '';
    isi.hp = isi.telepon = nas.no_hp || '';
    const kw = isi.status_perkawinan || '';
    isi.status = kw.indexOf('cerai') === 0 ? 'lainnya' : kw;
    if (isi.status === 'lainnya') isi.status_lain = kw.replace('_', ' ');
    isi.tgl = isi.tanggal;
    if (kode === 'kredit') isi.angs_metode = 'bulanan';
    const f = document.createElement('form');
    f.method = 'post'; f.target = '_blank'; f.action = 'api/export_riplay.php?produk=' + encodeURIComponent(kode);
    Object.keys(isi).forEach(k => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = isi[k]; f.appendChild(i); });
    document.body.appendChild(f); f.submit(); f.remove();
    return true;
  }

  /* ---------- input rupiah: tampil bertitik ---------- */
  document.addEventListener('input', e => {
    if (!e.target.classList || !e.target.classList.contains('wz-rp')) return;
    const d = e.target.value.replace(/\D/g, '');
    e.target.value = d ? Number(d).toLocaleString('id-ID') : '';
  });
  const angka = el => Number((el.value || '').replace(/\D/g, '')) || 0;

  /* Simulasi angsuran: memakai RIPLAY.simulasi() dari riplay.js (rumus sama dengan riplay_simulasi() di export_lib_riplay.php). Angsuran bulanan => per = 1. */
  function simulasi(p) {
    if (!window.RIPLAY || !(+p.plafon > 0) || !(+p.tenor > 0)) return null;
    return window.RIPLAY.simulasi(+p.plafon, +p.tenor, +p.bunga || 0, p.metode_bunga, 1);
  }

  /* =====================================================================
     WIZARD
     ===================================================================== */
  function wizard() {
    const S = { langkah: 1, dok: null, nomor: null, selesai: {}, dikirim: false, sibuk: false };
    const pad = { nasabah: Pad($('#pad-nasabah')), petugas: Pad($('#pad-petugas')) };
    const kode = () => $('#produk').value;

    $('#produk').innerHTML = Object.keys(PRODUK).map(k => '<option value="' + k + '">' + esc(PRODUK[k].n) + '</option>').join('');
    $('#tanggal').value = hariIni();

    function ke(n) {
      S.langkah = n;
      document.querySelectorAll('[data-langkah]').forEach(s => { s.hidden = Number(s.dataset.langkah) !== n; });
      document.querySelectorAll('.langkah div').forEach((d, i) => d.classList.toggle('on', i + 1 === n));
      if (n === 3) { pad.nasabah.kosong() && pad.nasabah.atur(); pad.petugas.kosong() && pad.petugas.atur(); }
      window.scrollTo(0, 0);
    }
    const galat = (id, t) => { $(id).textContent = t || ''; };

    /* --- langkah 1 --- */
    $('#btn-cari').addEventListener('click', async () => {
      const nik = $('#nik').value.replace(/\D/g, '');
      galat('#err1'); $('#info-cari').textContent = '';
      if (nik.length !== 16) return galat('#err1', 'NIK harus 16 digit.');
      $('#btn-cari').disabled = true;
      try {
        const r = await ambil({ jenis: 'nasabah_cari', nik: nik });
        const n = r.nasabah;
        if (!n) { $('#info-cari').textContent = 'Nasabah belum terdaftar. Isi data di bawah.'; return; }
        $('#nama').value = n.nama || ''; $('#hp').value = n.no_hp || ''; $('#cif').value = n.cif || ''; $('#alamat').value = n.alamat || '';
        let dl = n.data_lain; if (typeof dl === 'string') { try { dl = JSON.parse(dl); } catch (e) { dl = {}; } }
        dl = dl || {};
        $('#kawin').value = dl.status_perkawinan || ''; $('#kerja').value = dl.pekerjaan || '';
        $('#hasil').value = dl.penghasilan ? Number(dl.penghasilan).toLocaleString('id-ID') : '';
        $('#info-cari').textContent = 'Data nasabah ditemukan. Periksa dan perbarui bila perlu.';
      } catch (e) { galat('#err1', e.message); } finally { $('#btn-cari').disabled = false; }
    });

    function cekFoto(id, nama, wajib) {
      const f = $(id).files[0];
      if (!f) return wajib ? nama + ' wajib diisi.' : '';
      if (['image/jpeg', 'image/png'].indexOf(f.type) < 0) return nama + ' harus JPG atau PNG.';
      if (f.size > 2 * 1048576) return nama + ' lebih dari 2 MB.';
      return '';
    }
    $('#lanjut1').addEventListener('click', () => {
      const nik = $('#nik').value.replace(/\D/g, '');
      const pesan = (nik.length !== 16 && 'NIK harus 16 digit.') || (!$('#nama').value.trim() && 'Nama lengkap wajib diisi.')
        || cekFoto('#f-ktp', 'Foto KTP', 1) || cekFoto('#f-wajah', 'Foto wajah nasabah', 1) || cekFoto('#f-wktp', 'Foto nasabah memegang KTP', 0)
        || (!$('#setuju').checked && 'Centang persetujuan pengambilan dan penyimpanan data nasabah.');
      if (pesan) return galat('#err1', pesan);
      galat('#err1'); ke(2);
    });

    /* --- langkah 2 --- */
    function isian() {
      const p = PRODUK[kode()];
      $('#judul-isian').textContent = 'Isian ' + p.n + ' (berganti sesuai produk)';
      $('#isian').innerHTML = p.f.map(f => {
        const id = 'p_' + f.k, v = f.d ? ' value="' + esc(f.d) + '"' : '';
        let c;
        if (f.t === 'sel') c = '<select id="' + id + '">' + f.o.map(o => '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>').join('') + '</select>';
        else if (f.t === 'rp') c = '<input id="' + id + '" class="wz-rp" inputmode="numeric" autocomplete="off">';
        else if (f.t === 'num') c = '<input id="' + id + '" type="number" min="0" step="any" inputmode="decimal">';
        else if (f.t === 'date') c = '<input id="' + id + '" type="date">';
        else if (f.t === 'dec') c = '<input id="' + id + '" inputmode="decimal">';
        else c = '<input id="' + id + '"' + v + ' maxlength="200">';
        return '<div class="' + (f.w ? 'lebar' : '') + '"><label for="' + id + '">' + esc(f.l) + (f.r ? ' *' : '') + '</label>' + c + '</div>';
      }).join('');
    }
    function nilaiProduk() {
      const o = {};
      PRODUK[kode()].f.forEach(f => {
        const el = $('#p_' + f.k); let v = el.value.trim();
        if (v === '') return;
        o[f.k] = f.t === 'rp' ? angka(el) : f.t === 'num' ? Number(v) : v;
      });
      return o;
    }
    $('#produk').addEventListener('change', isian);
    $('#kembali2').addEventListener('click', () => ke(1));
    $('#lanjut2').addEventListener('click', () => {
      const p = PRODUK[kode()], o = nilaiProduk();
      const kurang = p.f.filter(f => f.r && !(f.k in o)).map(f => f.l);
      if (kurang.length) return galat('#err2', 'Lengkapi: ' + kurang.join(', ') + '.');
      if (kode() === 'kredit') {
        if (!(o.plafon > 0)) return galat('#err2', 'Plafon harus lebih dari 0.');
        if (!Number.isInteger(o.tenor) || o.tenor < 1 || o.tenor > 360) return galat('#err2', 'Jangka waktu 1 sampai 360 bulan.');
        if (!(o.bunga >= 0 && o.bunga <= 100)) return galat('#err2', 'Suku bunga harus 0 sampai 100 persen per tahun.');
      }
      galat('#err2'); ringkasan(); ke(3);
    });

    /* --- langkah 3 --- */
    function nasabah() {
      const dl = { status_perkawinan: $('#kawin').value, pekerjaan: $('#kerja').value.trim(), penghasilan: angka($('#hasil')) || '' };
      Object.keys(dl).forEach(k => { if (dl[k] === '') delete dl[k]; });
      return { jenis_identitas: 'KTP', no_identitas: $('#nik').value.replace(/\D/g, ''), cif: $('#cif').value.trim(), nama: $('#nama').value.trim(),
        no_hp: $('#hp').value.trim(), alamat: $('#alamat').value.trim(), data_lain: dl };
    }
    function dataProduk() {
      const o = nilaiProduk();
      if (kode() === 'kredit') { const sm = simulasi(o); if (sm) o.angsuran = Math.round(sm.angs1); }
      o.tanggal_ttd = $('#tanggal').value;
      o.petugas = CFG.petugas || '';
      return o;
    }
    function ringkasan() {
      const n = nasabah(), o = nilaiProduk(), p = PRODUK[kode()];
      let baris = [['Nasabah', n.nama], ['NIK', n.no_identitas], ['Produk', p.n]];
      if (kode() === 'kredit') {
        const sm = simulasi(o);
        baris.push(['Plafon / tenor', rupiah(o.plafon) + ' / ' + o.tenor + ' bulan'],
          ['Bunga', o.bunga + '% per tahun, ' + o.metode_bunga],
          [o.metode_bunga === 'efektif' ? 'Angsuran bulan pertama' : 'Angsuran per bulan', sm ? rupiah(sm.angs1) : '-']);
        if (o.provisi) baris.push(['Provisi / admin', rupiah(o.provisi)]);
        if (o.biaya_lain) baris.push(['Biaya lainnya', rupiah(o.biaya_lain)]);
      } else {
        p.f.forEach(f => { if (f.k in o) baris.push([f.l.replace(/ \(Rp\)$/, ''), f.t === 'rp' ? rupiah(o[f.k]) : o[f.k]]); });
      }
      $('#ringkas').innerHTML = baris.map(b => '<tr><th>' + esc(b[0]) + '</th><td>' + esc(b[1]) + '</td></tr>').join('');
    }
    document.querySelectorAll('[data-ulang]').forEach(b => b.addEventListener('click', () => pad[b.dataset.ulang].hapus()));
    $('#kembali3').addEventListener('click', () => ke(2));
    $('#btn-preview').addEventListener('click', () => {
      if (!cetakPdf(kode(), nasabah(), dataProduk(), $('#tanggal').value)) galat('#err3', 'PDF untuk produk ini belum tersedia.');
      else galat('#err3');
    });

    /* --- simpan: dokumen draft, lalu tiap berkas, lalu tandai selesai. Aman diulang: langkah yang sudah berhasil dilewati. --- */
    async function unggah(jenis, berkas, nama) {
      const fd = new FormData();
      fd.append('jenis', 'berkas'); fd.append('dokumen_id', S.dok); fd.append('jenis_file', jenis); fd.append('berkas', berkas, nama);
      await kirim(fd);
      S.selesai[jenis] = 1;
    }
    $('#btn-simpan').addEventListener('click', async () => {
      if (S.sibuk) return;
      if (!$('#baca').checked) return galat('#err3', 'Centang bahwa nasabah sudah membaca ringkasan dan dokumen.');
      if (!$('#tanggal').value) return galat('#err3', 'Tanggal wajib diisi.');
      if (pad.nasabah.kosong() || pad.petugas.kosong()) return galat('#err3', 'Tanda tangan nasabah dan petugas wajib diisi.');
      S.sibuk = true; galat('#err3'); const tb = $('#btn-simpan'); tb.disabled = true;
      try {
        if (!S.dok) {
          tb.textContent = 'Menyimpan data…';
          const r = await kirim({ jenis: 'simpan', payload: JSON.stringify({ kode_produk: kode(), nasabah: nasabah(), data_produk: dataProduk() }) });
          S.dok = r.dokumen_id; S.nomor = r.nomor;
        }
        const daftar = [['ktp', $('#f-ktp').files[0], 'ktp.jpg'], ['wajah', $('#f-wajah').files[0], 'wajah.jpg'], ['wajah_ktp', $('#f-wktp').files[0], 'wajah_ktp.jpg']];
        for (const d of daftar) {
          if (!d[1] || S.selesai[d[0]]) continue;
          tb.textContent = 'Mengunggah ' + FOTO_NAMA[d[0]].toLowerCase() + '…';
          await unggah(d[0], d[1], d[2]);
        }
        if (!S.selesai.ttd_nasabah) { tb.textContent = 'Mengunggah tanda tangan…'; await unggah('ttd_nasabah', await pad.nasabah.blob(), 'ttd.png'); }
        if (!S.selesai.ttd_petugas) await unggah('ttd_petugas', await pad.petugas.blob(), 'ttd.png');
        if (!S.dikirim) { tb.textContent = 'Menyelesaikan…'; await kirim({ jenis: 'kirim', dokumen_id: S.dok }); S.dikirim = true; }
        $('#no-dokumen').textContent = S.nomor;
        ke(4);
      } catch (e) {
        galat('#err3', e.message + (S.dok ? ' Tekan Simpan lagi untuk melanjutkan; data yang sudah terkirim tidak diulang.' : ''));
      } finally { S.sibuk = false; tb.disabled = false; tb.textContent = 'Simpan'; }
    });

    /* --- langkah 4 --- */
    $('#btn-cetak').addEventListener('click', () => { if (!cetakPdf(kode(), nasabah(), dataProduk(), $('#tanggal').value)) galat('#err4', 'PDF untuk produk ini belum tersedia.'); });
    $('#btn-baru').addEventListener('click', () => location.reload());

    isian(); ke(1);
  }

  /* =====================================================================
     RIWAYAT
     ===================================================================== */
  function riwayat() {
    const dlg = $('#dlg');
    $('#f-produk').innerHTML = '<option value="">Semua produk</option>' + Object.keys(PRODUK).map(k => '<option value="' + k + '">' + esc(PRODUK[k].n) + '</option>').join('');
    $('#tgl1').value = hariIni().slice(0, 8) + '01'; $('#tgl2').value = hariIni();

    const tabel = window.jQuery('#tbl-riwayat').DataTable({
      serverSide: true, processing: true, ordering: false, lengthChange: false, pageLength: 20, searchDelay: 500,
      language: { search: 'Cari:', processing: 'Memuat...', emptyTable: 'Belum ada dokumen', zeroRecords: 'Tidak ada yang cocok',
        info: 'Menampilkan _START_ - _END_ dari _TOTAL_ dokumen', infoEmpty: '0 dokumen', infoFiltered: '',
        paginate: { previous: 'Sebelumnya', next: 'Berikutnya' } },
      ajax: (dt, selesai) => {
        $('#err').textContent = '';
        const hasil = (rows, total) => selesai({ draw: dt.draw, data: rows, recordsTotal: total, recordsFiltered: total });
        ambil({ jenis: 'daftar', q: dt.search.value.trim(), kode_produk: $('#f-produk').value,
                tgl1: $('#tgl1').value, tgl2: $('#tgl2').value, page: Math.floor(dt.start / 20) + 1 })
          .then(r => hasil(r.rows, r.total))
          .catch(e => { $('#err').textContent = e.message; hasil([], 0); });
      },
      columns: [
        { data: 'nomor', render: v => esc(v) },
        { data: 'created_at', render: v => esc(String(v || '').slice(0, 10).split('-').reverse().join('/')) },
        { data: 'nama', render: v => esc(v) },
        { data: 'kode_produk', render: v => esc((PRODUK[v] || {}).n || v) },
        { data: 'status', render: v => '<span class="lencana ' + esc(v) + '">' + esc(STATUS[v] || v) + '</span>' },
        { data: 'id', render: v => '<button type="button" data-lihat="' + Number(v) + '">Lihat</button> <button type="button" data-cetak="' + Number(v) + '">Cetak ulang</button>' }
      ]
    });
    const muat = () => tabel.ajax.reload(null, false);
    $('#tampilkan').addEventListener('click', () => tabel.ajax.reload());

    $('#isi').addEventListener('click', async e => {
      const b = e.target.closest('button'); if (!b) return;
      b.disabled = true;
      try {
        if (b.dataset.lihat) await lihat(b.dataset.lihat);
        else if (b.dataset.cetak) {
          const d = (await ambil({ jenis: 'detail', id: b.dataset.cetak })).dokumen;
          if (!cetakPdf(d.kode_produk, d.data_nasabah, d.data_produk, d.data_produk.tanggal_ttd)) $('#err').textContent = 'PDF untuk produk ini belum tersedia.';
        }
      } catch (er) { $('#err').textContent = er.message; } finally { b.disabled = false; }
    });

    function nilai(f, v) { return f && f.t === 'rp' ? rupiah(v) : v; }
    async function lihat(id) {
      const r = await ambil({ jenis: 'detail', id: id }), d = r.dokumen, n = d.data_nasabah || {}, p = d.data_produk || {}, def = PRODUK[d.kode_produk] || { f: [] };
      const dl = (k, v) => v === '' || v == null ? '' : '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>';
      const dn = n.data_lain || {};
      const prod = Object.keys(p).filter(k => k !== 'tanggal_ttd').map(k => {
        const f = def.f.filter(x => x.k === k)[0];
        return dl(f ? f.l.replace(/ \(Rp\)$/, '') : k.replace(/_/g, ' '), f || k === 'angsuran' ? nilai(f || { t: 'rp' }, p[k]) : p[k]);
      }).join('');
      const foto = d.files.filter(f => f.url).map(f => '<figure><a href="' + esc(f.url) + '" target="_blank" rel="noopener"><img src="' + esc(f.url) + '" alt="' + esc(FOTO_NAMA[f.jenis] || f.jenis) + '"></a><figcaption>' + esc(FOTO_NAMA[f.jenis] || f.jenis) + '</figcaption></figure>').join('');
      const bolehSetuju = CFG.staff === 'pimpinan' && d.status === 'menunggu_pimpinan' && Number(d.petugas_id) !== Number(r.saya);
      dlg.innerHTML = '<h2>' + esc(d.nomor) + ' <span class="lencana ' + esc(d.status) + '">' + esc(STATUS[d.status] || d.status) + '</span></h2>' +
        '<dl>' + dl('Nasabah', n.nama) + dl('NIK', n.no_identitas) + dl('No. HP', n.no_hp) + dl('CIF', n.cif) + dl('Alamat', n.alamat) +
        dl('Status perkawinan', dn.status_perkawinan) + dl('Pekerjaan / usaha', dn.pekerjaan) + dl('Penghasilan', dn.penghasilan ? rupiah(dn.penghasilan) : '') +
        dl('Produk', def.n) + prod + dl('Tanggal', p.tanggal_ttd) + '</dl>' +
        (foto ? '<div class="foto-baris">' + foto + '</div>' : '') +
        (bolehSetuju ? '<h2>Tanda tangan pimpinan</h2><div class="pad-kotak"><canvas class="pad" id="pad-pimpinan"></canvas><span class="petunjuk">Tanda tangan di sini</span></div><button id="ulang-pimpinan">Ulangi</button>' : '') +
        '<p class="galat" id="err-dlg"></p><div class="aksi"><button id="tutup">Tutup</button>' + (bolehSetuju ? '<button class="utama" id="setujui">Setujui</button>' : '') + '</div>';
      dlg.showModal();
      $('#tutup').addEventListener('click', () => dlg.close());
      if (bolehSetuju) {
        const pp = Pad($('#pad-pimpinan')); pp.atur();
        let ttdOk = false;
        $('#ulang-pimpinan').addEventListener('click', pp.hapus);
        $('#setujui').addEventListener('click', async ev => {
          if (pp.kosong()) { $('#err-dlg').textContent = 'Tanda tangan pimpinan wajib diisi.'; return; }
          ev.target.disabled = true; $('#err-dlg').textContent = '';
          try {
            if (!ttdOk) {
              const fd = new FormData(); fd.append('jenis', 'berkas'); fd.append('dokumen_id', d.id); fd.append('jenis_file', 'ttd_pimpinan'); fd.append('berkas', await pp.blob(), 'ttd.png');
              await kirim(fd); ttdOk = true;
            }
            await kirim({ jenis: 'setujui', dokumen_id: d.id });
            dlg.close(); muat();
          } catch (er) { $('#err-dlg').textContent = er.message; ev.target.disabled = false; }
        });
      }
    }
  }

  document.addEventListener('DOMContentLoaded', () => { if ($('#wizard')) wizard(); if ($('#riwayat')) riwayat(); });
})();


/* Foto data diri: perkecil (maks 1600 px, JPEG), pratinjau, dan hapus. */
(function () {
  'use strict';
  document.querySelectorAll('.foto-isi').forEach(function (kotak) {
    var input = kotak.querySelector('input[type=file]'), zona = kotak.querySelector('.foto-zone');
    var prev = kotak.querySelector('.foto-prev'), img = prev.querySelector('img');

    function tampil() {
      var f = input.files[0];
      if (img.src) URL.revokeObjectURL(img.src);
      if (f) img.src = URL.createObjectURL(f); else img.removeAttribute('src');
      prev.hidden = !f; zona.hidden = !!f;
    }
    input.addEventListener('change', function () {
      var asli = input.files[0];
      tampil();
      if (!asli) return;
      var g = new Image(), url = URL.createObjectURL(asli);
      g.onload = function () {
        var s = Math.min(1, 1600 / Math.max(g.width, g.height)), c = document.createElement('canvas');
        c.width = Math.round(g.width * s); c.height = Math.round(g.height * s);
        c.getContext('2d').drawImage(g, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) {
          if (!b || input.files[0] !== asli) return;
          var dt = new DataTransfer();
          dt.items.add(new File([b], 'foto.jpg', { type: 'image/jpeg' }));
          input.files = dt.files;
          tampil();
        }, 'image/jpeg', 0.82);
      };
      g.onerror = function () { URL.revokeObjectURL(url); };
      g.src = url;
    });
    prev.querySelector('button').addEventListener('click', function () { input.value = ''; tampil(); });
  });
})();