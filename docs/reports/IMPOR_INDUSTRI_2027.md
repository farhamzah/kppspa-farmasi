# Impor Penempatan Industri 2027

## Sumber dan cakupan

Daftar 36 mahasiswa dari gambar WhatsApp yang diberikan pengelola, periode 4 Januari sampai 18 Februari 2027. Data transkripsi: `database/data/pkpa-industri-2027.csv`.

| Tempat | Mahasiswa |
| --- | ---: |
| PT. Holistic Bio Medicine | 3 |
| LAFI AU | 9 |
| LAFI AD | 8 |
| LABIOVAK | 8 |
| BAGFARMAPOL | 8 |

NIM selalu diambil dari kepesertaan SAFA melalui nama yang cocok secara unik. NIM pada gambar hanya referensi, sesuai persetujuan pengguna. Khusus Iqbal Abdul Wahid, gambar menulis NIM milik Nurulita Rahayu; importer tidak boleh memilih peserta berdasarkan angka tersebut. Ejaan Andina Sahara Agusti/Agustin, Novi Elissa/Elisa Nurhasanah, Muhammad/Muhamad Firmansyah, dan Tri Wahyunitas/Wahyunityas Pardede dinormalisasi secara eksplisit. Nama ambigu tetap menghentikan impor, bukan ditebak.

Nama dan nomor kontak preseptor/CP disimpan dalam catatan penempatan. Preseptor hanya ditugaskan jika cocok secara unik dengan master tempat aktif yang memiliki referensi Core. Label gabungan Martanto/Akbar tidak dipecah menjadi akun buatan. Jika belum terhubung, catatan menyebutkan kekurangan tersebut.

## Pemeriksaan nama perusahaan

`PT. Holistic Purwakarta` dibakukan menjadi **PT. Holistic Bio Medicine**. Sumber [daftar mitra STIKes Holistik](https://stikesholistic.ac.id/mitra-kerjasama/) dan [profil STIKes Holistik](https://stikesholistic.ac.id/) menyebut perusahaan ini sebagai industri obat tradisional di Purwakarta. [Daftar layanan kalibrasi Kementerian Perindustrian](https://bbkk.kemenperin.go.id/page/kalibrasi.php/index.html) juga mencantumkan PT Holistic Bio Medicine di Pondok Salam, Purwakarta. Tidak disamakan dengan PT Holistic Indonesia (rumah sakit), PT Indonesia Sehat, atau PT Planta Holistic.

Alias lama tetap diterima dalam pencocokan. Saat `--apply`, nama master Industri yang cocok diperbarui dan diaudit; ID tempat serta snapshot publikasi lama tidak diganti. Tidak dibuat tempat duplikat.

LAFI, LABIOVAK, dan BAGFARMAPOL adalah nama instansi, bukan PT. [TNI AU](https://tni-au.mil.id/berita/detail/kuker-kasau-bandung) menyebut Lembaga Farmasi Angkatan Udara Roostyan Effendie; [Kemhan](https://www.kemhan.go.id/baharwathan/2026/02/06/kunjungan-kerja-baharwathan-ke-lembaga-biologi-vaksin-labiovak-dan-pussenkav-bandung.html) menyebut Lembaga Biologi Vaksin; [Perpol 6/2022, halaman 20](https://peraturan.bpk.go.id/Download/223908/Perpolri%20No%206%20Tahun%202022.pdf#page=20) menyebut Bagian Farmasi Kepolisian. Sebutan singkat dari daftar pengelola dipertahankan. Perubahan organisasi LAFI ke Kemhan tidak dijadikan alasan otomatis mengganti nama kontrak/kerja sama yang belum diberikan pengelola.

## Menjalankan di server

```bash
cd /var/www/kppspa-farmasi
git pull --ff-only origin main
php artisan optimize:clear
php artisan pkpa:import-industri-2027 --actor=farhamzah@ubpkarawang.ac.id
```

Periksa tabel nama/NIM SAFA, tempat, pembimbing, dan catatan. Sesudah preview sesuai:

```bash
php artisan pkpa:import-industri-2027 --actor=farhamzah@ubpkarawang.ac.id --apply
```

Default program `PKPA-2026-G1`; untuk program berbeda gunakan `--program=KODE`. Tidak perlu mengunggah CSV atau menentukan ID rancangan sumber: command memakai satu rancangan current milik program tersebut.

## Perlindungan data

Hasil diagnostik server menunjukkan master tempat domain IND masih kosong. Command kini menyiapkan lima master tempat yang belum ada, relasi program, dan availability 4 Januari - 18 Februari 2027 dalam transaksi yang sama dengan impor. Kuota mengikuti jumlah peserta pada daftar pengelola. Tanggal kerja sama, alamat, dan jam operasional tidak direkayasa. Nama pembimbing pada empat baris sumber telah dikoreksi sesuai eligibility aktif SAFA: Lina Aliyani Mardiana dan Neni Sri Gunarti. Koreksi ini tidak mengubah akun, eligibility, atau nilai yang sudah tersimpan.

- Preview menjalankan simulasi penyimpanan lengkap di dalam transaksi lalu rollback, termasuk master dan audit simulasi. File sumber disalin ke private storage untuk importer CSV existing.
- Master yang sudah ada dipakai ulang; master nonaktif atau dihapus tidak diaktifkan otomatis. Periode yang bertumpuk atau ambigu ditolak. Kapasitas existing tidak ditimpa. Persyaratan Industri dan eligibility pembimbing tetap harus tersedia; akun tidak dibuat otomatis.
- Apply memakai service penempatan yang sudah ada: tanggal program, kapasitas, bentrok mahasiswa, masa efektif pembimbing, unavailability, serta perubahan pembimbing sebelumnya tetap diperiksa.
- Seluruh apply berlangsung dalam transaksi. Kegagalan membatalkan master baru, availability, audit, rancangan revisi, dan pembaruan nama tempat.
- Penempatan lama yang identik dilewati. Yang berbeda ditolak, termasuk catatan yang sudah diedit koordinator. Impor ulang pada current plan yang sama tidak membuat revisi tambahan.
- Hasil impor berupa **rancangan draft**, bukan publikasi otomatis. Periksa di Penjadwalan/Rancangan Penempatan, lanjutkan validasi dan publikasi melalui alur yang ada.
- Tidak mengubah jadwal yang telah dipublikasikan, runtime rotasi, nilai, presensi, logbook, atau dokumen mahasiswa. Tidak mengirim notifikasi.

## Publikasi Industri Tanpa Mengubah Wahana Lama

Setelah impor sukses (V6 di produksi, ID 7), jalankan:

```bash
php artisan pkpa:publish-industri-2027 --plan=7 --actor=farhamzah@ubpkarawang.ac.id
php artisan pkpa:publish-industri-2027 --plan=7 --actor=farhamzah@ubpkarawang.ac.id --apply
```

Command memeriksa rancangan masih current, daftar 36 mahasiswa sesuai sumber, lokasi/tanggal/eligibility/beban/kapasitas/bentrok melalui service existing, dan validasi Industri. Kewajiban wahana lain tidak dinyatakan selesai. Preseptor kosong adalah peringatan; tidak dibuat akun otomatis.

Publikasi baru menyalin snapshot resmi wahana lain persis, lalu hanya menambahkan Industri. Publikasi sebelumnya tetap tersimpan sebagai superseded. Runtime, nilai, logbook, presensi, dan dokumen lama tidak diubah. Hanya 36 runtime Industri yang dibuat; notifikasi ditujukan pada peserta dan pembimbing Industri. Jadwal menjadi terbit/scheduled, bukan memalsukan status praktik sudah dimulai sebelum tanggal praktik. Dengan konfigurasi default `PKPA_PRECEPTOR_DOCUMENT_VALIDATION_ENABLED=false`, logbook langsung divalidasi Pembimbing Dalam tanpa akun preseptor. Nama preseptor/CP tetap dicatat pada catatan penempatan; nilai lapangan dapat dimasukkan Koordinator. Pesan CLI mengikuti konfigurasi server, bukan mengasumsikan alur lama.

Preview menjalankan seluruh proses termasuk pembentukan runtime dalam transaksi lalu rollback. Apply atomik, gagal bila runtime Industri sudah ada tanpa publikasi yang sesuai. Pengulangan setelah sukses tidak membuat publikasi atau runtime baru. Publikasi yang berbeda tidak ditimpa. Tidak memerlukan migrasi database.

## Pengujian

Feature test mencakup master kosong dan existing, rollback kegagalan persiapan, 36 baris/5 tempat, periode, kuota, NIM SAFA, salah NIM gambar, ejaan nama eksplisit, nama ambigu, baris ganda, preview tanpa perubahan, apply, impor ulang, penolakan timpa data, serta pembakuan nama Holistic tanpa membuat tempat baru. Pengujian menggunakan database uji; impor database produksi harus dijalankan di server oleh pengelola.
