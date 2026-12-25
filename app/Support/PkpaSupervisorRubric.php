<?php

namespace App\Support;

use App\Models\PkpaRotationComponentScore;

class PkpaSupervisorRubric
{
    public const VERSION = 'PANDUAN-PKPA-2026-DOSPEM-v1';

    public const PBF_REFERENCE = 'Lembar Penilaian Dospem PKPA PBF (revisi 100%)';

    public const APPENDICES = ['APT' => 9, 'RS' => 12, 'PKM' => 15, 'DINKES' => 18, 'LOKAPOM' => 21, 'PBF' => 23, 'IND' => 25];

    public static function supports(PkpaRotationComponentScore $score, string $key): bool
    {
        if ($key === 'APT') {
            return true;
        }

        // A legacy total (including a draft or zero) must never become an empty rubric.
        return isset(self::APPENDICES[$key]) && (float) $score->component?->maximum_raw_score === 100.0
            && (($score->status === 'not_started' && $score->raw_score === null && blank($score->source_summary) && blank($score->comments))
                || (data_get($score->source_summary, 'version') === self::VERSION && data_get($score->source_summary, 'rubric_key') === $key));
    }

    public static function sections(string $key): array
    {
        return match ($key) {
            'APT' => PkpaApotekAssessment::sections('internal_supervisor'),
            'PBF' => [
                self::group('portfolio', 'Portofolio PKPA', [10, 5, 5],
                    ['Kelengkapan isi portofolio', 'Kerapihan dan sistematika penyusunan', 'Kelengkapan dokumentasi kegiatan'], [
                        5 => 'Sangat lengkap, sistematis, dan sesuai pedoman',
                        4 => 'Lengkap, terdapat kekurangan kecil',
                        3 => 'Cukup lengkap',
                        2 => 'Kurang lengkap',
                        1 => 'Tidak lengkap',
                    ]),
                self::group('logbook', 'Logbook Harian', [5, 5],
                    ['Kelengkapan logbook', 'Konsistensi pengisian logbook'], [
                        5 => 'Lengkap, konsisten, tervalidasi',
                        4 => 'Hampir lengkap',
                        3 => 'Cukup',
                        2 => 'Banyak yang kosong',
                        1 => 'Tidak tersedia',
                    ]),
                self::group('report', 'Laporan Kegiatan', [5, 5, 10],
                    ['Kesesuaian isi dengan kegiatan PKPA', 'Kemampuan mendeskripsikan kegiatan', 'Analisis dan pembahasan'], [
                        5 => 'Analisis sangat baik dan kritis',
                        4 => 'Analisis baik',
                        3 => 'Deskriptif',
                        2 => 'Kurang mendalam',
                        1 => 'Tidak sesuai',
                    ]),
                self::group('case', 'Studi Kasus', [5, 10, 5],
                    ['Ketepatan identifikasi masalah', 'Analisis kasus berdasarkan CDOB dan regulasi', 'Ketepatan rekomendasi penyelesaian'], [
                        5 => 'Analisis komprehensif dan solusi tepat',
                        4 => 'Analisis baik',
                        3 => 'Analisis cukup',
                        2 => 'Analisis kurang',
                        1 => 'Tidak mampu menganalisis',
                    ]),
                self::group('presentation', 'Presentasi dan Seminar', [5, 5, 5],
                    ['Penguasaan materi', 'Kemampuan komunikasi', 'Kemampuan menjawab pertanyaan'], [
                        5 => 'Sangat komunikatif dan menguasai materi',
                        4 => 'Menguasai materi',
                        3 => 'Cukup',
                        2 => 'Kurang percaya diri',
                        1 => 'Tidak menguasai',
                    ]),
                self::group('attitude', 'Sikap Akademik', [5, 3, 2],
                    ['Etika akademik dan profesionalisme', 'Kedisiplinan', 'Inisiatif dan kemandirian'], [
                        5 => 'Sangat profesional',
                        4 => 'Profesional',
                        3 => 'Cukup',
                        2 => 'Kurang disiplin',
                        1 => 'Tidak profesional',
                    ]),
                self::group('reflection', 'Refleksi dan Self Assessment', [5],
                    ['Kedalaman refleksi dan evaluasi diri'], [
                        5 => 'Reflektif, kritis, dan realistis',
                        4 => 'Reflektif',
                        3 => 'Cukup',
                        2 => 'Kurang mendalam',
                        1 => 'Tidak ada refleksi',
                    ]),
            ],
            'RS', 'PKM' => [
                self::group('portfolio', 'Portofolio', 5, ['Kelengkapan isi portofolio', 'Sistematika penulisan', 'Kerapihan dan format penulisan', 'Kelengkapan logbook', 'Kelengkapan dokumentasi']),
                self::group('case', 'Laporan Kasus', [3, 5, 5, 4, 4, 4], ['Pengumpulan data pasien', 'Ketepatan penyusunan SOAP', 'Analisis Drug Related Problem (DRP)', 'Monitoring terapi obat', 'Ketepatan intervensi farmasi', 'Kesimpulan kasus']),
                self::group('presentation', 'Presentasi', 5, ['Penguasaan materi', 'Kemampuan komunikasi', 'Ketepatan menjawab pertanyaan', 'Penyampaian materi']),
                self::group('attitude', 'Sikap Akademik', 4, ['Kedisiplinan', 'Tanggung jawab', 'Etika profesi', 'Keaktifan', 'Kemampuan bekerja sama']),
                self::group('professional', 'Pengembangan Profesional', 2, ['Kemampuan berpikir kritis', 'Kemampuan problem solving', 'Pemanfaatan evidence based medicine/pharmacy', 'Inisiatif belajar mandiri', 'Kemampuan refleksi diri']),
            ],
            'DINKES' => [
                self::group('portfolio', 'Portofolio PKPA', 10, ['Kelengkapan portofolio', 'Logbook harian', 'Laporan kegiatan', 'Dokumentasi kegiatan']),
                self::group('case', 'Studi Kasus dan Analisis', [5, 10, 10], ['Identifikasi masalah', 'Analisis kasus', 'Solusi dan rekomendasi']),
                self::group('reflection', 'Refleksi dan Self Assessment', 5, ['Refleksi diri', 'Self assessment']),
                self::group('presentation', 'Presentasi/Ujian PKPA', 5, ['Penguasaan materi', 'Kemampuan presentasi', 'Kemampuan menjawab pertanyaan']),
                self::group('attitude', 'Sikap Akademik', 5, ['Disiplin dan etika', 'Profesionalisme']),
            ],
            'LOKAPOM' => [
                self::group('attendance', 'Kehadiran dan Disiplin', 5, ['Kehadiran selama PKPA', 'Ketepatan waktu']),
                self::group('logbook', 'Logbook Harian', 3, ['Kelengkapan logbook', 'Kesesuaian kegiatan dengan jadwal', 'Kejelasan uraian kegiatan', 'Refleksi harian', 'Validasi preseptor']),
                self::group('report', 'Laporan Kegiatan', 4, ['Sistematika penulisan', 'Ketepatan isi', 'Analisis kegiatan', 'Pembahasan berdasarkan regulasi', 'Kesimpulan dan rekomendasi']),
                self::group('case', 'Studi Kasus', 4, ['Identifikasi masalah', 'Ketepatan analisis', 'Penggunaan regulasi', 'Ketepatan rekomendasi', 'Kemampuan berpikir kritis']),
                self::group('portfolio', 'Portofolio PKPA', 4, ['Kelengkapan dokumen', 'Kerapihan penyusunan', 'Kesesuaian format', 'Dokumentasi kegiatan', 'Refleksi dan self assessment']),
                self::group('presentation', 'Seminar/Presentasi Akhir', 3, ['Penguasaan materi', 'Kemampuan presentasi', 'Kemampuan menjawab pertanyaan', 'Penggunaan media presentasi', 'Sikap ilmiah']),
            ],
            'IND' => [
                self::average('portfolio', 'Portofolio PKPA', 20, ['Kelengkapan dokumen', 'Kerapihan dan sistematika', 'Konsistensi format']),
                self::average('logbook', 'Logbook Harian', 15, ['Kelengkapan kegiatan harian', 'Kesesuaian dengan aktivitas PKPA', 'Refleksi pembelajaran']),
                self::average('report', 'Laporan Kegiatan per Unit', 20, ['Penguasaan materi', 'Analisis kegiatan', 'Kesesuaian teori dengan praktik', 'Penggunaan referensi']),
                self::average('case', 'Studi Kasus', 15, ['Identifikasi masalah', 'Analisis akar penyebab', 'Alternatif penyelesaian', 'Dasar regulasi dan literatur']),
                self::average('presentation', 'Presentasi Seminar PKPA', 15, ['Penguasaan materi', 'Penyampaian materi', 'Kemampuan menjawab pertanyaan', 'Penggunaan media presentasi']),
                self::average('attitude', 'Sikap Akademik dan Profesionalisme', 15, ['Disiplin', 'Etika akademik', 'Tanggung jawab', 'Komunikasi', 'Kerja sama']),
            ],
            default => [],
        };
    }

    private static function average(string $code, string $title, int $weight, array $names): array
    {
        return self::group($code, $title, array_fill(0, count($names), $weight / count($names)), $names);
    }

    private static function group(string $code, string $title, int|array $weights, array $names, ?array $rubric = null): array
    {
        $criteria = [];
        foreach ($names as $index => $name) {
            $criteria[] = [
                'code' => $code.'_'.($index + 1), 'name' => $name,
                'weight' => is_array($weights) ? $weights[$index] : $weights,
                'automatic' => false, 'rubric' => $rubric ?? PkpaApotekAssessment::generalRubric(),
            ];
        }

        return compact('code', 'title', 'criteria') + ['weight' => array_sum(array_column($criteria, 'weight'))];
    }
}
