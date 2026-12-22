# Sidang Komprehensif Tahap I

## Konfirmasi koordinator 18 Desember 2026

- Rencana sidang 29-30 Desember 2026. Satu sesi 90 menit di Gedung B; waktu mulai, pembagian mahasiswa, dan kode ruang diinput koordinator. Kode ruang memungkinkan sesi paralel. Ruang tanpa kode dianggap memakai lokasi umum dan tidak dapat tumpang tindih dengan ruang berkode.
- Sesuai konfirmasi lanjutan, satu penguji eksternal dan dua penguji internal masing-masing dapat menguji Apotek, PBF, dan Puskesmas. Ketua sidang adalah pembimbing dalam yang tercatat pada penempatan aktif mahasiswa, bukan salah satu dari tiga penguji.
- Penguji eksternal tidak punya akun atau OTP; penguji internal dan ketua memakai akun SAFA yang sudah memiliki peran sesuai. Pembimbing dan ketiga penguji mengisi rubrik yang sama secara terpisah.
- Koordinator memeriksa dua syarat: IA (Implementation Arrangement) dan laporan, masing-masing untuk Apotek, PBF, dan Puskesmas. Mahasiswa melihat kedua berkas per wahana di menu Sidang. IA diunggah di halaman itu; laporan memakai fitur Laporan Rotasi yang sudah ada. Verifikasi tetap dilakukan oleh koordinator.

## Rekap nilai

- Gabungan tiga penguji diperlakukan sebagai rata-rata dengan bobot sama. Nilai sidang = `60% x rata-rata 3 penguji + 40% x nilai dosen pembimbing`.
- Hitung setelah empat nilai terkunci. Koreksi membatalkan tampilan hasil sementara sampai nilai terkait dikirim final lagi, tanpa menghapus riwayat.
- Huruf/angka mutu berdasarkan foto tabel yang diterima, halaman tercetak 124: A mulai 85 (4,00), A- 80 (3,75), B+ 75 (3,50), B 70 (3,00), B- 65 (2,75), C+ 60 (2,50), C 55 (2,00), D 40 (1,00), E di bawah 40 (0,00). Pembulatan dua desimal dilakukan sekali setelah pembobotan.
- Huruf mutu tidak menentukan kelulusan otomatis. Belum ada perubahan nilai wahana, nilai akhir program, hasil mahasiswa, atau ketentuan Tahap II.

## Pemakaian

1. Koordinator membuat penugasan dan tautan penguji eksternal dari menu **Penguji Komprehensif**, lalu membuka **Jadwal & Rekap Komprehensif**. Bagikan tautan secara pribadi setelah penugasan waktunya lengkap.
2. Pilih mahasiswa/penguji eksternal, dua penguji internal, pembimbing, waktu mulai, dan kode ruang jika ada. Simpan jadwal sebagai draf. Isi checklist pada detail sesi; draf tidak tampil ke mahasiswa dan penguji sampai semua syarat terverifikasi. Lihat [panduan koordinator](../manuals/PANDUAN_VERIFIKASI_SYARAT_SIDANG_KOMPREHENSIF.md).
3. Dosen masuk ke **Penilaian Komprehensif**; penguji eksternal memakai tautan pribadi. Masing-masing hanya membuka penilaiannya sendiri. Koordinator melihat rekap, dapat membuka koreksi, dan melihat riwayat.
4. **Pratinjau Undangan** memakai susunan surat TA sebagai acuan. Dokumen masih draf: nomor, kop resmi, penandatangan, dan QR tidak diterbitkan atau dikirim otomatis. Jadwal terverifikasi tampil kepada mahasiswa, tetapi nilai tidak dirilis. Belum ada penjadwalan ulang atau pembatalan.

## Pemasangan

Gunakan prosedur deploy PKPA setelah backup database: fast-forward ke `main`, terapkan migrasi `pkpa_compre_*`, bangun aset, lalu bersihkan cache rute dan Blade. Jangan menjalankan migrasi atau deploy di Core/TA untuk rilis ini. Pada MariaDB, kolom kedaluwarsa memakai `DATETIME` agar perubahan metadata tautan tidak memperbaruinya secara implisit.
