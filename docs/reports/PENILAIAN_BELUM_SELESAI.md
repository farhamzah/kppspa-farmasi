# Laporan proses penilaian belum selesai

Koordinator/admin membuka **Rekap Nilai > Proses Belum Selesai**, memilih program dan filter mahasiswa, lalu menggunakan Pratinjau & Cetak, Unduh PDF, atau Unduh Excel.

Laporan membaca rotasi aktif (bukan batal/superseded) dan jadwal sidang yang telah tercatat. Baris mencakup formulir atau penugasan yang belum tersedia, nilai belum diisi, draf belum dikirim, jadwal sidang masih draf, dan tim penilai sidang yang belum lengkap. Nama penilai dan tindak lanjut ikut diekspor. Satu mahasiswa dapat memiliki beberapa baris. Ini bukan audit seluruh administrasi PKPA dan tidak menyimpulkan tahap sidang yang belum dibuat sebagai kekurangan.

Nilai nol yang sudah final dihitung selesai. Nilai final tidak diubah. Penilai yang telah diganti tidak ditagih kembali; komponen tanpa penugasan aktif ditandai untuk diperiksa. Membuka dan mengunduh laporan tidak mengubah data.

Pemeriksaan otorisasi nilai wahana membandingkan ID Core sebagai string, sehingga ID numerik yang sama dari kolom basis data berbeda tetap cocok. ID berbeda, ID kosong, dan penilai berstatus replaced tetap ditolak. Tidak ada pengalihan penugasan atau migrasi data otomatis.
