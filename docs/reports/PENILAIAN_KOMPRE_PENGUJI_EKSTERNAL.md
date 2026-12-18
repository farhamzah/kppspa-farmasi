# Penilaian Komprehensif oleh Penguji Eksternal

## Lingkup dan keputusan

- Penguji eksternal tidak dibuatkan akun Core maupun akun lokal, dan tidak memakai OTP.
- Admin/Koordinator membuka menu **Penguji Komprehensif**, memilih program, mencatat identitas penguji, nama/tanggal sidang, batas akses, dan mahasiswa yang ditugaskan.
- Tautan hanya ditampilkan sesaat setelah penerbitan/penggantian dan dibagikan secara pribadi oleh koordinator. Jika hilang, buat pengganti; tautan lama tidak dapat diambil kembali dari database.
- Rubrik tujuh aspek, skor 1-5, dan bobot 25/20/15/15/10/10/5 berasal dari dokumen yang diberikan pemilik proyek. Rumus setiap penilai: jumlah `(skor / 5) * bobot`.
- Referensi asli disimpan tanpa perubahan di `docs/referensi-penilaian/Rubrik Penilaian Ujian Komprehensif PKPA.docx`. SHA-256: `BF6CBF59ABE8C21D0444087441892832EE757B962A1A653E58A1AD7E1E07198F`.
- Komponen dan indikator disalin ke snapshot setiap penilaian sehingga perubahan definisi berikutnya tidak mengubah riwayat.
- Belum menggabungkan nilai empat penilai, menetapkan ambang kelulusan, memutuskan kelulusan bersama, menerbitkan undangan, atau mengubah nilai/requirement wahana. Kebijakan tersebut masih menunggu konfirmasi koordinator.
- Penugasan peserta oleh koordinator pada modul ini bukan bukti otomatis bahwa syarat sidang telah terpenuhi. Validasi UKT, IA, ACC tiga wahana dan draft laporan belum dihubungkan pada patch ini.

## Alur nilai dan koreksi

1. Penguji membuka tautan, kemudian diarahkan ke halaman bersih tanpa token di alamat halaman penilaian.
2. Penguji hanya melihat mahasiswa yang ditugaskan dalam tautannya. ID nilai milik tautan lain ditolak untuk baca maupun simpan.
3. Draf dapat parsial. Pengiriman final mewajibkan seluruh skor, keputusan penguji, dan konfirmasi atas nama penguji.
4. Nilai final terkunci di server dan tampil sebagai ringkasan baca-saja, bukan form yang tampak masih aktif.
5. Koordinator membuka nilai final untuk koreksi dengan alasan wajib. Penguji melihat catatan tersebut dan mengirim ulang nilai final.
6. Riwayat mempertahankan nilai sebelum/sesudah, komentar, keputusan, status, versi, waktu, serta aktor pengelola atau pemegang tautan. Nilai lama tidak dihapus oleh koreksi atau pencabutan akses.

## Pembatasan akses

- Pengecualian akun ini hanya berlaku untuk route `penguji-kompre/*`, berdasarkan persetujuan eksplisit pemilik proyek. Area pengelolaan tetap memakai `auth`, `active`, `role.selected`, dan role admin/koordinator.
- Token acak 64 karakter disimpan sebagai SHA-256 saja. Tidak ada token di tabel riwayat atau snapshot nilai.
- Batas akses diperiksa pada setiap baca dan simpan. Mengganti token membatalkan tautan serta sesi sebelumnya; mencabut tautan membatalkan sesi yang sudah terbuka.
- Penyimpanan mengunci baris akses lalu nilai dalam satu transaksi. Versi optimistis menolak form lama yang hendak menimpa perubahan lebih baru.
- Semua POST mempertahankan CSRF Laravel. Pembatas permintaan bernama sendiri, `pkpa-compre-external`, menggunakan prefix khusus, tidak berbagi key throttle numerik endpoint lain.
- Halaman memakai `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer`, serta instruksi noindex/nofollow/noarchive.
- Tautan adalah kredensial akses: siapa pun yang memilikinya dapat menilai. Riwayat `external_link_holder` bukan verifikasi identitas manusia, bukan tanda tangan digital, dan bukan bukti nonrepudiasi.
- Operator perlu menyamarkan bagian token pada log akses proxy/web server, tidak memasang analitik pihak ketiga pada halaman ini, serta tidak membagikan tautan di grup. URL awal tetap dapat tersimpan di riwayat browser/log infrastruktur di luar aplikasi.

## Pengujian

- Pengujian akhir terarah: **38 tes lulus, 302 assertions**, mencakup `PkpaCompreExternalAssessmentTest`, `RoleDashboardTest`, dan `Tahap08PkpaAssessmentTest`.
- Tes fitur baru: 12 skenario, termasuk akses silang, token salah, sesi tanpa capability, kedaluwarsa, pencabutan/penggantian, draf parsial/kosong, skor di luar rentang, kunci asing pada payload, hitungan server, final terkunci, versi lama, pembukaan koreksi, riwayat nilai, role, dan peserta lintas program.
- Browser nyata Playwright/Chrome lokal: viewport 1366x900 dan 390x844; daftar mahasiswa, form, draf, konfirmasi kirim final, total 80, dan penguncian berhasil. Pemeriksaan overflow horizontal lulus. Screenshot diperiksa; ringkasan final tidak menampilkan radio, textarea, atau select.
- `npm run build`: lulus. Pemeriksaan sintaks PHP dan format Pint berkas baru: lulus.
- Percobaan suite menyeluruh awal: **470 lulus, 31 gagal**. Dua kegagalan ekspektasi menu diperbaiki dan lulus pada pengujian terarah. Kegagalan lain mencakup pengujian rute/teks KP legacy dan layar integrasi; tidak diperbaiki secara melebar dalam patch ini. Belum ada pembandingan baseline seluruh kegagalan, sehingga tidak diklaim semua tes lulus atau semuanya telah terbukti kegagalan lama.
- Database pengujian memakai SQLite sementara. Tidak ada perubahan data VPS, akun penguji nyata, atau repository Core/TA.

## Pemasangan setelah persetujuan rilis

Perlu backup database terlebih dahulu, tinjau hasil regression yang belum hijau, lalu update kode, jalankan `php artisan migrate --force`, build aset melalui prosedur deploy yang biasa, dan bersihkan cache aplikasi. Migrasi hanya menambah tiga tabel `pkpa_compre_*`; tidak memperbarui nilai lama. Jangan menerbitkan tautan penguji nyata sebelum HTTPS dan pengaturan session aman terverifikasi.

Patch belum di-commit, di-push, atau dipasang ke VPS oleh pekerjaan ini.
