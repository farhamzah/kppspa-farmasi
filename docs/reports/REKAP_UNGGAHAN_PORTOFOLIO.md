# Rekap Unggahan Portofolio PKPA

- Menu pengelola Portofolio PKPA langsung membuka rekap. Satu baris per peserta program, termasuk peserta aktif, ditunda, atau selesai yang belum memiliki portofolio. Peserta draf, dibatalkan, dan diarsipkan tidak masuk.
- Rekap, pratinjau, PDF, dan Excel menggunakan lima wahana utama: Apotek, PBF, Pemerintahan, Rumah Sakit, dan Industri. Sel kosong berarti belum ada PDF yang tersedia, termasuk jika rotasinya belum dimulai. Tanda unggah bukan persetujuan pembimbing, bukan pemeriksaan tanda tangan, dan bukan pemeriksaan bahwa scan sesuai isi terbaru.
- Pemerintahan menandai adanya PDF dari Puskesmas, Dinas Kesehatan, atau Loka BPOM. Pilihan penempatan dapat disaring pada tampilan **Per Wahana > Pemerintahan**. Sel dengan beberapa PDF membuka detail mahasiswa. Untuk sidang, hanya PDF Puskesmas yang dihitung sebagai laporan Puskesmas.
- Judul kolom dapat dibuka untuk melihat unggahan per wahana. Matriks mempertahankan judul kolom dan nama mahasiswa saat tabel digulir.
- Pilih program dan cari nama/NIM. Pilih wahana untuk menyaring mahasiswa yang sudah atau belum unggah; semua kolom tetap terlihat. Jumlah pada kepala kolom dan ekspor Excel mengikuti filter untuk seluruh hasil, bukan hanya halaman berjalan.
- Nama mahasiswa membuka detail per wahana, termasuk pratinjau dan unduh scan terbaru, unduhan keluaran portofolio dari sistem, riwayat PDF, terbitkan, dan buka ulang sesuai status. Centang membuka PDF melalui akses yang sudah dilindungi. Template tersedia di tab terpisah.
- Hak akses tidak berubah: rekap dan ekspor hanya untuk admin/koordinator. Ekspor menyimpan nilai teks sebagai string, termasuk NIM berawalan nol dan nama yang diawali karakter formula.
- Tidak ada migrasi, perubahan status, perubahan berkas mahasiswa, atau perubahan syarat sidang.
- Tab **Per Mahasiswa** menampilkan matriks semua wahana dan detail satu mahasiswa. Tab **Per Wahana** menampilkan satu wahana, status tiap mahasiswa, dan akses pratinjau/unduh untuk scan yang tersedia.
- Pratinjau rekap, cetak A4 landscape, PDF, dan Excel memakai data serta filter yang sama. Keluaran Per Wahana hanya menyertakan kolom wahana terpilih. Keluaran mencakup semua hasil filter, bukan hanya halaman daftar yang sedang dibuka.

## Verifikasi Lokal

- 32 tes portofolio lulus (479 assertions), termasuk pemisahan Puskesmas, filter sudah/belum, akses koordinator, serta kolom dan NIM pada file Excel.
- Build Vite lulus. Uji Playwright desktop 1440 px dan ponsel 390 px lulus untuk rekap, filter, detail, kembali dengan filter yang sama, dan gulir horizontal terbatas pada tabel.
- Setelah penambahan pratinjau/cetak/PDF: 33 tes lulus (525 assertions), termasuk regresi pelaporan. PDF unduhan dan PDF hasil cetak A4 diperiksa dengan 40 peserta fiktif; header tabel berulang dan semua baris tersedia. Pratinjau diperiksa pada 1440 px dan 390 px.
