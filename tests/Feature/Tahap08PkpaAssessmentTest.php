<?php

namespace Tests\Feature;

use App\Models\PkpaAssessmentScheme;
use App\Models\PkpaAttendanceRecord;
use App\Models\PkpaEnrollment;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPreceptorAssessmentLink;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeDomainOption;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgramSite;
use App\Models\PkpaPublishedAssignment;
use App\Models\PkpaPublishedAssignmentSupervisor;
use App\Models\PkpaRotationAcademicReadinessReview;
use App\Models\PkpaRotationRun;
use App\Models\PkpaSiteAvailabilityPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaApotekAssessmentService;
use App\Services\PkpaAssessmentSchemeService;
use App\Services\PkpaEnrollmentRequirementService;
use App\Services\PkpaProgramService;
use App\Services\PkpaRotationAssessmentService;
use App\Services\PkpaRotationOperationRuleService;
use App\Services\PkpaRotationRunService;
use App\Support\PkpaApotekAssessment;
use App\Support\PkpaPreceptorAssessment;
use App\Support\SimplePdfReport;
use Database\Seeders\PkpaMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class Tahap08PkpaAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $koordinator;

    private User $student;

    private User $otherStudent;

    private User $fieldSupervisor;

    private User $internalSupervisor;

    private User $otherSupervisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-23 12:00:00', 'Asia/Jakarta'));
        config()->set('my_pkpa.preceptor_document_validation_enabled', true);
        $this->seed([RoleSeeder::class, PkpaMasterSeeder::class]);
        $this->admin = $this->makeUser('admin08@test.local', ['admin'], 'CORE-ADMIN-08');
        $this->koordinator = $this->makeUser('koor08@test.local', ['koordinator_kp'], 'CORE-KOOR-08');
        $this->student = $this->makeUser('student08@test.local', ['mahasiswa'], 'CORE-STUDENT-08');
        $this->otherStudent = $this->makeUser('other-student08@test.local', ['mahasiswa'], 'CORE-OTHER-STUDENT-08');
        $this->fieldSupervisor = $this->makeUser('field08@test.local', ['pembimbing_lapangan'], 'CORE-FIELD-08');
        $this->internalSupervisor = $this->makeUser('internal08@test.local', ['pembimbing_dalam'], 'CORE-INTERNAL-08');
        $this->otherSupervisor = $this->makeUser('other-supervisor08@test.local', ['pembimbing_lapangan'], 'CORE-OTHER-FIELD-08');
    }

    public function test_private_preceptor_roster_and_coordinator_hardcopy_share_final_scores(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $fixture = $this->runtimeFixture('PBF');
        $fixture['site']->update(['name' => 'PBF Simulasi']);
        $fixture['run']->supervisorHistories()->where('supervisor_type', 'field')->update(['core_user_id' => null, 'name_snapshot' => 'Preseptor Simulasi']);
        $this->activeScheme($fixture['programDomain']);
        $first = $this->preceptorScore($fixture['run']);
        $second = $this->preceptorScore($this->addPreceptorStudent($fixture, 'Peserta Kedua', '8802'));
        $outside = $this->preceptorScore($this->addPreceptorStudent($fixture, 'Peserta Di Luar Tautan', '8803', 'Preseptor Lain'));
        $program = $fixture['program']->id;
        $payload = ['program_id' => $program, 'score_id' => $first->id, 'score_ids' => [$first->id, $second->id]];

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-preceptor.index', ['program_id' => $program]))->assertOk()
            ->assertSee('Nilai Preseptor per Mahasiswa')->assertSee('Peserta Kedua')->assertSee('0/20 butir');
        foreach ([$first, $second, $outside] as $target) {
            $this->get(route('management.pkpa-assessments.scores.show', ['score' => $target, 'panel' => 1, 'from' => 'preceptor']))
                ->assertOk()->assertSee('data-score-fragment', false)->assertSee('Kunci Total &amp; Lanjut', false)
                ->assertDontSee('<!DOCTYPE html>', false);
        }
        $this->get(route('management.pkpa-preceptor.index', ['program_id' => $program, 'tab' => 'links']))->assertOk()
            ->assertSee('Preseptor Simulasi')->assertSee('2 mahasiswa');
        $this->post(route('management.pkpa-preceptor.issue'), array_replace($payload, ['score_ids' => [$first->id, $outside->id]]))
            ->assertSessionHasErrors('score');
        $this->assertDatabaseCount('pkpa_preceptor_assessment_links', 0);
        $this->post(route('management.pkpa-preceptor.issue'), $payload)->assertSessionHasNoErrors();
        $url = session('preceptor_access_url');
        $link = PkpaPreceptorAssessmentLink::sole();
        $this->assertCount(2, $link->scores);
        $this->assertStringNotContainsString(basename($url), $link->toJson());
        Auth::logout();

        $home = route('external-preceptor.index');
        $this->get($home)->assertGone();
        $this->get($url)->assertRedirect($home)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($home)->assertOk()->assertSee('Peserta Kedua')->assertDontSee('Peserta Di Luar Tautan');
        $this->get(route('external-preceptor.pkpa-assessments.scores.show', ['score' => $outside, 'panel' => 1]))->assertNotFound();
        $this->get(route('external-preceptor.pkpa-assessments.scores.show', $first))->assertOk()
            ->assertSee('Rubrik Penilaian PKPA PBF')->assertDontSee('Dasar pencatatan oleh koordinator');
        foreach ([$first, $second] as $target) {
            $this->get(route('external-preceptor.pkpa-assessments.scores.show', ['score' => $target, 'panel' => 1]))
                ->assertOk()->assertSee('data-score-fragment', false)->assertDontSee('<!doctype html>', false);
        }
        $save = route('external-preceptor.pkpa-assessments.scores.save', $first);
        $submit = route('external-preceptor.pkpa-assessments.scores.submit', $first);
        $version = $first->row_version;
        $this->post($submit, ['score_version' => $version, 'criteria' => ['discipline' => 4]])->assertSessionHasErrors('assessment');
        $this->assertNull($first->fresh()->raw_score);
        $this->postJson($save, ['score_version' => $version, 'criteria' => ['discipline' => 4]])
            ->assertOk()->assertJson(['message' => 'Draf tersimpan.', 'final' => false]);
        $this->post($submit, ['score_version' => $version] + $this->guidePayload($first, 4))->assertSessionHasErrors('score');
        $this->postJson($submit, ['score_version' => $first->fresh()->row_version] + $this->guidePayload($first, 4))
            ->assertOk()->assertJson(['final' => true]);
        $this->get($home)->assertOk()->assertSee('1/2 nilai selesai');
        $this->assertSame('80.0000', $first->fresh()->raw_score);
        $this->assertSame('preceptor_link', $first->fresh()->source_summary['method']);
        $this->assertNull($first->fresh()->updated_by_core_user_id);
        $this->assertTrue($link->fresh()->isOpen());
        $this->get(route('management.pkpa-preceptor.evidence', $second))->assertRedirect(route('login'));

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $record = route('management.pkpa-preceptor.record-total', $second);
        $this->post($record, ['raw_score' => 87.5, 'recording_basis' => 'Lembar fisik'])
            ->assertSessionHasErrors('evidence');
        $pdf = SimplePdfReport::table('Bukti simulasi', [], ['Nilai'], [[87.5]]);
        $this->post($record, [
            'raw_score' => 87.5, 'recording_basis' => 'Lembar fisik bertanda tangan',
            'evidence' => UploadedFile::fake()->createWithContent('bukti.pdf', $pdf),
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['final' => true]);
        $this->assertSame('87.5000', $second->fresh()->raw_score);
        $this->assertArrayNotHasKey('criteria', $second->fresh()->source_summary);
        $this->assertNotNull($link->fresh()->closed_at);
        $evidence = route('management.pkpa-preceptor.evidence', $second);
        $this->get($evidence)->assertDownload('Bukti-Penilaian-Preseptor.pdf');
        $this->post($record, [
            'raw_score' => 10, 'recording_basis' => 'Jangan timpa',
            'evidence' => UploadedFile::fake()->createWithContent('bukti.pdf', $pdf),
        ])->assertSessionHasErrors('score');
        $this->assertSame('87.5000', $second->fresh()->raw_score);
        Auth::logout();
        $this->get($home)->assertOk()->assertSee('Penilaian Selesai')->assertDontSee('Peserta Kedua');
        $this->get($evidence)->assertRedirect(route('login'));
    }

    public function test_preceptor_link_replacement_and_preceptor_handover_remove_old_access(): void
    {
        $this->withoutVite();
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $score = $this->preceptorScore($fixture['run']);
        $payload = ['program_id' => $fixture['program']->id, 'score_id' => $score->id, 'score_ids' => [$score->id]];
        $issue = route('management.pkpa-preceptor.issue');
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $fixture['run']->academicReadinessReviews()->update(['status' => 'not_ready']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-17 23:59:59', 'Asia/Jakarta'));
        $this->post($issue, $payload)->assertSessionHasErrors('score');
        $this->travel(1)->second();
        $this->post($issue, $payload)->assertSessionHasNoErrors();
        $first = session('preceptor_access_url');
        $this->post($issue, $payload)->assertSessionHasNoErrors();
        $new = session('preceptor_access_url');
        Auth::logout();
        $this->get($first)->assertGone();
        $this->get($new)->assertRedirect();
        $show = route('external-preceptor.pkpa-assessments.scores.show', $score);
        $this->get($show)->assertOk();
        $score->assessor->supervisorHistory->update(['status' => 'ended']);
        $this->get($show)->assertNotFound();
        $this->assertNull($score->fresh()->raw_score);
    }

    private function preceptorScore(PkpaRotationRun $run)
    {
        return app(PkpaRotationAssessmentService::class)->createFromRun($run->fresh(), $this->admin)
            ->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->sole();
    }

    private function addPreceptorStudent(array $fixture, string $name, string $number, ?string $preceptor = null): PkpaRotationRun
    {
        $enrollment = $fixture['enrollment']->replicate()->fill([
            'student_name_snapshot' => $name, 'student_number' => $number, 'core_user_id' => 'TRAIN-'.$number,
        ]);
        $enrollment->save();
        $requirement = $fixture['requirement']->replicate()->fill(['pkpa_enrollment_id' => $enrollment->id]);
        $requirement->save();
        $assignment = $fixture['assignment']->replicate()->fill([
            'pkpa_enrollment_id' => $enrollment->id, 'pkpa_enrollment_requirement_id' => $requirement->id,
            'student_core_user_id' => $enrollment->core_user_id, 'student_name_snapshot' => $name, 'student_number_snapshot' => $number,
        ]);
        $assignment->save();
        $run = $fixture['run']->replicate()->fill([
            'pkpa_enrollment_id' => $enrollment->id, 'pkpa_enrollment_requirement_id' => $requirement->id,
            'student_core_user_id' => $enrollment->core_user_id, 'origin_published_assignment_id' => $assignment->id,
            'current_published_assignment_id' => $assignment->id, 'current_key' => 'REQ:'.$requirement->id,
        ]);
        $run->save();
        $history = $fixture['run']->supervisorHistories()->where('supervisor_type', 'field')->sole()->replicate();
        $history->fill([
            'pkpa_rotation_run_id' => $run->id, 'active_key' => $run->id.':field',
            'name_snapshot' => $preceptor ?? $history->name_snapshot,
        ])->save();
        $fixture['run']->academicReadinessReviews()->sole()->replicate()->fill(['pkpa_rotation_run_id' => $run->id])->save();

        return $run;
    }

    public function test_coordinator_evaluation_keeps_active_work_separate_from_legacy_exams(): void
    {
        $this->withoutVite();
        $fixture = $this->runtimeFixture();
        $run = $fixture['run'];
        $run->enrollment->update(['student_name_snapshot' => 'Peserta Evaluasi', 'student_number' => '007801']);
        $this->activeScheme($fixture['programDomain']);
        $grades = 'management.pkpa-assessments.index';
        $program = ['program_id' => $run->pkpa_program_id];
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);

        $this->get(route($grades, $program + ['tab' => 'prepare']))->assertOk()
            ->assertSee('Rotasi Tanpa Formulir Nilai')->assertSee('Peserta Evaluasi')->assertSee('Siapkan Formulir');
        $this->get(route($grades, $program + ['tab' => 'schemes']))->assertOk()
            ->assertSee('Skema dan Komponen Nilai')->assertDontSee('Rotasi Tanpa Formulir Nilai');
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($run, $this->admin);
        $this->get(route($grades, $program + ['q' => '007801']))->assertOk()
            ->assertSee('Nilai Preseptor dan Pembimbing')->assertSee('Peserta Evaluasi')
            ->assertSee('Isi Nilai Preseptor')->assertDontSee('Buat Skema per Wahana')
            ->assertDontSee(route('management.pkpa-rotation-assessments.finalize', $assessment));
        $this->get(route($grades, $program + ['q' => 'Peserta Lain']))->assertOk()
            ->assertSee('Tidak ada penilaian wahana yang cocok.')->assertDontSee('Peserta Evaluasi');
        $this->get(route($grades, $program + ['tab' => 'prepare']))->assertOk()->assertDontSee('Peserta Evaluasi');

        $this->get(route('management.pkpa-compre.sessions.index', $program))->assertOk()
            ->assertSee('Jadwal dan Rekap')->assertSee('Penguji Eksternal')->assertSee('Undangan Eksternal');
        $this->get(route('management.pkpa-compre.index', $program))->assertOk()->assertSee('Tambah Penguji dan Buat Tautan');
        $this->get(route('management.pkpa-compre.invitation-drafts.index', $program))->assertOk()->assertSee('Draf Undangan Penguji');
        $this->get(route('management.pkpa-final-program.index', $program + ['q' => '007801']))->assertOk()
            ->assertSee('Kelengkapan dan Nilai Akhir Peserta')->assertSee('Peserta Evaluasi')->assertSee('007801');
        foreach (['management.exam-requests.index', 'management.pkpa-exams.index', 'management.pkpa-score-monitoring.index'] as $legacyRoute) {
            $this->get(route($legacyRoute))->assertOk()
                ->assertSee('Data ini terpisah dari sidang komprehensif')->assertSee(route('management.pkpa-compre.sessions.index'));
        }
    }

    public function test_scheme_builder_validation_activation_and_no_fake_seeded_rubric(): void
    {
        $fixture = $this->runtimeFixture();
        foreach (['pkpa_assessment_schemes', 'pkpa_rotation_assessments', 'pkpa_rotation_component_scores', 'pkpa_rotation_grade_results', 'pkpa_grade_releases'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} harus tersedia.");
        }
        $this->assertSame(0, PkpaAssessmentScheme::count(), 'Seeder produksi tidak boleh membuat skema atau rubrik palsu.');

        $service = app(PkpaAssessmentSchemeService::class);
        $scheme = $service->createScheme($fixture['programDomain'], ['code' => 'APT-ASSESS-08', 'name' => 'Skema Apotek Tahap 08'], $this->admin);
        $service->saveComponent($scheme, ['code' => 'PL', 'name' => 'Pembimbing Lapangan', 'component_type' => 'field_supervisor_assessment', 'assessor_type' => 'field_supervisor', 'calculation_method' => 'direct_score', 'weight_percentage' => 60, 'maximum_raw_score' => 100, 'status' => 'active'], $this->admin);
        $service->saveComponent($scheme, ['code' => 'PD', 'name' => 'Pembimbing Dalam', 'component_type' => 'internal_supervisor_assessment', 'assessor_type' => 'internal_supervisor', 'calculation_method' => 'direct_score', 'weight_percentage' => 30, 'maximum_raw_score' => 100, 'status' => 'active'], $this->admin);

        $this->expectException(ValidationException::class);
        $service->activate($scheme, $this->koordinator);
    }

    public function test_assessment_scoring_finalization_release_and_student_visibility(): void
    {
        $fixture = $this->runtimeFixture();
        $scheme = $this->activeScheme($fixture['programDomain']);
        $assessmentService = app(PkpaRotationAssessmentService::class);
        $assessment = $assessmentService->createFromRun($fixture['run'], $this->admin);
        $this->assertSame($scheme->code, $assessment->scheme_code_snapshot);
        $this->assertSame(1, $assessmentService->createFromRun($fixture['run'], $this->admin)->id, 'Assessment creation harus idempotent.');

        $plScore = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('core_user_id', $this->fieldSupervisor->core_user_id))->firstOrFail();
        $pdScore = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('core_user_id', $this->internalSupervisor->core_user_id))->firstOrFail();

        $assessmentService->saveDirectScore($plScore, '80', 'Baik.', $this->fieldSupervisor);
        $assessmentService->submitScore($plScore->fresh(), $this->fieldSupervisor);
        $assessmentService->saveDirectScore($pdScore, '90', 'Sangat baik.', $this->internalSupervisor);
        $assessmentService->submitScore($pdScore->fresh(), $this->internalSupervisor);

        $result = $assessmentService->finalize($assessment->fresh(), $this->koordinator);
        $this->assertSame('85.0000', $result->final_score);
        $this->assertNotSame('completed', $fixture['requirement']->fresh()->status);
        $this->assertDatabaseHas('pkpa_notification_deliveries', ['event_type' => 'grade_finalized', 'entity_id' => $result->id]);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/nilai-pkpa')
            ->assertOk()
            ->assertDontSee('85.0000');

        $release = $assessmentService->release($result, $this->koordinator);
        $this->assertSame($release->id, $assessmentService->release($result->fresh(), $this->koordinator)->id, 'Release harus idempotent.');
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/nilai-pkpa')
            ->assertOk()
            ->assertSee('85.0000')
            ->assertSee('belum merupakan nilai akhir keseluruhan Program PKPA');
        $this->actingAs($this->otherStudent)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/nilai-pkpa')
            ->assertOk()
            ->assertDontSee('85.0000');
    }

    public function test_assessor_authorization_and_completion_blocks_finalization(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $assessmentService = app(PkpaRotationAssessmentService::class);
        $assessment = $assessmentService->createFromRun($fixture['run'], $this->admin);
        $plScore = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('core_user_id', $this->fieldSupervisor->core_user_id))->firstOrFail();

        $this->expectException(ValidationException::class);
        $assessmentService->saveDirectScore($plScore, '80', null, $this->otherSupervisor);
    }

    public function test_coordinator_records_preceptor_rubric_without_a_preceptor_account(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $fixture = $this->runtimeFixture();
        $fixture['run']->supervisorHistories()->where('supervisor_type', 'field')->update(['core_user_id' => null, 'name_snapshot' => 'apt. Preseptor tercatat']);
        $this->activeScheme($fixture['programDomain']);
        $service = app(PkpaRotationAssessmentService::class);
        $assessment = $service->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->post(route('field-supervisor.pkpa-assessments.scores.save', $score), ['raw_score' => 80])
            ->assertSessionHasErrors();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post(route('management.pkpa-assessments.scores.submit', $score), $this->guidePayload($score))
            ->assertSessionHasNoErrors();
        $this->assertSame('submitted', $score->fresh()->status);
        $this->assertSame('100.0000', $score->fresh()->raw_score);
        $this->assertSame($this->koordinator->core_user_id, $score->fresh()->updated_by_core_user_id);
        $this->assertNull($score->assessor->core_user_id);
        $this->assertSame('manual_coordinator', $score->fresh()->source_summary['method']);
    }

    public function test_apotek_rubric_uses_approved_attendance_and_stores_official_breakdown(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $availability = PkpaSiteAvailabilityPeriod::create([
            'pkpa_program_site_id' => $fixture['assignment']->program_site_id,
            'start_date' => '2026-07-13',
            'end_date' => '2026-07-17',
            'maximum_students' => 1,
            'operational_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'daily_start_time' => '08:00:00',
            'daily_end_time' => '16:00:00',
        ]);
        $fixture['assignment']->update(['availability_period_id' => $availability->id]);
        app(PkpaRotationOperationRuleService::class)->save($fixture['programDomain'], [
            'attendance_required' => true,
            'logbook_required' => false,
        ], $this->admin);
        $fixture['run']->attendanceRecords()->firstOrFail()->update(['check_in_time' => '08:00:00']);
        foreach (['2026-07-13' => '08:00:00', '2026-07-14' => '08:07:00', '2026-07-15' => '07:55:00', '2026-07-16' => '08:00:00'] as $date => $checkIn) {
            PkpaAttendanceRecord::create([
                'pkpa_rotation_run_id' => $fixture['run']->id,
                'attendance_date' => $date,
                'attendance_type' => 'present',
                'check_in_time' => $checkIn,
                'submission_status' => 'approved',
                'active_key' => 'RUN:'.$fixture['run']->id.':'.$date,
            ]);
        }
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()
            ->whereHas('assessor', fn ($query) => $query->where('core_user_id', $this->fieldSupervisor->core_user_id))
            ->firstOrFail();
        $criteria = collect(PkpaApotekAssessment::criteria('field_supervisor'))
            ->mapWithKeys(fn (array $criterion) => [$criterion['code'] => 5])
            ->put('attendance', 1)
            ->all();

        $saved = app(PkpaApotekAssessmentService::class)->save($score, [
            'criteria' => $criteria,
            'overall_comments' => 'Praktik sangat baik.',
            'recommendations' => [
                'competency_met' => 'yes',
                'portfolio_accepted' => 'yes',
                'final_exam_recommended' => 'yes',
            ],
        ], $this->fieldSupervisor);

        $this->assertSame('99.0000', $saved->raw_score);
        $this->assertSame(PkpaApotekAssessment::VERSION, data_get($saved->source_summary, 'version'));
        $this->assertSame(4, data_get($saved->source_summary, 'criteria.attendance'), 'Nilai kehadiran harus berasal dari presensi, bukan input form.');
        $this->assertSame(5, data_get($saved->source_summary, 'attendance.present_days'));
        $this->assertSame(1, data_get($saved->source_summary, 'attendance.late_days'));
        $this->assertEquals(99.0, data_get($saved->source_summary, 'calculated_score'));

        app(PkpaApotekAssessmentService::class)->submit($saved, $this->fieldSupervisor);
        $this->assertSame('submitted', $saved->fresh()->status);
    }

    public function test_apotek_rubric_cannot_be_submitted_until_every_criterion_is_scored(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()
            ->whereHas('assessor', fn ($query) => $query->where('core_user_id', $this->internalSupervisor->core_user_id))
            ->firstOrFail();
        $saved = app(PkpaApotekAssessmentService::class)->save($score, [
            'criteria' => ['portfolio_completeness' => 4],
        ], $this->internalSupervisor);

        $this->expectException(ValidationException::class);
        app(PkpaApotekAssessmentService::class)->submit($saved, $this->internalSupervisor);
    }

    public function test_apotek_assessors_see_role_specific_easy_assessment_forms(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/penilaian-pkpa')
            ->assertOk()
            ->assertSee('Rubrik Penilaian PKPA Apotek')
            ->assertSee('Kehadiran dari presensi mahasiswa')
            ->assertSee('Simpan Draf')
            ->assertSee('Kirim & Kunci', false);

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/penilaian-pkpa')
            ->assertOk()
            ->assertSee('A. Penilaian Portofolio')
            ->assertSee('B. Penilaian Studi Kasus')
            ->assertDontSee('Kehadiran dari presensi mahasiswa');
    }

    public function test_coordinator_can_prepare_all_ready_apotek_assessments_at_once(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post(route('management.pkpa-rotation-assessments.prepare', $fixture['programDomain']))
            ->assertRedirect()
            ->assertSessionHas('status', 'Penilaian Apotek disiapkan untuk 1 mahasiswa. 0 mahasiswa belum siap dan dilewati.');

        $this->assertDatabaseCount('pkpa_rotation_assessments', 1);
        $this->assertDatabaseCount('pkpa_rotation_component_scores', 2);
    }

    public function test_default_apotek_setup_is_idempotent_and_uses_guide_forms(): void
    {
        $fixture = $this->runtimeFixture();

        $this->artisan('pkpa:setup-apotek-assessment')
            ->expectsOutputToContain('Penilaian Apotek sudah ditampilkan')
            ->assertSuccessful();

        $this->assertDatabaseHas('pkpa_assessment_schemes', [
            'pkpa_program_domain_id' => $fixture['programDomain']->id,
            'code' => 'APT-PANDUAN-2026',
            'status' => 'active',
            'is_current' => true,
        ]);
        $this->assertDatabaseHas('pkpa_assessment_components', ['code' => 'PRESEPTOR-APT', 'weight_percentage' => 0]);
        $this->assertDatabaseHas('pkpa_assessment_components', ['code' => 'PEMBIMBING-APT', 'weight_percentage' => 0]);
        $this->assertDatabaseCount('pkpa_rotation_assessments', 1);

        $this->artisan('pkpa:setup-apotek-assessment')->assertSuccessful();
        $this->assertDatabaseCount('pkpa_assessment_schemes', 1);
        $this->assertDatabaseCount('pkpa_rotation_assessments', 1);
    }

    public function test_apotek_assessment_opens_at_midnight_wib_after_end_without_academic_review(): void
    {
        $fixture = $this->runtimeFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-17 23:59:59', 'Asia/Jakarta'));
        $fixture['run']->update(['status' => 'ready']);
        $fixture['run']->academicReadinessReviews()->delete();
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run']->fresh(), $this->admin);
        $score = $assessment->componentScores()
            ->whereHas('assessor', fn ($query) => $query->where('core_user_id', $this->fieldSupervisor->core_user_id))
            ->firstOrFail();

        $this->assertSame('blocked', $assessment->completion_status);
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/penilaian-pkpa')
            ->assertOk()
            ->assertSee('Penilaian dibuka 18 Juli 2026');

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->post(route('field-supervisor.pkpa-assessments.scores.save', $score), [
                'criteria' => ['punctuality' => 5],
            ])
            ->assertSessionHasErrors('assessment_period');
        $this->assertNull($score->fresh()->raw_score);
        $this->travel(1)->second();
        $this->assertSame('incomplete', $assessment->fresh()->currentCompletionStatus());
        $this->get('/pembimbing-lapangan/penilaian-pkpa')->assertOk()->assertSee('Isi nilai')->assertDontSee('Catatan akademik');
        $this->post(route('field-supervisor.pkpa-assessments.scores.save', $score), $this->guidePayload($score, 4))
            ->assertSessionHasNoErrors();
        $this->assertNotNull($score->fresh()->raw_score);
    }

    public function test_routes_are_protected_and_export_available(): void
    {
        $this->runtimeFixture();
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/management/pkpa-assessments')
            ->assertForbidden();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-assessments')
            ->assertOk()
            ->assertSee('Nilai Preseptor dan Pembimbing');
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/penilaian-pkpa')
            ->assertOk()
            ->assertSee('Penilaian Preseptor');
        $export = $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-assessments/export')
            ->assertOk()
            ->assertHeader('content-disposition');
        $this->assertStringContainsString('Nilai Preseptor', $export->streamedContent());
        $this->assertStringContainsString('Nilai Pembimbing Dalam', $export->streamedContent());
        $this->assertStringContainsString('Sikap Profesional', $export->streamedContent());
        $this->assertStringContainsString('Portofolio', $export->streamedContent());
    }

    private function activeScheme($programDomain): PkpaAssessmentScheme
    {
        $service = app(PkpaAssessmentSchemeService::class);
        $scheme = $service->createScheme($programDomain, ['code' => 'APT-ASSESS-OK', 'name' => 'Skema Siap Nilai'], $this->admin);
        $service->saveComponent($scheme, ['code' => 'PL', 'name' => 'Pembimbing Lapangan', 'component_type' => 'field_supervisor_assessment', 'assessor_type' => 'field_supervisor', 'calculation_method' => 'direct_score', 'weight_percentage' => 50, 'maximum_raw_score' => 100, 'status' => 'active'], $this->admin);
        $service->saveComponent($scheme, ['code' => 'PD', 'name' => 'Pembimbing Dalam', 'component_type' => 'internal_supervisor_assessment', 'assessor_type' => 'internal_supervisor', 'calculation_method' => 'direct_score', 'weight_percentage' => 50, 'maximum_raw_score' => 100, 'status' => 'active'], $this->admin);

        return $service->activate($scheme, $this->koordinator);
    }

    public function test_unprepared_puskesmas_is_visible_without_creating_or_releasing_a_grade(): void
    {
        $this->withoutVite();
        $fixture = $this->runtimeFixture('PEM', 'PUSKESMAS');
        $this->activeScheme($fixture['programDomain']);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()
            ->assertSee('Puskesmas')->assertSee('Formulir belum disiapkan koordinator')->assertDontSee('name="raw_score"', false);
        foreach (['admin' => $this->admin, 'koordinator_kp' => $this->koordinator] as $role => $actor) {
            $this->actingAs($actor)->withSession(['active_role' => $role])
                ->get(route('management.pkpa-assessments.index'))->assertOk()->assertSee('Puskesmas')->assertSee('Formulir belum disiapkan');
        }
        $this->assertNull($fixture['run']->fresh()->rotationAssessment);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()->assertSee('Ketepatan penyusunan SOAP')->assertSee('25 butir');
        $payload = $this->guidePayload($score, 4);
        $this->post(route('internal-supervisor.pkpa-assessments.scores.submit', $score), $payload)->assertSessionHasNoErrors();
        $this->assertSame('80.0000', $score->fresh()->raw_score);
        $this->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()->assertSee('Terkirim dan terkunci')->assertDontSee('data-score-submit', false);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-grades.index'))->assertOk()->assertSee('Puskesmas')->assertSee('Belum dirilis')->assertDontSee('80,00');
    }

    public function test_new_pbf_supervisor_rubric_uses_revised_weights_and_preserves_feedback(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $index = route('internal-supervisor.pkpa-assessments.index');
        $save = route('internal-supervisor.pkpa-assessments.scores.save', $score);
        $submit = route('internal-supervisor.pkpa-assessments.scores.submit', $score);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get($index)->assertOk()->assertSee('18 butir')->assertSee('Analisis kasus berdasarkan CDOB dan regulasi')
            ->assertSee('Reflektif, kritis, dan realistis')->assertDontSee('Nilai total manual')->assertDontSee('name="raw_score"', false);
        $this->post($save, ['raw_score' => 99])->assertSessionHasErrors('criteria');
        $this->post($save, ['criteria' => ['portfolio_1' => 6]])->assertSessionHasErrors('criteria.portfolio_1');
        $data = $this->guidePayload($score, 4);
        $this->assertCount(18, $data['criteria']);
        $data['criteria']['attitude_2'] = 5;
        $data['criteria']['attitude_3'] = 2;
        $data['criteria']['reflection_1'] = 5;
        $data['criterion_notes'] = ['attitude_2' => 'Tepat waktu'];
        $data['strengths'] = 'Teliti';
        $data['improvements'] = 'Komunikasi';
        $data['development_suggestions'] = 'Latihan presentasi';
        $data['recommendations']['final_exam_recommended'] = 'no';
        $draft = ['criteria' => ['portfolio_1' => 4], 'criterion_notes' => ['portfolio_1' => 'Belum lengkap']];
        $this->post($save, $draft)->assertSessionHasNoErrors();
        $this->assertSame('8.0000', $score->fresh()->raw_score);
        $this->get($index)->assertOk()->assertSee('1/18 butir')->assertSee('Belum lengkap');
        $this->post($submit, $draft + ['recommendations' => $data['recommendations']])->assertSessionHasErrors('assessment');
        $this->post($submit, ['recommendations' => []] + $data)->assertSessionHasErrors('assessment');
        $this->assertSame('8.0000', $score->fresh()->raw_score);
        $this->post($submit, $data)->assertSessionHasNoErrors();
        $score->refresh();
        $this->assertSame('80.8000', $score->raw_score);
        $this->assertSame('submitted', $score->status);
        $this->assertSame('Tepat waktu', $score->source_summary['criterion_notes']['attitude_2']);
        $this->assertSame('Latihan presentasi', $score->source_summary['feedback']['development_suggestions']);
        $this->assertSame('no', $score->source_summary['recommendations']['final_exam_recommended']);
        $this->get($index)->assertOk()->assertSee('Huruf mutu pembimbing: A-')->assertSee('Tepat waktu')->assertDontSee('data-score-submit', false);
        $this->post($save, $draft)->assertSessionHasErrors('score');
        $this->assertSame('80.8000', $score->fresh()->raw_score);
    }

    public function test_coordinator_uses_pbf_supervisor_rubric_with_recording_basis(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $show = route('management.pkpa-assessments.scores.show', $score);
        $submit = route('management.pkpa-assessments.scores.submit', $score);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get($show)->assertOk()->assertSee('18 butir')->assertSee('Dasar pencatatan oleh koordinator')->assertDontSee('menunggu konfirmasi');
        $this->get($show.'?panel=1')->assertOk()->assertSee('Kedalaman refleksi dan evaluasi diri');
        $this->post($submit, ['criteria' => ['portfolio_1' => 4]])->assertSessionHasErrors('recording_basis');
        $this->post($submit, ['raw_score' => 77, 'recording_basis' => 'Hardcopy'])->assertSessionHasErrors('criteria');
        $this->assertNull($score->fresh()->raw_score);
        $this->post($submit, $this->guidePayload($score) + ['criterion_notes' => ['case_2' => 'Sesuai CDOB']])->assertSessionHasNoErrors();
        $score->refresh();
        $this->assertSame('100.0000', $score->raw_score);
        $this->assertSame('manual_coordinator', $score->source_summary['method']);
        $this->assertSame('Sesuai CDOB', $score->source_summary['criterion_notes']['case_2']);
        $this->assertSame('internal_supervisor', $score->source_summary['assessor_type']);
        $this->get($show)->assertOk()->assertSee('Huruf mutu pembimbing: A (4.00)')->assertSee('Sesuai CDOB');
    }

    public function test_manual_pbf_finalizes_current_input_and_rejects_stale_form(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $score->update(['status' => 'draft', 'raw_score' => 70, 'comments' => 'Draf manual lama']);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()->assertSee('Nilai total manual')
            ->assertSee('Draf manual lama')->assertDontSee('name="criteria[', false);
        $this->post(route('internal-supervisor.pkpa-assessments.scores.save', $score), ['raw_score' => 72, 'score_version' => $score->row_version])->assertSessionHasNoErrors();
        $url = route('internal-supervisor.pkpa-assessments.scores.submit', $score);
        $this->post($url, ['raw_score' => 83, 'score_version' => $score->row_version])->assertSessionHasErrors('score');
        $this->assertSame('72.0000', $score->fresh()->raw_score);
        $this->post($url, ['raw_score' => 83, 'score_version' => $score->fresh()->row_version])->assertSessionHasNoErrors();
        $this->assertSame('83.0000', $score->fresh()->raw_score);
        $this->assertSame('submitted', $score->fresh()->status);
    }

    public function test_supervisor_rubrics_match_the_guide_and_keep_previous_manual_drafts(): void
    {
        foreach (['APT' => [35, 30, 20, 15], 'PBF' => [20, 10, 20, 20, 15, 10, 5], 'PKM' => [25, 25, 20, 20, 10], 'RS' => [25, 25, 20, 20, 10],
            'DINKES' => [40, 25, 10, 15, 10], 'LOKAPOM' => [10, 15, 20, 20, 20, 15], 'IND' => [20, 15, 20, 15, 15, 15]] as $key => $weights) {
            $sections = \App\Support\PkpaSupervisorRubric::sections($key);
            $this->assertEquals($weights, array_column($sections, 'weight'));
            $criteria = collect($sections)->flatMap(fn ($section) => $section['criteria']);
            $this->assertCount($criteria->count(), $criteria->unique('code'));
        }
        $fixture = $this->runtimeFixture('PEM', 'PUSKESMAS');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $score->update(['status' => 'draft', 'raw_score' => 0, 'comments' => 'Catatan lama']);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()->assertSee('Catatan lama')->assertDontSee('Ketepatan penyusunan SOAP');
        $this->assertSame('0.0000', $score->fresh()->raw_score);
    }

    private function runtimeFixture(string $domainCode = 'APT', ?string $optionCode = null): array
    {
        $program = app(PkpaProgramService::class)->create([
            'code' => 'PKPA-08-'.str()->random(4),
            'name' => 'Program Tahap 08',
            'academic_year' => '2026/2027',
            'cohort_name' => 'Angkatan 2026',
            'start_date' => '2026-07-13',
            'end_date' => '2026-07-31',
        ], $this->admin);
        $domain = PkpaPracticeDomain::where('code', $domainCode)->firstOrFail();
        $programDomain = $program->domains()->where('practice_domain_id', $domain->id)->firstOrFail();
        $site = PkpaPracticeSite::create(['practice_domain_id' => $domain->id, 'code' => 'APT-08-'.str()->random(4), 'name' => 'Apotek Assessment Tahap 08', 'city' => 'Karawang', 'province' => 'Jawa Barat', 'cooperation_start_date' => '2026-01-01', 'cooperation_end_date' => '2026-12-31', 'status' => 'active', 'is_active' => true]);
        $programSite = PkpaProgramSite::create(['pkpa_program_id' => $program->id, 'practice_site_id' => $site->id, 'pkpa_program_domain_id' => $programDomain->id, 'practice_domain_id' => $domain->id, 'status' => 'active', 'is_active' => true]);
        $enrollment = PkpaEnrollment::create(['pkpa_program_id' => $program->id, 'core_user_id' => $this->student->core_user_id, 'student_number' => '280008', 'student_name_snapshot' => 'Mahasiswa Tahap 08', 'core_account_status_snapshot' => 'active', 'status' => 'active']);
        app(PkpaEnrollmentRequirementService::class)->ensureRequirements($enrollment, $this->admin);
        $requirement = $enrollment->requirements()->where('practice_domain_id', $domain->id)->firstOrFail();
        $plan = PkpaPlacementPlan::create(['pkpa_program_id' => $program->id, 'code' => 'PLAN-08-'.str()->random(4), 'name' => 'Plan Tahap 08', 'version_number' => 1, 'status' => 'locked', 'is_current' => true, 'current_key' => 'PROGRAM:'.$program->id, 'validation_status' => 'valid']);
        $publication = PkpaPlacementPublication::create(['pkpa_program_id' => $program->id, 'pkpa_placement_plan_id' => $plan->id, 'publication_number' => 1, 'revision_number' => 0, 'code' => 'PUB-08-'.str()->random(4), 'title' => 'Publikasi Tahap 08', 'status' => 'published', 'is_current' => true, 'current_key' => 'PROGRAM:'.$program->id, 'published_at' => now()]);
        $assignment = PkpaPublishedAssignment::create(['pkpa_placement_publication_id' => $publication->id, 'pkpa_enrollment_id' => $enrollment->id, 'pkpa_enrollment_requirement_id' => $requirement->id, 'practice_domain_id' => $domain->id, 'practice_site_id' => $site->id, 'program_site_id' => $programSite->id, 'student_core_user_id' => $this->student->core_user_id, 'student_number_snapshot' => '280008', 'student_name_snapshot' => 'Mahasiswa Tahap 08', 'practice_domain_name_snapshot' => $domain->name, 'practice_site_name_snapshot' => $site->name, 'start_date' => '2026-07-13', 'end_date' => '2026-07-17', 'status' => 'scheduled']);
        foreach ([['internal', $this->internalSupervisor], ['field', $this->fieldSupervisor]] as [$type, $user]) {
            PkpaPublishedAssignmentSupervisor::create(['pkpa_published_assignment_id' => $assignment->id, 'supervisor_type' => $type, 'core_user_id' => $user->core_user_id, 'name_snapshot' => $user->name, 'role_snapshot' => $type, 'is_primary' => true, 'status' => 'assigned']);
        }
        app(PkpaRotationOperationRuleService::class)->save($requirement->programDomain, ['attendance_required' => false, 'logbook_required' => false], $this->admin);
        app(PkpaRotationRunService::class)->createFromPublication($publication, $this->admin);
        $run = PkpaRotationRun::firstOrFail();
        if ($optionCode) {
            $option = PkpaPracticeDomainOption::where('code', $optionCode)->firstOrFail();
            $run->update(['practice_domain_option_id' => $option->id]);
            $site->update(['practice_domain_option_id' => $option->id]);
        }
        app(PkpaRotationRunService::class)->activate($run, $this->koordinator);
        $run->update(['status' => 'operational_complete', 'operational_completed_at' => now()]);
        PkpaAttendanceRecord::create(['pkpa_rotation_run_id' => $run->id, 'attendance_date' => '2026-07-17', 'attendance_type' => 'present', 'submission_status' => 'approved', 'active_key' => 'RUN:'.$run->id.':2026-07-17']);
        PkpaRotationAcademicReadinessReview::create(['pkpa_rotation_run_id' => $run->id, 'status' => 'ready_for_assessment', 'required_competency_count' => 0, 'verified_competency_count' => 0, 'required_task_count' => 0, 'approved_task_count' => 0, 'operational_complete' => true, 'blocking_issues' => [], 'snapshot' => ['source' => 'test'], 'reviewed_by_core_user_id' => $this->koordinator->core_user_id, 'reviewed_at' => now()]);

        return compact('program', 'programDomain', 'site', 'enrollment', 'requirement', 'plan', 'publication', 'assignment', 'run');
    }

    private function makeUser(string $email, array $roles, string $coreUserId): User
    {
        $user = User::factory()->create(['name' => str($email)->before('@')->headline(), 'email' => $email, 'password' => Hash::make('password'), 'status' => 'active', 'profile_completed' => true, 'core_user_id' => $coreUserId]);
        $user->roles()->sync(Role::whereIn('name', $roles)->pluck('id'));

        return $user->load('roles');
    }

    private function guidePayload($score, int $value = 5): array
    {
        return [
            'criteria' => collect(PkpaPreceptorAssessment::sectionsFor($score))->flatMap(fn ($s) => $s['criteria'])
                ->mapWithKeys(fn ($c) => [$c['code'] => $value])->all(),
            'recommendations' => ['competency_met' => 'yes', 'portfolio_accepted' => 'yes', 'final_exam_recommended' => 'yes'],
            'recording_basis' => 'Lembar penilaian hardcopy dari penilai.',
        ];
    }

    public function test_all_preceptor_rubrics_have_official_section_weights_and_distinct_criteria(): void
    {
        foreach (['APT' => [30, 40, 20, 10], 'PBF' => [25, 40, 15, 10, 10], 'RS' => [40, 40, 20],
            'PKM' => [40, 20, 20, 20], 'DINKES' => [30, 40, 30], 'LOKAPOM' => [25, 25, 30, 20], 'IND' => [40, 40, 20]] as $key => $weights) {
            $sections = PkpaPreceptorAssessment::sections($key);
            $this->assertSame($weights, array_column($sections, 'weight'), $key);
            $criteria = collect($sections)->flatMap(fn ($s) => $s['criteria']);
            $this->assertSame(100, $criteria->sum('weight'));
            $this->assertSame($criteria->count(), $criteria->pluck('code')->unique()->count());
        }
        $pbf = collect(PkpaPreceptorAssessment::sections('PBF'))->flatMap(fn ($s) => $s['criteria']);
        $this->assertSame(10, $pbf->firstWhere('code', 'cdob')['weight']);
        $this->assertNull($pbf->firstWhere('code', 'clinical_screening'));
    }

    public function test_pbf_preceptor_can_grade_even_when_document_validation_is_disabled(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get(route('field-supervisor.pkpa-assessments.index'))->assertOk()->assertSee('Memahami dan menerapkan CDOB')->assertDontSee('Skrining klinis resep');
        $this->post(route('field-supervisor.pkpa-assessments.scores.submit', $score), $this->guidePayload($score, 4))
            ->assertSessionHasNoErrors();
        $this->assertSame('80.0000', $score->fresh()->raw_score);
        $this->assertSame('submitted', $score->fresh()->status);
        $this->assertSame('PBF', data_get($score->fresh()->source_summary, 'rubric_key'));
        $this->post(route('field-supervisor.pkpa-assessments.scores.save', $score), $this->guidePayload($score))
            ->assertSessionHasErrors('score');
        $this->assertSame('80.0000', $score->fresh()->raw_score);
    }

    public function test_numeric_core_id_matches_assignment_without_allowing_other_or_replaced_assessors(): void
    {
        $this->internalSupervisor->update(['core_user_id' => 313]);
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $this->assertSame('313', (string) $score->assessor->core_user_id);
        $this->internalSupervisor->setAttribute('core_user_id', 313);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam']);
        $url = route('internal-supervisor.pkpa-assessments.scores.save', $score);
        $this->post($url, $this->guidePayload($score, 4))->assertSessionHasNoErrors()
            ->assertRedirectToRoute('internal-supervisor.pkpa-assessments.index');
        $this->assertNotNull($score->fresh()->raw_score);
        $score->assessor->update(['status' => 'replaced']);
        $before = $score->fresh()->toArray();
        $this->post($url, $this->guidePayload($score))->assertSessionHasErrors('authorization');
        $this->assertSame($before, $score->fresh()->toArray());
        $score->assessor->update(['status' => 'assigned', 'core_user_id' => '314']);
        $this->post($url, $this->guidePayload($score))->assertSessionHasErrors('authorization');
        $this->assertSame($before, $score->fresh()->toArray());
    }

    public function test_pending_evaluation_report_detects_missing_forms_drafts_and_exports_without_mutation(): void
    {
        $fixture = $this->runtimeFixture();
        $report = app(\App\Services\PkpaPendingEvaluationReport::class);
        $program = $fixture['program'];
        $this->assertSame('Formulir belum tersedia', $report->rows($program, '')->sole()[4]);
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $scores = $assessment->componentScores;
        $scores->each(fn ($score) => $score->update(['status' => 'submitted', 'raw_score' => 0]));
        $this->assertCount(0, $report->rows($program, ''));
        $score = $scores->first();
        $score->update(['status' => 'draft', 'raw_score' => 75]);
        $before = $score->fresh()->toArray();
        $this->assertSame('Draf belum dikirim', $report->rows($program, '')->sole()[4]);
        $this->assertCount(0, $report->rows($program, 'Tidak cocok'));
        $params = ['program_id' => $program->id, 'view' => 'pending'];
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-evaluation.index', $params))->assertOk()->assertSee('Draf belum dikirim');
        $this->get(route('management.pkpa-evaluation.download', $params + ['format' => 'pdf']))->assertOk()->assertDownload();
        $response = $this->get(route('management.pkpa-evaluation.download', $params + ['format' => 'excel']))->assertOk();
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
        $this->assertSame('Draf belum dikirim', $book->getActiveSheet()->getCell('E2')->getValue());
        $book->disconnectWorksheets();
        $this->assertSame($before, $score->fresh()->toArray());
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('management.pkpa-evaluation.download', $params + ['format' => 'excel']))->assertForbidden();
        $fixture['run']->update(['cancelled_at' => now()]);
        $this->assertCount(0, $report->rows($program, ''));
    }

    public function test_grade_matrix_separates_sources_preserves_zero_and_excludes_unsubmitted_marks(): void
    {
        $this->withoutVite();
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $run = $fixture['run'];
        $run->enrollment->update(['student_name_snapshot' => 'Peserta Rekap', 'student_number' => '001234']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($run, $this->admin);
        $scores = $assessment->componentScores->keyBy('assessor.assessor_type');
        $scores['internal_supervisor']->update(['status' => 'submitted', 'raw_score' => 0]);
        $scores['field_supervisor']->update(['status' => 'draft', 'raw_score' => 92]);
        $url = route('management.pkpa-evaluation.index', ['program_id' => $run->pkpa_program_id]);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get($url)->assertOk()->assertSee('Peserta Rekap')->assertSee('0,00')->assertDontSee('92,00');
        $scores['field_supervisor']->update(['status' => 'submitted']);
        $this->get($url)->assertSee('92,00')->assertSee('Sidang II');
        $this->get($url.'&q=lain')->assertDontSee('Peserta Rekap');
        $download = fn ($format) => route('management.pkpa-evaluation.download', ['format' => $format, 'program_id' => $run->pkpa_program_id]);
        $this->get($download('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload();
        $this->get($download('pdf').'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="rekap-nilai-pkpa-'.$run->pkpa_program_id.'.pdf"');
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($this->get($download('excel'))->assertOk()->baseResponse->getFile()->getPathname());
        $sheet = $book->getActiveSheet();
        $this->assertSame('001234', $sheet->getCell('B2')->getValue());
        $this->assertEquals(92, $sheet->getCell('C2')->getValue());
        $this->assertSame('n', $sheet->getCell('D2')->getDataType());
        $this->assertSame(0.0, (float) $sheet->getCell('D2')->getValue());
        $this->assertNull($sheet->getCell('E2')->getValue());
        $book->disconnectWorksheets();
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->get($url)->assertForbidden();
        $this->get($download('excel'))->assertForbidden();
    }

    public function test_coordinator_can_record_internal_score_and_incomplete_submit_is_atomic(): void
    {
        $fixture = $this->runtimeFixture();
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'internal_supervisor'))->firstOrFail();
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('management.pkpa-assessments.scores.show', $score))->assertForbidden();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get(route('management.pkpa-assessments.scores.show', $score))->assertOk()->assertSee($this->internalSupervisor->name)->assertSee('Dasar pencatatan oleh koordinator');
        $this->post(route('management.pkpa-assessments.scores.submit', $score), [
            'criteria' => ['portfolio_completeness' => 4], 'recording_basis' => 'Hardcopy penilaian dosen.',
        ])->assertSessionHasErrors('assessment');
        $this->assertNull($score->fresh()->raw_score);
        $this->post(route('management.pkpa-assessments.scores.submit', $score), $this->guidePayload($score, 4))->assertSessionHasNoErrors();
        $this->assertSame('80.0000', $score->fresh()->raw_score);
        $this->assertSame($this->internalSupervisor->core_user_id, $score->fresh()->assessor->core_user_id);
        $this->assertSame($this->koordinator->core_user_id, data_get($score->fresh()->source_summary, 'recorded_by_core_user_id'));
        $this->post(route('management.pkpa-assessments.scores.save', $score), $this->guidePayload($score))->assertSessionHasErrors('score');
    }

    public function test_government_rubric_uses_the_actual_option_not_apotek(): void
    {
        $fixture = $this->runtimeFixture('PEM', 'DINKES');
        $this->assertSame('DINKES', PkpaPreceptorAssessment::keyFor($fixture['run']->fresh()));
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run']->fresh(), $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get(route('management.pkpa-assessments.scores.show', $score))->assertOk()->assertSee('Memahami struktur organisasi dan tugas Dinas Kesehatan')->assertDontSee('Skrining klinis resep');
    }

    public function test_existing_puskesmas_run_can_be_prepared_after_end_and_does_not_require_academic_review(): void
    {
        $fixture = $this->runtimeFixture('PEM', 'PUSKESMAS');
        $run = $fixture['run'];
        $run->update(['status' => 'ready', 'scheduled_end_date' => '2026-12-17']);
        $run->academicReadinessReviews()->delete();
        $args = ['--program' => $fixture['program']->code];
        $this->artisan('pkpa:setup-preceptor-assessment', $args)->assertSuccessful();
        $this->assertNull($run->fresh()->rotationAssessment);
        $this->artisan('pkpa:setup-preceptor-assessment', $args + ['--apply' => true])->assertSuccessful();
        $panel = $run->fresh()->rotationAssessment;
        $this->assertCount(2, $panel->componentScores);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-assessments.index'))->assertOk()
            ->assertSee('Puskesmas')->assertSee('Tidak menghalangi penilaian')->assertSee('Isi nilai')
            ->assertDontSee('Formulir belum disiapkan koordinator');
        $run->update(['status' => 'on_hold']);
        $this->assertNotNull($run->fresh()->assessmentBlockReason());
    }

    public function test_setup_all_wahana_previews_then_preserves_existing_assessments_and_does_not_merge_grades(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->artisan('pkpa:setup-preceptor-assessment', ['--program' => $fixture['program']->code])->assertSuccessful();
        $this->assertDatabaseCount('pkpa_assessment_schemes', 0);
        $this->artisan('pkpa:setup-preceptor-assessment', ['--program' => $fixture['program']->code, '--apply' => true])->assertSuccessful();
        $assessment = $fixture['run']->fresh()->rotationAssessment;
        $this->assertTrue($assessment->scheme->usesSeparateAssessorResults());
        $this->assertSame(0.0, (float) $assessment->componentScores->sum('weight_percentage_snapshot'));
        foreach ($assessment->componentScores as $score) {
            app(PkpaRotationAssessmentService::class)->saveDirectScore($score, '80', null, $this->koordinator);
            app(PkpaRotationAssessmentService::class)->submitScore($score->fresh(), $this->koordinator);
        }
        $this->artisan('pkpa:setup-preceptor-assessment', ['--program' => $fixture['program']->code, '--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('pkpa_rotation_assessments', 1);
        $this->assertSame('80.0000', $assessment->componentScores->first()->fresh()->raw_score);
        $this->expectException(ValidationException::class);
        app(PkpaRotationAssessmentService::class)->finalize($assessment->fresh(), $this->koordinator);
    }

    public function test_coordinator_can_record_after_period_without_readiness_but_not_for_replaced_assessor(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $payload = $this->guidePayload($score);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-assessments.scores.save', $score), array_diff_key($payload, ['recording_basis' => true]))->assertSessionHasErrors('recording_basis');
        $fixture['run']->academicReadinessReviews()->update(['status' => 'not_ready']);
        $this->post(route('management.pkpa-assessments.scores.save', $score), $payload)->assertSessionHasNoErrors();
        $score->assessor->update(['status' => 'replaced']);
        $this->post(route('management.pkpa-assessments.scores.save', $score), $payload)->assertSessionHasErrors('authorization');
        $this->assertEquals(100, $score->fresh()->raw_score);
    }

    #[DataProvider('preceptorWahanaProvider')]
    public function test_coordinator_uses_correct_wahana_rubric(string $domain, ?string $option, string $key): void
    {
        $fixture = $this->runtimeFixture($domain, $option);
        $this->activeScheme($fixture['programDomain']);
        $assessment = app(PkpaRotationAssessmentService::class)->createFromRun($fixture['run']->fresh(), $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-assessments.scores.show', $score))->assertOk();
        $this->post(route('management.pkpa-assessments.scores.submit', $score), $this->guidePayload($score, 4))->assertSessionHasNoErrors();
        $this->assertSame('80.0000', $score->fresh()->raw_score);
        $this->assertSame($key, data_get($score->fresh()->source_summary, 'rubric_key'));
        $this->assertDatabaseHas('pkpa_master_audits', ['action' => 'pkpa_assessment_recorded_on_behalf', 'actor_core_user_id' => $this->koordinator->core_user_id, 'entity_id' => $score->id]);
        $this->get(route('management.pkpa-assessments.scores.show', $score))->assertOk()->assertSee('Terkirim dan terkunci');
    }

    public static function preceptorWahanaProvider(): array
    {
        return [['PBF', null, 'PBF'], ['RS', null, 'RS'], ['IND', null, 'IND'],
            ['PEM', 'PUSKESMAS', 'PKM'], ['PEM', 'DINKES', 'DINKES'], ['PEM', 'LOKAPOM', 'LOKAPOM']];
    }

    public function test_existing_total_only_assessment_remains_visible_and_locked_without_empty_rubric(): void
    {
        $fixture = $this->runtimeFixture('PBF');
        $this->activeScheme($fixture['programDomain']);
        $service = app(PkpaRotationAssessmentService::class);
        $assessment = $service->createFromRun($fixture['run'], $this->admin);
        $score = $assessment->componentScores()->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor'))->firstOrFail();
        $service->saveDirectScore($score, '87.5', 'Nilai hardcopy lama.', $this->koordinator);
        $service->submitScore($score->fresh(), $this->koordinator);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get(route('management.pkpa-assessments.scores.show', $score))->assertOk()
            ->assertSee('87.50')->assertSee('Riwayat Penilaian PBF')->assertDontSee('name="criteria[', false);
        $this->assertSame('87.5000', $score->fresh()->raw_score);
    }
}
