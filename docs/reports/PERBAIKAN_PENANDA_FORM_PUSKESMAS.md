# Perbaikan penanda formulir Puskesmas

Pesan kelengkapan muncul karena penanda akhir `_pkm_complete` terpasang di
cabang formulir PBF, bukan formulir Puskesmas. Permintaan yang utuh akhirnya
ditolak sebelum penyimpanan. Tidak perlu mengurangi jumlah isian mahasiswa.

Penanda dipindahkan ke akhir partial formulir Puskesmas, sehingga setiap aspek,
penilaian diri, daftar pustaka, dan lampiran mengirimkannya. Validasi server
untuk permintaan terpotong tetap aktif; tidak ada bypass atau perubahan data.

Tes memeriksa setiap form melalui DOM HTML yang dirender, penanda tepat satu
kali dan menjadi input terakhir, lalu menyimpan Portofolio I memakai nilai
penanda dari HTML. Tes tanpa penanda tetap memastikan isian lama tidak tertimpa.

Setelah kode diperbarui di VPS, jalankan `php artisan optimize:clear`.
Mahasiswa perlu memuat ulang halaman sebelum mencoba kembali. Tanggal
portofolio 7 Desember pada screenshot adalah masalah terpisah dari kegagalan
simpan; status publikasi/runtime dan snapshot perlu diperiksa sebelum koreksi.
