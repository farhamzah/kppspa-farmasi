# Syarat Berkas Sidang II

## Cakupan

- Berkas wajib: PDF portofolio Rumah Sakit, PDF portofolio Industri, dan PDF IA Sidang II.
- Portofolio tetap dibuat di luar aplikasi dan diunggah melalui alur PDF existing. Tidak mewajibkan pengisian ulang isi portofolio.
- IA merupakan berkas Sidang II per kepesertaan; PDF dapat memuat dokumen IA untuk kedua wahana. Maksimal 20 MB.
- Tidak menambahkan syarat dokumen lain. Konfirmasi ulang rubrik tidak lagi menjadi syarat pengajuan Sidang II; rubrik dan nilai existing tidak diubah.
- Pemeriksaan teknis jadwal, status peserta, dan masa berlaku akses penguji tetap berjalan.

## Alur

Mahasiswa membuka halaman Sidang/Pengajuan Ujian, bagian berkas Tahap II, mengunggah portofolio melalui tombol per wahana dan IA pada halaman yang sama. Koordinator dapat membaca berkas atau membantu unggah IA pada detail sidang. Setelah dua portofolio dan IA tersedia, pengajuan per mahasiswa atau kolektif dapat dijalankan.

IA harus berupa berkas PDF tersimpan di private storage. Status IA manual tidak dapat menggantikan berkas pada Sidang II. IA Tahap I tetap menggunakan alur sebelumnya.

## Perlindungan Data

- Migrasi hanya membuat tabel tambahan `pkpa_compre_stage_two_ia_documents`. Tabel IA legacy per rotasi `pkpa_compre_ia_documents` tidak diubah, dihapus, atau dimigrasikan otomatis.
- Unggah ulang membuat versi baru; file dan baris versi lama tetap tersedia.
- Status sidang yang sudah memiliki `verified_at` tetap berlaku, termasuk pengesahan lama tanpa IA baru. Tidak ada backfill atau pembatalan status massal.
- Pengajuan Sidang II baru menyimpan ID versi IA dan ID portofolio dalam eligibility snapshot. Unggah ulang tidak mengganti snapshot pengesahan.
- Nilai, rubrik, jadwal, portofolio, dan catatan lama tidak diubah.
- Hak unduh: mahasiswa pemilik, admin/koordinator, dan pembimbing dalam yang ditugaskan. Bukan URL berkas publik.

## Deployment

```bash
cd /var/www/kppspa-farmasi
git pull --ff-only origin main
php artisan migrate --force
php artisan optimize:clear
```

Build frontend menggunakan `npm ci` dan `npm run build` bila server membangun aset sendiri. Tidak perlu impor atau publikasi ulang jadwal Industri.

## Verifikasi

Feature test mencakup kelengkapan dua portofolio dan IA, penolakan centang manual sebagai pengganti IA, berkas fisik hilang, upload non-PDF, akses lintas mahasiswa, penyimpanan versi, snapshot pengesahan tidak berubah, serta kompatibilitas Sidang I. Build Vite berhasil dan tampilan berkas Sidang II diperiksa dengan Playwright pada desktop 1440 px dan ponsel 390 px tanpa overflow.
