<?php

namespace Tests\Feature;

use App\Models\PkpaEnrollment;
use App\Models\PkpaInternalSupervisorEligibility;
use App\Models\PkpaPlacementActionBatch;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramSite;
use App\Models\PkpaRotationAssignment;
use App\Models\PkpaSiteAvailabilityPeriod;
use App\Models\PkpaSiteFieldSupervisor;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaEnrollmentRequirementService;
use App\Services\PkpaProgramService;
use Database\Seeders\PkpaMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Tahap04PkpaPlacementPlannerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $koordinator;
    private User $mahasiswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-02-01 12:00:00'));

        config()->set('my_pkpa.student_place_selection_enabled', false);
        $this->seed([RoleSeeder::class, PkpaMasterSeeder::class]);
        $this->admin = $this->makeUser('admin04@test.local', ['admin'], 'core-admin-04');
        $this->koordinator = $this->makeUser('koor04@test.local', ['koordinator_kp'], 'core-koor-04');
        $this->mahasiswa = $this->makeUser('mhs04@test.local', ['mahasiswa'], 'CORE-MHS-04');
    }

    public function test_plan_version_current_authorization_and_schema(): void
    {
        $program = $this->createProgram('PKPA-04-A');

        $this->assertTrue(Schema::hasTable('pkpa_placement_plans'));
        $this->assertTrue(Schema::hasTable('pkpa_rotation_assignments'));
        $this->assertTrue(Schema::hasTable('pkpa_placement_validation_issues'));

        $this->actingAs($this->mahasiswa)->withSession(['active_role' => 'mahasiswa'])
            ->post('/management/pkpa-placement-planner/plans', ['pkpa_program_id' => $program->id])
            ->assertForbidden();

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post('/management/pkpa-placement-planner/plans', ['pkpa_program_id' => $program->id, 'name' => 'Draft utama'])
            ->assertRedirect();

        $plan = PkpaPlacementPlan::firstOrFail();
        $this->assertTrue($plan->is_current);
        $this->assertSame('PROGRAM:'.$program->id, $plan->current_key);
        $this->assertSame('core-admin-04', $plan->created_by_core_user_id);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/clone", ['copy_assignments' => 1])
            ->assertRedirect();

        $clone = PkpaPlacementPlan::whereKeyNot($plan->id)->firstOrFail();
        $this->assertSame(2, $clone->version_number);
        $this->assertFalse($clone->is_current);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$clone->id}/current")
            ->assertRedirect();
        $this->assertSame(1, PkpaPlacementPlan::where('is_current', true)->count());
        $this->assertTrue($clone->fresh()->is_current);
    }

    public function test_individual_assignment_validates_site_dates_capacity_supervisors_and_requirement_status(): void
    {
        [$program, $plan, $programSite, $availability, $internal, $field] = $this->placementFixture('PKPA-04-B', capacity: 1);
        $enrollment = $this->enroll($program, 'CORE-STUDENT-04-1', '240001');
        $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();

        $payload = $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field);
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $payload)
            ->assertRedirect();

        $assignment = PkpaRotationAssignment::firstOrFail();
        $this->assertSame('valid', $assignment->status);
        $this->assertSame('planned', $requirement->fresh()->status);
        $this->assertSame(2, $assignment->supervisors()->count());
        $this->assertDatabaseHas('pkpa_master_audits', ['action' => 'rotation_assignment_created']);

        $other = $this->enroll($program, 'CORE-STUDENT-04-2', '240002');
        $otherRequirement = $other->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($otherRequirement, $programSite, $availability, $internal, $field))
            ->assertSessionHasErrors('assignment');

        $rsSite = $this->createProgramSite($program, 'RS', 'RS-04-B', 5);
        $rsRequirement = $enrollment->requirements()->where('practice_domain_id', $rsSite->practice_domain_id)->firstOrFail();
        $rsInternal = $this->internal($program, $rsSite->practice_domain_id, 'CORE-DOSEN-RS');
        $rsField = $this->field($rsSite->practice_site_id, 'CORE-FIELD-RS');
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($rsRequirement, $rsSite, $rsSite->availabilityPeriods()->first(), $rsInternal, $rsField))
            ->assertSessionHasErrors('assignment');

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->delete("/management/pkpa-rotation-assignments/{$assignment->id}")
            ->assertRedirect();
        $this->assertSoftDeleted('pkpa_rotation_assignments', ['id' => $assignment->id]);
        $this->assertSame('pending', $requirement->fresh()->status);
    }

    public function test_assignment_preserves_preceptor_name_without_a_core_account(): void
    {
        [$program, $plan, $programSite, $availability, $internal, $field] = $this->placementFixture('PKPA-04-NO-ACCOUNT', capacity: 2);
        $field->update(['core_user_id' => null, 'name_snapshot' => 'apt. Nama Preseptor Tanpa Akun']);
        $enrollment = $this->enroll($program, 'CORE-STUDENT-NO-ACCOUNT', '240088');
        $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field))
            ->assertSessionHasNoErrors();
        $record = PkpaRotationAssignment::firstOrFail()->supervisors()->where('supervisor_type', 'field')->firstOrFail();
        $this->assertNull($record->core_user_id);
        $this->assertSame('apt. Nama Preseptor Tanpa Akun', $record->name_snapshot);
    }

    public function test_draft_assignment_can_wait_for_preceptor_and_plan_can_be_locked_with_warning(): void
    {
        [$program, $plan, $programSite, $availability, $internal] = $this->placementFixture('PKPA-04-PRESEPTOR', capacity: 2);
        $enrollment = $this->enroll($program, 'CORE-STUDENT-04-PRESEPTOR', '240099');
        $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();
        $payload = $this->assignmentPayload($requirement, $programSite, $availability, $internal, $this->field($programSite->practice_site_id, 'CORE-FIELD-UNUSED'));
        unset($payload['site_field_supervisor_id']);

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $payload)
            ->assertRedirect();

        $assignment = PkpaRotationAssignment::firstOrFail();
        $this->assertSame('needs_attention', $assignment->status);
        $this->assertCount(1, $assignment->supervisors);

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/validate")
            ->assertRedirect();
        $this->assertDatabaseHas('pkpa_placement_validation_issues', ['issue_code' => 'FIELD_SUPERVISOR_MISSING', 'severity' => 'warning']);
        $this->assertSame('error', $plan->fresh()->validation_status, 'Fixture ini sengaja belum mengisi seluruh requirement.');
        $plan->update(['validation_status' => 'warning']);

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/publication-lock")
            ->assertRedirect();
        $this->assertSame('locked', $plan->fresh()->status);
    }

    public function test_csv_import_previews_then_creates_a_new_draft_plan_without_preceptors(): void
    {
        [$program, $sourcePlan, $programSite, $availability, $internal] = $this->placementFixture('PKPA-04-CSV', capacity: 2, domainCode: 'PBF');
        $programSite->practiceSite->update(['name' => 'PT. Alida']);
        $this->enroll($program, 'CORE-STUDENT-04-CSV', '240199');
        $sourcePlan->update(['status' => 'locked', 'validation_status' => 'valid']);
        Storage::fake('local');
        Storage::disk('local')->put('imports/placement.csv', implode("\n", [
            'nim,nama_mahasiswa,nama_wahana,jenis_wahana,tanggal_mulai,tanggal_selesai,pembimbing_dalam,preseptor,catatan',
            '240199,Mahasiswa CORE-STUDENT-04-CSV,PT. Alida Bandung,PBF,2026-02-01,2026-02-28,'.($internal->name_snapshot).',,',
        ]));

        $this->artisan('pkpa:import-placement-csv', [
            'file' => 'imports/placement.csv',
            '--source-plan' => $sourcePlan->id,
        ])->assertExitCode(0);
        $this->assertSame(1, PkpaPlacementPlan::count());
        $this->assertSame(0, PkpaRotationAssignment::count());

        $this->artisan('pkpa:import-placement-csv', [
            'file' => 'imports/placement.csv',
            '--source-plan' => $sourcePlan->id,
            '--apply' => true,
        ])->assertExitCode(0);

        $importedPlan = PkpaPlacementPlan::whereKeyNot($sourcePlan->id)->firstOrFail();
        $assignment = PkpaRotationAssignment::where('pkpa_placement_plan_id', $importedPlan->id)->firstOrFail();
        $this->assertSame('draft', $importedPlan->status);
        $this->assertTrue($importedPlan->is_current);
        $this->assertSame('needs_attention', $assignment->status);
        $this->assertCount(1, $assignment->supervisors);
    }

    public static function industryMasterStates(): array
    {
        return ['existing' => [true], 'empty' => [false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('industryMasterStates')]
    public function test_industry_roster_uses_safa_nim_and_is_repeatable_without_overwriting_existing_work(bool $existingMasters): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-01 12:00:00'));
        [$program, $plan] = $this->basicPlan('PKPA-2026-G1');
        $program->update(['start_date' => '2026-01-01', 'end_date' => '2027-12-31']);
        $handle = fopen(database_path('data/pkpa-industri-2027.csv'), 'r');
        $headers = fgetcsv($handle);
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) $rows[] = array_combine($headers, $values);
        fclose($handle);
        $this->assertCount(36, $rows);
        $supervisors = array_column($rows, 'pembimbing_dalam', 'nama_mahasiswa');
        foreach (['Aditya Maulana Akbar', 'Jingga Damayanti Iskandar'] as $student) {
            $this->assertSame('apt. Lina Aliyani Mardiana, S.Si., M.Farm.', $supervisors[$student]);
        }
        foreach (['Siti Hardianti', 'Wilda Fauziah'] as $student) {
            $this->assertSame('apt. Neni Sri Gunarti, S.Farm., M.Si.', $supervisors[$student]);
        }
        $this->assertSame(['2027-01-04'], array_values(array_unique(array_column($rows, 'tanggal_mulai'))));
        $this->assertSame(['2027-02-18'], array_values(array_unique(array_column($rows, 'tanggal_selesai'))));
        $this->assertCount(5, array_unique(array_column($rows, 'nama_wahana')));
        $domain = PkpaPracticeDomain::where('code', 'IND')->sole();
        foreach (array_unique(array_column($rows, 'nama_wahana')) as $index => $name) {
            if (! $existingMasters) continue;
            $site = $this->createProgramSite($program, 'IND', 'IND-TEST-'.$index, 40);
            $site->practiceSite->update(['name' => $name === 'PT. Holistic Bio Medicine' ? 'PT. Holistic Purwakarta' : $name, 'cooperation_end_date' => '2027-12-31']);
            $site->availabilityPeriods()->update(['start_date' => '2027-01-04', 'end_date' => '2027-02-18']);
        }
        foreach (array_unique(array_column($rows, 'pembimbing_dalam')) as $index => $name) {
            $this->internal($program, $domain->id, 'DOSEN-IND-'.$index)
                ->update(['name_snapshot' => $name, 'effective_end_date' => '2027-12-31']);
        }
        foreach ($rows as $index => $row) {
            $nim = $row['nama_mahasiswa'] === 'Iqbal Abdul Wahid' ? '26416248901034' : $row['nim'];
            $name = match ($row['nama_mahasiswa']) {
                'Andina Sahara Agusti' => 'Andina Sahara Agustin',
                'Novi Elissa Nurhasanah' => 'Novi Elisa Nurhasanah',
                'Muhammad Firmansyah' => 'Muhamad Firmansyah',
                'Tri Wahyunitas Pardede' => 'Tri Wahyunityas Pardede',
                default => $row['nama_mahasiswa'],
            };
            $this->enroll($program, 'STUDENT-IND-'.$index, $nim)->update(['student_name_snapshot' => $name]);
        }
        Storage::fake('local');
        $args = ['--actor' => $this->koordinator->email];
        if (! $existingMasters) {
            $eligibility = PkpaInternalSupervisorEligibility::where('practice_domain_id', $domain->id)->firstOrFail();
            $eligibility->update(['status' => 'inactive']);
            $this->artisan('pkpa:import-industri-2027', $args + ['--apply' => true])->assertFailed();
            $this->assertSame(0, PkpaPracticeSite::where('practice_domain_id', $domain->id)->count());
            $this->assertDatabaseCount('pkpa_rotation_assignments', 0);
            $this->assertDatabaseCount('pkpa_placement_plans', 1);
            $eligibility->update(['status' => 'active']);
        }
        $this->artisan('pkpa:import-industri-2027', $args)->assertSuccessful();
        $this->assertSame($existingMasters ? 5 : 0, PkpaPracticeSite::where('practice_domain_id', $domain->id)->count());
        $this->assertDatabaseCount('pkpa_rotation_assignments', 0);
        $this->assertDatabaseCount('pkpa_placement_plans', 1);
        $this->artisan('pkpa:import-industri-2027', $args + ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseHas('pkpa_practice_sites', ['name' => 'PT. Holistic Bio Medicine']);
        $this->assertDatabaseMissing('pkpa_practice_sites', ['name' => 'PT. Holistic Purwakarta']);
        $this->assertDatabaseCount('pkpa_rotation_assignments', 36);
        $this->assertSame(5, PkpaPracticeSite::where('practice_domain_id', $domain->id)->count());
        if (! $existingMasters) {
            $this->assertSame(36, (int) PkpaSiteAvailabilityPeriod::sum('maximum_students'));
            $this->assertSame(0, PkpaPracticeSite::whereNotNull('cooperation_end_date')->count());
        }
        $this->assertDatabaseCount('pkpa_placement_plans', 2);
        $this->assertSame('26416248901034', PkpaEnrollment::where('student_name_snapshot', 'Iqbal Abdul Wahid')->sole()->student_number);
        $this->assertSame('26416248901035', PkpaEnrollment::where('student_name_snapshot', 'Nurulita Rahayu')->sole()->student_number);
        $current = $program->placementPlans()->where('is_current', true)->sole();
        $assignment = $current->assignments()->first();
        $this->assertStringContainsString('kontak preseptor/CP:', $assignment->notes);
        $this->assertStringContainsString('Akun preseptor belum terhubung', $assignment->notes);
        $this->assertDatabaseCount('pkpa_site_field_supervisors', 0);
        $this->assertDatabaseCount('pkpa_placement_publications', 0);
        $this->artisan('pkpa:import-industri-2027', $args + ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('pkpa_placement_plans', 2);
        if (! $existingMasters) $this->assertIndustryPublicationPreservesOldData($program, $current);
        $assignment->update(['notes' => 'Catatan koordinator jangan ditimpa']);
        $this->artisan('pkpa:import-industri-2027', $args + ['--apply' => true])->assertFailed();
        $this->assertSame('Catatan koordinator jangan ditimpa', $assignment->fresh()->notes);
        $this->assertDatabaseCount('pkpa_placement_plans', 2);
    }

    private function assertIndustryPublicationPreservesOldData(PkpaProgram $program, PkpaPlacementPlan $plan): void
    {
        config()->set(['my_pkpa.publication_enabled' => true, 'my_pkpa.rotation_operations_enabled' => true, 'my_pkpa.assessment_enabled' => false]);
        $source = \App\Models\PkpaPlacementPublication::create([
            'pkpa_program_id' => $program->id, 'pkpa_placement_plan_id' => $plan->id,
            'publication_number' => 1, 'code' => 'IND-TEST-OLD', 'title' => 'Jadwal lama',
            'status' => 'published', 'is_current' => true, 'current_key' => 'PROGRAM:'.$program->id,
        ]);
        $enrollment = PkpaEnrollment::where('pkpa_program_id', $program->id)->firstOrFail();
        $requirement = $enrollment->requirements()->whereHas('practiceDomain', fn ($q) => $q->where('code', 'APT'))->firstOrFail();
        $site = $this->createProgramSite($program, 'APT', 'OLD-APT', 40);
        $old = $source->assignments()->create([
            'pkpa_enrollment_id' => $enrollment->id, 'pkpa_enrollment_requirement_id' => $requirement->id,
            'practice_domain_id' => $requirement->practice_domain_id, 'practice_site_id' => $site->practice_site_id,
            'program_site_id' => $site->id, 'student_core_user_id' => $enrollment->core_user_id,
            'start_date' => '2026-09-01', 'end_date' => '2026-10-02', 'notes' => 'Data lama jangan berubah',
        ]);
        $old->supervisors()->create(['supervisor_type' => 'internal', 'core_user_id' => $this->koordinator->core_user_id, 'name_snapshot' => 'Dosen lama', 'status' => 'assigned']);
        app(\App\Services\PkpaRotationRunService::class)->createFromPublication($source, $this->koordinator);
        $before = $old->fresh()->toArray();
        $runtime = \App\Models\PkpaRotationRun::orderBy('id')->get()->toArray();
        $args = ['--plan' => $plan->id, '--actor' => $this->koordinator->email];
        $this->artisan('pkpa:publish-industri-2027', array_replace($args, ['--actor' => $this->admin->email, '--apply' => true]))->assertFailed();
        $exit = \Illuminate\Support\Facades\Artisan::call('pkpa:publish-industri-2027', $args);
        $this->assertSame(0, $exit, \Illuminate\Support\Facades\Artisan::output());
        $this->assertDatabaseCount('pkpa_placement_publications', 1);
        $this->assertSame($runtime, \App\Models\PkpaRotationRun::orderBy('id')->get()->toArray());
        $capacity = PkpaSiteAvailabilityPeriod::whereHas('programSite.practiceDomain', fn ($q) => $q->where('code', 'IND'))->firstOrFail();
        $maximum = $capacity->maximum_students;
        $capacity->update(['maximum_students' => 0]);
        $this->artisan('pkpa:publish-industri-2027', $args + ['--apply' => true])->assertFailed();
        $this->assertTrue($source->fresh()->is_current);
        $capacity->update(['maximum_students' => $maximum]);
        $old->update(['start_date' => '2027-01-04', 'end_date' => '2027-01-10']);
        $this->artisan('pkpa:publish-industri-2027', $args + ['--apply' => true])->assertFailed();
        $this->assertTrue($source->fresh()->is_current);
        $old->update(['start_date' => '2026-09-01', 'end_date' => '2026-10-02']);
        $exit = \Illuminate\Support\Facades\Artisan::call('pkpa:publish-industri-2027', $args + ['--apply' => true]);
        $this->assertSame(0, $exit, \Illuminate\Support\Facades\Artisan::output());
        $current = \App\Models\PkpaPlacementPublication::where('is_current', true)->sole();
        $this->assertSame(37, $current->assignments()->count());
        $this->assertSame($before, $old->fresh()->toArray());
        $this->assertSame($runtime, \App\Models\PkpaRotationRun::whereIn('id', array_column($runtime, 'id'))->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('pkpa_rotation_runs', 37);
        $this->assertSame('Data lama jangan berubah', $current->assignments()->where('pkpa_enrollment_requirement_id', $requirement->id)->sole()->notes);
        app(\App\Services\PkpaPlacementNotificationService::class)->createPublicationNotifications($current, 'placement_industry_2027_published');
        $this->assertSame(0, \App\Models\PkpaNotificationDelivery::where('recipient_core_user_id', $this->koordinator->core_user_id)->count());
        $this->assertSame(0, \App\Models\PkpaNotificationDelivery::whereNull('recipient_core_user_id')->count());
        $this->artisan('pkpa:publish-industri-2027', $args + ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('pkpa_placement_publications', 2);
        $this->assertDatabaseCount('pkpa_rotation_runs', 37);
    }

    public function test_name_based_csv_rejects_ambiguous_names_and_duplicate_rows_without_changes(): void
    {
        [$program, $plan, $site, , $internal] = $this->placementFixture('PKPA-CSV-NAME', domainCode: 'IND');
        $site->practiceSite->update(['name' => 'Industri Contoh']);
        $first = $this->enroll($program, 'NAME-FIRST', '1001');
        $first->update(['student_name_snapshot' => 'Nama Sama']);
        $second = $this->enroll($program, 'NAME-SECOND', '1002');
        $second->update(['student_name_snapshot' => 'Nama Sama']);
        Storage::fake('local');
        $header = 'nim,nama_mahasiswa,nama_wahana,jenis_wahana,tanggal_mulai,tanggal_selesai,pembimbing_dalam,preseptor,catatan';
        $row = '1002,Nama Sama,Industri Contoh,IND,2026-02-01,2026-02-28,'.$internal->name_snapshot.',,';
        Storage::disk('local')->put('imports/names.csv', $header."\n".$row);
        $args = ['file' => 'imports/names.csv', '--source-plan' => $plan->id, '--by-name' => true, '--apply' => true];
        $this->artisan('pkpa:import-placement-csv', $args)->assertFailed();
        $second->update(['student_name_snapshot' => 'Nama Berbeda']);
        Storage::disk('local')->put('imports/names.csv', $header."\n".$row."\n".$row);
        $this->artisan('pkpa:import-placement-csv', $args)->assertFailed();
        $this->assertDatabaseCount('pkpa_placement_plans', 1);
        $this->assertDatabaseCount('pkpa_rotation_assignments', 0);
        Storage::disk('local')->put('imports/names.csv', $header."\n".$row);
        $this->artisan('pkpa:import-placement-csv', $args)->assertSuccessful();
        $this->assertSame($first->id, PkpaRotationAssignment::sole()->pkpa_enrollment_id);
    }

    public function test_government_assignment_uses_single_choose_one_requirement_option(): void
    {
        [$program, $plan] = $this->basicPlan('PKPA-04-C');
        $programSite = $this->createProgramSite($program, 'PEM', 'PEM-04-C', 4);
        $availability = $programSite->availabilityPeriods()->first();
        $internal = $this->internal($program, $programSite->practice_domain_id, 'CORE-DOSEN-PEM');
        $field = $this->field($programSite->practice_site_id, 'CORE-FIELD-PEM');
        $enrollment = $this->enroll($program, 'CORE-STUDENT-04-3', '240003');
        $requirement = $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->firstOrFail();

        $this->assertSame('choose_one', $requirement->selection_mode);
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field))
            ->assertRedirect();

        $this->assertSame(1, $enrollment->requirements()->where('practice_domain_id', $programSite->practice_domain_id)->count());
        $this->assertSame($programSite->practice_domain_option_id, $requirement->fresh()->selected_practice_domain_option_id);
    }

    public function test_bulk_preview_apply_undo_validation_export_and_lock_guard(): void
    {
        [$program, $plan, $programSite, $availability, $internal, $field] = $this->placementFixture('PKPA-04-D', capacity: 5);
        $first = $this->enroll($program, 'CORE-STUDENT-04-4', '240004');
        $second = $this->enroll($program, 'CORE-STUDENT-04-5', '240005');
        $domainId = $programSite->practice_domain_id;

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/bulk-preview", [
                'practice_domain_id' => $domainId,
                'pkpa_program_site_id' => $programSite->id,
                'pkpa_site_availability_period_id' => $availability->id,
                'start_date' => '2026-02-01',
                'end_date' => '2026-02-28',
                'internal_supervisor_eligibility_id' => $internal->id,
                'site_field_supervisor_id' => $field->id,
                'enrollment_ids' => [$first->id, $second->id],
            ])->assertRedirect();

        $batch = PkpaPlacementActionBatch::with('items')->firstOrFail();
        $this->assertSame(0, PkpaRotationAssignment::count(), 'Preview tidak boleh mengubah database assignment.');
        $this->assertSame(2, $batch->items->where('result_status', 'valid')->count());

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-batches/{$batch->id}/apply")
            ->assertRedirect();
        $this->assertSame(2, PkpaRotationAssignment::count());

        $this->actingAs($this->koordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post("/management/pkpa-placement-batches/{$batch->id}/undo")
            ->assertRedirect();
        $this->assertSame(0, PkpaRotationAssignment::query()->whereNull('deleted_at')->count());

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/validate")
            ->assertRedirect();
        $this->assertSame('needs_revision', $plan->fresh()->status);
        $this->assertDatabaseHas('pkpa_placement_validation_issues', ['issue_code' => 'ASSIGNMENT_MISSING']);

        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->get("/management/pkpa-placement-plans/{$plan->id}/export")
            ->assertOk()
            ->assertHeader('content-disposition');

        $plan->update(['status' => 'locked', 'validation_status' => 'valid']);
        $requirement = $first->requirements()->where('practice_domain_id', $domainId)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post("/management/pkpa-placement-plans/{$plan->id}/assignments", $this->assignmentPayload($requirement, $programSite, $availability, $internal, $field))
            ->assertSessionHasErrors('plan');
    }

    public function test_options_endpoint_filters_sites_availability_and_supervisors_by_domain(): void
    {
        [$program, $plan, $programSite, $availability, $internal, $field] = $this->placementFixture('PKPA-04-E', capacity: 3);
        $otherSite = $this->createProgramSite($program, 'RS', 'RS-PKPA-04-E', 2);
        $otherInternal = $this->internal($program, $otherSite->practice_domain_id, 'CORE-DOSEN-RS-04-E');
        $otherField = $this->field($otherSite->practice_site_id, 'CORE-FIELD-RS-04-E');

        $response = $this->actingAs($this->admin)
            ->withSession(['active_role' => 'admin'])
            ->getJson("/management/pkpa-placement-plans/{$plan->id}/options?practice_domain_id={$programSite->practice_domain_id}")
            ->assertOk();

        $response->assertJsonPath('program_sites.0.id', $programSite->id);
        $response->assertJsonMissing(['id' => $otherSite->id]);
        $response->assertJsonPath('program_sites.0.availability.0.id', $availability->id);
        $response->assertJsonPath('program_sites.0.field_supervisors.0.id', $field->id);
        $response->assertJsonMissing(['id' => $otherField->id]);
        $response->assertJsonPath('internal_supervisors.0.id', $internal->id);
        $response->assertJsonMissing(['id' => $otherInternal->id]);

        $this->actingAs($this->admin)
            ->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-placement-planner?program_id='.$program->id.'&plan_id='.$plan->id)
            ->assertOk()
            ->assertSee($field->name_snapshot);
    }

    public function test_planner_defaults_to_name_sort_and_supports_search_and_custom_sort(): void
    {
        [$program, $plan] = $this->basicPlan('PKPA-04-F');
        $zahra = $this->enroll($program, 'CORE-STUDENT-04-6', '240010');
        $alya = $this->enroll($program, 'CORE-STUDENT-04-7', '240002');
        $zahra->update(['student_name_snapshot' => 'Zahra Nabila']);
        $alya->update(['student_name_snapshot' => 'Alya Putri']);

        $this->actingAs($this->admin)
            ->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-placement-planner?program_id='.$program->id.'&plan_id='.$plan->id)
            ->assertOk()
            ->assertSeeInOrder(['Alya Putri', 'Zahra Nabila']);

        $this->actingAs($this->admin)
            ->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-placement-planner?program_id='.$program->id.'&plan_id='.$plan->id.'&q=Alya')
            ->assertOk()
            ->assertSee('Alya Putri')
            ->assertDontSee('Zahra Nabila');

        $this->actingAs($this->admin)
            ->withSession(['active_role' => 'admin'])
            ->get('/management/pkpa-placement-planner?program_id='.$program->id.'&plan_id='.$plan->id.'&sort=npm_desc')
            ->assertOk()
            ->assertSeeInOrder(['240010', '240002']);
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
        $program->domains()->update(['duration_value' => 4, 'duration_unit' => 'weeks', 'minimum_effective_days' => 4]);

        return $program->refresh();
    }

    private function basicPlan(string $code): array
    {
        $program = $this->createProgram($code);
        $this->actingAs($this->admin)->withSession(['active_role' => 'admin'])
            ->post('/management/pkpa-placement-planner/plans', ['pkpa_program_id' => $program->id, 'name' => 'Draft '.$code])
            ->assertRedirect();

        return [$program, PkpaPlacementPlan::where('pkpa_program_id', $program->id)->firstOrFail()];
    }

    private function placementFixture(string $code, int $capacity = 8, string $domainCode = 'APT'): array
    {
        [$program, $plan] = $this->basicPlan($code);
        $programSite = $this->createProgramSite($program, $domainCode, $domainCode.'-'.$code, $capacity);
        $availability = $programSite->availabilityPeriods()->firstOrFail();
        $internal = $this->internal($program, $programSite->practice_domain_id, 'CORE-DOSEN-'.$code);
        $field = $this->field($programSite->practice_site_id, 'CORE-FIELD-'.$code);

        return [$program, $plan, $programSite, $availability, $internal, $field];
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
            'name' => 'Tempat '.$siteCode,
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
            'end_date' => '2026-03-31',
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
            'student_name_snapshot' => 'Mahasiswa '.$npm,
            'core_account_status_snapshot' => 'active',
            'status' => 'active',
            'created_by_core_user_id' => $this->admin->core_user_id,
            'updated_by_core_user_id' => $this->admin->core_user_id,
        ]);
        app(PkpaEnrollmentRequirementService::class)->ensureRequirements($enrollment, $this->admin);

        return $enrollment->fresh('requirements');
    }

    private function assignmentPayload($requirement, PkpaProgramSite $programSite, PkpaSiteAvailabilityPeriod $availability, PkpaInternalSupervisorEligibility $internal, PkpaSiteFieldSupervisor $field): array
    {
        return [
            'pkpa_enrollment_requirement_id' => $requirement->id,
            'pkpa_program_site_id' => $programSite->id,
            'pkpa_site_availability_period_id' => $availability->id,
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
            'internal_supervisor_eligibility_id' => $internal->id,
            'site_field_supervisor_id' => $field->id,
        ];
    }
}
