<?php

namespace Tests\Feature;

use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaEnrollmentRequirement;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeDomainOption;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramDomain;
use App\Models\PkpaRotationRun;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaCompreExternalService;
use App\Support\PkpaComprePolicy;
use App\Support\PkpaCompreRubric;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PkpaCompreSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private PkpaPlacementPublication $publication;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(10, 0));
        $this->seed(RoleSeeder::class);
        $this->coordinator = $this->user('koordinator_kp');
        $program = PkpaProgram::create(['code' => 'COMPRE-I', 'name' => 'Komprehensif I']);
        $plan = PkpaPlacementPlan::create(['pkpa_program_id' => $program->id, 'code' => 'PLAN-CI', 'name' => 'Plan', 'version_number' => 1, 'status' => 'locked']);
        $this->publication = PkpaPlacementPublication::create(['pkpa_program_id' => $program->id, 'pkpa_placement_plan_id' => $plan->id,
            'code' => 'PUB-CI', 'title' => 'Publish', 'publication_number' => 1, 'status' => 'published', 'is_current' => true]);
    }

    public function test_full_panel_keeps_marks_private_and_recomputes_only_after_final_correction(): void
    {
        [$data, $token, $users] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-compre.sessions.index'))->assertOk()->assertSee('Simpan Jadwal Draf')->assertSee(PkpaComprePolicy::ALL_DOMAINS_LABEL);
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $session = PkpaCompreSession::with('internalScores')->sole();
        $this->assertEquals(90, $session->starts_at->diffInMinutes($session->ends_at));
        $this->assertSame(['internal_1', 'internal_2', 'chair'], $session->internalScores->pluck('panel_slot')->all());
        $this->assertSame(PkpaComprePolicy::ALL_DOMAINS, $session->external_domain);
        $this->assertArrayNotHasKey('verified_at', $session->eligibility_snapshot);
        $this->post(route('management.pkpa-compre.sessions.verify-eligibility', $session), [
            'checks' => $this->checks(),
        ])->assertSessionHasNoErrors();
        $session->refresh();
        $this->assertSame($this->coordinator->id, $session->eligibility_snapshot['verified_by']);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()->assertSee('Menunggu empat nilai final')->assertSee('Terverifikasi')->assertDontSee('Simpan Verifikasi');
        $this->get(route('management.pkpa-compre.sessions.invitation', $session))->assertOk()->assertSee('DRAF / BELUM DITERBITKAN')
            ->assertSee(PkpaComprePolicy::ALL_DOMAINS_LABEL)->assertDontSee($token);

        $internal = $session->internalScores->keyBy('panel_slot');
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])
            ->get(route('pkpa-compre.internal.show', $internal['internal_2']))->assertNotFound();
        $this->get(route('pkpa-compre.internal.show', $internal['internal_1']))->assertOk()->assertSee(PkpaComprePolicy::ALL_DOMAINS_LABEL);
        $this->post(route('pkpa-compre.internal.save', $internal['internal_1']), $this->score(4))->assertSessionHasNoErrors();
        $this->actingAs($users[1])->withSession(['active_role' => 'penguji'])
            ->post(route('pkpa-compre.internal.save', $internal['internal_2']), $this->score(3))->assertSessionHasNoErrors();
        $this->actingAs($users[2])->withSession(['active_role' => 'pembimbing_dalam'])
            ->post(route('pkpa-compre.internal.save', $internal['chair']), $this->score(4))->assertSessionHasNoErrors();
        $this->assertNull(PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores')));

        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect();
        $this->get(route('pkpa-compre.external.score', $session->externalScore))->assertOk()->assertSee(PkpaComprePolicy::ALL_DOMAINS_LABEL)->assertSee('09:30');
        $this->post(route('pkpa-compre.external.save', $internal['chair']), $this->score(1))->assertNotFound();
        $this->post(route('pkpa-compre.external.save', $session->externalScore), $this->score(5))->assertSessionHasNoErrors();
        $this->assertSame(['examiner_average' => 80.0, 'numeric' => 80.0, 'letter' => 'A-', 'points' => '3.75'],
            PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores')));

        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post(route('management.pkpa-compre.reopen', $internal['chair']), ['reason' => 'Periksa kembali skor komunikasi.'])->assertSessionHasNoErrors();
        $this->assertNull(PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores')));
        $this->actingAs($users[2])->withSession(['active_role' => 'pembimbing_dalam'])
            ->post(route('pkpa-compre.internal.save', $internal['chair']), $this->score(5, 3))->assertSessionHasNoErrors();
        $this->assertSame(88.0, PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores'))['numeric']);
        $this->assertDatabaseHas('pkpa_compre_score_events', ['score_id' => $internal['chair']->id, 'actor_type' => 'internal_assessor', 'actor_user_id' => $users[2]->id]);
        $this->assertDatabaseCount('pkpa_rotation_grade_results', 0);
    }

    public function test_draft_reservation_is_hidden_until_coordinator_verifies_every_item(): void
    {
        [$data, $token, $users] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $data + ['checks' => $this->checks()])->assertSessionHasNoErrors();
        $session = PkpaCompreSession::sole();
        $studentName = $session->externalScore->student_name_snapshot;
        $internal = $session->internalScores()->where('panel_slot', 'internal_1')->sole();
        $verify = route('management.pkpa-compre.sessions.verify-eligibility', $session);
        $student = $this->user('mahasiswa');
        $session->enrollment->update(['core_user_id' => $student->core_user_id]);

        $this->assertCount(0, array_filter($session->eligibility_snapshot['checks']));
        $this->post($verify, ['checks' => ['unknown' => '1']])->assertSessionHasErrors('checks');
        $this->post($verify, ['checks' => ['ia' => '0']])->assertSessionHasErrors('checks.ia');
        $partial = array_diff_key($this->checks(), ['ia' => true]);
        $this->post($verify, ['checks' => $partial])->assertSessionHasNoErrors();
        $snapshot = $session->fresh()->eligibility_snapshot;
        $snapshot['checks']['drive'] = true;
        $session->update(['eligibility_snapshot' => $snapshot]);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()->assertSee('1 dari 2')
            ->assertSee('Simpan Verifikasi')->assertDontSee('Google Drive');
        $this->get(route('management.pkpa-compre.sessions.index'))->assertOk()->assertSee('Draf / 1 dari 2');
        $this->assertArrayNotHasKey('verified_at', $session->fresh()->eligibility_snapshot);

        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertDontSee('Jadwal Sidang Komprehensif');
        $this->post($verify, ['checks' => $this->checks()])->assertForbidden();
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji']);
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertDontSee($studentName);
        $this->get(route('pkpa-compre.internal.show', $internal))->assertNotFound();
        $this->post(route('pkpa-compre.internal.save', $internal), $this->score(4))->assertNotFound();
        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect();
        $this->get(route('pkpa-compre.external.index'))->assertOk()->assertDontSee($studentName);
        $this->get(route('pkpa-compre.external.score', $session->externalScore))->assertNotFound();
        $this->post(route('pkpa-compre.external.save', $session->externalScore), $this->score(4))->assertNotFound();

        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($verify, ['checks' => $this->checks()])->assertSessionHasNoErrors();
        $this->assertSame($this->coordinator->id, $session->fresh()->eligibility_snapshot['verified_by']);
        $this->post($verify, [])->assertSessionHasNoErrors();
        $this->assertCount(2, array_filter($session->fresh()->eligibility_snapshot['checks']));
        $this->get(route('pkpa-compre.external.index'))->assertOk()->assertSee($studentName);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji']);
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertSee($studentName);
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertSee('Jadwal Sidang Komprehensif')->assertSee('29/12/2026 08:00')->assertDontSee($token);
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertDontSee('Jadwal Sidang Komprehensif');
    }

    public function test_completed_checklist_does_not_activate_a_session_with_a_revoked_link_or_ended_slot(): void
    {
        [$data] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $session = PkpaCompreSession::sole();
        $link = $session->externalScore->examinerLink;
        $verify = route('management.pkpa-compre.sessions.verify-eligibility', $session);
        $link->update(['revoked_at' => now()]);
        $this->post($verify, ['checks' => $this->checks()])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('verified_at', $session->fresh()->eligibility_snapshot);
        $link->update(['revoked_at' => null]);
        $this->travelTo($session->ends_at);
        $this->post($verify, ['checks' => $this->checks()])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('verified_at', $session->fresh()->eligibility_snapshot);
        $this->assertCount(2, array_filter($session->fresh()->eligibility_snapshot['checks']));
    }

    public function test_ownership_duplicate_slots_and_schedule_conflicts_are_enforced(): void
    {
        [$first] = $this->fixture();
        [$second] = $this->fixture();
        $url = route('management.pkpa-compre.sessions.store');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, array_replace($first, ['chair' => $this->user('pembimbing_dalam')->id]))->assertSessionHasErrors('chair');
        $this->post($url, array_replace($first, ['internal_two' => $first['internal_one']]))->assertSessionHasErrors('internal_one');
        $this->post($url, array_replace($first, ['starts_at' => '2026-12-30T08:00']))->assertSessionHasErrors('starts_at');
        $this->post($url, $first + ['room_number' => 'B201'])->assertSessionHasNoErrors();
        $this->post($url, $first)->assertSessionHasErrors('external_score_id');
        $this->post($url, $second + ['room_number' => 'b201'])->assertSessionHasErrors('starts_at');
        $this->post($url, array_replace($second, ['internal_one' => $first['internal_one'], 'room_number' => 'B202']))->assertSessionHasErrors('starts_at');
        $externalOne = PkpaCompreExternalScore::findOrFail($first['external_score_id'])->examinerLink;
        $externalTwo = PkpaCompreExternalScore::findOrFail($second['external_score_id'])->examinerLink;
        $originalName = $externalTwo->examiner_name;
        $originalExpiry = $externalTwo->expires_at->toDateTimeString();
        $externalTwo->update(['examiner_name' => strtoupper($externalOne->examiner_name)]);
        $this->assertSame($originalExpiry, $externalTwo->fresh()->expires_at->toDateTimeString());
        $this->post($url, $second + ['room_number' => 'B202'])->assertSessionHasErrors('starts_at');
        $externalTwo->update(['examiner_name' => $originalName]);
        $this->post($url, $second + ['room_number' => 'B202'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pkpa_compre_sessions', 2);
    }

    public function test_student_uploads_private_ia_and_reuses_rotation_report_for_compre_documents(): void
    {
        Storage::fake('local');
        [$data] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $session = PkpaCompreSession::sole();
        $student = $this->user('mahasiswa');
        $enrollment = $session->enrollment;
        $enrollment->update(['core_user_id' => $student->core_user_id]);
        foreach (['APT' => 'Apotek', 'PBF' => 'PBF', 'PEM' => 'Pemerintahan'] as $code => $name) {
            $run = $this->documentRun($enrollment, $code, $name);
        }

        $studentPage = route('student.pkpa-exams.index');
        $store = route('student.pkpa-exams.ia.store', $run);
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get($studentPage)->assertOk()->assertSee('IA Puskesmas')->assertSee('Laporan Portofolio Apotek')
            ->assertSee('Laporan Portofolio PBF')->assertSee('Siapkan Laporan Portofolio')->assertDontSee('Kesiapan Ujian');
        $this->post($store, ['ia_file' => UploadedFile::fake()->create('contoh.txt', 1, 'text/plain')])->assertSessionHasErrors('ia_file');
        $this->post($store, ['ia_file' => UploadedFile::fake()->create('IA-Puskesmas.pdf', 1, 'application/pdf')])
            ->assertRedirect($studentPage.'#berkas-sidang');
        $document = $run->compreIa()->sole();
        Storage::disk('local')->assertExists($document->path);
        $this->get(route('student.pkpa-exams.ia.download', $document))->assertDownload('IA-Puskesmas.pdf');
        $academic = route('student.pkpa-academics.show', ['run' => $run, 'asal' => 'sidang']);
        $this->get($academic)->assertOk()->assertSee('Laporan Portofolio per Wahana')->assertSee('Buat Draf Laporan');
        $this->post(route('student.pkpa-rotation-reports.store', $run))->assertSessionHasNoErrors();
        $report = $run->rotationReport()->sole();
        $this->get($academic)->assertOk()->assertSee('Unggah Versi');
        $this->post(route('student.pkpa-rotation-reports.versions.store', $report), [
            'file' => UploadedFile::fake()->create('Laporan-Puskesmas.pdf', 1, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->get($studentPage)->assertOk()->assertSee('IA-Puskesmas.pdf')->assertSee('Laporan-Puskesmas.pdf');
        $this->get(route('student.pkpa-rotation-reports.versions.download', $report->fresh()->currentVersion))->assertDownload('Laporan-Puskesmas.pdf');

        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.ia.download', $document))->assertNotFound();
        $this->get(route('management.pkpa-compre.ia.download', $document))->assertForbidden();
        $this->post($store, ['ia_file' => UploadedFile::fake()->create('lain.pdf', 1, 'application/pdf')])->assertNotFound();

        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()->assertSee('IA-Puskesmas.pdf')->assertSee('Laporan-Puskesmas.pdf');
        $this->get(route('management.pkpa-compre.ia.download', $document))->assertDownload('IA-Puskesmas.pdf');
        $this->get(route('management.pkpa-compre.report.download', $report->fresh()->currentVersion))->assertDownload('Laporan-Puskesmas.pdf');
        $this->assertArrayNotHasKey('verified_at', $session->fresh()->eligibility_snapshot);
    }

    private function documentRun(PkpaEnrollment $enrollment, string $code, string $name): PkpaRotationRun
    {
        $domain = PkpaPracticeDomain::firstOrCreate(['code' => $code], ['name' => $name]);
        $option = $code === 'PEM' ? PkpaPracticeDomainOption::firstOrCreate(
            ['practice_domain_id' => $domain->id, 'code' => 'PUSKESMAS'], ['name' => 'Puskesmas'],
        ) : null;
        $site = PkpaPracticeSite::create(['practice_domain_id' => $domain->id, 'code' => 'UJI-'.$code, 'name' => 'Wahana Simulasi']);
        $programDomain = PkpaProgramDomain::firstOrCreate(['pkpa_program_id' => $enrollment->pkpa_program_id, 'practice_domain_id' => $domain->id]);
        $requirement = PkpaEnrollmentRequirement::firstOrCreate([
            'pkpa_enrollment_id' => $enrollment->id, 'pkpa_program_domain_id' => $programDomain->id, 'practice_domain_id' => $domain->id,
        ]);
        $assignment = $this->publication->assignments()->firstOrCreate(['pkpa_enrollment_requirement_id' => $requirement->id], [
            'pkpa_enrollment_id' => $enrollment->id, 'student_core_user_id' => $enrollment->core_user_id,
            'start_date' => '2026-11-10', 'end_date' => '2026-12-17',
        ]);

        return PkpaRotationRun::create([
            'pkpa_program_id' => $enrollment->pkpa_program_id, 'pkpa_enrollment_id' => $enrollment->id,
            'pkpa_enrollment_requirement_id' => $requirement->id, 'current_placement_publication_id' => $this->publication->id,
            'origin_published_assignment_id' => $assignment->id, 'current_published_assignment_id' => $assignment->id,
            'practice_domain_id' => $domain->id, 'practice_domain_option_id' => $option?->id, 'practice_site_id' => $site->id,
            'student_core_user_id' => $enrollment->core_user_id, 'scheduled_start_date' => '2026-11-10',
            'scheduled_end_date' => '2026-12-17', 'status' => 'operational_complete',
        ]);
    }

    #[DataProvider('grades')]
    public function test_grade_thresholds(float $score, string $letter, string $points): void
    {
        $this->assertSame(['letter' => $letter, 'points' => $points], PkpaComprePolicy::grade($score));
    }

    public static function grades(): array
    {
        return [[100, 'A', '4.00'], [85, 'A', '4.00'], [84.99, 'A-', '3.75'], [80, 'A-', '3.75'], [75, 'B+', '3.50'],
            [70, 'B', '3.00'], [65, 'B-', '2.75'], [60, 'C+', '2.50'], [55, 'C', '2.00'], [40, 'D', '1.00'],
            [39.99, 'E', '0.00'], [0, 'E', '0.00']];
    }

    private function fixture(): array
    {
        $student = PkpaEnrollment::create(['pkpa_program_id' => $this->publication->pkpa_program_id,
            'core_user_id' => fake()->uuid(), 'student_name_snapshot' => 'Peserta Simulasi', 'status' => 'active']);
        $users = [$this->user('penguji'), $this->user('penguji'), $this->user('pembimbing_dalam')];
        $domain = PkpaPracticeDomain::firstOrCreate(['code' => 'APT'], ['name' => 'Apotek']);
        $programDomain = PkpaProgramDomain::firstOrCreate(['pkpa_program_id' => $student->pkpa_program_id, 'practice_domain_id' => $domain->id]);
        $requirement = PkpaEnrollmentRequirement::create(['pkpa_enrollment_id' => $student->id,
            'pkpa_program_domain_id' => $programDomain->id, 'practice_domain_id' => $domain->id]);
        $assignment = $this->publication->assignments()->create(['pkpa_enrollment_id' => $student->id,
            'pkpa_enrollment_requirement_id' => $requirement->id, 'student_core_user_id' => $student->core_user_id,
            'start_date' => '2026-09-01', 'end_date' => '2026-10-01']);
        $assignment->supervisors()->create(['supervisor_type' => 'internal', 'core_user_id' => $users[2]->core_user_id]);
        [$link, $token] = app(PkpaCompreExternalService::class)->issue([
            'pkpa_program_id' => $student->pkpa_program_id, 'enrollment_ids' => [$student->id], 'exam_date' => '2026-12-29',
            'exam_label' => 'Komprehensif Tahap I', 'examiner_name' => fake()->name(), 'institution' => 'Instansi',
            'expires_at' => '2026-12-31 17:00:00',
        ], $this->coordinator);

        return [[
            'external_score_id' => $link->scores()->sole()->id,
            'internal_one' => $users[0]->id, 'internal_two' => $users[1]->id, 'chair' => $users[2]->id,
            'starts_at' => '2026-12-29T08:00',
        ], $token, $users];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'profile_completed' => true, 'core_user_id' => 260000 + User::count()]);
        $user->roles()->sync(Role::where('name', $role)->pluck('id'));

        return $user;
    }

    private function score(int $value, int $version = 1): array
    {
        return ['version' => $version, 'action' => 'submit', 'confirm' => '1', 'decision' => 'pass',
            'scores' => array_fill_keys(array_column(PkpaCompreRubric::definition()['criteria'], 'code'), $value)];
    }

    private function checks(): array
    {
        return array_fill_keys(array_keys(PkpaComprePolicy::CHECKS), '1');
    }
}
