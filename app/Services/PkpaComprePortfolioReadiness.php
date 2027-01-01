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

    public function secondStageScans(Collection $runs): Collection
    {
        return $runs->toBase()->filter(function ($run) {
            $portfolio = $run->currentPortfolio;

            return $portfolio && (int) $portfolio->pkpa_enrollment_id === (int) $run->pkpa_enrollment_id
                && (int) $portfolio->pkpa_program_id === (int) $run->pkpa_program_id
                && ! in_array($portfolio->status, ['cancelled', 'superseded'], true)
                && $portfolio->latestSignedDocument?->available();
        })->keyBy(fn ($run) => $run->compreVenueCode())
            ->only(array_keys(PkpaComprePolicy::SECOND_DOMAINS))
            ->map(fn ($run) => $run->currentPortfolio->latestSignedDocument);
    }

    public function examinerPdfs(PkpaCompreSession $session, string $slot): Collection
    {
        $enrollment = $session->enrollment;
        if (! $enrollment || $enrollment->trashed()
            || ! in_array($enrollment->status, ['active', 'completed'], true)) {
            return collect();
        }

        $all = $slot === 'chair' || $session->external_domain === PkpaComprePolicy::ALL_DOMAINS;
        $runs = PkpaRotationRun::query()->forCompreDocuments($session->stage)
            ->where('pkpa_program_id', $enrollment->pkpa_program_id)
            ->where('pkpa_enrollment_id', $enrollment->id)
            ->whereHas('currentPortfolio', fn ($q) => $q->where('pkpa_enrollment_id', $enrollment->id)
                ->where('pkpa_program_id', $enrollment->pkpa_program_id)
                ->whereNotIn('status', ['cancelled', 'superseded'])->whereHas('latestSignedDocument'))
            ->with('practiceDomain', 'currentPortfolio.latestSignedDocument')
            ->orderBy('id')->get();

        if ($session->stage === 'II') {
            return $this->secondStageScans($runs)->filter(fn ($pdf, $code) => $all || $slot === $code);
        }

        $runs = $runs->keyBy(fn ($run) => $run->compreVenueCode());

        return collect(PkpaComprePolicy::domains($session->stage))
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

        return $sessions->groupBy(fn ($session) => $session->stage.':'.$session->enrollment->pkpa_program_id)
            ->mapWithKeys(fn ($group) => $this->stageProgress($group)->all());
    }

    private function stageProgress(Collection $sessions): Collection
    {
        $second = $sessions->first()->stage === 'II';
        $ids = $sessions->pluck('pkpa_enrollment_id')->unique();
        $runs = $second ? collect() : $this->runsByEnrollment($ids);
        $program = $sessions->first()->enrollment->program;
        $iaDocuments = $second ? \App\Models\PkpaCompreIaDocument::latestForEnrollments($ids) : collect();
        $scans = $second
            ? PkpaRotationRun::query()->forCompreDocuments('II')
                ->where('pkpa_program_id', $program->id)->whereIn('pkpa_enrollment_id', $ids)
                ->with('practiceDomain', 'currentPortfolio.latestSignedDocument')->orderBy('id')->get()
                ->groupBy('pkpa_enrollment_id')->map(fn ($runs) => $this->secondStageScans($runs)->all())
            : $this->scansByEnrollment($program, $ids);

        return $sessions->mapWithKeys(function (PkpaCompreSession $session) use ($runs, $scans, $second, $iaDocuments) {
            $domains = PkpaComprePolicy::domains($session->stage);
            $uploaded = $second
                ? $scans->get($session->pkpa_enrollment_id, [])
                : $this->uploaded($runs->get($session->pkpa_enrollment_id, collect()), $scans->get($session->pkpa_enrollment_id, []));
            $missing = array_diff_key($domains, $uploaded);
            $iaDocument = $iaDocuments->get($session->pkpa_enrollment_id);
            if ($second && ! $iaDocument?->available()) $missing['IA'] = 'IA Sidang II';
            $blocker = $this->blocker($session, $session->externalScore?->examinerLink);

            return [$session->id => [
                'uploaded' => $uploaded,
                'ia_document' => $iaDocument?->available() ? $iaDocument : null,
                'missing' => $missing,
                'blocker' => $blocker,
                'ready' => ! $missing && ! $blocker && ! isset($session->eligibility_snapshot['verified_at']),
            ]];
        });
    }
}
