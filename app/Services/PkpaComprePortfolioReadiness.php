<?php

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreSession;
use App\Models\PkpaRotationRun;
use App\Support\PkpaComprePolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PkpaComprePortfolioReadiness
{
    public function runsByEnrollment(iterable $enrollmentIds): Collection
    {
        return PkpaRotationRun::query()->forCompreDocuments()->whereIn('pkpa_enrollment_id', $enrollmentIds)
            ->with('practiceDomain', 'practiceDomainOption', 'rotationReport.currentVersion')->orderBy('id')->get()
            ->groupBy('pkpa_enrollment_id')->map(fn ($runs) => $runs->keyBy(fn ($run) => $run->compreVenueCode()));
    }

    public function uploaded(Collection $runs): array
    {
        return array_filter(PkpaComprePolicy::DOMAINS, function ($code) use ($runs) {
            $version = $runs->get($code)?->rotationReport?->currentVersion;

            return $version && Storage::disk($version->disk)->exists($version->path);
        }, ARRAY_FILTER_USE_KEY);
    }

    public function blocker(PkpaCompreSession $session, ?PkpaCompreExaminerLink $link): ?string
    {
        if (! in_array($session->enrollment?->status, ['active', 'completed'], true)) {
            return 'Status peserta tidak aktif atau selesai.';
        }
        if (! $session->ends_at->isFuture()) {
            return 'Waktu sidang sudah berakhir.';
        }
        if (! $link?->isAvailable() || $link->expires_at->lte($session->ends_at)) {
            return 'Tautan penguji eksternal tidak berlaku sampai sidang selesai.';
        }

        return null;
    }

    public function forSessions(Collection $sessions): Collection
    {
        $sessions = $sessions->filter(fn ($session) => PkpaComprePolicy::usesPortfolioOnly($session));
        $runs = $this->runsByEnrollment($sessions->pluck('pkpa_enrollment_id')->unique());

        return $sessions->mapWithKeys(function (PkpaCompreSession $session) use ($runs) {
            $uploaded = $this->uploaded($runs->get($session->pkpa_enrollment_id, collect()));
            $missing = array_diff_key(PkpaComprePolicy::DOMAINS, $uploaded);
            $blocker = $this->blocker($session, $session->externalScore?->examinerLink);

            return [$session->id => [
                'uploaded' => $uploaded,
                'missing' => $missing,
                'blocker' => $blocker,
                'ready' => ! $missing && ! $blocker && ! isset($session->eligibility_snapshot['verified_at']),
            ]];
        });
    }
}
