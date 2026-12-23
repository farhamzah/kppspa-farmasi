<?php

namespace App\Support;

use App\Models\PkpaCompreSession;

class PkpaComprePolicy
{
    public const DOMAINS = ['APT' => 'Apotek', 'PBF' => 'PBF', 'PKM' => 'Puskesmas'];

    public const ALL_DOMAINS = 'ALL';

    public const ALL_DOMAINS_LABEL = 'Apotek, PBF, dan Puskesmas';

    public const SECOND_DOMAINS = ['RS' => 'Rumah Sakit', 'IND' => 'Industri'];

    public static function domains(string $stage): array
    {
        return match ($stage) {
            'I' => self::DOMAINS,
            'II' => self::SECOND_DOMAINS,
            default => [],
        };
    }

    public static function domainLabel(string $stage): string
    {
        return $stage === 'II' ? 'Rumah Sakit dan Industri' : self::ALL_DOMAINS_LABEL;
    }

    public const CHECKS = [
        'ia' => 'Implementation Arrangement (IA) tiga wahana sudah diserahkan',
        'safa' => 'Laporan portofolio per wahana sudah dikumpulkan di MY PKPA',
    ];

    public const DURATION = 90;

    public const PORTFOLIO_ONLY_PROGRAM = 'PKPA-2026-G1';

    public static function usesPortfolioOnly(PkpaCompreSession $session): bool
    {
        return $session->stage === 'II' || ($session->stage === 'I'
            && $session->enrollment?->program?->code === self::PORTFOLIO_ONLY_PROGRAM);
    }

    public static function confirmedChecks(PkpaCompreSession $session): array
    {
        return array_filter(array_intersect_key($session->eligibility_snapshot['checks'] ?? [], self::CHECKS));
    }

    public static function slots(PkpaCompreSession $session): array
    {
        return $session->external_domain === self::ALL_DOMAINS
            ? ['internal_1' => 'Penguji Internal 1', 'internal_2' => 'Penguji Internal 2', self::ALL_DOMAINS => 'Penguji Eksternal']
            : self::DOMAINS;
    }

    public static function coverage(PkpaCompreSession $session, string $slot): string
    {
        if ($slot === 'chair') {
            return 'Ketua Sidang / Pembimbing';
        }

        if ($session->external_domain === self::ALL_DOMAINS) {
            return self::slots($session)[$slot].' / '.self::domainLabel($session->stage);
        }

        return self::DOMAINS[$slot];
    }

    public static function summary(PkpaCompreSession $session): ?array
    {
        $internal = $session->internalScores->keyBy('panel_slot');
        $panel = collect(array_keys(self::slots($session)))->map(fn ($code) => $code === $session->external_domain ? $session->externalScore : $internal->get($code));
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
