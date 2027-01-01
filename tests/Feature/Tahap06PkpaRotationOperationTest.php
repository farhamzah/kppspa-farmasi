<?php

namespace Tests\Feature;

use App\Models\KpAssignment;
use App\Models\PkpaEnrollment;
use App\Models\PkpaLogbookEntry;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgramSite;
use App\Models\PkpaPublishedAssignment;
use App\Models\PkpaPublishedAssignmentSupervisor;
use App\Models\PkpaRotationOperationRule;
use App\Models\PkpaRotationRun;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaAttendanceService;
use App\Services\PkpaEnrollmentRequirementService;
use App\Services\PkpaLogbookService;
use App\Services\PkpaProgramService;
use App\Services\PkpaRotationOperationRuleService;
use App\Services\PkpaRotationProgressService;
use App\Services\PkpaRotationPublicationSyncService;
use App\Services\PkpaRotationRunService;
use App\Support\PkpaDailyActivity;
use Database\Seeders\PkpaMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Tahap06PkpaRotationOperationTest extends TestCase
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
        config()->set('my_pkpa.preceptor_document_validation_enabled', true);

        config()->set('my_pkpa.rotation_operations_enabled', true);
        config()->set('my_pkpa.logbook_attachment_disk', 'local');
        $this->seed([RoleSeeder::class, PkpaMasterSeeder::class]);
        $this->admin = $this->makeUser('admin06@test.local', ['admin'], 'CORE-ADMIN-06');
        $this->koordinator = $this->makeUser('koor06@test.local', ['koordinator_kp'], 'CORE-KOOR-06');
        $this->student = $this->makeUser('student06@test.local', ['mahasiswa'], 'CORE-STUDENT-06');
        $this->otherStudent = $this->makeUser('other-student06@test.local', ['mahasiswa'], 'CORE-STUDENT-OTHER-06');
        $this->fieldSupervisor = $this->makeUser('field06@test.local', ['pembimbing_lapangan'], 'CORE-FIELD-06');
        $this->internalSupervisor = $this->makeUser('internal06@test.local', ['pembimbing_dalam'], 'CORE-INTERNAL-06');
        $this->otherSupervisor = $this->makeUser('other-supervisor06@test.local', ['pembimbing_dalam'], 'CORE-INTERNAL-OTHER-06');
    }

    public function test_schema_rules_runtime_and_activation_from_current_publication(): void
    {
        $fixture = $this->publishedFixture();
        $programDomain = $fixture['requirement']->programDomain;

        foreach ([
            'pkpa_rotation_operation_rules',
            'pkpa_rotation_runs',
            'pkpa_rotation_status_histories',
            'pkpa_rotation_supervisor_histories',
            'pkpa_attendance_records',
            'pkpa_attendance_correction_requests',
            'pkpa_logbook_entries',
            'pkpa_logbook_attachments',
            'pkpa_logbook_reviews',
            'pkpa_rotation_progress_snapshots',
            'pkpa_rotation_publication_sync_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} harus tersedia.");
        }

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/management/pkpa-publications/{$fixture['publication']->id}/rotation-runs")
            ->assertForbidden();

        app(PkpaRotationOperationRuleService::class)->save($programDomain, [
            'logbook_frequency' => 'flexible',
            'minimum_logbook_entries' => 1,
            'minimum_approved_attendance_days' => 1,
        ], $this->admin);
        $this->assertSame(1, PkpaRotationOperationRule::where('pkpa_program_domain_id', $programDomain->id)->where('is_active', true)->count());

        $stats = app(PkpaRotationRunService::class)->createFromPublication($fixture['publication'], $this->admin);
        $this->assertSame(['created' => 1, 'existing' => 0], $stats);
        $this->assertSame(['created' => 0, 'existing' => 1], app(PkpaRotationRunService::class)->createFromPublication($fixture['publication'], $this->admin));

        $run = PkpaRotationRun::with('supervisorHistories')->firstOrFail();
        $this->assertSame('ready', $run->status);
        $this->assertSame(2, $run->supervisorHistories()->where('status', 'active')->count());
        $this->assertSame(0, KpAssignment::count(), 'Tahap 06 tidak boleh menulis assignment legacy KP.');

        $this->expectException(ValidationException::class);
        app(PkpaRotationRunService::class)->activate($run, $this->admin);
    }

    public function test_attendance_logbook_private_attachment_progress_and_completion_contract(): void
    {
        Storage::fake('local');
        $run = $this->activatedRun();
        $attendanceService = app(PkpaAttendanceService::class);
        $logbookService = app(PkpaLogbookService::class);

        $attendance = $attendanceService->save($run, [
            'attendance_date' => '2026-07-17',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '16:00',
            'student_notes' => 'Praktik pelayanan farmasi.',
        ], $this->student);
        $attendanceService->submit($attendance, $this->student);

        $this->expectException(ValidationException::class);
        $attendanceService->review($attendance->fresh(), 'approved', null, $this->fieldSupervisor);
    }

    public function test_full_operational_flow_review_sync_and_private_attachment_authorization(): void
    {
        Storage::fake('local');
        $run = $this->activatedRun();
        $attendanceService = app(PkpaAttendanceService::class);
        $logbookService = app(PkpaLogbookService::class);

        $attendance = $attendanceService->save($run, [
            'attendance_date' => '2026-07-17',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '16:00',
        ], $this->student);
        $attendanceService->submit($attendance, $this->student);
        $attendanceService->review($attendance->fresh(), 'approved', null, $this->internalSupervisor);

        $logbook = $logbookService->save($run, [
            'entry_date' => '2026-07-17',
            'title' => 'Pelayanan resep',
            'activity_summary' => 'Mempelajari alur skrining resep dan pelayanan obat.',
            'learning_outcomes' => 'Memahami validasi resep dan komunikasi pasien.',
            'reflection' => 'Perlu lebih teliti saat membaca aturan pakai.',
            'practice_minutes' => 480,
        ], $this->student);
        $attachment = $logbookService->storeAttachment($logbook, UploadedFile::fake()->image('bukti.png'), $this->student);
        $logbookService->submit($logbook, $this->student);
        $logbookService->fieldReview($logbook->fresh(), 'approved', 'Baik.', $this->fieldSupervisor);
        $logbookService->internalReview($logbook->fresh(), 'approved', 'Layak sebagai logbook final.', $this->internalSupervisor);
        $this->assertSame('internal_approved', $logbook->fresh()->status);

        $this->expectException(ValidationException::class);
        $logbookService->downloadResponse($attachment, $this->otherSupervisor);
    }

    public function test_student_logbook_list_is_sorted_by_date_regardless_of_submission_status(): void
    {
        $run = $this->activatedRun();
        $service = app(PkpaLogbookService::class);

        $submittedNewest = $service->save($run, [
            'entry_date' => '2026-07-17',
            'title' => 'Logbook tanggal tujuh belas',
            'activity_summary' => 'Aktivitas tanggal tujuh belas.',
            'learning_outcomes' => 'Kompetensi tanggal tujuh belas.',
            'reflection' => 'Refleksi tanggal tujuh belas.',
        ], $this->student);
        $service->submit($submittedNewest, $this->student);

        $service->save($run, [
            'entry_date' => '2026-07-16',
            'title' => 'Draf tanggal enam belas',
            'activity_summary' => 'Aktivitas tanggal enam belas.',
            'learning_outcomes' => 'Kompetensi tanggal enam belas.',
            'reflection' => 'Refleksi tanggal enam belas.',
        ], $this->student);

        $submittedOldest = $service->save($run, [
            'entry_date' => '2026-07-15',
            'title' => 'Logbook tanggal lima belas',
            'activity_summary' => 'Aktivitas tanggal lima belas.',
            'learning_outcomes' => 'Kompetensi tanggal lima belas.',
            'reflection' => 'Refleksi tanggal lima belas.',
        ], $this->student);
        $service->submit($submittedOldest, $this->student);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/rotasi-pkpa/{$run->id}")
            ->assertOk()
            ->assertSee('Tanggal terbaru')
            ->assertSeeInOrder([
                'Logbook tanggal tujuh belas',
                'Draf tanggal enam belas',
                'Logbook tanggal lima belas',
            ]);
    }

    public function test_student_rotation_page_restores_hidden_submitted_logbooks(): void
    {
        $run = $this->activatedRun();
        $service = app(PkpaLogbookService::class);
        $entry = $service->save($run, [
            'entry_date' => '2026-07-14',
            'title' => 'Logbook tersembunyi tanggal empat belas',
            'activity_summary' => 'Aktivitas yang sudah dikirim.',
            'learning_outcomes' => 'Kompetensi yang sudah dicapai.',
            'reflection' => 'Refleksi yang sudah disimpan.',
        ], $this->student);
        $service->submit($entry, $this->student);
        $entry->update(['status' => 'approved']);
        $entry->delete();

        $this->assertSoftDeleted('pkpa_logbook_entries', ['id' => $entry->id]);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/rotasi-pkpa/{$run->id}")
            ->assertOk()
            ->assertSee('Logbook tersembunyi tanggal empat belas')
            ->assertSee('14 Jul 2026');

        $this->assertDatabaseHas('pkpa_logbook_entries', ['id' => $entry->id, 'deleted_at' => null, 'status' => 'approved']);
    }

    public function test_progress_completion_and_publication_sync_review_rules(): void
    {
        $fixture = $this->publishedFixture();
        app(PkpaRotationOperationRuleService::class)->save($fixture['requirement']->programDomain, [
            'attendance_required' => false,
            'logbook_required' => false,
            'logbook_frequency' => 'flexible',
            'minimum_logbook_entries' => 0,
            'minimum_approved_attendance_days' => 0,
        ], $this->admin);
        app(PkpaRotationRunService::class)->createFromPublication($fixture['publication'], $this->admin);
        $run = PkpaRotationRun::firstOrFail();
        app(PkpaRotationRunService::class)->activate($run, $this->koordinator);

        [$ready] = app(PkpaRotationProgressService::class)->isReadyForOperationalCompletion($run->fresh());
        $this->assertTrue($ready);
        app(PkpaRotationRunService::class)->markAwaitingReview($run->fresh(), $this->koordinator);
        app(PkpaRotationRunService::class)->operationalComplete($run->fresh(), 'Checklist nihil kewajiban sudah lengkap.', $this->koordinator);
        $this->assertSame('operational_complete', $run->fresh()->status);
        $this->assertNotSame('completed', $fixture['requirement']->fresh()->status, 'Operational complete tidak boleh otomatis menyelesaikan requirement akademik.');
        $this->assertDatabaseHas('pkpa_rotation_progress_snapshots', ['pkpa_rotation_run_id' => $run->id]);

        $newPublication = $this->revisionPublication($fixture);
        $stats = app(PkpaRotationPublicationSyncService::class)->sync($newPublication, $this->koordinator);
        $this->assertSame(1, $stats['review_required']);
        $this->assertSame('review_required', $run->fresh()->publication_sync_status);
    }

    public function test_runtime_creation_allows_published_assignment_without_field_supervisor(): void
    {
        $fixture = $this->publishedFixture();
        $fixture['assignment']->supervisors()->where('supervisor_type', 'field')->delete();

        $stats = app(PkpaRotationRunService::class)->createFromPublication($fixture['publication']->fresh(), $this->admin);

        $this->assertSame(['created' => 1, 'existing' => 0], $stats);
        $this->assertSame(1, PkpaRotationRun::firstOrFail()->supervisorHistories()->count());
    }

    public function test_runtime_creation_does_not_duplicate_run_after_schedule_publication_is_revised(): void
    {
        $fixture = $this->publishedFixture();
        app(PkpaRotationRunService::class)->createFromPublication($fixture['publication'], $this->admin);
        $revision = $this->revisionPublication($fixture);

        $stats = app(PkpaRotationRunService::class)->createFromPublication($revision, $this->admin);

        $this->assertSame(['created' => 0, 'existing' => 1], $stats);
        $this->assertSame(1, PkpaRotationRun::count());
    }

    public function test_student_can_access_and_save_when_runtime_student_snapshot_is_stale_but_enrollment_matches(): void
    {
        $run = $this->activatedRun();
        $run->update(['student_core_user_id' => 'STALE-STUDENT-ID']);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/rotasi-pkpa/{$run->id}")
            ->assertOk()
            ->assertSee('Presensi & Logbook')->assertSee('Catatan harian');

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/rotasi-pkpa/{$run->id}/logbook", [
                'entry_date' => '2026-07-17',
                'title' => 'Pelayanan resep',
                'activity_summary' => 'Mempelajari alur skrining resep dan pelayanan obat.',
                'learning_outcomes' => 'Memahami validasi resep dan komunikasi pasien.',
                'reflection' => 'Perlu lebih teliti saat membaca aturan pakai.',
                'practice_minutes' => 480,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_student_can_save_and_send_attendance_in_one_request(): void
    {
        $run = $this->activatedRun();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/rotasi-pkpa/{$run->id}/presensi", [
                'attendance_date' => '2026-07-17',
                'attendance_type' => 'present',
                'check_in_time' => '08:00',
                'check_out_time' => '16:00',
                'student_notes' => 'Presensi langsung dikirim.',
                'submission_action' => 'submit',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pkpa_attendance_records', [
            'pkpa_rotation_run_id' => $run->id,
            'submission_status' => 'submitted',
        ]);
    }

    public function test_field_supervisor_validation_workspace_groups_submissions_by_student_rotation(): void
    {
        $run = $this->activatedRun();
        $logbookService = app(PkpaLogbookService::class);
        $attendanceService = app(PkpaAttendanceService::class);

        $attendance = $attendanceService->save($run, [
            'attendance_date' => '2026-07-16',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '16:00',
        ], $this->student);
        $attendanceService->submit($attendance, $this->student);

        foreach ([
            ['2026-07-16', 'Konseling pasien'],
            ['2026-07-17', 'Pelayanan resep'],
        ] as [$entryDate, $title]) {
            $entry = $logbookService->save($run, [
                'entry_date' => $entryDate,
                'title' => $title,
                'activity_summary' => 'Kegiatan praktik mahasiswa.',
                'learning_outcomes' => 'Memahami pelayanan kefarmasian.',
                'reflection' => 'Perlu menjaga ketelitian.',
                'practice_minutes' => 420,
            ], $this->student);

            $logbookService->submit($entry, $this->student);
        }

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/jurnal-pkpa')
            ->assertRedirect(route('field-supervisor.pkpa-operations.index', ['tab' => 'validation']));
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get('/pembimbing-dalam/jurnal-pkpa')
            ->assertRedirect(route('internal-supervisor.pkpa-operations.index', ['tab' => 'validation']));

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get('/pembimbing-lapangan/operasional-pkpa?tab=validation')
            ->assertOk()
            ->assertSee('Pemantauan Mahasiswa')
            ->assertSee('Perlu Validasi')
            ->assertSee('Presensi Terkirim')
            ->assertSee('1 presensi')
            ->assertSee('Logbook Perlu Validasi')
            ->assertSee('Mahasiswa Tahap 06')
            ->assertSee('2 logbook')
            ->assertSee('Konseling pasien')
            ->assertSee('Pelayanan resep');
    }

    public function test_internal_supervisor_workspace_prioritizes_ready_logbooks_and_locks_completed_item(): void
    {
        $run = $this->activatedRun();
        $service = app(PkpaLogbookService::class);
        $entries = collect([
            ['2026-07-16', 'Konseling pasien'],
            ['2026-07-17', 'Pelayanan resep'],
        ])->map(function (array $data) use ($run, $service) {
            $entry = $service->save($run, [
                'entry_date' => $data[0],
                'title' => $data[1],
                'activity_summary' => 'Kegiatan praktik mahasiswa.',
                'learning_outcomes' => 'Memahami pelayanan kefarmasian.',
                'reflection' => 'Perlu menjaga ketelitian.',
                'practice_minutes' => 420,
            ], $this->student);
            $service->submit($entry, $this->student);
            $service->fieldReview($entry->fresh(), 'approved', 'Baik.', $this->fieldSupervisor);

            return $entry->fresh();
        });

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-operations.show', $run))
            ->assertOk()
            ->assertSee('Perlu Validasi')
            ->assertSee('Riwayat')
            ->assertSee('Presensi')
            ->assertSee('Mahasiswa, tempat atau kegiatan')
            ->assertSee('Detail logbook &amp; bukti', false)
            ->assertSee('Konseling pasien')
            ->assertSee('Pelayanan resep');

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post(route('internal-supervisor.pkpa-logbooks.monitoring', $entries[0]), [
                'action' => 'approved',
                'comments' => 'Sesuai.',
            ])
            ->assertRedirect(route('internal-supervisor.pkpa-operations.show', [
                'run' => $run->id,
                'view' => 'ready',
                'logbook' => $entries[0]->id,
            ]));

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-operations.show', [
                'run' => $run->id,
                'view' => 'ready',
                'logbook' => $entries[0]->id,
            ]))
            ->assertOk()
            ->assertSee('Tervalidasi Final')
            ->assertSee('Logbook sudah dikunci')
            ->assertSee('Sesuai.')
            ->assertSee('Validasi Logbook Berikutnya')
            ->assertSee(route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'ready']), false)
            ->assertDontSee('name="comments"', false)
            ->assertDontSee('value="approved"', false);
    }

    private function dailyData(): array
    {
        return [
            'mode' => 'both', 'submission_action' => 'submit', 'attendance_date' => '2026-07-16',
            'attendance_type' => 'present', 'check_in_time' => '08:00', 'check_out_time' => '16:00',
            'title' => 'Pelayanan harian', 'activity_summary' => 'Menyiapkan resep.',
            'learning_outcomes' => 'Komunikasi pasien.', 'reflection' => 'Menjaga ketelitian.',
        ];
    }

    public function test_daily_submission_and_approval_are_atomic_and_exempt_absences_do_not_need_logbooks(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $url = route('student.pkpa-operations.daily.store', $run);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($url, ['title' => ''] + $this->dailyData())->assertSessionHasErrors('title');
        $this->assertSame(0, $run->attendanceRecords()->count());
        $this->post($url, $this->dailyData())->assertSessionHasNoErrors();
        $this->post($url, [
            'mode' => 'both', 'submission_action' => 'submit', 'attendance_date' => '2026-07-17',
            'attendance_type' => 'sick', 'student_notes' => 'Sakit',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $run->logbookEntries()->count());
        $this->get(route('student.pkpa-operations.show', $run))->assertOk()->assertSee($url)
            ->assertSee('Logbook tidak wajib')->assertSee('Pelayanan harian');
        $days = PkpaDailyActivity::forRun($run->fresh());
        $this->assertCount(2, $days);
        $ids = $days->map->selection()->all();
        $approve = route('internal-supervisor.pkpa-operations.approve-days');
        $this->actingAs($this->otherSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post($approve, compact('ids'))->assertForbidden();
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam']);
        $this->get(route('internal-supervisor.pkpa-operations.index', ['tab' => 'validation']))
            ->assertOk()->assertSee($ids[0])->assertSee($ids[1])->assertSee('Tidak wajib')
            ->assertSee('Setujui presensi &amp; logbook', false)->assertSee('2 catatan harian');
        $this->post($approve, ['ids' => [$ids[1], $ids[0].'9']])->assertSessionHasErrors('ids');
        $this->assertSame(2, $run->attendanceRecords()->where('submission_status', 'submitted')->count());
        $this->assertSame('submitted', $run->logbookEntries()->first()->status);
        $this->post($approve, compact('ids'))->assertSessionHasNoErrors();
        $this->assertCount(2, PkpaDailyActivity::forRun($run->fresh())->filter->complete());
        $this->post($approve, compact('ids'))->assertSessionHasErrors('ids');
        $this->get(route('internal-supervisor.pkpa-operations.index', ['tab' => 'overview']))
            ->assertOk()->assertSee('2 hari selesai');
        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.recaps.daily'))->assertOk()->assertSee('Pelayanan harian')->assertSee('Tidak wajib');
        $this->get(route('management.recaps.preview', ['type' => 'daily']))->assertOk()->assertSee('08:00');
        foreach (['excel', 'pdf'] as $format) {
            $this->get(route('management.recaps.download', ['type' => 'daily', 'format' => $format]))->assertOk();
        }
        $summary = app(\App\Services\PkpaReportService::class)->rows('operations', request())->first();
        $this->assertSame(2, $summary['Presensi Disetujui']);
        $this->assertSame(1, $summary['Logbook Selesai']);
    }

    public function test_daily_overview_distinguishes_unfinished_days_from_the_validation_queue(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $url = route('student.pkpa-operations.daily.store', $run);
        $queue = route('internal-supervisor.pkpa-operations.index');
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($url, $this->dailyData())->assertSessionHasNoErrors();
        $this->post($url, ['mode' => 'attendance', 'attendance_date' => '2026-07-17'] + $this->dailyData())
            ->assertSessionHasNoErrors();
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam']);
        $this->get($queue)->assertOk()->assertViewHas('tab', 'validation');
        $this->post(route('internal-supervisor.pkpa-operations.approve-days'), [
            'ids' => PkpaDailyActivity::forRun($run->fresh())->map->selection()->all(),
        ])->assertSessionHasNoErrors();
        $this->get($queue)->assertOk()->assertViewHas('tab', 'overview')
            ->assertSee('Presensi & Logbook')->assertDontSee('Pemantauan Mahasiswa')
            ->assertSee('2 catatan harian')->assertSee('1 belum selesai')->assertSee('Logbook: Belum dikirim')
            ->assertSee('status=unfinished')->assertViewHas('pending', fn ($items) => $items->isEmpty());
        $this->get($queue.'?tab=history&status=unfinished')->assertOk()
            ->assertSee('Logbook: Belum dikirim')->assertDontSee('Pelayanan harian');
        $this->get($queue.'?tab=history')->assertOk()->assertSee('Pelayanan harian');
    }

    public function test_only_approved_weekday_absences_reduce_daily_logbook_targets(): void
    {
        $run = $this->activatedRun();
        $progress = app(PkpaRotationProgressService::class);
        $progress->ruleFor($run)->update(['logbook_frequency' => 'daily']);
        $target = $progress->snapshot($run)->logbook_expected_count;
        $service = app(PkpaAttendanceService::class);
        foreach (['2026-07-15' => 'sick', '2026-07-16' => 'permit', '2026-07-17' => 'institution_closed'] as $date => $type) {
            $record = $service->save($run, ['attendance_date' => $date, 'attendance_type' => $type], $this->student);
            $service->submit($record, $this->student);
            $this->assertSame($target, $progress->snapshot($run)->logbook_expected_count);
            $service->review($record->fresh(), 'approved', null, $this->internalSupervisor);
            $this->assertSame(--$target, $progress->snapshot($run)->logbook_expected_count);
        }
    }

    public function test_daily_revision_keeps_the_approved_attendance_and_protects_existing_drafts(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $url = route('student.pkpa-operations.daily.store', $run);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($url, [
            'submission_action' => 'draft', 'problems_encountered' => 'Stok kosong', 'follow_up_plan' => 'Cek ulang',
        ] + $this->dailyData())->assertSessionHasNoErrors();
        $this->assertCount(0, PkpaDailyActivity::forRun($run->fresh()));
        $this->post($url, ['title' => 'Jangan timpa'] + $this->dailyData())->assertSessionHasErrors('attendance_date');
        $record = $run->attendanceRecords()->firstOrFail();
        $entry = $run->logbookEntries()->firstOrFail();
        $this->assertSame('Pelayanan harian', $entry->title);
        $this->post($url, ['id' => $entry->id, 'attendance_record_id' => $record->id] + $this->dailyData())->assertSessionHasNoErrors();
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam']);
        $this->post(route('internal-supervisor.pkpa-attendance.review', $record), ['action' => 'approved'])->assertSessionHasNoErrors();
        $version = $record->fresh()->row_version;
        $this->post(route('internal-supervisor.pkpa-logbooks.monitoring', $entry), [
            'action' => 'revision_requested', 'comments' => 'Perjelas kegiatan.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($url, ['id' => $entry->id, 'mode' => 'logbook', 'title' => 'Revisi kegiatan'] + $this->dailyData())
            ->assertSessionHasNoErrors();
        $day = PkpaDailyActivity::forRun($run->fresh())->sole();
        $this->assertFalse($day->attendanceReady());
        $this->assertTrue($day->logbookReady());
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post(route('internal-supervisor.pkpa-operations.approve-days'), ['ids' => [$day->selection()]])
            ->assertSessionHasNoErrors();
        $this->assertSame($version, $record->fresh()->row_version);
        $this->assertSame('internal_approved', $entry->fresh()->status);
        $this->assertSame('Stok kosong', $entry->fresh()->problems_encountered);
        $this->assertSame('Cek ulang', $entry->fresh()->follow_up_plan);
        $this->assertSame(2, $entry->reviews()->count());
    }

    public function test_direct_internal_validation_supports_bulk_approval_and_rejects_duplicate_or_unauthorized_batches(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $service = app(PkpaLogbookService::class);
        $ids = [];
        foreach (['2026-07-16', '2026-07-17'] as $date) {
            $entry = $service->save($run, [
                'entry_date' => $date, 'title' => 'Kiriman langsung '.$date,
                'activity_summary' => 'Pelayanan obat.', 'learning_outcomes' => 'Komunikasi pasien.',
                'reflection' => 'Menjaga ketelitian.',
            ], $this->student);
            $service->submit($entry, $this->student);
            $ids[] = $entry->id;
        }
        $url = route('internal-supervisor.pkpa-logbooks.bulk-approve');
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-operations.index', ['tab' => 'validation']))
            ->assertOk()->assertSee('Pilih mahasiswa ini')
            ->assertSee('data-bulk-group-select="'.$run->id.'"', false)
            ->assertSee('data-bulk-group="'.$run->id.'"', false)
            ->assertSee('2 hari di halaman ini');
        $this->actingAs($this->otherSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post($url, ['ids' => $ids])->assertSessionHasErrors('authorization');
        $this->assertSame(2, $run->logbookEntries()->where('status', 'submitted')->count());
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get(route('internal-supervisor.pkpa-operations.show', $run))
            ->assertOk()->assertSee('Validasi Terpilih')->assertSee('Kiriman langsung');
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post($url, ['ids' => $ids, 'comments' => 'Kegiatan sudah sesuai.'])->assertSessionHasNoErrors();
        $this->assertSame(2, $run->logbookEntries()->where('status', 'internal_approved')->whereNotNull('locked_at')->count());
        $this->assertDatabaseCount('pkpa_logbook_reviews', 2);
        $this->post($url, ['ids' => $ids])->assertSessionHasErrors('logbook');
        $this->assertDatabaseCount('pkpa_logbook_reviews', 2);
    }

    public function test_attendance_goes_directly_to_internal_supervisor_and_bulk_review_is_atomic(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $service = app(PkpaAttendanceService::class);
        $records = collect(['2026-07-16', '2026-07-17'])->map(function ($date) use ($run, $service) {
            $record = $service->save($run, ['attendance_date' => $date, 'attendance_type' => 'present', 'check_in_time' => '08:00', 'check_out_time' => '16:00'], $this->student);

            return $service->submit($record, $this->student);
        });
        $ids = $records->pluck('id')->all();
        $queue = route('internal-supervisor.pkpa-operations.index', ['tab' => 'attendance']);
        $bulk = route('internal-supervisor.pkpa-attendance.bulk-approve');
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-operations.show', $run))->assertOk()
            ->assertSee('Menunggu Pembimbing Dalam')->assertDontSee('Kirim ke Preseptor');
        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->post(route('field-supervisor.pkpa-attendance.review', $records->first()), ['action' => 'approved'])->assertForbidden();
        $this->actingAs($this->otherSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->post($bulk, ['ids' => $ids])->assertSessionHasErrors('authorization');
        $this->assertSame(2, $run->attendanceRecords()->where('submission_status', 'submitted')->count());
        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get($queue)->assertOk()->assertSee('Pilih mahasiswa ini')->assertSee('Validasi Terpilih');
        $this->get(route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'attendance']))
            ->assertOk()->assertSee('Perlu diperiksa');
        $this->post($bulk, ['ids' => [$ids[0], 99999999]])->assertSessionHasErrors('ids');
        $this->post($bulk, ['ids' => [$ids[0], $ids[0]]])->assertSessionHasErrors('ids.0');
        $this->assertSame(2, $run->attendanceRecords()->where('submission_status', 'submitted')->count());
        $review = route('internal-supervisor.pkpa-attendance.review', $records->last());
        $this->post($review, ['action' => 'revision_requested'])->assertSessionHasErrors('notes');
        $this->post($review, ['action' => 'revision_requested', 'notes' => 'Perbaiki jam.'])->assertSessionHasNoErrors();
        $this->post($bulk, ['ids' => $ids])->assertSessionHasErrors('attendance');
        $this->assertSame('submitted', $records->first()->fresh()->submission_status);
        $service->submit($records->last()->fresh(), $this->student);
        $this->post($bulk, ['ids' => $ids, 'comments' => 'Sesuai bukti.'])->assertSessionHasNoErrors();
        $this->assertSame(2, $run->attendanceRecords()->where('submission_status', 'approved')->where('reviewed_by_core_user_id', $this->internalSupervisor->core_user_id)->count());
        $version = $records->first()->fresh()->row_version;
        $this->post($bulk, ['ids' => $ids])->assertSessionHasErrors('attendance');
        $this->assertSame($version, $records->first()->fresh()->row_version);
        $this->get($queue)->assertDontSee('Pilih mahasiswa ini');
        $this->get($queue.'&attendance_status=completed')->assertSee('Disetujui')->assertDontSee('Periksa & beri keputusan');
        $correction = $service->requestCorrection($records->first()->fresh(), ['attendance_date' => '2026-07-16', 'attendance_type' => 'present', 'check_in_time' => '09:00', 'check_out_time' => '16:00'], 'Koreksi jam masuk.', $this->student);
        $this->post(route('internal-supervisor.pkpa-attendance.corrections.review', $correction), ['action' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('09:00', substr($records->first()->fresh()->check_in_time, 0, 5));
        $this->post(route('internal-supervisor.pkpa-attendance.corrections.review', $correction), ['action' => 'approved'])->assertSessionHasErrors('attendance');
    }

    public function test_student_rotation_detail_falls_back_to_assignment_supervisors_when_runtime_history_is_missing(): void
    {
        $run = $this->activatedRun();
        $run->supervisorHistories()->delete();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get("/mahasiswa/rotasi-pkpa/{$run->id}")
            ->assertOk()
            ->assertSee('Preseptor')
            ->assertSee($this->fieldSupervisor->name)
            ->assertSee($this->internalSupervisor->name);
    }

    public function test_student_can_save_google_drive_evidence_link_and_supervisors_can_review_it(): void
    {
        $run = $this->activatedRun();
        $entry = app(PkpaLogbookService::class)->save($run, [
            'entry_date' => '2026-07-17',
            'title' => 'Pelayanan resep',
            'activity_summary' => 'Melayani resep dan edukasi pasien.',
            'learning_outcomes' => 'Memahami alur pelayanan resep.',
            'reflection' => 'Perlu meningkatkan komunikasi saat penyerahan obat.',
            'practice_minutes' => 420,
        ], $this->student);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/logbook-pkpa/{$entry->id}/attachment-links", [
                'link_label' => 'Foto kegiatan Drive',
                'external_url' => 'drive.google.com/file/d/abc123/view?usp=sharing',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pkpa_logbook_attachments', [
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'external_link',
            'external_url' => 'https://drive.google.com/file/d/abc123/view?usp=sharing',
            'link_label' => 'Foto kegiatan Drive',
        ]);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/logbook-pkpa/{$entry->id}/submit")
            ->assertSessionHasNoErrors();

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get("/pembimbing-lapangan/operasional-pkpa/{$run->id}?logbook={$entry->id}")
            ->assertOk()
            ->assertSee('Foto kegiatan Drive')
            ->assertSee('Preview Link');

        app(PkpaLogbookService::class)->fieldReview($entry->fresh(), 'approved', 'Baik.', $this->fieldSupervisor);

        $this->actingAs($this->internalSupervisor)->withSession(['active_role' => 'pembimbing_dalam'])
            ->get("/pembimbing-dalam/monitoring-pkpa/{$run->id}?logbook={$entry->id}")
            ->assertOk()
            ->assertSee('Foto kegiatan Drive')
            ->assertSee('Preview Bukti');
    }

    public function test_student_can_add_multiple_evidence_links_when_saving_and_sending_a_new_logbook(): void
    {
        Storage::fake('local');
        $run = $this->activatedRun();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post(route('student.pkpa-logbooks.store', $run), [
                'entry_date' => '2026-07-17',
                'title' => 'Pelayanan resep',
                'activity_summary' => 'Melakukan skrining resep dan menyerahkan obat.',
                'learning_outcomes' => 'Memahami pemeriksaan kelengkapan resep.',
                'reflection' => 'Perlu meningkatkan ketelitian saat skrining.',
                'practice_minutes' => 420,
                'evidence_links' => [
                    [
                        'external_url' => 'drive.google.com/file/d/bukti123/view?usp=sharing',
                        'link_label' => 'Foto kegiatan',
                    ],
                    [
                        'external_url' => 'drive.google.com/file/d/bukti456/view?usp=sharing',
                        'link_label' => 'Dokumen pendukung',
                    ],
                ],
                'submission_action' => 'submit',
            ])
            ->assertSessionHasNoErrors();

        $entry = PkpaLogbookEntry::query()->where('pkpa_rotation_run_id', $run->id)->firstOrFail();

        $this->assertSame('submitted', $entry->status);
        $this->assertDatabaseHas('pkpa_logbook_attachments', [
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'external_link',
            'external_url' => 'https://drive.google.com/file/d/bukti123/view?usp=sharing',
        ]);
        $this->assertDatabaseHas('pkpa_logbook_attachments', [
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'external_link',
            'external_url' => 'https://drive.google.com/file/d/bukti456/view?usp=sharing',
        ]);
    }

    public function test_student_can_add_supplementary_evidence_link_while_logbook_waits_for_field_review(): void
    {
        $run = $this->activatedRun();
        $entry = app(PkpaLogbookService::class)->save($run, [
            'entry_date' => '2026-07-17',
            'title' => 'Pelayanan resep',
            'activity_summary' => 'Melakukan skrining resep dan menyerahkan obat.',
            'learning_outcomes' => 'Memahami pemeriksaan kelengkapan resep.',
            'reflection' => 'Perlu meningkatkan ketelitian saat skrining.',
            'practice_minutes' => 420,
        ], $this->student);
        app(PkpaLogbookService::class)->submit($entry, $this->student);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/logbook-pkpa/{$entry->id}/attachment-links", [
                'link_label' => 'Foto kegiatan yang tertinggal',
                'external_url' => 'drive.google.com/file/d/susulan123/view?usp=sharing',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('submitted', $entry->fresh()->status);
        $this->assertDatabaseHas('pkpa_logbook_attachments', [
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'external_link',
            'external_url' => 'https://drive.google.com/file/d/susulan123/view?usp=sharing',
            'link_label' => 'Foto kegiatan yang tertinggal',
        ]);

        $this->actingAs($this->fieldSupervisor)->withSession(['active_role' => 'pembimbing_lapangan'])
            ->get("/pembimbing-lapangan/operasional-pkpa/{$run->id}?logbook={$entry->id}")
            ->assertOk()
            ->assertSee('Foto kegiatan yang tertinggal');

        app(PkpaLogbookService::class)->fieldReview($entry->fresh(), 'approved', 'Bukti sudah sesuai.', $this->fieldSupervisor);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->post("/mahasiswa/logbook-pkpa/{$entry->id}/attachment-links", [
                'external_url' => 'https://drive.google.com/file/d/terlambat456/view',
            ])
            ->assertSessionHasErrors('external_url');
    }

    public function test_student_can_update_and_delete_draft_records_before_review(): void
    {
        $run = $this->activatedRun();

        $attendance = app(PkpaAttendanceService::class)->save($run, [
            'attendance_date' => '2026-07-16',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '15:00',
            'student_notes' => 'Draft awal.',
        ], $this->student);

        app(PkpaAttendanceService::class)->save($run, [
            'id' => $attendance->id,
            'attendance_date' => '2026-07-17',
            'attendance_type' => 'permit',
            'student_notes' => 'Draft diperbarui.',
        ], $this->student);

        $this->assertDatabaseHas('pkpa_attendance_records', [
            'id' => $attendance->id,
            'attendance_date' => '2026-07-17 00:00:00',
            'attendance_type' => 'permit',
        ]);

        $entry = app(PkpaLogbookService::class)->save($run, [
            'entry_date' => '2026-07-17',
            'title' => 'Draft logbook',
            'activity_summary' => 'Isi awal',
            'learning_outcomes' => 'Awal',
            'reflection' => 'Awal',
            'practice_minutes' => 300,
        ], $this->student);

        app(PkpaLogbookService::class)->save($run, [
            'id' => $entry->id,
            'entry_date' => '2026-07-16',
            'title' => 'Draft logbook revisi',
            'activity_summary' => 'Isi revisi',
            'learning_outcomes' => 'Revisi',
            'reflection' => 'Refleksi revisi',
            'practice_minutes' => 360,
        ], $this->student);

        $this->assertDatabaseHas('pkpa_logbook_entries', [
            'id' => $entry->id,
            'entry_date' => '2026-07-16 00:00:00',
            'entry_key' => 'RUN:'.$run->id.':2026-07-16',
            'title' => 'Draft logbook revisi',
            'practice_minutes' => 360,
        ]);

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->delete("/mahasiswa/presensi-pkpa/{$attendance->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->delete("/mahasiswa/logbook-pkpa/{$entry->id}")
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('pkpa_attendance_records', ['id' => $attendance->id]);
        $this->assertSoftDeleted('pkpa_logbook_entries', ['id' => $entry->id]);

        $restoredAttendance = app(PkpaAttendanceService::class)->save($run, [
            'attendance_date' => '2026-07-17',
            'attendance_type' => 'present',
            'check_in_time' => '08:00',
            'check_out_time' => '16:00',
            'student_notes' => 'Draf dibuat ulang setelah dihapus.',
        ], $this->student);
        $restoredLogbook = app(PkpaLogbookService::class)->save($run, [
            'entry_date' => '2026-07-16',
            'title' => 'Draf logbook dibuat ulang',
            'activity_summary' => 'Isi setelah draf sebelumnya dihapus.',
            'learning_outcomes' => 'Memastikan entri dapat digunakan kembali.',
            'reflection' => 'Tidak ada duplikasi data.',
            'practice_minutes' => 420,
        ], $this->student);

        $this->assertSame($attendance->id, $restoredAttendance->id);
        $this->assertSame($entry->id, $restoredLogbook->id);
        $this->assertDatabaseHas('pkpa_attendance_records', ['id' => $attendance->id, 'submission_status' => 'draft', 'deleted_at' => null]);
        $this->assertDatabaseHas('pkpa_logbook_entries', ['id' => $entry->id, 'status' => 'draft', 'deleted_at' => null]);
    }

    public function test_internal_validation_does_not_require_a_preceptor_account(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $run->supervisorHistories()->where('supervisor_type', 'field')->delete();
        $run->currentAssignment->supervisors()->where('supervisor_type', 'field')->delete();
        $service = app(PkpaLogbookService::class);
        $entry = $service->save($run->fresh(), [
            'entry_date' => '2026-07-14', 'title' => 'Kegiatan Industri',
            'activity_summary' => 'Pemeriksaan dokumen.', 'learning_outcomes' => 'Dokumentasi',
            'reflection' => 'Memahami prosedur', 'practice_minutes' => 420,
        ], $this->student);
        $service->submit($entry, $this->student);
        $this->assertSame('submitted', $entry->fresh()->status);
        $service->internalReview($entry->fresh(), 'approved', null, $this->internalSupervisor);
        $this->assertSame('internal_approved', $entry->fresh()->status);
        $this->assertNull($entry->fresh()->field_reviewed_at);
        $this->assertSame('internal', $entry->reviews()->sole()->reviewer_type);
    }

    public function test_student_can_find_internal_revision_comment_and_resubmit_without_losing_review_history(): void
    {
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        $run = $this->activatedRun();
        $this->internalSupervisor->update(['name' => 'Diany Astuti']);
        $service = app(PkpaLogbookService::class);
        $payload = ['entry_date' => '2026-07-14', 'title' => 'Pengelolaan sediaan', 'activity_summary' => 'Menerima dan memeriksa obat.', 'learning_outcomes' => 'Penerimaan obat', 'reflection' => 'Perlu belajar dokumentasi', 'practice_minutes' => 420];
        $entry = $service->save($run, $payload, $this->student);
        $service->submit($entry, $this->student);
        $comment = "Lengkapi nomor batch dan tanggal kedaluwarsa.\n<script>alert('revisi')</script>";
        $service->internalReview($entry->fresh(), 'revision_requested', $comment, $this->internalSupervisor);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-operations.index'))->assertOk()->assertSee('Perlu revisi: 1 logbook, 0 presensi');
        $this->get(route('student.pkpa-operations.show', $run))->assertOk()
            ->assertSee('Catatan Revisi Pembimbing')->assertSee('Diany Astuti')->assertSee($comment)
            ->assertDontSee("<script>alert('revisi')</script>", false)
            ->assertSee('Perbaiki Logbook')->assertSee('href="#logbook-'.$entry->id.'"', false)
            ->assertSee('Catatan dan Riwayat Pemeriksaan');
        $this->actingAs($this->otherStudent)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-operations.show', $run))->assertForbidden()->assertDontSee($comment);
        $service->save($run, $payload + ['id' => $entry->id], $this->student);
        $service->submit($entry->fresh(), $this->student);
        $this->assertSame('submitted', $entry->fresh()->status);
        $this->assertSame($comment, $entry->reviews()->firstOrFail()->comments);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-operations.show', $run))->assertOk()->assertSee($comment)->assertDontSee('id="revision-heading"', false);
    }

    public function test_student_can_see_attendance_revision_and_reviews_from_preceptor_or_missing_local_reviewer(): void
    {
        $run = $this->activatedRun();
        $attendance = app(PkpaAttendanceService::class)->save($run, ['attendance_date' => '2026-07-14', 'attendance_type' => 'present', 'check_in_time' => '08:00', 'check_out_time' => '15:00'], $this->student);
        app(PkpaAttendanceService::class)->submit($attendance, $this->student);
        config()->set('my_pkpa.preceptor_document_validation_enabled', false);
        app(PkpaAttendanceService::class)->review($attendance->fresh(), 'revision_requested', 'Sesuaikan jam pulang dengan kegiatan.', $this->internalSupervisor);
        $entry = PkpaLogbookEntry::create(['pkpa_rotation_run_id' => $run->id, 'entry_date' => '2026-07-15', 'title' => 'Revisi lama', 'activity_summary' => 'Penerimaan obat.', 'learning_outcomes' => 'Memahami prosedur.', 'reflection' => 'Perlu perbaikan.', 'status' => 'revision_requested']);
        $entry->reviews()->create(['reviewer_type' => 'field', 'reviewer_core_user_id' => 'CORE-NOT-CACHED', 'action' => 'revision_requested', 'comments' => 'Lengkapi uraian kegiatan lama.', 'reviewed_at' => now()]);
        $this->actingAs($this->student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-operations.index'))->assertOk()->assertSee('Perlu revisi: 1 logbook, 1 presensi');
        $this->get(route('student.pkpa-operations.show', $run))->assertOk()
            ->assertSee('Sesuaikan jam pulang dengan kegiatan.')->assertSee('Catatan Pemeriksa Presensi')
            ->assertSee('href="#presensi-'.$attendance->id.'"', false)->assertSee('Perbaiki Presensi')
            ->assertSee('Lengkapi uraian kegiatan lama.')->assertSee('Preseptor');
    }

    private function activatedRun(): PkpaRotationRun
    {
        $fixture = $this->publishedFixture();
        app(PkpaRotationOperationRuleService::class)->save($fixture['requirement']->programDomain, [
            'logbook_frequency' => 'flexible',
            'minimum_logbook_entries' => 1,
            'minimum_approved_attendance_days' => 1,
        ], $this->admin);
        app(PkpaRotationRunService::class)->createFromPublication($fixture['publication'], $this->admin);
        $run = PkpaRotationRun::firstOrFail();
        app(PkpaRotationRunService::class)->activate($run, $this->koordinator);

        return $run->fresh();
    }

    private function publishedFixture(): array
    {
        $program = app(PkpaProgramService::class)->create([
            'code' => 'PKPA-06-'.str()->random(4),
            'name' => 'Program Tahap 06',
            'academic_year' => '2026/2027',
            'cohort_name' => 'Angkatan 2026',
            'start_date' => '2026-07-13',
            'end_date' => '2026-07-31',
        ], $this->admin);
        $domain = PkpaPracticeDomain::where('code', 'APT')->firstOrFail();
        $programDomain = $program->domains()->where('practice_domain_id', $domain->id)->firstOrFail();
        $site = PkpaPracticeSite::create([
            'practice_domain_id' => $domain->id,
            'code' => 'APT-06-'.str()->random(4),
            'name' => 'Apotek Mitra Tahap 06',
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
            'status' => 'active',
            'is_active' => true,
        ]);
        $enrollment = PkpaEnrollment::create([
            'pkpa_program_id' => $program->id,
            'core_user_id' => $this->student->core_user_id,
            'student_number' => '260006',
            'student_name_snapshot' => 'Mahasiswa Tahap 06',
            'core_account_status_snapshot' => 'active',
            'status' => 'active',
        ]);
        app(PkpaEnrollmentRequirementService::class)->ensureRequirements($enrollment, $this->admin);
        $requirement = $enrollment->requirements()->where('practice_domain_id', $domain->id)->firstOrFail();
        $plan = PkpaPlacementPlan::create([
            'pkpa_program_id' => $program->id,
            'code' => 'PLAN-06-'.str()->random(4),
            'name' => 'Rencana Tahap 06',
            'version_number' => 1,
            'status' => 'locked',
            'is_current' => true,
            'current_key' => 'PROGRAM:'.$program->id,
            'validation_status' => 'valid',
        ]);
        $publication = PkpaPlacementPublication::create([
            'pkpa_program_id' => $program->id,
            'pkpa_placement_plan_id' => $plan->id,
            'publication_number' => 1,
            'revision_number' => 0,
            'code' => 'PUB-06-'.str()->random(4),
            'title' => 'Publikasi Tahap 06',
            'status' => 'published',
            'is_current' => true,
            'current_key' => 'PROGRAM:'.$program->id,
            'published_at' => now(),
        ]);
        $assignment = PkpaPublishedAssignment::create([
            'pkpa_placement_publication_id' => $publication->id,
            'pkpa_enrollment_id' => $enrollment->id,
            'pkpa_enrollment_requirement_id' => $requirement->id,
            'practice_domain_id' => $domain->id,
            'practice_site_id' => $site->id,
            'program_site_id' => $programSite->id,
            'student_core_user_id' => $this->student->core_user_id,
            'student_number_snapshot' => '260006',
            'student_name_snapshot' => 'Mahasiswa Tahap 06',
            'practice_domain_name_snapshot' => $domain->name,
            'practice_site_name_snapshot' => $site->name,
            'start_date' => '2026-07-13',
            'end_date' => '2026-07-17',
            'status' => 'scheduled',
        ]);
        foreach ([['internal', $this->internalSupervisor], ['field', $this->fieldSupervisor]] as [$type, $user]) {
            PkpaPublishedAssignmentSupervisor::create([
                'pkpa_published_assignment_id' => $assignment->id,
                'supervisor_type' => $type,
                'core_user_id' => $user->core_user_id,
                'name_snapshot' => $user->name,
                'role_snapshot' => $type === 'field' ? 'Pembimbing Lapangan' : 'Pembimbing Dalam',
                'is_primary' => true,
                'status' => 'assigned',
            ]);
        }

        return compact('program', 'programDomain', 'site', 'enrollment', 'requirement', 'plan', 'publication', 'assignment');
    }

    private function revisionPublication(array $fixture): PkpaPlacementPublication
    {
        $fixture['publication']->update(['status' => 'superseded', 'is_current' => false, 'current_key' => null]);
        $newSite = PkpaPracticeSite::create([
            'practice_domain_id' => $fixture['site']->practice_domain_id,
            'code' => 'APT-06-REV',
            'name' => 'Apotek Revisi Tahap 06',
            'city' => 'Karawang',
            'province' => 'Jawa Barat',
            'cooperation_start_date' => '2026-01-01',
            'cooperation_end_date' => '2026-12-31',
            'status' => 'active',
            'is_active' => true,
        ]);
        $publication = PkpaPlacementPublication::create([
            'pkpa_program_id' => $fixture['program']->id,
            'pkpa_placement_plan_id' => $fixture['plan']->id,
            'publication_number' => 2,
            'revision_number' => 1,
            'code' => 'PUB-06-REV',
            'title' => 'Publikasi Revisi Tahap 06',
            'status' => 'published',
            'is_current' => true,
            'current_key' => 'PROGRAM:'.$fixture['program']->id,
            'published_at' => now(),
        ]);
        $assignment = PkpaPublishedAssignment::create([
            'pkpa_placement_publication_id' => $publication->id,
            'pkpa_enrollment_id' => $fixture['enrollment']->id,
            'pkpa_enrollment_requirement_id' => $fixture['requirement']->id,
            'practice_domain_id' => $fixture['site']->practice_domain_id,
            'practice_site_id' => $newSite->id,
            'student_core_user_id' => $this->student->core_user_id,
            'student_number_snapshot' => '260006',
            'student_name_snapshot' => 'Mahasiswa Tahap 06',
            'practice_domain_name_snapshot' => 'Apotek',
            'practice_site_name_snapshot' => $newSite->name,
            'start_date' => '2026-07-20',
            'end_date' => '2026-07-24',
            'status' => 'scheduled',
        ]);
        foreach ([['internal', $this->internalSupervisor], ['field', $this->fieldSupervisor]] as [$type, $user]) {
            PkpaPublishedAssignmentSupervisor::create([
                'pkpa_published_assignment_id' => $assignment->id,
                'supervisor_type' => $type,
                'core_user_id' => $user->core_user_id,
                'name_snapshot' => $user->name,
                'role_snapshot' => $type === 'field' ? 'Pembimbing Lapangan' : 'Pembimbing Dalam',
                'is_primary' => true,
                'status' => 'assigned',
            ]);
        }

        return $publication;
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
}
