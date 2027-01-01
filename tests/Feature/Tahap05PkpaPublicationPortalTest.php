<?php

namespace Tests\Feature;

use App\Models\KpAssignment;
use App\Models\KpPeriod;
use App\Models\KpPlace;
use App\Models\KpPlaceQuota;
use App\Models\PkpaAssessmentComponent;
use App\Models\PkpaAssessmentScheme;
use App\Models\PkpaEnrollment;
use App\Models\PkpaEnrollmentRequirement;
use App\Models\PkpaInternalSupervisorEligibility;
use App\Models\PkpaNotificationDelivery;
use App\Models\PkpaPlacementChangeRequest;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPlacementValidationIssue;
use App\Models\PkpaPlacementValidationRun;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramSite;
use App\Models\PkpaPublishedAssignment;
use App\Models\PkpaPublishedAssignmentSupervisor;
use App\Models\PkpaRotationAssessment;
use App\Models\PkpaRotationAssessmentAssessor;
use App\Models\PkpaRotationAssignment;
use App\Models\PkpaRotationComponentScore;
use App\Models\PkpaRotationRun;
use App\Models\PkpaScheduleAcknowledgement;
use App\Models\PkpaSiteAvailabilityPeriod;
use App\Models\PkpaSiteFieldSupervisor;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaAttendanceService;
use App\Services\PkpaEnrollmentRequirementService;
use App\Services\PkpaLogbookService;
use App\Services\PkpaPlacementChangeRequestService;
use App\Services\PkpaPlacementNotificationService;
use App\Services\PkpaPlacementPlanService;
use App\Services\PkpaPlacementPublicationService;
use App\Services\PkpaProgramService;
use App\Services\PkpaReportService;
use App\Services\PkpaRotationRunService;
use Database\Seeders\PkpaMasterSeeder;
use Database\Seeders\PkpaPortfolioTemplateSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Tahap05PkpaPublicationPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $koordinator;

    private User $student;

    private User $otherStudent;

    private User $internalSupervisor;

    private User $fieldSupervisor;

    private User $otherSupervisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-01 12:00:00'));

        config()->set('my_pkpa.student_place_selection_enabled', false);
        config()->set('my_pkpa.database_notifications_enabled', true);
        config()->set('my_pkpa.email_notifications_enabled', false);
        $this->seed([RoleSeeder::class, PkpaMasterSeeder::class, PkpaPortfolioTemplateSeeder::class]);

        $this->admin = $this->makeUser('admin05@test.local', ['admin'], 'CORE-ADMIN-05');
        $this->koordinator = $this->makeUser('koor05@test.local', ['koordinator_kp'], 'CORE-KOOR-05');
        $this->student = $this->makeUser('student05@test.local', ['mahasiswa'], 'CORE-STUDENT-05');
        $this->otherStudent = $this->makeUser('other-student05@test.local', ['mahasiswa'], 'CORE-STUDENT-OTHER-05');
        $this->internalSupervisor = $this->makeUser('internal05@test.local', ['pembimbing_dalam'], 'CORE-INTERNAL-05-APT');
        $this->fieldSupervisor = $this->makeUser('field05@test.local', ['pembimbing_lapangan'], 'CORE-FIELD-05-APT');
        $this->otherSupervisor = $this->makeUser('other-supervisor05@test.local', ['pembimbing_dalam'], 'CORE-INTERNAL-OTHER-05');
    }

    public function test_schema_publish_snapshot_export_and_notification_delivery(): void
    {
        [$program, $plan] = $this->readyLockedPlan('PKPA-05-A');

        $this->assertTrue(Schema::hasTable('pkpa_placement_publications'));
        $this->assertTrue(Schema::hasTable('pkpa_published_assignments'));
        $this->assertTrue(Schema::hasTable('pkpa_schedule_acknowledgements'));
        $this->assertTrue(Schema::hasTable('pkpa_placement_change_requests'));
        $this->assertTrue(Schema::hasTable('pkpa_notification_deliveries'));

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publish", ['confirmation' => $program->code])
            ->assertForbidden();

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publish", [
                'title' => 'Jadwal Resmi '.$program->code,
                'confirmation' => $program->code,
            ])
            ->assertRedirect();

        $publication = PkpaPlacementPublication::firstOrFail();
        $this->assertSame('published', $publication->status);
        $this->assertTrue($publication->is_current);
        $this->assertSame(5, PkpaPublishedAssignment::where('pkpa_placement_publication_id', $publication->id)->count());
        $this->assertSame(10, PkpaPublishedAssignmentSupervisor::count());
        $this->assertSame(0, KpAssignment::count(), 'Tahap 05 tidak boleh menulis tabel legacy KP assignment.');

        app(PkpaPlacementNotificationService::class)->createPublicationNotifications($publication, 'placement_published');
        app(PkpaPlacementNotificationService::class)->sendPending($this->koordinator);
        $this->assertGreaterThanOrEqual(3, PkpaNotificationDelivery::where('channel', 'database')->where('status', 'sent')->count());
        $this->assertGreaterThanOrEqual(3, PkpaNotificationDelivery::where('channel', 'mail')->where('status', 'skipped')->count());
        $this->assertDatabaseHas('pkpa_notification_deliveries', ['channel' => 'mail', 'status' => 'skipped', 'failure_code' => 'email_disabled']);

        $count = PkpaNotificationDelivery::count();
        app(PkpaPlacementNotificationService::class)->createPublicationNotifications($publication, 'placement_published');
        $this->assertSame($count, PkpaNotificationDelivery::count(), 'Notification key harus idempotent.');

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get("/management/pkpa-publications/{$publication->id}/export")
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_date_only_values_do_not_shift_between_plan_publication_and_runtime_and_can_be_repaired(): void
    {
        // Exercise the manual runtime path for a publication predating automatic panels.
        config(['my_pkpa.assessment_enabled' => false]);
        $publication = $this->publishedFixture('PKPA-05-DATES');
        config(['my_pkpa.assessment_enabled' => true]);
        $assignment = $publication->assignments()->with('sourceAssignment')->firstOrFail();
        $expectedStart = $assignment->sourceAssignment->start_date->toDateString();
        $expectedEnd = $assignment->sourceAssignment->end_date->toDateString();

        $this->assertSame($expectedStart, $assignment->start_date->toDateString());
        $this->assertSame($expectedEnd, $assignment->end_date->toDateString());

        $assignment->sourceAssignment->update(['start_date' => '2026-09-01', 'end_date' => '2026-10-02']);
        $assignment->update(['start_date' => '2026-09-01', 'end_date' => '2026-10-02']);
        $expectedStart = '2026-09-01';
        $expectedEnd = '2026-10-02';

        app(PkpaRotationRunService::class)->createFromPublication($publication->fresh(), $this->admin);
        $run = PkpaRotationRun::where('current_published_assignment_id', $assignment->id)->firstOrFail();
        $this->assertSame($expectedStart, $run->scheduled_start_date->toDateString());
        $this->assertSame($expectedEnd, $run->scheduled_end_date->toDateString());

        DB::table('pkpa_published_assignments')->where('id', $assignment->id)->update([
            'start_date' => '2026-01-31',
            'end_date' => '2026-01-31',
        ]);
        DB::table('pkpa_rotation_runs')->where('id', $run->id)->update([
            'scheduled_start_date' => '2026-01-30',
            'scheduled_end_date' => '2026-01-30',
        ]);

        $this->artisan('pkpa:repair-rotation-dates', ['--program' => $publication->program->code])
            ->expectsOutputToContain('Ini hanya preview')
            ->assertSuccessful();
        $this->assertSame('2026-01-30', $run->fresh()->scheduled_start_date->toDateString());

        $this->artisan('pkpa:repair-rotation-dates', [
            '--program' => $publication->program->code,
            '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame($expectedStart, $assignment->fresh()->start_date->toDateString());
        $this->assertSame($expectedEnd, $assignment->fresh()->end_date->toDateString());
        $this->assertSame($expectedStart, $run->fresh()->scheduled_start_date->toDateString());
        $this->assertSame($expectedEnd, $run->fresh()->scheduled_end_date->toDateString());

        $this->travelTo('2026-10-02 12:00:00');
        $attendance = app(PkpaAttendanceService::class)->save($run->fresh(), [
            'attendance_date' => '2026-10-02',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '16:00',
        ], $this->student);
        $logbook = app(PkpaLogbookService::class)->save($run->fresh(), [
            'entry_date' => '2026-10-02',
            'title' => 'Kegiatan hari terakhir',
            'activity_summary' => 'Pelayanan kefarmasian pada hari terakhir PKPA Apotek.',
            'learning_outcomes' => 'Menyelesaikan pelayanan sesuai prosedur.',
            'reflection' => 'Mengevaluasi pelaksanaan PKPA Apotek.',
        ], $this->student);

        $this->assertSame('2026-10-02', $attendance->attendance_date->toDateString());
        $this->assertSame('2026-10-02', $logbook->entry_date->toDateString());
    }

    public function test_student_and_supervisor_portals_read_only_current_snapshot_with_acknowledgement(): void
    {
        $publication = $this->publishedFixture('PKPA-05-B');
        $assignment = $publication->assignments()->with('supervisors')->where('practice_domain_name_snapshot', 'Apotek')->firstOrFail();
        $this->internalSupervisor->forceFill(['name' => 'apt. Farhamzah, S.Si., M.T.I'])->save();
        $this->fieldSupervisor->forceFill(['name' => 'apt. Ayda, S.Farm'])->save();
        $assignment->supervisors()->where('supervisor_type', 'internal')->update(['name_snapshot' => 'Farhamzah']);
        $assignment->supervisors()->where('supervisor_type', 'field')->update(['name_snapshot' => 'Ayda']);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/pkpa-saya')
            ->assertOk()
            ->assertSee('Jadwal resmi PKPA')
            ->assertSee('Jadwal &amp; Wahana', false)
            ->assertSee('Presensi & Logbook')
            ->assertSee($assignment->practice_site_name_snapshot)
            ->assertSee('apt. Farhamzah, S.Si., M.T.I')
            ->assertSee('apt. Ayda, S.Farm');

        $this->actingAs($this->otherStudent)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/pkpa-saya/{$assignment->id}")
            ->assertForbidden();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/pkpa-saya/{$assignment->id}/acknowledge")
            ->assertRedirect();
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/pkpa-saya/{$assignment->id}/acknowledge")
            ->assertRedirect();
        $this->assertSame(1, PkpaScheduleAcknowledgement::where('pkpa_published_assignment_id', $assignment->id)
            ->where('core_user_id', $this->student->core_user_id)
            ->where('acknowledgement_type', 'acknowledged')
            ->count());

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/jadwal-pkpa')
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/mahasiswa-bimbingan')
            ->assertOk()
            ->assertSee('Daftar per wahana')
            ->assertSee('Apotek')
            ->assertSee('Presensi & Logbook')
            ->assertSee(route('internal-supervisor.pkpa-operations.index'), false)
            ->assertDontSee(route('student.pkpa-operations.index'), false)
            ->assertDontSee('Pemantauan Mahasiswa')
            ->assertDontSee('Review Logbook')
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee('Aktif di portal');
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get("/pembimbing-dalam/jadwal-pkpa/{$assignment->id}")
            ->assertOk()
            ->assertSee('Konfirmasi Baca Jadwal')
            ->assertSee('apt. Farhamzah, S.Si., M.T.I')
            ->assertSee('apt. Ayda, S.Farm');
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get("/pembimbing-dalam/mahasiswa-bimbingan/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee('Aktif di portal');

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/mahasiswa-pkpa')
            ->assertOk()
            ->assertSee('Daftar per wahana')
            ->assertSee('Mahasiswa Bimbingan')
            ->assertSee('Pemantauan Mahasiswa')
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee('Aktif di portal');
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get("/pembimbing-lapangan/jadwal-pkpa/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee('apt. Farhamzah, S.Si., M.T.I')
            ->assertSee('apt. Ayda, S.Farm');
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get("/pembimbing-lapangan/mahasiswa-pkpa/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee('Aktif di portal');

        $this->actingAs($this->otherSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get("/pembimbing-dalam/jadwal-pkpa/{$assignment->id}")
            ->assertForbidden();
    }

    public function test_report_center_uses_current_pkpa_publication_and_supports_filters_and_exports(): void
    {
        $publication = $this->publishedFixture('PKPA-05-REPORT');
        $assignment = $publication->assignments()->with('supervisors')->where('practice_domain_name_snapshot', 'Apotek')->firstOrFail();
        $internal = $assignment->supervisors->firstWhere('supervisor_type', 'internal');
        $pbfAssignment = $publication->assignments()->where('practice_domain_name_snapshot', 'Pedagang Besar Farmasi')->firstOrFail();
        $period = KpPeriod::create([
            'name' => $publication->program->code.' - '.$publication->program->name,
            'status' => 'dibuka',
        ]);
        $place = KpPlace::create([
            'name' => $assignment->practice_site_name_snapshot,
            'type' => 'apotek',
            'status' => 'aktif',
        ]);
        $quota = KpPlaceQuota::create([
            'kp_period_id' => $period->id,
            'kp_place_id' => $place->id,
            'quota' => 1,
            'is_open' => true,
        ]);

        $this->assertSame(1, $quota->filledCount());
        $this->assertSame(0, $quota->remainingQuota());
        $this->assertSame('Penuh', $quota->statusLabel());

        $pbfPlace = KpPlace::create([
            'name' => $pbfAssignment->practice_site_name_snapshot,
            'type' => 'distributor',
            'status' => 'aktif',
        ]);
        $pbfQuota = KpPlaceQuota::create([
            'kp_period_id' => $period->id,
            'kp_place_id' => $pbfPlace->id,
            'quota' => 1,
            'is_open' => true,
        ]);

        $this->assertSame(1, $pbfQuota->filledCount());
        $this->assertSame(0, $pbfQuota->remainingQuota());
        $this->assertSame('Penuh', $pbfQuota->statusLabel());

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/recaps/placements?program='.$publication->pkpa_program_id.'&domain='.$assignment->practice_domain_id)
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot)
            ->assertSee($assignment->practice_site_name_snapshot)
            ->assertSee('Cetak A4');

        $filteredRows = app(PkpaReportService::class)->rows('placements', Request::create('/management/recaps/placements', 'GET', [
            'program' => $publication->pkpa_program_id,
            'internal_supervisor' => $internal->core_user_id,
        ]));
        $this->assertCount(1, $filteredRows);
        $this->assertSame($assignment->student_name_snapshot, $filteredRows->first()['Nama Mahasiswa']);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/recaps/sites/preview?program='.$publication->pkpa_program_id)
            ->assertOk()
            ->assertSee('A4 landscape')
            ->assertSee($assignment->practice_site_name_snapshot);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/recaps/supervisors/download/pdf?program='.$publication->pkpa_program_id)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/recaps/students/download/excel?program='.$publication->pkpa_program_id)
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $publication->update(['is_current' => false, 'current_key' => null]);
        $fallbackRows = app(PkpaReportService::class)->rows('placements', Request::create('/management/recaps/placements', 'GET', [
            'program' => $publication->pkpa_program_id,
        ]));
        $this->assertCount(5, $fallbackRows);
    }

    public function test_student_detail_and_acknowledge_allow_numeric_like_core_user_id(): void
    {
        $this->student->forceFill(['core_user_id' => '373'])->save();
        $publication = $this->publishedFixture('PKPA-05-NUM');
        $assignment = $publication->assignments()->where('student_core_user_id', '373')->firstOrFail();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/pkpa-saya/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->practice_site_name_snapshot);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/pkpa-saya/{$assignment->id}/acknowledge")
            ->assertRedirect();

        $this->assertSame(1, PkpaScheduleAcknowledgement::where('pkpa_published_assignment_id', $assignment->id)
            ->where('core_user_id', '373')
            ->where('acknowledgement_type', 'acknowledged')
            ->count());
    }

    public function test_student_portal_pages_use_pkpa_publication_and_rotation_data(): void
    {
        $publication = $this->publishedFixture('PKPA-05-STUDENT-PAGES');
        $assignment = $publication->assignments()->where('practice_domain_name_snapshot', 'Apotek')->firstOrFail();
        $run = PkpaRotationRun::where('current_published_assignment_id', $assignment->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(['internal_supervisor', 'field_supervisor'], $run->rotationAssessment->assessors->pluck('assessor_type')->all());
        $run->update(['status' => 'operational_active', 'operational_status' => 'active']);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/penempatan-pkpa')
            ->assertOk()
            ->assertSee('Penempatan aktif / terdekat')
            ->assertSee($assignment->practice_site_name_snapshot);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/rotasi-pkpa/{$run->id}")
            ->assertOk()
            ->assertSee($assignment->practice_site_name_snapshot)
            ->assertSee('Presensi & Logbook')->assertSee('Catatan harian');

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/jurnal-pkpa')
            ->assertOk()
            ->assertSee('Pilih Rotasi untuk Mengisi Logbook')
            ->assertSee($assignment->practice_site_name_snapshot);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/portofolio-pkpa')
            ->assertOk()
            ->assertSee(\App\Models\PkpaRotationPortfolio::usesUploadReview() ? 'Laporan portofolio per wahana' : 'Portofolio Digital Rotasi')
            ->assertDontSee('difokuskan ke wahana Apotek lebih dulu')
            ->assertSee('Syarat dan jadwal sidang')
            ->assertSee($assignment->practice_site_name_snapshot);
    }

    public function test_locking_plan_immediately_exposes_valid_assignments_to_portals(): void
    {
        $program = $this->createProgram('PKPA-05-LOCK');
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post('/management/pkpa-placement-planner/plans', ['pkpa_program_id' => $program->id, 'name' => 'Draft Lock Portal'])
            ->assertRedirect();

        $plan = PkpaPlacementPlan::where('pkpa_program_id', $program->id)->firstOrFail();
        $enrollment = $this->enroll($program, $this->student->core_user_id, '250105');
        $programSite = $this->createProgramSite($program, 'APT', 'APT-LOCK', 4);
        $availability = $programSite->availabilityPeriods()->firstOrFail();
        $internal = $this->internal($program, $programSite->practice_domain_id, $this->internalSupervisor->core_user_id);
        $field = $this->field($programSite->practice_site_id, $this->fieldSupervisor->core_user_id);
        $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field, 0))
            ->assertRedirect();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/validate")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publication-lock")
            ->assertRedirect();

        $publication = PkpaPlacementPublication::where('pkpa_program_id', $program->id)->firstOrFail();
        $assignment = $publication->assignments()->with('supervisors')->firstOrFail();

        $this->assertSame('published', $publication->status);
        $this->assertTrue($publication->is_current);
        $this->assertSame(1, $publication->assignments()->count());
        $this->assertSame('Mahasiswa Tahap 05', $assignment->student_name_snapshot);
        $this->assertTrue($assignment->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'internal' && $supervisor->core_user_id === $this->internalSupervisor->core_user_id));
        $this->assertTrue($assignment->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'field' && $supervisor->core_user_id === $this->fieldSupervisor->core_user_id));

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/mahasiswa/pkpa-saya')
            ->assertOk()
            ->assertSee($assignment->practice_site_name_snapshot);

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/jadwal-pkpa')
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot);
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get("/pembimbing-dalam/jadwal-pkpa/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot);

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/jadwal-pkpa')
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot);
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get("/pembimbing-lapangan/jadwal-pkpa/{$assignment->id}")
            ->assertOk()
            ->assertSee($assignment->student_name_snapshot);
    }

    public function test_change_request_creates_new_revision_and_withdrawal_removes_current_publication(): void
    {
        $publication = $this->publishedFixture('PKPA-05-C');
        $assignment = $publication->assignments()->where('practice_domain_name_snapshot', 'Apotek')->firstOrFail();

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-publications/{$publication->id}/change-requests", [
                'reason' => 'Penyesuaian jadwal tempat praktik',
                'request_type' => 'date_change',
                'assignment_id' => $assignment->id,
                'start_date' => '2026-03-10',
                'end_date' => '2026-03-10',
                'notes' => 'Tanggal revisi resmi',
            ])
            ->assertRedirect();

        $change = PkpaPlacementChangeRequest::firstOrFail();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-change-requests/{$change->id}/submit")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-change-requests/{$change->id}/approve")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-change-requests/{$change->id}/apply")
            ->assertRedirect();

        $this->assertSame('superseded', $publication->fresh()->status);
        $revision = PkpaPlacementPublication::where('id', '!=', $publication->id)->firstOrFail();
        $this->assertSame('published', $revision->status);
        $this->assertTrue($revision->is_current);
        $this->assertSame('2026-03-10', $revision->assignments()->where('pkpa_enrollment_requirement_id', $assignment->pkpa_enrollment_requirement_id)->firstOrFail()->start_date->toDateString());
        $this->assertSame('2026-02-02', $assignment->fresh()->start_date->toDateString(), 'Snapshot lama tidak boleh berubah.');

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-publications/{$revision->id}/withdraw", ['withdrawal_reason' => 'Jadwal diganti oleh keputusan program'])
            ->assertRedirect();

        $this->assertSame('withdrawn', $revision->fresh()->status);
        $this->assertFalse($revision->fresh()->is_current);
    }

    public function test_change_request_can_add_preceptor_after_schedule_is_published(): void
    {
        $publication = $this->publishedFixture('PKPA-05-PRESEPTOR');
        $assignment = $publication->assignments()->firstOrFail();
        $newField = $this->field($assignment->practice_site_id, 'CORE-FIELD-05-LATE');

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-publications/{$publication->id}/change-requests", [
                'reason' => 'Preseptor ditetapkan setelah mahasiswa mulai PKPA',
                'request_type' => 'supervisor_change',
                'assignment_id' => $assignment->id,
                'site_field_supervisor_id' => $newField->id,
            ])
            ->assertRedirect();

        $change = PkpaPlacementChangeRequest::firstOrFail();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-change-requests/{$change->id}/submit")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-change-requests/{$change->id}/approve")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-change-requests/{$change->id}/apply")
            ->assertRedirect();

        $revision = PkpaPlacementPublication::whereKeyNot($publication->id)->firstOrFail();
        $revisedAssignment = $revision->assignments()->where('pkpa_enrollment_requirement_id', $assignment->pkpa_enrollment_requirement_id)->with('supervisors')->firstOrFail();
        $this->assertTrue($revisedAssignment->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'field' && $supervisor->core_user_id === 'CORE-FIELD-05-LATE'));
    }

    public function test_internal_supervisor_can_be_replaced_in_bulk_without_erasing_history(): void
    {
        // Simulate a legacy placement with a manually configured scheme.
        config(['my_pkpa.assessment_enabled' => false]);
        $publication = $this->publishedFixture('PKPA-05-INTERNAL-REPLACEMENT');
        config(['my_pkpa.assessment_enabled' => true]);
        $assignments = $publication->assignments()
            ->with(['supervisors', 'practiceDomain'])
            ->whereIn('practice_domain_name_snapshot', ['Apotek', 'Pedagang Besar Farmasi'])
            ->get();
        $this->assertCount(2, $assignments);

        foreach ($assignments as $assignment) {
            $this->internal($publication->program, $assignment->practice_domain_id, $this->otherSupervisor->core_user_id);
        }
        app(PkpaRotationRunService::class)->createFromPublication($publication, $this->koordinator);
        $runs = PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $assignments->pluck('pkpa_enrollment_requirement_id'))->get();
        $this->assertCount(2, $runs);
        $fieldHistoryIds = $runs->mapWithKeys(fn ($run) => [
            $run->id => $run->supervisorHistories()->where('supervisor_type', 'field')->where('status', 'active')->value('id'),
        ]);
        $aptAssignment = $assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $aptRun = $runs->firstWhere('pkpa_enrollment_requirement_id', $aptAssignment->pkpa_enrollment_requirement_id);
        $programDomain = $publication->program->domains()->where('practice_domain_id', $aptAssignment->practice_domain_id)->firstOrFail();
        $scheme = PkpaAssessmentScheme::create([
            'pkpa_program_domain_id' => $programDomain->id,
            'code' => 'APT-TRANSFER-05',
            'name' => 'Skema Transfer Draf',
            'status' => 'active',
            'is_current' => true,
            'current_key' => 'PROGRAM-DOMAIN:'.$programDomain->id,
            'require_academic_readiness' => false,
        ]);
        $component = PkpaAssessmentComponent::create([
            'pkpa_assessment_scheme_id' => $scheme->id,
            'code' => 'PD-TRANSFER',
            'name' => 'Nilai Pembimbing Dalam',
            'component_type' => 'internal_supervisor_assessment',
            'assessor_type' => 'internal_supervisor',
            'weight_percentage' => 50,
            'maximum_raw_score' => 100,
            'status' => 'active',
        ]);
        $assessment = PkpaRotationAssessment::create([
            'pkpa_rotation_run_id' => $aptRun->id,
            'source_assessment_scheme_id' => $scheme->id,
            'scheme_code_snapshot' => $scheme->code,
            'scheme_name_snapshot' => $scheme->name,
            'scheme_version_snapshot' => 1,
            'status' => 'in_progress',
            'completion_status' => 'partially_complete',
        ]);
        $oldInternalHistory = $aptRun->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'active')->firstOrFail();
        $oldAssessor = PkpaRotationAssessmentAssessor::create([
            'pkpa_rotation_assessment_id' => $assessment->id,
            'pkpa_assessment_component_id' => $component->id,
            'assessor_type' => 'internal_supervisor',
            'core_user_id' => $oldInternalHistory->core_user_id,
            'name_snapshot' => $oldInternalHistory->name_snapshot,
            'source_rotation_supervisor_history_id' => $oldInternalHistory->id,
            'status' => 'in_progress',
            'assigned_at' => now(),
        ]);
        $draftScore = PkpaRotationComponentScore::create([
            'pkpa_rotation_assessment_id' => $assessment->id,
            'pkpa_assessment_component_id' => $component->id,
            'assessor_assignment_id' => $oldAssessor->id,
            'component_code_snapshot' => $component->code,
            'component_name_snapshot' => $component->name,
            'component_type_snapshot' => $component->component_type,
            'weight_percentage_snapshot' => 50,
            'calculation_method_snapshot' => 'direct_score',
            'raw_score' => 75,
            'normalized_score' => 75,
            'weighted_score' => 37.5,
            'status' => 'draft',
            'comments' => 'Draf dari pembimbing lama.',
        ]);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get("/management/pkpa-publications/{$publication->id}/internal-supervisor-replacement")
            ->assertOk()
            ->assertSee('Alihkan mahasiswa ke dosen pengganti')
            ->assertSee('Pembimbing saat ini')
            ->assertSee('Nilai draf dialihkan')
            ->assertSee('Pilih semua bimbingan');

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-publications/{$publication->id}/internal-supervisor-replacement", [
                'assignment_ids' => $assignments->pluck('id')->all(),
                'replacement_core_user_id' => $this->otherSupervisor->core_user_id,
                'effective_date' => '2026-02-02',
                'reason' => 'Pembimbing lama mengundurkan diri dan tanggung jawab dialihkan.',
                'confirmation' => '1',
            ])
            ->assertRedirect();

        $change = PkpaPlacementChangeRequest::where('request_type', 'internal_supervisor_replacement')->firstOrFail();
        $this->assertSame('draft', $change->status);
        $this->assertSame(2, $change->items()->count());

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get("/management/pkpa-change-requests/{$change->id}")
            ->assertOk()
            ->assertSee('Konfirmasi dan Terapkan')
            ->assertSee('Pembimbing lama')
            ->assertSee('Pembimbing baru');

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-change-requests/{$change->id}/confirm-internal-supervisor-replacement")
            ->assertRedirect();

        $this->assertSame('applied', $change->fresh()->status);
        $this->assertSame('superseded', $publication->fresh()->status);
        $revision = PkpaPlacementPublication::where('pkpa_program_id', $publication->pkpa_program_id)->where('is_current', true)->firstOrFail();
        $revised = $revision->assignments()->whereIn('pkpa_enrollment_requirement_id', $assignments->pluck('pkpa_enrollment_requirement_id'))->with('supervisors')->get();
        $this->assertCount(2, $revised);
        $this->assertTrue($revised->every(fn ($assignment) => $assignment->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'internal' && $supervisor->core_user_id === $this->otherSupervisor->core_user_id)));
        $this->assertTrue($assignments->every(fn ($assignment) => $assignment->fresh('supervisors')->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'internal' && $supervisor->core_user_id !== $this->otherSupervisor->core_user_id)), 'Snapshot publikasi lama harus tetap utuh.');
        $this->assertSame('replaced', $oldAssessor->fresh()->status);
        $replacementAssessor = $assessment->assessors()->where('assessor_type', 'internal_supervisor')->where('core_user_id', $this->otherSupervisor->core_user_id)->firstOrFail();
        $this->assertSame('in_progress', $replacementAssessor->status);
        $this->assertSame($replacementAssessor->id, $draftScore->fresh()->assessor_assignment_id);
        $this->assertTrue((bool) data_get($draftScore->fresh()->source_summary, 'requires_replacement_supervisor_review'));
        $this->assertSame($oldAssessor->core_user_id, data_get($draftScore->fresh()->source_summary, 'supervisor_transfer_history.0.from_core_user_id'));
        $this->actingAs($this->otherSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/penilaian-pkpa')
            ->assertOk()
            ->assertSee('Draf dialihkan dari pembimbing sebelumnya');
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/penilaian-pkpa')
            ->assertOk()
            ->assertDontSee('Draf dialihkan dari pembimbing sebelumnya');

        foreach ($runs as $run) {
            $run->refresh();
            $this->assertSame($this->otherSupervisor->core_user_id, $run->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'active')->value('core_user_id'));
            $this->assertTrue($run->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'ended')->exists());
            $this->assertSame($fieldHistoryIds[$run->id], $run->supervisorHistories()->where('supervisor_type', 'field')->where('status', 'active')->value('id'), 'Preseptor yang tidak berubah tidak boleh dibuat ulang.');
            $this->assertSame('current', $run->publication_sync_status);
        }
    }

    public function test_replacement_can_include_all_domains_of_the_same_student(): void
    {
        $publication = $this->continuityFixture('PKPA-05-CONTINUITY');
        $apt = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $change = app(PkpaPlacementChangeRequestService::class)->createInternalSupervisorReplacement(
            $publication, [$apt->id], $this->otherSupervisor->core_user_id, '2026-02-02',
            'Pembimbing lama mengundurkan diri untuk seluruh wahana.', $this->koordinator, true,
        );
        $this->assertSame(5, $change->items()->count());
        $this->assertTrue($change->impact_summary['all_student_domains']);
        $this->assertSame('published', $publication->fresh()->status, 'Membuat preview tidak boleh menerapkan revisi.');
    }

    public function test_carry_replacement_previews_applies_all_domains_and_is_idempotent(): void
    {
        $publication = $this->continuityFixture('PKPA-05-CARRY');
        $service = app(PkpaPlacementChangeRequestService::class);
        $apt = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $change = $service->createInternalSupervisorReplacement($publication, [$apt->id], $this->otherSupervisor->core_user_id, '2026-02-02', 'Pergantian awal hanya diterapkan pada Apotek.', $this->koordinator);
        $service->submit($change, $this->koordinator);
        $service->approve($change->refresh(), $this->koordinator);
        $service->apply($change->refresh(), $this->koordinator);
        $count = PkpaPlacementPublication::count();
        $options = ['--program' => 'PKPA-05-CARRY', '--old-core-id' => $this->internalSupervisor->core_user_id];
        $this->artisan('pkpa:audit-supervisor-continuity', ['--program' => 'PKPA-05-CARRY'])
            ->expectsOutputToContain('Berbeda dari wahana sumber')->assertFailed();
        $this->artisan('pkpa:carry-supervisor-replacement', $options)->assertSuccessful();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->artisan('pkpa:carry-supervisor-replacement', $options + ['--apply' => true])->assertSuccessful();
        $current = PkpaPlacementPublication::current()->where('pkpa_program_id', $publication->pkpa_program_id)->firstOrFail();
        foreach ($current->assignments()->with('supervisors')->get() as $assignment) {
            $this->assertSame($this->otherSupervisor->core_user_id, $assignment->supervisors->firstWhere('supervisor_type', 'internal')->core_user_id);
            $run = PkpaRotationRun::where('pkpa_enrollment_requirement_id', $assignment->pkpa_enrollment_requirement_id)->firstOrFail();
            $this->assertSame($this->otherSupervisor->core_user_id, $run->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'active')->value('core_user_id'));
        }
        $count = PkpaPlacementPublication::count();
        $this->artisan('pkpa:carry-supervisor-replacement', $options + ['--apply' => true])->assertSuccessful();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->artisan('pkpa:audit-supervisor-continuity', ['--program' => 'PKPA-05-CARRY'])->assertSuccessful();
    }

    public function test_republishing_plan_does_not_restore_ended_supervisor_in_recaps(): void
    {
        $publication = $this->continuityFixture('PKPA-05-ENDED-SNAPSHOT');
        $apt = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $source = $apt->sourceAssignment;
        $old = $source->supervisors()->where('supervisor_type', 'internal')->firstOrFail();
        $newEligibility = PkpaInternalSupervisorEligibility::where('pkpa_program_id', $publication->pkpa_program_id)
            ->where('practice_domain_id', $apt->practice_domain_id)->where('core_user_id', $this->otherSupervisor->core_user_id)->firstOrFail();
        $replacement = $old->replicate();
        $replacement->fill(['core_user_id' => $newEligibility->core_user_id, 'name_snapshot' => $newEligibility->name_snapshot, 'internal_supervisor_eligibility_id' => $newEligibility->id])->save();
        $old->update(['status' => 'ended']);
        $publication->update(['status' => 'superseded', 'is_current' => false, 'current_key' => null]);
        $current = app(PkpaPlacementPublicationService::class)->syncLockedPlanToPortal($publication->plan, $this->koordinator);
        $published = $current->assignments()->with('supervisors')->where('pkpa_enrollment_requirement_id', $apt->pkpa_enrollment_requirement_id)->firstOrFail();
        $this->assertCount(1, $published->supervisors->where('supervisor_type', 'internal'));
        $this->assertSame($this->otherSupervisor->core_user_id, $published->supervisors->firstWhere('supervisor_type', 'internal')->core_user_id);
        $rows = app(PkpaReportService::class)->rows('placements', Request::create('/', 'GET', ['program' => $publication->pkpa_program_id]));
        $this->assertSame(user_display_name($this->otherSupervisor, 'pembimbing_dalam'), $rows->firstWhere('Wahana', 'Apotek')['Pembimbing Dalam']);
        $this->assertSame('ended', $old->fresh()->status);
    }

    public function test_carry_replacement_blocks_missing_mapping_without_changes(): void
    {
        $publication = $this->continuityFixture('PKPA-05-CARRY-BLOCK');
        $count = PkpaPlacementPublication::count();
        $this->artisan('pkpa:carry-supervisor-replacement', [
            '--program' => 'PKPA-05-CARRY-BLOCK', '--old-core-id' => $this->internalSupervisor->core_user_id, '--apply' => true,
        ])->assertFailed();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->assertSame('published', $publication->fresh()->status);
    }

    public function test_all_domain_replacement_preserves_other_supervisors(): void
    {
        $publication = $this->continuityFixture('PKPA-05-CARRY-OTHER');
        $rs = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Rumah Sakit');
        $rs->supervisors()->where('supervisor_type', 'internal')->update(['core_user_id' => 'CORE-ANOTHER-LECTURER']);
        $publication->refresh()->load('assignments.supervisors');
        $apt = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $change = app(PkpaPlacementChangeRequestService::class)->createInternalSupervisorReplacement(
            $publication, [$apt->id], $this->otherSupervisor->core_user_id, '2026-02-02',
            'Pembimbing lama mengundurkan diri untuk seluruh wahana.', $this->koordinator, true,
        );
        $this->assertSame(4, $change->items()->count());
        $this->assertFalse($change->items()->where('old_published_assignment_id', $rs->id)->exists());
    }

    public function test_carry_replacement_blocks_ineligible_target_without_partial_revision(): void
    {
        $publication = $this->continuityFixture('PKPA-05-CARRY-INACTIVE');
        $service = app(PkpaPlacementChangeRequestService::class);
        $apt = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Apotek');
        $change = $service->createInternalSupervisorReplacement($publication, [$apt->id], $this->otherSupervisor->core_user_id, '2026-02-02', 'Pergantian awal hanya diterapkan pada Apotek.', $this->koordinator);
        $service->submit($change, $this->koordinator);
        $service->approve($change->refresh(), $this->koordinator);
        $service->apply($change->refresh(), $this->koordinator);
        $pbf = $publication->assignments->firstWhere('practice_domain_name_snapshot', 'Pedagang Besar Farmasi');
        PkpaInternalSupervisorEligibility::where('pkpa_program_id', $publication->pkpa_program_id)
            ->where('practice_domain_id', $pbf->practice_domain_id)->where('core_user_id', $this->otherSupervisor->core_user_id)
            ->update(['core_account_status_snapshot' => 'inactive']);
        $count = PkpaPlacementPublication::count();
        $this->artisan('pkpa:carry-supervisor-replacement', [
            '--program' => 'PKPA-05-CARRY-INACTIVE', '--old-core-id' => $this->internalSupervisor->core_user_id, '--apply' => true,
        ])->assertFailed();
        $this->assertSame($count, PkpaPlacementPublication::count());
    }

    private function continuityFixture(string $code): PkpaPlacementPublication
    {
        $publication = $this->publishedFixture($code);
        foreach ($publication->assignments as $assignment) {
            $eligibility = PkpaInternalSupervisorEligibility::where('pkpa_program_id', $publication->pkpa_program_id)->where('practice_domain_id', $assignment->practice_domain_id)->firstOrFail();
            $eligibility->update(['core_user_id' => $this->internalSupervisor->core_user_id]);
            $assignment->supervisors()->where('supervisor_type', 'internal')->update(['core_user_id' => $this->internalSupervisor->core_user_id]);
            $assignment->sourceAssignment->supervisors()->where('supervisor_type', 'internal')->update(['core_user_id' => $this->internalSupervisor->core_user_id]);
            $this->internal($publication->program, $assignment->practice_domain_id, $this->otherSupervisor->core_user_id);
        }
        app(PkpaRotationRunService::class)->createFromPublication($publication->fresh(), $this->koordinator);

        return $publication->fresh('assignments.supervisors');
    }

    public function test_student_supervisor_action_previews_and_applies_finished_rotation_handover(): void
    {
        $publication = $this->continuityFixture('PKPA-05-STUDENT-HANDOVER');
        $enrollmentId = $publication->assignments->first()->pkpa_enrollment_id;
        $runs = PkpaRotationRun::where('pkpa_program_id', $publication->pkpa_program_id)->get();
        $oldEnds = $runs->mapWithKeys(fn ($r) => [$r->id => $r->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'active')->first()->effective_end_date->toDateString()]);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/pkpa-enrollments')->assertOk()->assertSee('Ganti Pembimbing Dalam')->assertSee('Ganti Pembimbing');
        $this->get('/management/pkpa-enrollments/supervisor-replacement?'.http_build_query(['enrollment_ids' => [$enrollmentId]]))
            ->assertOk()->assertSee('Penggantian seluruh wahana')->assertSee('Tinjau Penggantian');
        $this->post('/management/pkpa-enrollments/supervisor-replacement', [
            'enrollment_ids' => [$enrollmentId], 'publication_id' => $publication->id,
            'replacement_core_user_id' => $this->otherSupervisor->core_user_id, 'effective_date' => '2026-03-01',
            'reason' => 'Pembimbing mahasiswa diganti untuk seluruh wahana program.', 'include_finished_reviews' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $change = PkpaPlacementChangeRequest::where('request_type', 'internal_supervisor_replacement')->latest('id')->firstOrFail();
        $this->assertSame(5, $change->items()->count());
        $this->assertSame([$enrollmentId], $change->impact_summary['student_enrollment_ids']);
        $this->assertSame('published', $publication->fresh()->status);
        $this->post("/management/pkpa-change-requests/{$change->id}/confirm-internal-supervisor-replacement")->assertSessionHasNoErrors()->assertRedirect();
        foreach ($runs as $run) {
            $current = $run->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'active')->firstOrFail();
            $this->assertSame($this->otherSupervisor->core_user_id, $current->core_user_id);
            $this->assertSame('2026-03-01', $current->effective_start_date->toDateString());
            $this->assertNull($current->effective_end_date);
            $this->assertSame($oldEnds[$run->id], $run->supervisorHistories()->where('supervisor_type', 'internal')->where('status', 'ended')->firstOrFail()->effective_end_date->toDateString());
            $this->assertSame($oldEnds[$run->id], $run->fresh()->scheduled_end_date->toDateString());
        }
        $currentPublication = PkpaPlacementPublication::current()->where('pkpa_program_id', $publication->pkpa_program_id)->firstOrFail();
        $nextPlan = app(PkpaPlacementPlanService::class)->clone($publication->plan, ['copy_assignments' => false], $this->koordinator);
        $source = $publication->assignments->first()->sourceAssignment;
        $requirement = PkpaEnrollmentRequirement::findOrFail($source->pkpa_enrollment_requirement_id);
        $programSite = PkpaProgramSite::findOrFail($source->pkpa_program_site_id);
        $availability = PkpaSiteAvailabilityPeriod::findOrFail($source->pkpa_site_availability_period_id);
        $oldEligible = PkpaInternalSupervisorEligibility::where('pkpa_program_id', $publication->pkpa_program_id)->where('practice_domain_id', $source->practice_domain_id)->where('core_user_id', $this->internalSupervisor->core_user_id)->firstOrFail();
        $field = PkpaSiteFieldSupervisor::where('practice_site_id', $source->practice_site_id)->firstOrFail();
        $payload = $this->assignmentPayload($requirement, $programSite, $availability, $oldEligible, $field, 0);
        $payload['start_date'] = $payload['end_date'] = '2026-03-02';
        $this->post("/management/pkpa-placement-plans/{$nextPlan->id}/assignments", $payload)->assertSessionHasErrors('internal_supervisor_eligibility_id');
        $payload['internal_supervisor_eligibility_id'] = PkpaInternalSupervisorEligibility::where('pkpa_program_id', $publication->pkpa_program_id)->where('practice_domain_id', $source->practice_domain_id)->where('core_user_id', $this->otherSupervisor->core_user_id)->value('id');
        $this->post("/management/pkpa-placement-plans/{$nextPlan->id}/assignments", $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/management/pkpa-enrollments/supervisor-replacement', [
            'enrollment_ids' => [$enrollmentId], 'publication_id' => $publication->id,
            'replacement_core_user_id' => $this->internalSupervisor->core_user_id, 'effective_date' => '2026-03-02',
            'reason' => 'Tidak boleh memakai publikasi yang sudah diganti.', 'include_finished_reviews' => '1',
        ])->assertSessionHasErrors('publication_id');
        $this->assertSame($currentPublication->id, PkpaPlacementPublication::current()->where('pkpa_program_id', $publication->pkpa_program_id)->value('id'));
    }

    public function test_student_supervisor_selection_is_protected_and_cannot_mix_programs(): void
    {
        $publication = $this->continuityFixture('PKPA-05-STUDENT-SCOPE');
        $studentId = $publication->assignments->first()->pkpa_enrollment_id;
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get('/management/pkpa-enrollments/supervisor-replacement?'.http_build_query(['enrollment_ids' => [$studentId]]))->assertForbidden();
        $otherProgram = $this->createProgram('PKPA-05-OTHER-SCOPE');
        $otherEnrollment = $this->enroll($otherProgram, $this->otherStudent->core_user_id, '250006');
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get('/management/pkpa-enrollments/supervisor-replacement?'.http_build_query(['enrollment_ids' => [$studentId, $otherEnrollment->id]]))
            ->assertSessionHasErrors('enrollment_ids');
    }

    public function test_dashboard_counts_only_latest_completed_validation_of_current_plans(): void
    {
        $publication = $this->publishedFixture('PKPA-05-DASHBOARD-ISSUES');
        $plan = $publication->plan;
        $old = $this->dashboardValidationRun($plan);
        for ($i = 0; $i < 5; $i++) {
            $this->dashboardValidationIssue($old, 'error');
        }
        $latest = $this->dashboardValidationRun($plan);
        $this->dashboardValidationIssue($latest, 'error');
        $this->dashboardValidationIssue($latest, 'warning');
        $this->dashboardValidationIssue($latest, 'error', true);
        $archived = $plan->replicate();
        $archived->fill(['code' => $plan->code.'-OLD', 'version_number' => 99, 'is_current' => false, 'current_key' => null, 'status' => 'archived'])->save();
        $this->dashboardValidationIssue($this->dashboardValidationRun($archived), 'error');
        $plan->update(['validation_status' => 'error']);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPlacementPlannerStats', fn ($stats) => $stats['error'] === 1 && $stats['warning'] === 1)
            ->assertSee('Temuan wajib diperbaiki')->assertSee('Total slot kapasitas terdaftar')->assertSee('Peserta tanpa kelompok (opsional)');
        $this->assertSame(8, PkpaPlacementValidationIssue::whereIn('placement_validation_run_id', [$old->id, $latest->id])->count(), 'Riwayat tidak boleh dihapus untuk menurunkan angka.');
    }

    public function test_dashboard_flags_stale_validation_without_counting_old_findings(): void
    {
        $publication = $this->publishedFixture('PKPA-05-DASHBOARD-STALE');
        $plan = $publication->plan;
        $this->dashboardValidationIssue($this->dashboardValidationRun($plan), 'error');
        $plan->update(['validation_status' => 'stale']);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPlacementPlannerStats', fn ($stats) => $stats['error'] === 0 && $stats['rancangan_perlu_validasi'] === 1)
            ->assertSee('Rancangan perlu diperiksa ulang');
    }

    public function test_dashboard_new_clean_validation_clears_historical_error_count(): void
    {
        $publication = $this->publishedFixture('PKPA-05-DASHBOARD-CLEAN');
        $plan = $publication->plan;
        $this->dashboardValidationIssue($this->dashboardValidationRun($plan), 'error');
        $this->dashboardValidationRun($plan)->update(['status' => 'completed']);
        $plan->update(['validation_status' => 'valid']);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPlacementPlannerStats', fn ($stats) => $stats['error'] === 0 && $stats['rancangan_perlu_validasi'] === 0);
    }

    public function test_dashboard_shows_running_validation_instead_of_old_findings(): void
    {
        $publication = $this->publishedFixture('PKPA-05-DASHBOARD-RUNNING');
        $plan = $publication->plan;
        $this->dashboardValidationIssue($this->dashboardValidationRun($plan), 'error');
        $this->dashboardValidationRun($plan)->update(['status' => 'running', 'completed_at' => null]);
        $plan->update(['validation_status' => 'validating']);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPlacementPlannerStats', fn ($stats) => $stats['error'] === 0 && $stats['rancangan_sedang_divalidasi'] === 1)
            ->assertSee('Rancangan sedang diperiksa');
    }

    public function test_dashboard_separates_current_notification_backlog_and_failures(): void
    {
        $publication = $this->publishedFixture('PKPA-05-DASHBOARD-NOTIFY');
        PkpaNotificationDelivery::query()->update(['status' => 'sent']);
        config()->set('my_pkpa.database_notifications_enabled', true);
        config()->set('my_pkpa.email_notifications_enabled', false);
        $old = $publication->replicate();
        $old->fill(['code' => $publication->code.'-OLD', 'publication_number' => 99, 'status' => 'superseded', 'is_current' => false, 'current_key' => null])->save();
        $service = app(PkpaPlacementNotificationService::class);
        foreach ([[$publication, 'database', 'pending'], [$publication, 'database', 'failed'], [$publication, 'mail', 'pending'], [$old, 'database', 'pending'], [$old, 'database', 'failed']] as $index => [$entity, $channel, $status]) {
            $service->createDelivery('dashboard_test', $entity, ['core_user_id' => 'DASHBOARD-RECIPIENT-'.$index], $channel)->update(['status' => $status]);
        }
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPublicationStats', fn ($stats) => $stats['notifikasi_pending'] === 1 && $stats['notifikasi_gagal'] === 1)
            ->assertSee('Notifikasi publikasi menunggu dikirim')->assertSee('Notifikasi publikasi gagal dikirim');
    }

    public function test_dashboard_does_not_request_core_sync_for_inactive_or_manual_preceptors(): void
    {
        $this->publishedFixture('PKPA-05-DASHBOARD-SYNC');
        PkpaInternalSupervisorEligibility::query()->update(['status' => 'inactive']);
        PkpaSiteFieldSupervisor::query()->update(['status' => 'inactive']);
        $manual = PkpaSiteFieldSupervisor::firstOrFail();
        $manual->update(['status' => 'active', 'core_user_id' => null, 'last_core_synced_at' => null]);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])->get('/koordinator/dashboard')
            ->assertOk()->assertViewHas('pkpaPlacementReadinessStats', fn ($stats) => $stats['pembimbing_perlu_sync'] === 0);
    }

    private function dashboardValidationRun(PkpaPlacementPlan $plan): PkpaPlacementValidationRun
    {
        return PkpaPlacementValidationRun::create([
            'pkpa_placement_plan_id' => $plan->id, 'scope_type' => 'full_plan', 'status' => 'completed_with_errors',
            'started_at' => now(), 'completed_at' => now(),
        ]);
    }

    private function dashboardValidationIssue(PkpaPlacementValidationRun $run, string $severity, bool $resolved = false): void
    {
        PkpaPlacementValidationIssue::create([
            'placement_validation_run_id' => $run->id, 'issue_code' => 'DASHBOARD_TEST', 'severity' => $severity,
            'category' => 'completeness', 'message' => 'Temuan fixture dashboard.', 'is_resolved' => $resolved,
        ]);
    }

    public function test_puskesmas_plotting_preserves_publication_and_uses_existing_student_identity_and_latest_supervisor(): void
    {
        [$publication, $source, $data] = $this->puskesmasPlottingFixture();
        $original = $publication->assignments()->with('supervisors')->get()->toArray();
        $sourceCount = $source->assignments()->count();
        $users = User::count();
        $plans = PkpaPlacementPlan::count();
        $runtime = PkpaRotationRun::count();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $publication->program->code])->assertSuccessful();
        $this->assertSame($plans, PkpaPlacementPlan::count());
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $publication->program->code, '--apply' => true])->assertSuccessful();
        $plan = PkpaPlacementPlan::where('is_current', true)->firstOrFail();
        $this->assertNotSame($source->id, $plan->id);
        $rows = $plan->assignments()->where('planning_source', 'puskesmas_roster_2026')->with(['supervisors', 'enrollment'])->get();
        $this->assertCount(36, $rows);
        foreach ($rows as $row) {
            $this->assertSame('2026-11-10', $row->start_date->toDateString());
            $this->assertSame('2026-12-17', $row->end_date->toDateString());
            $this->assertSame(28, (int) $row->calculated_effective_days);
            $this->assertStringStartsWith('APP-NIM-', $row->enrollment->student_number);
            $expected = in_array($row->enrollment->student_name_snapshot, ['Laila Nurul Fadhilah', 'Ahmad Fauzi']) ? 'CORE-DEWI-PKM' : $this->internalSupervisor->core_user_id;
            $this->assertSame($expected, $row->supervisors->firstWhere('supervisor_type', 'internal')->core_user_id);
            $this->assertNull($row->supervisors->firstWhere('supervisor_type', 'field')->core_user_id);
        }
        $this->assertSame($original, $publication->assignments()->with('supervisors')->get()->toArray());
        $this->assertSame($sourceCount, $source->assignments()->count());
        $this->assertSame($users, User::count());
        $this->assertSame($runtime, PkpaRotationRun::count());
        $this->assertTrue($publication->fresh()->is_current);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $publication->program->code, '--apply' => true])->assertSuccessful();
        $this->assertSame($plans + 1, PkpaPlacementPlan::count());
    }

    public function test_puskesmas_plotting_blocks_ambiguous_students_without_writes(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $this->enroll($publication->program, 'DUPLICATE-PKM', 'OTHER-NIM')->update(['student_name_snapshot' => 'Yadi']);
        $before = PkpaPlacementPlan::count();
        $fields = PkpaSiteFieldSupervisor::count();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $publication->program->code, '--apply' => true])->assertFailed();
        $this->assertSame($before, PkpaPlacementPlan::count());
        $this->assertSame($fields, PkpaSiteFieldSupervisor::count());
    }

    public function test_puskesmas_plotting_rolls_back_everything_when_assignment_validation_fails(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $program = $publication->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $early = PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Cilamaya'))->firstOrFail()->availabilityPeriods()->firstOrFail();
        $early->update(['start_date' => '2026-11-10', 'end_date' => '2026-11-27']);
        $last = PkpaPracticeSite::where('name', 'Puskesmas Klari')->firstOrFail();
        PkpaSiteFieldSupervisor::create(['practice_site_id' => $last->id, 'name_snapshot' => 'apt. Tintin Murwantini, S.Farm.', 'status' => 'active', 'effective_end_date' => '2026-10-31']);
        $counts = [PkpaPlacementPlan::count(), PkpaSiteFieldSupervisor::count(), PkpaSiteAvailabilityPeriod::count()];
        $source = $publication->plan;
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertFailed();
        $this->assertSame($counts, [PkpaPlacementPlan::count(), PkpaSiteFieldSupervisor::count(), PkpaSiteAvailabilityPeriod::count()]);
        $this->assertTrue($source->fresh()->is_current);
        $this->assertNull(PkpaPracticeSite::where('name', 'Puskesmas Cilamaya')->firstOrFail()->contact_person_phone);
        $this->assertSame('2026-11-27', $early->fresh()->end_date->toDateString());
    }

    public function test_puskesmas_plotting_blocks_insufficient_capacity_before_changes(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $site = PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Cilamaya'))->firstOrFail();
        $site->availabilityPeriods()->update(['maximum_students' => 1]);
        $count = PkpaPlacementPlan::count();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $publication->program->code, '--apply' => true])->assertFailed();
        $this->assertSame($count, PkpaPlacementPlan::count());
    }

    public function test_puskesmas_plotting_repairs_only_migrated_legacy_links_and_keeps_existing_names(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $program = $publication->program;
        $pem = $program->domains()->whereHas('practiceDomain', fn ($q) => $q->where('code', 'PEM'))->firstOrFail();
        $legacyDomain = PkpaPracticeDomain::withTrashed()->firstOrCreate(['code' => 'PKM'], ['name' => 'Puskesmas', 'is_active' => false]);
        $legacy = $pem->replicate();
        $legacy->fill(['practice_domain_id' => $legacyDomain->id, 'is_active' => false])->save();
        $legacyDomain->delete();
        $sites = PkpaProgramSite::where('pkpa_program_id', $program->id)->whereHas('practiceSite', fn ($q) => $q->where('name', 'like', 'Puskesmas %'));
        $sites->update(['pkpa_program_domain_id' => $legacy->id]);
        foreach (['Farah Sulistiyangtyas' => 'Farah Sulistyaningtyas', 'Novi Elissa Nurhasanah' => 'Novi Elisa Nurhasanah'] as $source => $actual) {
            PkpaEnrollment::where('student_name_snapshot', $source)->update(['student_name_snapshot' => $actual]);
        }
        $before = PkpaEnrollment::orderBy('id')->get(['id', 'student_name_snapshot', 'student_number'])->toArray();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code])->assertSuccessful();
        $this->assertSame(29, (clone $sites)->where('pkpa_program_domain_id', $legacy->id)->count());
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
        $this->assertSame(29, (clone $sites)->where('pkpa_program_domain_id', $pem->id)->count());
        $this->assertFalse($legacy->fresh()->is_active);
        $this->assertNotNull($legacyDomain->fresh()->deleted_at);
        $this->assertSame($before, PkpaEnrollment::orderBy('id')->get(['id', 'student_name_snapshot', 'student_number'])->toArray());
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
    }

    public function test_puskesmas_plotting_does_not_reactivate_inactive_government_domain(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $program = $publication->program;
        $program->domains()->whereHas('practiceDomain', fn ($q) => $q->where('code', 'PEM'))->update(['is_active' => false]);
        $plans = PkpaPlacementPlan::count();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertFailed();
        $this->assertSame($plans, PkpaPlacementPlan::count());
    }

    public function test_puskesmas_plotting_extends_verified_split_windows_without_new_periods_or_changing_capacity(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $program = $publication->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $early = PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Cilamaya'))->firstOrFail()->availabilityPeriods()->firstOrFail();
        $late = PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Klari'))->firstOrFail()->availabilityPeriods()->firstOrFail();
        $early->update(['start_date' => '2026-11-10', 'end_date' => '2026-11-27']);
        $late->update(['start_date' => '2026-11-30', 'end_date' => '2026-12-17']);
        $before = $early->only(['minimum_students', 'maximum_students', 'reserved_slots', 'operational_days', 'daily_start_time', 'daily_end_time']);
        $published = $publication->assignments()->with('supervisors')->get()->toArray();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code])->assertSuccessful();
        $this->assertSame('2026-11-27', $early->fresh()->end_date->toDateString());
        $this->assertSame('2026-11-30', $late->fresh()->start_date->toDateString());
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
        $this->assertSame(['2026-11-10', '2026-12-17'], [$early->fresh()->start_date->toDateString(), $early->fresh()->end_date->toDateString()]);
        $this->assertSame(['2026-11-10', '2026-12-17'], [$late->fresh()->start_date->toDateString(), $late->fresh()->end_date->toDateString()]);
        $this->assertSame($before, $early->fresh()->only(array_keys($before)));
        $this->assertSame(1, $early->programSite->availabilityPeriods()->count());
        $this->assertSame(1, $late->programSite->availabilityPeriods()->count());
        $this->assertSame($published, $publication->assignments()->with('supervisors')->get()->toArray());
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
    }

    public function test_puskesmas_plotting_does_not_choose_between_overlapping_availability_periods(): void
    {
        [$publication] = $this->puskesmasPlottingFixture();
        $program = $publication->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $period = PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Cilamaya'))->firstOrFail()->availabilityPeriods()->firstOrFail();
        $period->update(['start_date' => '2026-11-10', 'end_date' => '2026-11-27']);
        $copy = $period->replicate();
        $copy->fill(['start_date' => '2026-11-20', 'end_date' => '2026-12-17'])->save();
        $plans = PkpaPlacementPlan::count();
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertFailed();
        $this->assertSame($plans, PkpaPlacementPlan::count());
        $this->assertSame('2026-11-27', $period->fresh()->end_date->toDateString());
    }

    public function test_puskesmas_scoped_publication_preserves_other_snapshots_and_runtime_and_is_idempotent(): void
    {
        $source = $this->puskesmasPublicationFixture();
        $program = $source->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
        app(PkpaRotationRunService::class)->createFromPublication($source, $this->koordinator);
        $others = $source->assignments()->whereHas('practiceDomain', fn ($q) => $q->whereIn('code', ['APT', 'PBF']))->with('supervisors')->get();
        $runtime = PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $others->pluck('pkpa_enrollment_requirement_id'))->orderBy('id')->get()->toArray();
        $normalize = fn ($items) => $items->map(fn ($a) => [
            'assignment' => collect($a->attributesToArray())->only(array_values(array_diff($a->getFillable(), ['pkpa_placement_publication_id'])))->all(),
            'supervisors' => $a->supervisors->map(fn ($s) => $s->only(array_values(array_diff($s->getFillable(), ['pkpa_published_assignment_id']))))->all(),
        ])->keyBy('assignment.pkpa_enrollment_requirement_id')->sortKeys()->all();
        $before = $normalize($others);
        $publications = PkpaPlacementPublication::count();
        $validationRuns = PkpaPlacementValidationRun::count();
        $exit = Artisan::call('pkpa:publish-puskesmas-2026');
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame($publications, PkpaPlacementPublication::count());
        $this->assertSame($validationRuns, PkpaPlacementValidationRun::count());
        $this->assertTrue($source->fresh()->is_current);
        $this->artisan('pkpa:publish-puskesmas-2026', ['--apply' => true])->assertSuccessful();
        $current = PkpaPlacementPublication::where('is_current', true)->firstOrFail();
        $this->assertNotSame($source->id, $current->id);
        $this->assertSame(36, $current->assignments()->whereHas('sourceAssignment', fn ($q) => $q->where('planning_source', 'puskesmas_roster_2026'))->count());
        $this->assertSame($before, $normalize($current->assignments()->whereIn('pkpa_enrollment_requirement_id', $others->pluck('pkpa_enrollment_requirement_id'))->with('supervisors')->get()));
        $this->assertSame($runtime, PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $others->pluck('pkpa_enrollment_requirement_id'))->orderBy('id')->get()->toArray());
        $plan = PkpaPlacementPlan::where('is_current', true)->firstOrFail();
        $this->assertGreaterThan(0, PkpaPlacementValidationIssue::whereHas('run', fn ($q) => $q->where('pkpa_placement_plan_id', $plan->id))->where('issue_code', 'ASSIGNMENT_MISSING')->count());
        app(PkpaPlacementNotificationService::class)->createPublicationNotifications($current, 'test_puskesmas_manual_preceptor');
        $this->assertSame(0, PkpaNotificationDelivery::whereNull('recipient_core_user_id')->count());
        $this->artisan('pkpa:publish-puskesmas-2026', ['--apply' => true])->assertSuccessful();
        $this->assertSame($publications + 1, PkpaPlacementPublication::count());
    }

    public function test_puskesmas_can_extend_an_existing_publication_without_recreating_runtime(): void
    {
        $source = $this->puskesmasPublicationFixture();
        $source->program->update(['code' => 'PKPA-2026-G1']);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--apply' => true])->assertSuccessful();
        $exit = Artisan::call('pkpa:publish-puskesmas-2026', ['--apply' => true]);
        $this->assertSame(0, $exit, Artisan::output());
        $previous = PkpaPlacementPublication::where('is_current', true)->firstOrFail();
        $published = $previous->assignments()->whereHas('sourceAssignment', fn ($q) => $q->where('planning_source', 'puskesmas_roster_2026'))->get();
        $runs = PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $published->pluck('pkpa_enrollment_requirement_id'));
        $this->assertSame(36, (clone $runs)->whereHas('rotationAssessment')->count());
        $ids = (clone $runs)->orderBy('id')->pluck('id')->all();
        $previous->assignments()->whereKey($published->modelKeys())->update(['end_date' => '2026-12-07']);
        (clone $runs)->update(['status' => 'scheduled', 'scheduled_end_date' => '2026-12-07']);
        \App\Models\PkpaRotationSupervisorHistory::whereIn('pkpa_rotation_run_id', $ids)->update(['effective_end_date' => '2026-12-07']);
        PkpaPlacementPlan::where('is_current', true)->update(['description' => 'PUSKESMAS-2026-11-10-2026-12-07:fixture']);
        \App\Models\PkpaSiteAvailabilityPeriod::whereIn('id', $published->pluck('availability_period_id'))->update(['start_date' => '2026-11-10', 'end_date' => '2026-12-07']);

        $exit = Artisan::call('pkpa:plot-puskesmas-2026', ['--apply' => true]);
        $this->assertSame(0, $exit, Artisan::output());
        $exit = Artisan::call('pkpa:publish-puskesmas-2026', ['--apply' => true]);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame($ids, (clone $runs)->orderBy('id')->pluck('id')->all());
        $this->assertSame(36, (clone $runs)->whereDate('scheduled_end_date', '2026-12-17')->count());
        $this->assertSame(36, $previous->assignments()->whereDate('end_date', '2026-12-07')->count());
        $this->assertSame(72, \App\Models\PkpaRotationSupervisorHistory::whereIn('pkpa_rotation_run_id', $ids)->where('status', 'active')->whereDate('effective_end_date', '2026-12-17')->count());
    }

    public function test_puskesmas_scoped_publication_does_not_ignore_capacity_errors(): void
    {
        $source = $this->puskesmasPublicationFixture();
        $program = $source->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
        PkpaProgramSite::whereHas('practiceSite', fn ($q) => $q->where('name', 'Puskesmas Cilamaya'))->firstOrFail()->availabilityPeriods()->update(['maximum_students' => 0]);
        $count = PkpaPlacementPublication::count();
        $validations = PkpaPlacementValidationRun::count();
        $this->artisan('pkpa:publish-puskesmas-2026', ['--apply' => true])->assertFailed();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->assertSame($validations, PkpaPlacementValidationRun::count());
        $this->assertTrue($source->fresh()->is_current);
    }

    public function test_puskesmas_scoped_publication_rolls_back_when_existing_runtime_needs_review(): void
    {
        $source = $this->puskesmasPublicationFixture();
        $program = $source->program;
        $program->update(['code' => 'PKPA-2026-G1']);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--program' => $program->code, '--apply' => true])->assertSuccessful();
        app(PkpaRotationRunService::class)->createFromPublication($source, $this->koordinator);
        $run = PkpaRotationRun::where('practice_domain_id', PkpaPracticeDomain::where('code', 'APT')->value('id'))->firstOrFail();
        $run->update(['status' => 'active', 'scheduled_start_date' => '2026-02-01']);
        $count = PkpaPlacementPublication::count();
        $this->artisan('pkpa:publish-puskesmas-2026', ['--apply' => true])->assertFailed();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->assertTrue($source->fresh()->is_current);
        $this->assertSame('current', $run->fresh()->publication_sync_status);
    }

    public function test_puskesmas_scoped_publication_does_not_ignore_missing_apotek_assignments(): void
    {
        $source = $this->puskesmasPublicationFixture();
        $source->program->update(['code' => 'PKPA-2026-G1']);
        $this->artisan('pkpa:plot-puskesmas-2026', ['--apply' => true])->assertSuccessful();
        PkpaPlacementPlan::where('is_current', true)->firstOrFail()->assignments()->whereHas('practiceDomain', fn ($q) => $q->where('code', 'APT'))->firstOrFail()->delete();
        $count = PkpaPlacementPublication::count();
        $this->artisan('pkpa:publish-puskesmas-2026', ['--apply' => true])->assertFailed();
        $this->assertSame($count, PkpaPlacementPublication::count());
        $this->assertTrue($source->fresh()->is_current);
    }

    private function puskesmasPublicationFixture(): PkpaPlacementPublication
    {
        [$publication] = $this->puskesmasPlottingFixture();
        PkpaSiteFieldSupervisor::query()->update(['maximum_active_students' => 36]);
        foreach ($publication->assignments()->whereHas('practiceDomain', fn ($q) => $q->whereIn('code', ['APT', 'PBF']))->get() as $published) {
            $template = $published->sourceAssignment;
            $template->availabilityPeriod->update(['maximum_students' => 36]);
            if ($template->pkpa_enrollment_id === $published->pkpa_enrollment_id) {
                continue;
            }
            $copy = $template->replicate();
            $copy->fill(['pkpa_enrollment_id' => $published->pkpa_enrollment_id, 'pkpa_enrollment_requirement_id' => $published->pkpa_enrollment_requirement_id])->save();
            foreach ($template->supervisors as $supervisor) {
                $new = $supervisor->replicate();
                $new->pkpa_rotation_assignment_id = $copy->id;
                $new->save();
            }
        }

        return $publication;
    }

    private function puskesmasPlottingFixture(): array
    {
        // The template is expanded to 36 students and reassigned before generating runs.
        config(['my_pkpa.assessment_enabled' => false]);
        $publication = $this->publishedFixture('PKPA-PKM-PLOT');
        config(['my_pkpa.assessment_enabled' => true]);
        $program = $publication->program;
        $program->update(['end_date' => '2026-12-31', 'status' => 'active']);
        $data = json_decode(file_get_contents(database_path('data/pkpa_puskesmas_2026.json')), true);
        $first = $publication->assignments->first()->enrollment;
        $pem = PkpaPracticeDomain::where('code', 'PEM')->firstOrFail();
        $internal = $this->internal($program, $pem->id, $this->internalSupervisor->core_user_id);
        $dewi = $this->internal($program, $pem->id, 'CORE-DEWI-PKM');
        PkpaInternalSupervisorEligibility::query()->update(['maximum_active_students' => null, 'maximum_students_per_program' => null]);
        $templates = $publication->assignments->filter(fn ($a) => in_array($a->practiceDomain->code, ['APT', 'PBF']))->values();
        foreach ($data['students'] as $index => $entry) {
            $student = $index === 0 ? $first : $this->enroll($program, 'CORE-PKM-'.$index, 'APP-NIM-'.$index);
            $student->update(['student_name_snapshot' => $entry['name'], 'student_number' => 'APP-NIM-'.$index]);
            foreach ($templates as $template) {
                $copy = $index === 0 ? $template : $template->replicate();
                $copy->fill(['pkpa_enrollment_id' => $student->id, 'pkpa_enrollment_requirement_id' => $student->requirements()->where('practice_domain_id', $template->practice_domain_id)->firstOrFail()->id, 'student_core_user_id' => $student->core_user_id, 'student_name_snapshot' => $student->student_name_snapshot, 'student_number_snapshot' => $student->student_number])->save();
                if ($index !== 0) {
                    foreach ($template->supervisors as $supervisor) {
                        $new = $supervisor->replicate();
                        $new->pkpa_published_assignment_id = $copy->id;
                        $new->save();
                    }
                }
                $copy->supervisors()->where('supervisor_type', 'internal')->update(['core_user_id' => $internal->core_user_id]);
            }
            if (in_array($entry['name'], ['Laila Nurul Fadhilah', 'Ahmad Fauzi'])) {
                PkpaPlacementChangeRequest::create(['pkpa_program_id' => $program->id, 'pkpa_placement_publication_id' => $publication->id, 'request_number' => 'PKM-REPLACE-'.$index, 'request_type' => 'internal_supervisor_replacement', 'status' => 'applied', 'reason' => 'Fixture pergantian terakhir', 'impact_summary' => ['student_enrollment_ids' => [$student->id], 'replacement_core_user_id' => $dewi->core_user_id, 'replacement_name' => 'Dewi Darwati Agustini']]);
            }
        }
        foreach ($data['sites'] as $index => $site) {
            $programSite = $this->createProgramSite($program, 'PEM', 'PKM-PLOT-'.$index, 2);
            $programSite->practiceSite->update(['name' => $site['name']]);
        }

        return [$publication->refresh(), $publication->plan, $data];
    }

    private function publishedFixture(string $code): PkpaPlacementPublication
    {
        [$program, $plan] = $this->readyLockedPlan($code);
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publish", [
                'title' => 'Jadwal Resmi '.$program->code,
                'confirmation' => $program->code,
            ])
            ->assertRedirect();

        return PkpaPlacementPublication::with('assignments.supervisors')->firstOrFail();
    }

    private function readyLockedPlan(string $code): array
    {
        $program = $this->createProgram($code);
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post('/management/pkpa-placement-planner/plans', ['pkpa_program_id' => $program->id, 'name' => 'Draft '.$code])
            ->assertRedirect();
        $plan = PkpaPlacementPlan::where('pkpa_program_id', $program->id)->firstOrFail();
        $enrollment = $this->enroll($program, $this->student->core_user_id, '250005');

        foreach (['APT', 'PBF', 'RS', 'IND', 'PEM'] as $index => $domainCode) {
            $programSite = $this->createProgramSite($program, $domainCode, $domainCode.'-'.$code, 4);
            $availability = $programSite->availabilityPeriods()->firstOrFail();
            $internalCore = $domainCode === 'APT' ? $this->internalSupervisor->core_user_id : 'CORE-INTERNAL-05-'.$domainCode;
            $fieldCore = $domainCode === 'APT' ? $this->fieldSupervisor->core_user_id : 'CORE-FIELD-05-'.$domainCode;
            $internal = $this->internal($program, $programSite->practice_domain_id, $internalCore);
            $field = $this->field($programSite->practice_site_id, $fieldCore);
            $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();

            $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
                ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field, $index))
                ->assertRedirect();
        }

        $this->assertSame(5, PkpaRotationAssignment::where('pkpa_placement_plan_id', $plan->id)->count());
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/validate")
            ->assertRedirect();
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publication-lock")
            ->assertRedirect();

        return [$program->refresh(), $plan->refresh()];
    }

    private function makeUser(string $email, array $roles, string $coreUserId): User
    {
        $user = User::factory()->create([
            'name' => str($email)->before('@')->headline(),
            'email' => $email,
            'password' => Hash::make('password'),
            'status' => 'active',
            'profile_completed' => true,
            'core_user_id' => $coreUserId,
        ]);
        $user->roles()->sync(Role::whereIn('name', $roles)->pluck('id'));

        return $user->load('roles');
    }

    private function createProgram(string $code): PkpaProgram
    {
        $program = app(PkpaProgramService::class)->create([
            'code' => $code,
            'name' => "Program {$code}",
            'academic_year' => '2026/2027',
            'cohort_name' => 'Angkatan 2026',
            'start_date' => '2026-02-01',
            'end_date' => '2026-08-31',
        ], $this->admin);
        $program->domains()->update(['duration_value' => 1, 'duration_unit' => 'days', 'minimum_effective_days' => 1]);

        return $program->refresh();
    }

    private function createProgramSite(PkpaProgram $program, string $domainCode, string $siteCode, int $capacity): PkpaProgramSite
    {
        $domain = PkpaPracticeDomain::where('code', $domainCode)->firstOrFail();
        $programDomain = $program->domains()->where('practice_domain_id', $domain->id)->firstOrFail();
        $option = $domain->isGovernment() ? $domain->options()->where('code', 'PUSKESMAS')->first() : null;
        $site = PkpaPracticeSite::create([
            'practice_domain_id' => $domain->id,
            'practice_domain_option_id' => $option?->id,
            'code' => $siteCode,
            'name' => 'Tempat '.$domain->name,
            'address' => 'Jl. PKPA '.$domain->name,
            'city' => 'Karawang',
            'province' => 'Jawa Barat',
            'cooperation_start_date' => '2026-01-01',
            'cooperation_end_date' => '2026-12-31',
            'status' => 'active',
            'is_active' => true,
        ]);
        $programSite = PkpaProgramSite::create([
            'pkpa_program_id' => $program->id,
            'practice_site_id' => $site->id,
            'pkpa_program_domain_id' => $programDomain->id,
            'practice_domain_id' => $domain->id,
            'practice_domain_option_id' => $option?->id,
            'status' => 'active',
            'is_active' => true,
        ]);
        PkpaSiteAvailabilityPeriod::create([
            'pkpa_program_site_id' => $programSite->id,
            'start_date' => '2026-02-01',
            'end_date' => '2026-04-30',
            'minimum_students' => 1,
            'maximum_students' => $capacity,
            'reserved_slots' => 0,
            'operational_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'daily_start_time' => '08:00',
            'daily_end_time' => '16:00',
            'status' => 'available',
        ]);

        return $programSite->fresh('availabilityPeriods');
    }

    private function internal(PkpaProgram $program, int $domainId, string $coreUserId): PkpaInternalSupervisorEligibility
    {
        return PkpaInternalSupervisorEligibility::create([
            'pkpa_program_id' => $program->id,
            'practice_domain_id' => $domainId,
            'core_user_id' => $coreUserId,
            'name_snapshot' => 'Dosen '.$coreUserId,
            'email_snapshot' => str($coreUserId)->lower().'@test.local',
            'core_account_status_snapshot' => 'active',
            'role_snapshot' => 'pembimbing_dalam',
            'maximum_active_students' => 10,
            'maximum_students_per_program' => 20,
            'effective_start_date' => '2026-01-01',
            'effective_end_date' => '2026-12-31',
            'status' => 'active',
        ]);
    }

    private function field(int $practiceSiteId, string $coreUserId): PkpaSiteFieldSupervisor
    {
        return PkpaSiteFieldSupervisor::create([
            'practice_site_id' => $practiceSiteId,
            'core_user_id' => $coreUserId,
            'name_snapshot' => 'Preseptor '.$coreUserId,
            'email_snapshot' => str($coreUserId)->lower().'@test.local',
            'core_account_status_snapshot' => 'active',
            'role_snapshot' => 'pembimbing_lapangan',
            'maximum_active_students' => 10,
            'effective_start_date' => '2026-01-01',
            'effective_end_date' => '2026-12-31',
            'status' => 'active',
        ]);
    }

    private function enroll(PkpaProgram $program, string $coreUserId, string $npm): PkpaEnrollment
    {
        $enrollment = PkpaEnrollment::create([
            'pkpa_program_id' => $program->id,
            'core_user_id' => $coreUserId,
            'student_number' => $npm,
            'student_name_snapshot' => 'Mahasiswa Tahap 05',
            'core_account_status_snapshot' => 'active',
            'status' => 'active',
            'created_by_core_user_id' => $this->admin->core_user_id,
            'updated_by_core_user_id' => $this->admin->core_user_id,
        ]);
        app(PkpaEnrollmentRequirementService::class)->ensureRequirements($enrollment, $this->admin);

        return $enrollment->fresh('requirements');
    }

    private function assignmentPayload($requirement, PkpaProgramSite $programSite, PkpaSiteAvailabilityPeriod $availability, PkpaInternalSupervisorEligibility $internal, PkpaSiteFieldSupervisor $field, int $index): array
    {
        $dates = ['2026-02-02', '2026-02-03', '2026-02-04', '2026-02-05', '2026-02-06', '2026-02-09'];

        return [
            'pkpa_enrollment_requirement_id' => $requirement->id,
            'pkpa_program_site_id' => $programSite->id,
            'pkpa_site_availability_period_id' => $availability->id,
            'start_date' => $dates[$index],
            'end_date' => $dates[$index],
            'internal_supervisor_eligibility_id' => $internal->id,
            'site_field_supervisor_id' => $field->id,
        ];
    }
}
