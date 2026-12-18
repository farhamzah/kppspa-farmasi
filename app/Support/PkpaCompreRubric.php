<?php

namespace App\Support;

class PkpaCompreRubric
{
    public const DECISIONS = ['pass' => 'Lulus', 'revision' => 'Lulus dengan Perbaikan', 'repeat' => 'Mengulang Ujian'];

    public static function definition(): array
    {
        return [
            'code' => 'KOMPRE-PKPA-2026-v1',
            'source' => 'Rubrik Penilaian Ujian Komprehensif PKPA.docx',
            'criteria' => [
                ['code' => 'mastery', 'label' => 'Penguasaan Materi PKPA', 'weight' => 25,
                    'levels' => [1 => 'Tidak mampu menjelaskan materi dasar.', 2 => 'Banyak konsep yang belum dipahami.', 3 => 'Menguasai konsep dasar tetapi kurang mendalam.', 4 => 'Menguasai sebagian besar materi dengan kesalahan kecil.', 5 => 'Menguasai seluruh konsep, regulasi, standar pelayanan, dan mampu mengaitkan teori dengan praktik secara tepat.']],
                ['code' => 'analysis', 'label' => 'Kemampuan Analisis Kasus', 'weight' => 20,
                    'levels' => [1 => 'Tidak mampu menganalisis kasus.', 2 => 'Analisis kurang sistematis.', 3 => 'Analisis cukup namun kurang lengkap.', 4 => 'Analisis baik dengan sedikit kekurangan.', 5 => 'Analisis sangat sistematis, lengkap, berbasis bukti ilmiah.']],
                ['code' => 'reasoning', 'label' => 'Clinical Reasoning / Problem Solving', 'weight' => 15,
                    'levels' => [1 => 'Tidak mampu menyelesaikan masalah.', 2 => 'Banyak masalah yang terlewat.', 3 => 'Masalah utama dikenali tetapi solusi kurang optimal.', 4 => 'Sebagian besar masalah berhasil diidentifikasi.', 5 => 'Mampu mengidentifikasi seluruh masalah dan memberikan solusi rasional.']],
                ['code' => 'recommendation', 'label' => 'Ketepatan Rekomendasi Kefarmasian', 'weight' => 15,
                    'levels' => [1 => 'Rekomendasi tidak sesuai.', 2 => 'Rekomendasi kurang tepat.', 3 => 'Rekomendasi cukup sesuai.', 4 => 'Rekomendasi tepat dengan sedikit koreksi.', 5 => 'Rekomendasi sangat tepat, evidence-based, sesuai pedoman terapi dan regulasi.']],
                ['code' => 'communication', 'label' => 'Komunikasi Ilmiah', 'weight' => 10,
                    'levels' => [1 => 'Sulit menyampaikan ide.', 2 => 'Komunikasi kurang jelas.', 3 => 'Komunikasi cukup namun kurang sistematis.', 4 => 'Komunikasi baik dan mudah dipahami.', 5 => 'Penyampaian sangat jelas, runtut, percaya diri, menggunakan istilah ilmiah yang tepat.']],
                ['code' => 'professionalism', 'label' => 'Sikap Profesional', 'weight' => 10,
                    'levels' => [1 => 'Tidak menunjukkan profesionalisme.', 2 => 'Kurang menunjukkan sikap profesional.', 3 => 'Cukup profesional.', 4 => 'Profesional dengan sedikit kekurangan.', 5 => 'Sangat profesional, etis, disiplin, menghargai pasien dan tim kesehatan.']],
                ['code' => 'answers', 'label' => 'Kemampuan Menjawab Pertanyaan', 'weight' => 5,
                    'levels' => [1 => 'Tidak mampu menjawab.', 2 => 'Banyak jawaban kurang tepat.', 3 => 'Sebagian besar benar.', 4 => 'Jawaban tepat dengan sedikit koreksi.', 5 => 'Seluruh jawaban tepat, argumentatif, dan berbasis referensi.']],
            ],
        ];
    }
}
