<?php

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\User;
use App\Support\PkpaComprePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PkpaCompreScheduleService
{
    public function portfolioOnlySessions(): Builder
    {
        return PkpaCompreSession::where(fn ($q) => $q->where('stage', 'II')->orWhere(fn ($first) => $first
            ->where('stage', 'I')->whereHas('enrollment.program', fn ($program) => $program->where('code', PkpaComprePolicy::PORTFOLIO_ONLY_PROGRAM))))
            ->with('enrollment.program', 'externalScore.examinerLink');
    }

    public function submitReadyPortfolios(Collection $sessions, User $actor): int
    {
        return $sessions->filter(function (PkpaCompreSession $session) use ($actor) {
            if (! PkpaComprePolicy::usesPortfolioOnly($session) || isset($session->eligibility_snapshot['verified_at'])) {
                return false;
            }
            try {
                return $this->verifyEligibility($session, [], $actor);
            } catch (ValidationException) {
                // Readiness may change between preview and submission.
                return false;
            }
        })->count();
    }

    public function assessors(): Builder
    {
        return User::where('status', 'active')->whereNotNull('core_user_id')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pembimbing_dalam', 'penguji']));
    }

    public function schedule(array $data, User $actor): PkpaCompreSession
    {
        return DB::transaction(function () use ($data, $actor) {
            // Serialize booking of the designated room, including the first booking.
            $building = DB::table('pkpa_compre_rooms')->where('code', 'GEDUNG-B')->lockForUpdate()->first()->name;
            $room = $building.(empty($data['room_number']) ? '' : ' / '.strtoupper($data['room_number']));
            $external = PkpaCompreExternalScore::whereNotNull('examiner_link_id')->findOrFail($data['external_score_id']);
            $link = PkpaCompreExaminerLink::whereKey($external->examiner_link_id)->lockForUpdate()->firstOrFail();
            $enrollment = PkpaEnrollment::whereKey($external->pkpa_enrollment_id)->lockForUpdate()->firstOrFail();
            $ids = [(int) $data['internal_one'], (int) $data['internal_two'], (int) $data['chair']];
            $assessors = $this->assessors()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($assessors->count() !== 3 || ! $assessors[$ids[2]]->hasRole('pembimbing_dalam')) {
                throw ValidationException::withMessages(['chair' => 'Pilih dua penguji internal yang berbeda dan satu dosen pembimbing dengan akun aktif.']);
            }
            $chairIsSupervisor = $enrollment->currentPublishedAssignments()
                ->forSupervisor('internal', $assessors[$ids[2]]->core_user_id)->exists();
            if (! $chairIsSupervisor) {
                throw ValidationException::withMessages(['chair' => 'Ketua sidang harus pembimbing dalam mahasiswa pada penempatan yang berlaku.']);
            }
            $start = Carbon::createFromFormat('Y-m-d\TH:i', $data['starts_at'], config('app.timezone'));
            $end = $start->copy()->addMinutes(PkpaComprePolicy::DURATION);
            if ($start->toDateString() !== $link->exam_date->toDateString() || ! $start->isSameDay($end)
                || ! $link->isAvailable() || $link->expires_at->lte($end) || ! in_array($enrollment->status, ['active', 'completed'], true)) {
                throw ValidationException::withMessages(['starts_at' => 'Jadwal harus pada tanggal tautan, selesai dalam hari yang sama, dan akses penguji harus berlaku hingga sidang selesai.']);
            }
            if (PkpaCompreSession::where('external_score_id', $external->id)->exists()
                || PkpaCompreSession::where('pkpa_enrollment_id', $enrollment->id)->where('stage', $link->stage)->exists()) {
                throw ValidationException::withMessages(['external_score_id' => 'Mahasiswa sudah memiliki jadwal Sidang Komprehensif Tahap '.$link->stage.'.']);
            }
            $overlap = PkpaCompreSession::where('starts_at', '<', $end)->where('ends_at', '>', $start);
            if ((clone $overlap)->where(fn ($q) => $q
                ->where('pkpa_enrollment_id', $enrollment->id)
                ->orWhereHas('externalScore.examinerLink', fn ($q) => $q->where(fn ($q) => $q
                    ->whereKey($link->id)
                    ->orWhere(fn ($q) => $q
                        ->whereRaw('LOWER(TRIM(examiner_name)) = ?', [mb_strtolower(trim($link->examiner_name))])
                        ->whereRaw('LOWER(TRIM(institution)) = ?', [mb_strtolower(trim($link->institution))]))))
                ->orWhereHas('internalScores', fn ($q) => $q->whereIn('assessor_user_id', $ids)))->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'Jadwal bertabrakan dengan jadwal mahasiswa atau penilai.']);
            }
            if ((clone $overlap)->where(fn ($q) => $q->where('room', $room)
                ->when($room === $building, fn ($q) => $q->orWhere('room', 'like', $building.' / %'))
                ->when($room !== $building, fn ($q) => $q->orWhere('room', $building)))->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'Ruang Sidang Gedung B sudah digunakan pada jam tersebut.']);
            }

            $session = PkpaCompreSession::create([
                'pkpa_enrollment_id' => $enrollment->id, 'external_score_id' => $external->id,
                'stage' => $link->stage, 'external_domain' => PkpaComprePolicy::ALL_DOMAINS, 'starts_at' => $start,
                'ends_at' => $end, 'room' => $room, 'created_by' => $actor->id,
                'eligibility_snapshot' => ['checks' => array_fill_keys(array_keys(PkpaComprePolicy::CHECKS), false)],
            ]);
            foreach (['internal_1', 'internal_2', 'chair'] as $index => $slot) {
                $assessor = $assessors[$ids[$index]];
                $session->internalScores()->create([
                    'pkpa_enrollment_id' => $enrollment->id, 'panel_slot' => $slot,
                    'assessor_user_id' => $assessor->id, 'assessor_name_snapshot' => user_display_name($assessor, 'pembimbing_dalam'),
                    'student_name_snapshot' => $external->student_name_snapshot, 'student_number_snapshot' => $external->student_number_snapshot,
                    'rubric_snapshot' => $external->rubric_snapshot,
                ]);
            }

            return $session;
        }, 3);
    }

    public function verifyEligibility(PkpaCompreSession $session, array $confirmed, User $actor, bool $submit = true, ?bool $ia = null): bool
    {
        return DB::transaction(function () use ($session, $confirmed, $actor, $submit, $ia) {
            $link = PkpaCompreExaminerLink::query()->lockForUpdate()->find($session->externalScore->examiner_link_id);
            $session = PkpaCompreSession::query()->lockForUpdate()->findOrFail($session->id);
            $before = $session->eligibility_snapshot;
            if ($session->stage === 'II' && isset($before['verified_at'])) return true;
            if ($session->stage === 'II' && ! $submit) {
                throw ValidationException::withMessages(['ia' => 'IA Sidang II harus berupa berkas PDF unggahan, bukan status manual.']);
            }
            if (PkpaComprePolicy::usesPortfolioOnly($session)) {
                $readiness = app(PkpaComprePortfolioReadiness::class);
                $after = $before ?? [];
                $after['checks']['ia'] = $ia ?? (bool) ($after['checks']['ia'] ?? false);
                if (! isset($after['verified_at']) && $submit) {
                    $session->externalScore->setRelation('examinerLink', $link);
                    $progress = $readiness->forSessions(collect([$session]))->get($session->id);
                    if ($progress['blocker']) {
                        throw ValidationException::withMessages(['schedule' => $progress['blocker']]);
                    }
                    $missing = $progress['missing'];
                    if ($missing) {
                        throw ValidationException::withMessages(['reports' => 'Berkas sidang belum lengkap: '.implode(', ', $missing).'.']);
                    }
                    if ($session->stage === 'II') {
                        $after['checks']['ia'] = true;
                        $after['document_policy'] = 'stage_ii_uploads_v1';
                        $after['ia_document_id'] = $progress['ia_document']->id;
                        $after['portfolio_document_ids'] = collect($progress['uploaded'])->map(fn ($document) => $document->id)->all();
                    }
                    $after['checks']['safa'] = true;
                    $after['verified_by'] = $actor->id;
                    $after['verified_at'] = now()->toIso8601String();
                }
                if ($after !== $before) {
                    $after['updated_by'] = $actor->id;
                    $after['updated_at'] = now()->toIso8601String();
                    $session->update(['eligibility_snapshot' => $after]);
                    app(PkpaAuditService::class)->record($actor, 'compre_eligibility_updated', $session, $before, $after);
                }

                return isset($after['verified_at']);
            }

            if (isset($before['verified_at'])) {
                return true;
            }

            $checks = collect(PkpaComprePolicy::CHECKS)
                ->map(fn ($label, $key) => in_array($confirmed[$key] ?? null, ['yes', 'on', 1, '1', true, 'true'], true))->all();
            $after = ['checks' => $checks, 'updated_by' => $actor->id, 'updated_at' => now()->toIso8601String()];
            if (! in_array(false, $checks, true) && $session->ends_at->isFuture() && $link?->isAvailable()
                && $link->expires_at->gt($session->ends_at)
                && $session->enrollment()->whereNull('deleted_at')->whereIn('status', ['active', 'completed'])->exists()) {
                $after['verified_by'] = $actor->id;
                $after['verified_at'] = now()->toIso8601String();
            }

            $session->update(['eligibility_snapshot' => $after]);
            app(PkpaAuditService::class)->record($actor, 'compre_eligibility_updated', $session, $before, $after);

            return isset($after['verified_at']);
        }, 3);
    }
}
