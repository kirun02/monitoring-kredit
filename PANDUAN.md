# Analisa Kredit v2: panduan pasang

## Isi paket
| Folder | Letak di server | Isi |
|---|---|---|
| `backend/` | `application/controllers` dan `application/models` (project API) | `Analisa.php`, `Analisa_model.php`, `Analisa_nilai_model.php`, `Setting.php`, `Setting_model.php` |
| `hosting/` | sejajar `wizard_riplay.php` | `wizard_analisa.php`, `daftar_analisa.php`, `hasil_analisa.php`, `setting_analisa.php` |
| `hosting/api/` | folder `api/` | `api_wiz_analisa.php`, `api_setting.php` |
| `hosting/assets/` | folder `assets/` | `wizard_analisa.js`, `daftar_analisa.js`, `hasil_analisa.js`, `setting_analisa.js` |
| `sql/` | PostgreSQL project API | `1_analisa_v2.sql`, `2_setting_v2.sql` |

Controller dan model baru memakai pola `Riplay.php`; folder `backend/` TIDAK menimpa file lama selain yang bernama sama.

## Urutan pasang
1. **SQL.** Baca komentar di `1_analisa_v2.sql`: bagian DROP (hapus tabel uji coba lama) sengaja dikomentari. Lalu jalankan `2_setting_v2.sql`.
2. **Backend.** Salin lima file PHP. Daftarkan route `Analisa` dan `Setting` seperti `Riplay`.
3. **Hosting.** Salin halaman, proxy, dan JS. Di `config.api.php` tambahkan `path_analisa` (menuju `/api_monitoring/Analisa`) dan `path_setting` (menuju `/api_monitoring/Setting`).
4. **Menu dan hak akses** (`akses_lib.php`):

   | Kunci halaman | Kode menu | Dipakai oleh |
   |---|---|---|
   | `wizard_analisa` | `web_wizard_analisa` | AO |
   | `daftar_analisa` | `web_daftar_analisa` | semua peran (halaman detail ikut menu ini) |
   | `setting_analisa` | `web_setting_analisa` | Admin |

## Yang harus disesuaikan (tebakan saya)
1. **Nama role** di `Analisa.php` (`ROLE_KOMITE`, `ROLE_RISIKO`) dan `Setting.php` (`ROLE_ADMIN`) harus sama dengan isi `app_user.role`.
2. **Tabel `jenis_agunan`** (kolom `kode`, `nama`, `safety_margin_pct`) adalah tebakan. Ubah di `Analisa_model::jenisAgunan()`.
3. Tabel master yang HARUS sudah ada: `app_user`, `klproduk`, `param_master`, `produk_param`, `template_kualitatif_produk`, `setting_kualitatif`, `narasi_kualitatif`, `bobot_aspek_kualitatif`, `skala_rating_kelayakan`.
4. **Konstanta aturan** (bisa diubah): ambang rasio 80% di `Analisa_nilai_model::AMBANG_RASIO`; riwayat SLIK 24 bulan di `WINDOW_BULAN` pada `wizard_analisa.js`.
5. Backend memakai `mb_substr` (butuh ekstensi mbstring, sama seperti Riplay).

## Data yang harus benar sebelum tes
- **BMPK** produk (`klproduk.bmpk`, diatur lewat menu Data Bank): nilai `Rp 1` membuat baris BMPK selalu FAILED.
- **Parameter produk**: lewat halaman Setting, tab Parameter produk, nyalakan dan isi parameter untuk tiap produk. Baris yang belum pernah disimpan = tidak dinilai. Produk tanpa satu pun parameter aktif akan menolak analisa dengan pesan galat.
- **Template wawancara** sudah dipetakan ke produk, dan **skala rating** mencakup rentang total nilai.

## Aturan yang ditegakkan server
- Analisa hanya bisa diubah AO pembuat saat status `diajukan`. Setelah final, semua terkunci.
- Parameter yang dinilai hanya 19 (daftar `DIPAKAI`). Parameter lain di `produk_param` diabaikan. Data tidak ada = FAILED.
- Rasio keuangan dinilai gabungan (lolos jika >= 80% rasio yang bisa dihitung PASS).
- Deviasi: hanya oleh AO pembuat, satu kali, hanya untuk analisa ditolak sistem. Pemutus (komite) tidak boleh sama dengan pembuat. Pembatalan hanya dari `diterima`.
- Opini main risk tidak mengubah status.
- Setiap perubahan Setting dicatat di `setting_log` (nilai sebelum dan sesudah).

## Status pengujian
Sudah diuji: sintaks semua PHP dan JS; mesin penilaian dan validasi Setting dengan database tiruan; semua halaman di browser tiruan dengan backend palsu (alur wizard sampai deviasi, daftar, detail untuk AO/komite/main risk, buka analisa via `?id=`).
**Belum diuji:** query terhadap database PostgreSQL asli, enkripsi/token API asli, tampilan di browser sungguhan.

## Belum dikerjakan
- Upload foto agunan (tabel `analisa_agunan_foto` sudah ada). Setelah jadi, tambahkan `jml_foto_agunan` ke `Analisa_nilai_model::DIPAKAI`.
- Halaman Setting untuk wawancara, bobot dan rating, jenis agunan (tahap 2 dan 3 Setting).

## Tes pertama di server (urutan saran)
1. Buka Setting, tab Produk: perbaiki angka batas. Tab Parameter produk: simpan parameter satu produk, cek Riwayat perubahan.
2. Wizard sebagai AO: isi sampai langkah 7, tutup tab di tengah, buka lagi dari Daftar (Lanjutkan).
3. Finalkan analisa yang ditolak, ajukan deviasi.
4. Login komite (bukan AO tadi): buka dari Daftar, putuskan deviasi.
5. Login main risk: beri opini.
