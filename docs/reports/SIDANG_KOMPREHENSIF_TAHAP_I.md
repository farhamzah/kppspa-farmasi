# Sidang Komprehensif Tahap I

## Konfirmasi koordinator 18 Desember 2026

- Rencana sidang 29-30 Desember 2026. Satu sesi 90 menit di Gedung B; waktu mulai, pembagian mahasiswa, dan kode ruang diinput koordinator. Kode ruang memungkinkan sesi paralel. Ruang tanpa kode dianggap memakai lokasi umum dan tidak dapat tumpang tindih dengan ruang berkode.
- Sesuai konfirmasi lanjutan, satu penguji eksternal dan dua penguji internal masing-masing dapat menguji Apotek, PBF, dan Puskesmas. Ketua sidang adalah pembimbing dalam yang tercatat pada penempatan aktif mahasiswa, bukan salah satu dari tiga penguji.
- Penguji eksternal tidak punya akun atau OTP; penguji internal dan ketua memakai akun SAFA yang sudah memiliki peran sesuai. Pembimbing dan ketiga penguji mengisi rubrik yang sama secara terpisah.
- Koordinator memeriksa IA (Implementation Arrangement) dan laporan portofolio per wahana untuk Apotek, PBF, dan Puskesmas. Khusus Tahap I program PKPA-2026-G1, status IA dicatat terpisah dan tidak menghambat pengajuan. MY PKPA menghitung PDF bertanda tangan yang tersedia di **Rekap Unggahan Portofolio** atau versi aktif laporan di menu **Sidang > Laporan Portofolio per Wahana**. Bila keduanya ada, PDF bertanda tangan ditampilkan dan wahana tetap dihitung sekali. IA tidak diunggah ke MY PKPA.

## Rekap nilai

- Gabungan tiga penguji diperlakukan sebagai rata-rata dengan bobot sama. Nilai sidang = `60% x rata-rata 3 penguji + 40% x nilai dosen pembimbing`.
- Hitung setelah empat nilai terkunci. Koreksi membatalkan tampilan hasil sementara sampai nilai terkait dikirim final lagi, tanpa menghapus riwayat.
- Huruf/angka mutu berdasarkan foto tabel yang diterima, halaman tercetak 124: A mulai 85 (4,00), A- 80 (3,75), B+ 75 (3,50), B 70 (3,00), B- 65 (2,75), C+ 60 (2,50), C 55 (2,00), D 40 (1,00), E di bawah 40 (0,00). Pembulatan dua desimal dilakukan sekali setelah pembobotan.
- Huruf mutu tidak menentukan kelulusan otomatis. Nilai wahana, nilai akhir program dan hasil mahasiswa tidak diubah.

## Peran dan Tahap II

- Ketua sidang dan penguji internal masuk lewat **Penguji > Sidang Komprehensif**. Pembimbing dalam yang ditugaskan pada sesi terverifikasi dapat memilih Penguji tanpa mengubah hak permanen di Core. Akses ini tidak membuka ujian lama. Nilai pembimbing per wahana tetap di **Pembimbing Dalam > Nilai per Wahana**.
- Terapkan migrasi kolom `stage` pada tautan eksternal. Tautan lama tetap Tahap I; satu tautan baru untuk satu tahap. Draf Tahap II mencakup Rumah Sakit dan Industri. Pengajuan individual memerlukan dua PDF bertanda tangan dan konfirmasi koordinator atas penggunaan rubrik Tahap I dan bobot 60:40. Jika berbeda, biarkan draf sampai ketentuan diterima. Pengajuan massal dan impor Desember 2026 tetap khusus Tahap I.
- Panduan PKPA 2026 bagian N halaman 11 menyebut laporan pembimbing, pelaksanaan oleh preseptor dan ujian komprehensif tanpa persentase gabungan. **Evaluasi > Rekap Nilai** menampilkan nilai terkirim per sumber dan per tahap tanpa menghitung nilai akhir. PDF dan Excel mengikuti filter program dan mahasiswa. Beberapa komponen di satu sel dipisahkan dengan garis miring, bukan dirata-ratakan.

## Pemakaian

1. Koordinator membuat penugasan dan tautan penguji eksternal dari menu **Sidang Komprehensif > Penguji Eksternal**, lalu membuka **Jadwal & Rekap**. Bagikan tautan secara pribadi setelah penugasan waktunya lengkap.
2. Pilih mahasiswa/penguji eksternal, dua penguji internal, pembimbing, waktu mulai, dan kode ruang jika ada. Simpan jadwal sebagai draf. Untuk Tahap I PKPA-2026-G1, **Ajukan Sidang** pada detail atau ajukan semua yang siap pada halaman daftar; peserta yang belum lengkap tetap draf. Program lain tetap memakai checklist seperti sebelumnya. Pengajuan membuat jadwal dan penilaian tampil tanpa mengirim undangan.
3. Dosen masuk ke **Penguji > Sidang Komprehensif**; penguji eksternal memakai tautan pribadi. Masing-masing hanya membuka penilaiannya sendiri. Koordinator melihat rekap, dapat membuka koreksi, dan melihat riwayat.
4. **Pratinjau Undangan** pada detail sesi tetap draf. Surat resmi dikelola melalui **Surat Undangan Internal** atau **Surat Undangan Eksternal**, lalu disahkan koordinator. Jadwal terverifikasi tampil kepada mahasiswa, tetapi nilai tidak dirilis. Membuat draf tidak mengirim surat otomatis.
5. Di **Jadwal & Rekap**, gunakan **Pratinjau Laporan**, **Cetak A4**, **Unduh PDF**, atau **Unduh Excel**. Semua keluaran memakai filter jadwal yang aktif, mencakup seluruh hasil (bukan hanya halaman yang terbuka), dan menampilkan ruang, tim sidang, serta status verifikasi. Laporan tidak memuat nilai atau tautan penguji.

## Pemasangan

Gunakan prosedur deploy PKPA setelah backup database: fast-forward ke `main`, terapkan migrasi `pkpa_compre_*`, bangun aset, lalu bersihkan cache rute dan Blade. Jangan menjalankan migrasi atau deploy di Core/TA untuk rilis ini. Pada MariaDB, kolom kedaluwarsa memakai `DATETIME` agar perubahan metadata tautan tidak memperbaruinya secara implisit.

## Impor undangan 29-30 Desember

Simpan JSON operasional di luar direktori publik VPS. File yang memuat nama dan NIM tidak masuk repository. Gunakan akun Koordinator PKPA aktif:

```bash
php artisan pkpa:import-compre-2026 /path/privat/jadwal.json --actor=email-koordinator
```

Preview mencocokkan kedua undangan (36 sesi) dengan akun dan penempatan di SAFA tanpa menulis data. Tambahkan `--apply` hanya setelah preview lulus. Impor membuat jadwal draf dengan syarat belum dicentang, tidak menimpa sesi yang berbeda, dan tidak mengirim undangan atau tautan. Bila perlu membagikan tautan baru, koordinator dapat menerbitkan ulang tautan pada penugasan penguji yang sesuai.

## Draf surat penguji eksternal

Tambahkan `--undangan-eksternal` untuk memeriksa draf surat tanpa mengimpor jadwal. Jika sesuai, tambahkan juga `--apply`. Satu surat memuat semua slot dari kedua undangan untuk satu penguji. Draf tersimpan di **Penguji Komprehensif > Surat Undangan Eksternal** dan hanya dapat dibuka Admin/Koordinator.

Draf memakai kop UBP Karawang dan Fakultas Farmasi berdasarkan dua undangan sumber. Setelah koordinator mengesahkan, surat memiliki nomor, tanggal terbit 22 Desember 2026, dan QR validasi di blok Kaprodi serta Dekan. QR memverifikasi penerbitan melalui koordinator, bukan tanda tangan elektronik tersertifikasi.

## Surat resmi penguji internal

1. Buka **Sidang Komprehensif > Surat Undangan Internal**, pilih program, lalu **Buat Draf dari Jadwal**.
2. Satu surat per penguji per tahap menggabungkan semua jadwal yang sudah diajukan, termasuk peran ketua sidang atau penguji pada setiap sesi. Jadwal yang masih draf tidak dimasukkan.
3. Periksa pratinjau, lalu sahkan satu surat atau gunakan **Sahkan Terpilih**. Akun **Penguji > Sidang Komprehensif** hanya dapat membuka surat yang sudah disahkan dan ditujukan kepadanya.
4. Untuk revisi, batalkan pengesahan satu surat atau kolektif, buat draf dari jadwal lagi, lalu sahkan kembali. Surat yang masih disahkan tidak ditimpa. QR pengesahan lama menjadi tidak berlaku.

Penambahan peserta setelah surat disahkan tidak mengubah isi surat secara diam-diam; lakukan revisi bila peserta baru perlu dicantumkan. Nilai, jadwal, dan tautan penguji eksternal tidak berubah karena proses surat ini. Rilis ini menggunakan tabel undangan yang sudah ada, tanpa migrasi baru.

## Penggantian penilai sebelum mengisi nilai

1. Admin/Koordinator membuka **Jadwal & Rekap > Lihat Detail**, lalu **Ganti Penguji** atau **Ganti Ketua Sidang** pada penilai yang diganti.
2. Pilih akun internal pengganti. Ketua pengganti harus memiliki peran Pembimbing Dalam, tetapi pergantian ini tidak mengubah penugasan pembimbing PKPA mahasiswa.
3. Untuk eksternal, pilih tautan aktif pada program, tahap, dan tanggal yang sama, atau isi nama, instansi, serta batas akses pengganti baru. Tautan lama tetap berlaku untuk mahasiswa lainnya.
4. Isi alasan, periksa konfirmasi dampak, lalu **Simpan Penggantian**. Sistem menolak benturan jadwal, penilai ganda, formulir kedaluwarsa, dan pergantian jika penilai lama sudah mengisi nilai atau catatan. Tidak ada nilai yang dihapus atau dipindahkan ke nama pengganti.
5. Surat untuk penilai lama/pengganti yang terdampak dibatalkan pengesahannya, QR lama dinonaktifkan, dan rincian draf diperbarui. Buat draf dari jadwal untuk pengganti bila belum ada, periksa, lalu sahkan ulang. Surat tanpa sesi aktif tidak dapat disahkan.

Jadwal dan nilai penilai lain tidak berubah. Riwayat mencatat nama lama, pengganti, waktu, pelaku, dan alasan. Tautan pengganti baru dapat disalin dari **Penguji Eksternal**; tidak ada undangan atau pesan yang dikirim otomatis. Fitur ini tidak memerlukan migrasi baru.

### Pengecualian bentrok untuk perpindahan aktual

Peringatan bentrok tetap muncul saat memilih pengganti yang mempunyai jadwal beririsan. Untuk kasus penilai keluar lebih awal lalu masuk ke sesi pengganti, admin/koordinator dapat membuka **Pengecualian bentrok untuk perpindahan aktual**, mencentang persetujuan khusus, memilih sidang asal, lalu mencatat waktu keluar, waktu masuk (WIB), dan alasan pengecualian.

Pengecualian hanya berlaku untuk satu sidang asal yang benar-benar berbenturan. Waktu keluar harus berada dalam jadwal asal; waktu masuk berada dalam sesi tujuan dan tidak mendahului waktu keluar. Lebih dari satu konflik, penilai ganda, atau nilai/catatan yang sudah terisi tetap ditolak. Jadwal nominal tidak diubah dan penjadwalan biasa tetap menolak bentrok tanpa opsi pengecualian. Persetujuan, waktu aktual, sesi asal, serta alasan tersimpan di riwayat penilai dan audit.

## Pengajuan massal Tahap I PKPA-2026-G1

```bash
php artisan pkpa:ajukan-kompre-2026 --actor=email-koordinator
```

Perintah ini menampilkan jumlah draf siap, laporan belum lengkap, dan draf dengan kendala jadwal (misalnya tautan penguji sudah kedaluwarsa). Tambahkan `--apply` untuk mengajukan yang siap. Perintah mengecek ulang tiga laporan, peserta, dan tautan saat mengajukan. Jadwal yang sudah tampil tidak diubah.
