<?php

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreSession;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationRun;
use App\Support\PkpaComprePolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PkpaComprePortfolioReadiness
{
    public function __construct(private PkpaPortfolioUploadReport $portfolioUploads) {}

    public function runsByEnrollment(iterable $enrollmentIds): Collection
    {
        return PkpaRotationRun::query()->forCompreDocuments()->whereIn('pkpa_enrollment_id', $enrollmentIds)
            ->with('practiceDomain', 'practiceDomainOption', 'rotationReport.currentVersion')->orderBy('id')->get()
            ->groupBy('pkpa_enrollment_id')->map(fn ($runs) => $runs->keyBy(fn ($run) => $run->compreVenueCode()));
    }

    public function scansByEnrollment(PkpaProgram $program, Collection $enrollmentIds): Collection
    {
        return $this->portfolioUploads->documentsByEnrollment($program, $enrollmentIds)
            ->map(fn ($documents) => array_filter([
                'APT' => $documents['APT'] ?? null,
                'PBF' => $documents['PBF'] ?? null,
                'PKM' => $documents['PUSKESMAS'] ?? null,
            ]));
    }

    public function examinerPdfs(PkpaCompreSession $session, string $slot): Collection
    {
        $enrollment = $session->enrollment;
        if ($session->stage !== 'I' || ! $enrollment || $enrollment->trashed()
            || ! in_array($enrollment->status, ['active', 'completed'], true)) {
            return collect();
        }

        $all = $slot === 'chair' || $session->external_domain === PkpaComprePolicy::ALL_DOMAINS;
        $runs = PkpaRotationRun::query()->forCompreDocuments()
            ->where('pkpa_program_id', $enrollment->pkpa_program_id)
            ->where('pkpa_enrollment_id', $enrollment->id)
            ->whereHas('currentPortfolio', fn ($q) => $q->where('pkpa_enrollment_id', $enrollment->id)
                ->where('pkpa_program_id', $enrollment->pkpa_program_id)
                ->whereNotIn('status', ['cancelled', 'superseded'])->whereHas('latestSignedDocument'))
            ->with('practiceDomain', 'currentPortfolio.latestSignedDocument')
            ->orderBy('id')->get()->keyBy(fn ($run) => $run->compreVenueCode());

        return collect(PkpaComprePolicy::DOMAINS)
            ->filter(fn ($name, $code) => $all || $slot === $code)
            ->map(fn ($name, $code) => $runs->get($code)?->currentPortfolio?->latestSignedDocument)
            ->filter(fn ($document) => $document?->available());
    }

    public function uploaded(Collection $runs, array $scans): array
    {
        foreach (array_keys(array_diff_key(PkpaComprePolicy::DOMAINS, $scans)) as $code) {
            $version = $runs->get($code)?->rotationReport?->currentVersion;
            if ($version && Storage::disk($version->disk)->exists($version->path)) {
                $scans[$code] = $version;
            }
        }

        return $scans;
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
        if ($sessions->isEmpty()) {
            return collect();
        }
        $ids = $sessions->pluck('pkpa_enrollment_id')->unique();
        $runs = $this->runsByEnrollment($ids);
        $scans = $this->scansByEnrollment($sessions->first()->enrollment->program, $ids);

        return $sessions->mapWithKeys(function (PkpaCompreSession $session) use ($runs, $scans) {
            $uploaded = $this->uploaded($runs->get($session->pkpa_enrollment_id, collect()), $scans->get($session->pkpa_enrollment_id, []));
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
