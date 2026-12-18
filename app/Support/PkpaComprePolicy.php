<?php

namespace App\Support;

use App\Models\PkpaCompreSession;

class PkpaComprePolicy
{
    public const DOMAINS = ['APT' => 'Apotek', 'PBF' => 'PBF', 'PKM' => 'Puskesmas'];

    public const CHECKS = [
        'preceptor_approval' => 'Laporan tiga wahana sudah disetujui preseptor',
        'supervisor_approval' => 'Laporan tiga wahana sudah disetujui dosen pembimbing',
        'tuition' => 'Pembayaran UKT 2 sudah diverifikasi',
        'ia' => 'Implementation Arrangement (IA) tiga wahana sudah diserahkan',
        'drive' => 'Draft laporan sudah dikumpulkan di Google Drive',
        'safa' => 'Draft laporan sudah dikumpulkan di SAFA',
    ];

    public const DURATION = 90;

    public static function summary(PkpaCompreSession $session): ?array
    {
        $internal = $session->internalScores->keyBy('panel_slot');
        $domains = array_keys(self::DOMAINS);
        $panel = collect($domains)->map(fn ($code) => $code === $session->external_domain ? $session->externalScore : $internal->get($code));
        $chair = $internal->get('chair');
        if ($panel->push($chair)->contains(fn ($score) => $score?->status !== 'submitted' || $score->total === null)) {
            return null;
        }

        $examinerAverage = $panel->take(3)->avg('total');
        $numeric = round($examinerAverage * 0.60 + (float) $chair->total * 0.40, 2);

        return ['examiner_average' => $examinerAverage, 'numeric' => $numeric] + self::grade($numeric);
    }

    public static function grade(float $numeric): array
    {
        foreach ([85 => ['A', '4.00'], 80 => ['A-', '3.75'], 75 => ['B+', '3.50'], 70 => ['B', '3.00'],
            65 => ['B-', '2.75'], 60 => ['C+', '2.50'], 55 => ['C', '2.00'], 40 => ['D', '1.00'], 0 => ['E', '0.00']] as $minimum => [$letter, $points]) {
            if ($numeric >= $minimum) {
                return ['letter' => $letter, 'points' => $points];
            }
        }

        throw new \InvalidArgumentException('Nilai tidak valid.');
    }
}
