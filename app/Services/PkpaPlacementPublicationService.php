<?php

namespace App\Services;

use App\Models\PkpaInternalSupervisorEligibility;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPublishedAssignment;
use App\Models\PkpaPublishedAssignmentSupervisor;
use App\Models\PkpaRotationAssignment;
use App\Models\PkpaScheduleAcknowledgement;
use App\Models\PkpaSiteFieldSupervisor;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PkpaPlacementPublicationService
{
    public function __construct(
        private readonly PkpaPlacementReviewService $reviewService,
        private readonly PkpaPlacementNotificationService $notificationService,
        private readonly PkpaRotationRunService $runs,
        private readonly PkpaAuditService $audit,
    ) {}

    public function publish(PkpaPlacementPlan $plan, array $data, ?User $actor): PkpaPlacementPublication
    {
        if (! config('my_pkpa.publication_enabled')) {
            throw ValidationException::withMessages(['publication' => 'Publikasi penempatan sedang dinonaktifkan.']);
        }
        if (! $actor?->hasRole('koordinator_kp')) {
            throw ValidationException::withMessages(['authorization' => 'Hanya Koordinator PKPA yang dapat mempublikasikan jadwal.']);
        }
        if (($data['confirmation'] ?? null) !== $plan->program?->code) {
            throw ValidationException::withMessages(['confirmation' => 'Konfirmasi harus sama dengan kode program.']);
        }

        $publication = DB::transaction(function () use ($plan, $data, $actor) {
            $plan = PkpaPlacementPlan::with(['program', 'assignments.supervisors'])->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $existing = PkpaPlacementPublication::where('pkpa_placement_plan_id', $plan->id)->where('status', 'published')->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $review = $this->reviewService->review($plan, $actor, true);
            if (! $review['ready']) {
                throw ValidationException::withMessages(['review' => 'Rancangan belum memenuhi checklist publikasi.']);
            }

            $number = ((int) PkpaPlacementPublication::where('pkpa_program_id', $plan->pkpa_program_id)->lockForUpdate()->max('publication_number')) + 1;
            $previousPublication = PkpaPlacementPublication::query()
                ->with(['assignments.supervisors', 'acknowledgements'])
                ->where('pkpa_program_id', $plan->pkpa_program_id)
                ->where('is_current', true)
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();
            $previousPublication?->update(['is_current' => false, 'current_key' => null, 'status' => 'superseded']);

            $publication = PkpaPlacementPublication::create([
                'pkpa_program_id' => $plan->pkpa_program_id,
                'pkpa_placement_plan_id' => $plan->id,
                'publication_number' => $number,
                'revision_number' => 0,
                'code' => $this->code($plan, $number, 0),
                'title' => $data['title'] ?? 'Jadwal Penempatan PKPA '.$plan->program->name,
                'status' => 'publishing',
                'is_current' => false,
                'effective_at' => $data['effective_at'] ?? now(),
                'summary' => ['note' => $data['note'] ?? null] + $review,
                'validation_snapshot' => $review,
                'published_by_core_user_id' => $actor?->core_user_id,
            ]);

            $this->snapshotAssignments($publication, $plan);
            if ($previousPublication) {
                $this->carryForwardUnchangedAcknowledgements($previousPublication, $publication);
            }
            $publication->update([
                'status' => 'published',
                'is_current' => true,
                'current_key' => 'PROGRAM:'.$plan->pkpa_program_id,
                'published_at' => now(),
                'summary' => array_merge($publication->summary ?? [], [
                    'assignments' => $publication->assignments()->count(),
                    'students' => $publication->assignments()->distinct('student_core_user_id')->count('student_core_user_id'),
                ]),
            ]);
            $this->audit->record($actor, 'placement_publication_published', $publication, null, $publication->only(['code', 'publication_number', 'revision_number']));
            $this->preparePublishedPanels($publication, $actor);

            return $publication->fresh(['assignments.supervisors']);
        });

        DB::afterCommit(fn () => $this->notificationService->createPublicationNotifications($publication, 'placement_published'));

        return $publication;
    }

    private function preparePublishedPanels(PkpaPlacementPublication $publication, ?User $actor): void
    {
        if (config('my_pkpa.rotation_operations_enabled') && config('my_pkpa.assessment_enabled')) {
            $this->runs->createFromPublication($publication, $actor, prepareDefaults: true);
        }
    }

    public function syncLockedPlanToPortal(PkpaPlacementPlan $plan, ?User $actor): PkpaPlacementPublication
    {
        return DB::transaction(function () use ($plan, $actor) {
            $plan = PkpaPlacementPlan::with(['program', 'assignments.supervisors'])->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($plan->status !== 'locked') {
                throw ValidationException::withMessages(['plan' => 'Rancangan harus dikunci lebih dulu sebelum ditampilkan ke portal.']);
            }

            $existing = PkpaPlacementPublication::where('pkpa_placement_plan_id', $plan->id)
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing->fresh(['assignments.supervisors']);
            }

            $review = $this->reviewService->review($plan, $actor, true);
            $number = ((int) PkpaPlacementPublication::where('pkpa_program_id', $plan->pkpa_program_id)->lockForUpdate()->max('publication_number')) + 1;

            $previousPublication = PkpaPlacementPublication::query()
                ->with(['assignments.supervisors', 'acknowledgements'])
                ->where('pkpa_program_id', $plan->pkpa_program_id)
                ->where('is_current', true)
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();
            $previousPublication?->update(['is_current' => false, 'current_key' => null, 'status' => 'superseded']);

            $publication = PkpaPlacementPublication::create([
                'pkpa_program_id' => $plan->pkpa_program_id,
                'pkpa_placement_plan_id' => $plan->id,
                'publication_number' => $number,
                'revision_number' => 0,
                'code' => $this->code($plan, $number, 0),
                'title' => 'Jadwal Portal '.$plan->program->name,
                'status' => 'published',
                'is_current' => true,
                'current_key' => 'PROGRAM:'.$plan->pkpa_program_id,
                'effective_at' => now(),
                'published_at' => now(),
                'summary' => [
                    'note' => 'Terbentuk otomatis saat rancangan dikunci. Hanya assignment valid yang ditampilkan ke portal.',
                ] + $review,
                'validation_snapshot' => $review,
                'published_by_core_user_id' => $actor?->core_user_id,
            ]);

            $this->snapshotAssignments($publication, $plan, true);
            if ($previousPublication) {
                $this->carryForwardUnchangedAcknowledgements($previousPublication, $publication);
            }
            $publication->update([
                'summary' => array_merge($publication->summary ?? [], [
                    'assignments' => $publication->assignments()->count(),
                    'students' => $publication->assignments()->distinct('student_core_user_id')->count('student_core_user_id'),
                ]),
            ]);

            $this->preparePublishedPanels($publication, $actor);
            $this->audit->record($actor, 'placement_publication_synced_from_locked_plan', $publication, null, [
                'code' => $publication->code,
                'assignments' => $publication->assignments()->count(),
            ]);

            return $publication->fresh(['assignments.supervisors']);
        });
    }

    public function withdraw(PkpaPlacementPublication $publication, string $reason, ?User $actor): PkpaPlacementPublication
    {
        if (! $actor?->hasRole('koordinator_kp')) {
            throw ValidationException::withMessages(['authorization' => 'Hanya Koordinator PKPA yang dapat menarik publication.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['withdrawal_reason' => 'Alasan withdrawal wajib diisi.']);
        }

        $publication->update([
            'status' => 'withdrawn',
            'is_current' => false,
            'current_key' => null,
            'withdrawn_at' => now(),
            'withdrawal_reason' => $reason,
            'withdrawn_by_core_user_id' => $actor?->core_user_id,
        ]);
        $this->audit->record($actor, 'placement_publication_withdrawn', $publication, null, ['reason' => $reason]);
        $this->notificationService->createPublicationNotifications($publication, 'placement_withdrawn');

        return $publication->refresh();
    }

    public function createRevisionFromPublication(PkpaPlacementPublication $source, array $replacementSnapshots, ?User $actor, string $eventType = 'placement_revised'): PkpaPlacementPublication
    {
        $publication = DB::transaction(function () use ($source, $replacementSnapshots, $actor) {
            $source = PkpaPlacementPublication::with(['assignments.supervisors', 'acknowledgements', 'program', 'plan'])->whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($source->status !== 'published') {
                throw ValidationException::withMessages(['publication' => 'Hanya publication published yang dapat direvisi.']);
            }
            $number = ((int) PkpaPlacementPublication::where('pkpa_program_id', $source->pkpa_program_id)->lockForUpdate()->max('publication_number')) + 1;
            $revision = ((int) PkpaPlacementPublication::where('pkpa_program_id', $source->pkpa_program_id)->max('revision_number')) + 1;
            $source->update(['status' => 'superseded', 'is_current' => false, 'current_key' => null]);
            $new = PkpaPlacementPublication::create([
                'pkpa_program_id' => $source->pkpa_program_id,
                'pkpa_placement_plan_id' => $source->pkpa_placement_plan_id,
                'publication_number' => $number,
                'revision_number' => $revision,
                'code' => $this->code($source->plan, $number, $revision),
                'title' => $source->title.' Revisi '.$revision,
                'status' => 'published',
                'is_current' => true,
                'current_key' => 'PROGRAM:'.$source->pkpa_program_id,
                'published_at' => now(),
                'effective_at' => now(),
                'summary' => $source->summary,
                'validation_snapshot' => $source->validation_snapshot,
                'published_by_core_user_id' => $actor?->core_user_id,
            ]);

            foreach ($source->assignments as $assignment) {
                $snapshot = $replacementSnapshots[$assignment->id] ?? $assignment->toArray();
                $snapshot['start_date'] = $this->dateOnly($snapshot['start_date'] ?? null);
                $snapshot['end_date'] = $this->dateOnly($snapshot['end_date'] ?? null);
                $copy = PkpaPublishedAssignment::create(array_merge(
                    collect($snapshot)->only((new PkpaPublishedAssignment)->getFillable())->except(['id', 'created_at', 'updated_at'])->all(),
                    [
                        'pkpa_placement_publication_id' => $new->id,
                        'status' => isset($replacementSnapshots[$assignment->id]) ? 'revised' : $assignment->status,
                    ]
                ));
                foreach ($assignment->supervisors as $supervisor) {
                    PkpaPublishedAssignmentSupervisor::create($supervisor->replicate(['id', 'created_at', 'updated_at'])->fill([
                        'pkpa_published_assignment_id' => $copy->id,
                    ])->toArray());
                }

                if (filled($snapshot['site_field_supervisor_id'] ?? null)) {
                    $copy->supervisors()->where('supervisor_type', 'field')->delete();
                    $this->addFieldSupervisorToPublishedAssignment($copy, (int) $snapshot['site_field_supervisor_id']);
                }
                if (filled($snapshot['internal_supervisor_eligibility_id'] ?? null)) {
                    $copy->supervisors()->where('supervisor_type', 'internal')->delete();
                    $this->addInternalSupervisorToPublishedAssignment($copy, (int) $snapshot['internal_supervisor_eligibility_id']);
                }
            }
            $this->carryForwardUnchangedAcknowledgements($source, $new);

            $this->audit->record($actor, 'placement_revision_applied', $new, ['source_publication_id' => $source->id], ['code' => $new->code]);

            return $new->fresh('assignments.supervisors');
        });

        DB::afterCommit(fn () => $this->notificationService->createPublicationNotifications($publication, $eventType));

        return $publication;
    }

    public function createPuskesmas2026Revision(PkpaPlacementPublication $source, PkpaPlacementPlan $plan, array $assignmentIds, User $actor): PkpaPlacementPublication
    {
        return DB::transaction(function () use ($source, $plan, $assignmentIds, $actor) {
            if (! config('my_pkpa.publication_enabled') || ! $actor->hasRole('koordinator_kp')) {
                throw ValidationException::withMessages(['publication' => 'Publikasi harus aktif dan dijalankan Koordinator PKPA.']);
            }
            $source = PkpaPlacementPublication::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $plan = PkpaPlacementPlan::with('program')->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $rows = $plan->assignments()->whereIn('id', $assignmentIds)->with('practiceDomain', 'selectedOption')->get();
            if (! $source->is_current || $source->status !== 'published' || ! $plan->is_current
                || $plan->pkpa_program_id !== $source->pkpa_program_id || $plan->program->code !== 'PKPA-2026-G1'
                || $rows->count() !== 36 || $rows->pluck('pkpa_enrollment_id')->unique()->count() !== 36
                || $rows->contains(fn ($a) => $a->planning_source !== 'puskesmas_roster_2026'
                    || $a->practiceDomain?->code !== 'PEM' || $a->selectedOption?->code !== 'PUSKESMAS'
                    || $a->start_date?->toDateString() !== '2026-11-10' || $a->end_date?->toDateString() !== '2026-12-17'
                    || ! in_array($a->validation_status, ['valid', 'warning'], true))) {
                throw ValidationException::withMessages(['scope' => 'Publikasi khusus harus tepat 36 penempatan Puskesmas terverifikasi dari rancangan current.']);
            }
            $previous = $source->assignments()->whereHas('sourceAssignment', fn ($q) => $q->where('planning_source', 'puskesmas_roster_2026'))->with('supervisors')->get();
            if ($previous->isNotEmpty()) {
                $supervisorKeys = fn ($supervisors) => $supervisors->map(fn ($s) => $s->supervisor_type.':'.($s->core_user_id ?: $s->name_snapshot))->sort()->values()->all();
                if ($previous->count() !== $rows->count() || $previous->contains(function ($old) use ($rows, $supervisorKeys) {
                    $next = $rows->firstWhere('pkpa_enrollment_requirement_id', $old->pkpa_enrollment_requirement_id);

                    return ! $next || $next->practice_site_id !== $old->practice_site_id
                        || $supervisorKeys($old->supervisors->where('status', 'assigned')) !== $supervisorKeys($next->supervisors->where('status', 'active'));
                })) {
                    throw ValidationException::withMessages(['scope' => 'Lokasi, peserta, atau pembimbing Puskesmas berbeda dari publikasi aktif. Periksa sebelum revisi tanggal.']);
                }
            }
            $revision = $this->createRevisionFromPublication($source, [], $actor, 'placement_puskesmas_2026_published');
            // Hanya salinan dalam revisi baru yang diganti. Snapshot resmi sebelumnya tetap utuh.
            $copies = $revision->assignments()->whereIn('pkpa_enrollment_requirement_id', $rows->pluck('pkpa_enrollment_requirement_id'))->get();
            foreach ($copies as $copy) {
                $copy->supervisors()->delete();
                $copy->delete();
            }
            $this->snapshotAssignments($revision, $plan, false, $assignmentIds);
            $revision->update([
                'pkpa_placement_plan_id' => $plan->id,
                'title' => 'Publikasi Puskesmas 10 November-17 Desember 2026',
                'summary' => array_merge($revision->summary ?? [], [
                    'puskesmas_source_plan_id' => $plan->id, 'puskesmas_assignments' => 36,
                    'scope' => 'Puskesmas; publikasi wahana lain dipertahankan',
                    'assignments' => $revision->assignments()->count(),
                ]),
            ]);
            $this->audit->record($actor, 'puskesmas_scoped_publication_created', $revision, ['source_publication_id' => $source->id], ['plan_id' => $plan->id, 'assignments' => 36]);
            $revision->unsetRelation('assignments');

            return $revision;
        });
    }

    public function appendIndustry2027(PkpaPlacementPublication $source, PkpaPlacementPlan $plan, array $assignmentIds, User $actor): PkpaPlacementPublication
    {
        return DB::transaction(function () use ($source, $plan, $assignmentIds, $actor) {
            if (! config('my_pkpa.publication_enabled') || $actor->status !== 'active' || blank($actor->core_user_id) || ! $actor->hasRole('koordinator_kp')) {
                throw ValidationException::withMessages(['publication' => 'Publikasi harus aktif dan dijalankan Koordinator PKPA aktif.']);
            }
            $source = PkpaPlacementPublication::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $plan = PkpaPlacementPlan::with('program')->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $rows = $plan->assignments()->whereIn('id', $assignmentIds)->with('practiceDomain')->get();
            if (! $source->is_current || $source->status !== 'published' || ! $plan->is_current
                || $source->pkpa_program_id !== $plan->pkpa_program_id || $plan->program->code !== 'PKPA-2026-G1'
                || $rows->count() !== 36 || $rows->pluck('pkpa_enrollment_id')->unique()->count() !== 36
                || $rows->contains(fn ($a) => $a->practiceDomain?->code !== 'IND'
                    || $a->start_date?->toDateString() !== '2027-01-04' || $a->end_date?->toDateString() !== '2027-02-18'
                    || ! in_array($a->validation_status, ['valid', 'warning'], true)
                    || in_array($a->status, ['cancelled', 'superseded'], true))) {
                throw ValidationException::withMessages(['scope' => 'Publikasi Industri harus tepat 36 penempatan terverifikasi pada rancangan aktif.']);
            }
            if ($source->assignments()->whereIn('pkpa_enrollment_requirement_id', $rows->pluck('pkpa_enrollment_requirement_id'))->exists()) {
                throw ValidationException::withMessages(['existing' => 'Industri sudah memiliki publikasi. Tidak boleh ditimpa.']);
            }
            $revision = $this->createRevisionFromPublication($source, [], $actor, 'placement_industry_2027_published');
            $this->snapshotAssignments($revision, $plan, false, $assignmentIds);
            $revision->update([
                'pkpa_placement_plan_id' => $plan->id,
                'title' => 'Publikasi Industri 4 Januari - 18 Februari 2027',
                'summary' => array_merge($revision->summary ?? [], [
                    'industry_source_plan_id' => $plan->id, 'industry_assignments' => 36,
                    'assignments' => $revision->assignments()->count(),
                ]),
            ]);
            $this->audit->record($actor, 'industry_scoped_publication_created', $revision,
                ['source_publication_id' => $source->id], ['plan_id' => $plan->id, 'assignments' => 36]);
            return $revision->fresh();
        });
    }

    private function snapshotAssignments(PkpaPlacementPublication $publication, PkpaPlacementPlan $plan, bool $validOnly = false, ?array $assignmentIds = null): void
    {
        $assignments = $plan->assignments()
            ->whereHas('programDomain', fn ($query) => $query->where('is_active', true))
            ->with(['enrollment.activeGroupMembership.group', 'requirement', 'practiceDomain', 'selectedOption', 'practiceSite', 'programSite', 'availabilityPeriod', 'supervisors.internalEligibility', 'supervisors.fieldSupervisor'])
            ->whereNotIn('status', ['cancelled', 'superseded'])
            ->when($validOnly, fn ($query) => $query->whereIn('validation_status', ['valid', 'warning']))
            ->when($assignmentIds !== null, fn ($query) => $query->whereIn('id', $assignmentIds))
            ->get();

        foreach ($assignments as $assignment) {
            /** @var PkpaRotationAssignment $assignment */
            $published = PkpaPublishedAssignment::create([
                'pkpa_placement_publication_id' => $publication->id,
                'source_rotation_assignment_id' => $assignment->id,
                'pkpa_enrollment_id' => $assignment->pkpa_enrollment_id,
                'pkpa_enrollment_requirement_id' => $assignment->pkpa_enrollment_requirement_id,
                'practice_domain_id' => $assignment->practice_domain_id,
                'practice_domain_option_id' => $assignment->selected_practice_domain_option_id,
                'practice_site_id' => $assignment->practice_site_id,
                'program_site_id' => $assignment->pkpa_program_site_id,
                'availability_period_id' => $assignment->pkpa_site_availability_period_id,
                'student_core_user_id' => $assignment->enrollment->core_user_id,
                'student_number_snapshot' => $assignment->enrollment->student_number,
                'student_name_snapshot' => $assignment->enrollment->student_name_snapshot,
                'student_group_snapshot' => $assignment->enrollment->activeGroupMembership?->group?->name,
                'practice_domain_name_snapshot' => $assignment->practiceDomain?->name,
                'practice_domain_option_name_snapshot' => $assignment->selectedOption?->name,
                'practice_site_name_snapshot' => $assignment->practiceSite?->name,
                'practice_site_address_snapshot' => $assignment->practiceSite?->address,
                'start_date' => $assignment->start_date?->toDateString(),
                'end_date' => $assignment->end_date?->toDateString(),
                'duration_value_snapshot' => $assignment->planned_duration_value,
                'duration_unit_snapshot' => $assignment->planned_duration_unit,
                'effective_days_snapshot' => $assignment->calculated_effective_days,
                'practice_hours_snapshot' => $assignment->calculated_practice_hours,
                'status' => 'scheduled',
                'notes' => $assignment->notes,
            ]);

            foreach ($assignment->supervisors->where('status', 'active') as $supervisor) {
                $user = filled($supervisor->core_user_id) ? User::query()
                    ->with(['lecturer', 'fieldSupervisor'])
                    ->where('core_user_id', $supervisor->core_user_id)
                    ->first() : null;

                PkpaPublishedAssignmentSupervisor::create([
                    'pkpa_published_assignment_id' => $published->id,
                    'source_assignment_supervisor_id' => $supervisor->id,
                    'supervisor_type' => $supervisor->supervisor_type,
                    'core_user_id' => $supervisor->core_user_id,
                    'name_snapshot' => $user
                        ? user_display_name($user, $supervisor->supervisor_type === 'internal' ? 'pembimbing_dalam' : 'pembimbing_lapangan')
                        : $supervisor->name_snapshot,
                    'email_snapshot' => $supervisor->internalEligibility?->email_snapshot ?: $supervisor->fieldSupervisor?->email_snapshot,
                    'role_snapshot' => $supervisor->role_snapshot,
                    'position_snapshot' => $supervisor->fieldSupervisor?->position_title,
                    'is_primary' => true,
                    'status' => 'assigned',
                ]);
            }
        }
    }

    private function addFieldSupervisorToPublishedAssignment(PkpaPublishedAssignment $assignment, int $fieldSupervisorId): void
    {
        $fieldSupervisor = PkpaSiteFieldSupervisor::query()
            ->with('user.fieldSupervisor')
            ->whereKey($fieldSupervisorId)
            ->where('practice_site_id', $assignment->practice_site_id)
            ->where('status', 'active')
            ->first();

        if (! $fieldSupervisor) {
            throw ValidationException::withMessages(['site_field_supervisor_id' => 'Preseptor aktif tidak ditemukan pada wahana mahasiswa.']);
        }

        $user = $fieldSupervisor->user;
        PkpaPublishedAssignmentSupervisor::create([
            'pkpa_published_assignment_id' => $assignment->id,
            'source_assignment_supervisor_id' => null,
            'supervisor_type' => 'field',
            'core_user_id' => $fieldSupervisor->core_user_id,
            'name_snapshot' => $user ? user_display_name($user, 'pembimbing_lapangan') : $fieldSupervisor->name_snapshot,
            'email_snapshot' => $fieldSupervisor->email_snapshot,
            'role_snapshot' => $fieldSupervisor->role_snapshot,
            'position_snapshot' => $fieldSupervisor->position_title,
            'is_primary' => true,
            'status' => 'assigned',
        ]);
    }

    private function carryForwardUnchangedAcknowledgements(PkpaPlacementPublication $source, PkpaPlacementPublication $target): void
    {
        $source->loadMissing(['assignments.supervisors', 'acknowledgements']);
        $target->loadMissing('assignments.supervisors');

        $targetAssignments = $target->assignments->keyBy(fn (PkpaPublishedAssignment $assignment) => $this->acknowledgementFingerprint($assignment));
        $sourceAssignments = $source->assignments->keyBy('id');

        foreach ($source->acknowledgements->whereNotNull('pkpa_published_assignment_id') as $acknowledgement) {
            $sourceAssignment = $sourceAssignments->get($acknowledgement->pkpa_published_assignment_id);
            $targetAssignment = $sourceAssignment ? $targetAssignments->get($this->acknowledgementFingerprint($sourceAssignment)) : null;

            if (! $targetAssignment) {
                continue;
            }

            PkpaScheduleAcknowledgement::updateOrCreate([
                'pkpa_placement_publication_id' => $target->id,
                'pkpa_published_assignment_id' => $targetAssignment->id,
                'core_user_id' => $acknowledgement->core_user_id,
                'audience_type' => $acknowledgement->audience_type,
                'acknowledgement_type' => $acknowledgement->acknowledgement_type,
            ], [
                'acknowledged_at' => $acknowledgement->acknowledged_at,
                'ip_address_hash' => $acknowledgement->ip_address_hash,
                'user_agent_summary' => $acknowledgement->user_agent_summary,
            ]);
        }
    }

    private function acknowledgementFingerprint(PkpaPublishedAssignment $assignment): string
    {
        $supervisors = $assignment->supervisors
            ->sortBy(fn (PkpaPublishedAssignmentSupervisor $supervisor) => $supervisor->supervisor_type.':'.$supervisor->core_user_id)
            ->map(fn (PkpaPublishedAssignmentSupervisor $supervisor) => $supervisor->supervisor_type.':'.(filled($supervisor->core_user_id) ? $supervisor->core_user_id : 'name:'.$supervisor->name_snapshot))
            ->values()
            ->implode(',');

        return implode('|', [
            $assignment->pkpa_enrollment_requirement_id,
            $assignment->practice_site_id,
            $assignment->start_date?->toDateString(),
            $assignment->end_date?->toDateString(),
            $supervisors,
        ]);
    }

    private function code(PkpaPlacementPlan $plan, int $number, int $revision): string
    {
        return $plan->program?->code.'-PUB-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT).'-R'.$revision;
    }

    private function addInternalSupervisorToPublishedAssignment(PkpaPublishedAssignment $assignment, int $eligibilityId): void
    {
        $eligibility = PkpaInternalSupervisorEligibility::query()
            ->with('user.lecturer')
            ->whereKey($eligibilityId)
            ->where('pkpa_program_id', $assignment->publication->pkpa_program_id)
            ->where('practice_domain_id', $assignment->practice_domain_id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('core_account_status_snapshot')->orWhere('core_account_status_snapshot', '!=', 'inactive'))
            ->first();

        if (! $eligibility) {
            throw ValidationException::withMessages(['internal_supervisor' => 'Pembimbing Dalam pengganti tidak aktif untuk penempatan ini.']);
        }

        PkpaPublishedAssignmentSupervisor::create([
            'pkpa_published_assignment_id' => $assignment->id,
            'supervisor_type' => 'internal',
            'core_user_id' => $eligibility->core_user_id,
            'name_snapshot' => $eligibility->user
                ? user_display_name($eligibility->user, 'pembimbing_dalam')
                : $eligibility->name_snapshot,
            'email_snapshot' => $eligibility->email_snapshot,
            'role_snapshot' => $eligibility->role_snapshot,
            'is_primary' => true,
            'status' => 'assigned',
        ]);
    }

    private function dateOnly(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value)->setTimezone(config('app.timezone'))->toDateString();
    }
}
