# Sidang Komprehensif Tahap I

## Konfirmasi koordinator 18 Desember 2026

- Rencana sidang 29-30 Desember 2026. Satu sesi 90 menit di Gedung B; waktu mulai, pembagian mahasiswa, dan kode ruang diinput koordinator. Kode ruang memungkinkan sesi paralel. Ruang tanpa kode dianggap memakai lokasi umum dan tidak dapat tumpang tindih dengan ruang berkode.
- Satu penguji untuk masing-masing Apotek, PBF, dan Puskesmas. Koordinator memilih satu slot eksternal; dua slot sisanya untuk penguji internal. Ketua sidang adalah pembimbing dalam yang tercatat pada penempatan aktif mahasiswa, bukan salah satu dari tiga penguji.
- Penguji eksternal tidak punya akun atau OTP; penguji internal dan ketua memakai akun SAFA yang sudah memiliki peran sesuai. Pembimbing dan ketiga penguji mengisi rubrik yang sama secara terpisah.
- Koordinator mengonfirmasi per mahasiswa bahwa ACC preseptor dan dosen pembimbing untuk tiga wahana, UKT 2, IA (Implementation Arrangement) tiga wahana, dan draft di Google Drive serta SAFA sudah diperiksa. Checklist adalah verifikasi manual, bukan integrasi pembayaran atau Google Drive.

## Rekap nilai

- Gabungan tiga penguji diperlakukan sebagai rata-rata dengan bobot sama. Nilai sidang = `60% x rata-rata 3 penguji + 40% x nilai dosen pembimbing`.
- Hitung setelah empat nilai terkunci. Koreksi membatalkan tampilan hasil sementara sampai nilai terkait dikirim final lagi, tanpa menghapus riwayat.
- Huruf/angka mutu berdasarkan foto tabel yang diterima, halaman tercetak 124: A mulai 85 (4,00), A- 80 (3,75), B+ 75 (3,50), B 70 (3,00), B- 65 (2,75), C+ 60 (2,50), C 55 (2,00), D 40 (1,00), E di bawah 40 (0,00). Pembulatan dua desimal dilakukan sekali setelah pembobotan.
- Huruf mutu tidak menentukan kelulusan otomatis. Belum ada perubahan nilai wahana, nilai akhir program, hasil mahasiswa, atau ketentuan Tahap II.

## Pemakaian

1. Koordinator membuat penugasan dan tautan penguji eksternal dari menu **Penguji Komprehensif**, lalu membuka **Jadwal & Rekap Komprehensif**. Bagikan tautan secara pribadi setelah penugasan waktunya lengkap.
2. Pilih mahasiswa/penguji eksternal, wahana penguji tersebut, dua penilai internal, pembimbing, waktu mulai, dan kode ruang jika ada. Lengkapi verifikasi syarat, lalu simpan.
3. Dosen masuk ke **Penilaian Komprehensif**; penguji eksternal memakai tautan pribadi. Masing-masing hanya membuka penilaiannya sendiri. Koordinator melihat rekap, dapat membuka koreksi, dan melihat riwayat.
4. **Pratinjau Undangan** memakai susunan surat TA sebagai acuan. Dokumen masih draf: nomor, kop resmi, penandatangan, dan QR tidak diterbitkan atau dikirim otomatis. Belum ada penjadwalan ulang/pembatalan, rilis mahasiswa, atau publikasi resmi.

## Pemasangan

Gunakan prosedur deploy PKPA setelah backup database: fast-forward ke `main`, terapkan migrasi `pkpa_compre_*`, bangun aset, lalu bersihkan cache rute dan Blade. Jangan menjalankan migrasi atau deploy di Core/TA untuk rilis ini. Pada MariaDB, kolom kedaluwarsa memakai `DATETIME` agar perubahan metadata tautan tidak memperbaruinya secara implisit.
