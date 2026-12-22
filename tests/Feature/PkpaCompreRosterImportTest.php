<?php

namespace Tests\Feature;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaEnrollmentRequirement;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramDomain;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaCompreRosterImportService;
use App\Services\PkpaCompreScheduleService;
use App\Support\PkpaComprePolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class PkpaCompreRosterImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_official_roster_atomically_and_keeps_all_sessions_drafts(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(10, 0));
        $this->seed(RoleSeeder::class);
        $coordinator = $this->user('Koordinator Simulasi', 'koordinator_kp');
        $document = $this->document();
        $import = app(PkpaCompreRosterImportService::class);
        $nameKey = new ReflectionMethod($import, 'nameKey');
        $program = PkpaProgram::create(['code' => 'PKPA-2026-G1', 'name' => 'PKPA Simulasi']);
        $plan = PkpaPlacementPlan::create(['pkpa_program_id' => $program->id, 'code' => 'PLAN-SIM', 'name' => 'Plan', 'version_number' => 1, 'status' => 'locked']);
        $publication = PkpaPlacementPublication::create(['pkpa_program_id' => $program->id, 'pkpa_placement_plan_id' => $plan->id,
            'code' => 'PUB-SIM', 'title' => 'Publish', 'publication_number' => 1, 'status' => 'published', 'is_current' => true]);
        $domain = PkpaPracticeDomain::create(['code' => 'APT', 'name' => 'Apotek']);
        $programDomain = PkpaProgramDomain::create(['pkpa_program_id' => $program->id, 'practice_domain_id' => $domain->id]);
        $people = [];
        foreach ($document['sessions'] as $row) {
            foreach (['chair', 'internal_1', 'internal_2'] as $slot) {
                $key = $nameKey->invoke($import, $row[$slot]);
                $people[$key] ??= $this->user($row[$slot], 'pembimbing_dalam');
            }
            $student = PkpaEnrollment::create(['pkpa_program_id' => $program->id, 'core_user_id' => 'SIM-'.PkpaEnrollment::count(),
                'student_number' => $row['nim'], 'student_name_snapshot' => $row['student'], 'status' => 'active']);
            $requirement = PkpaEnrollmentRequirement::create(['pkpa_enrollment_id' => $student->id,
                'pkpa_program_domain_id' => $programDomain->id, 'practice_domain_id' => $domain->id]);
            $assignment = $publication->assignments()->create(['pkpa_enrollment_id' => $student->id,
                'pkpa_enrollment_requirement_id' => $requirement->id, 'student_core_user_id' => $student->core_user_id,
                'start_date' => '2026-09-01', 'end_date' => '2026-12-17']);
            $assignment->supervisors()->create([
                'supervisor_type' => 'internal', 'core_user_id' => $people[$nameKey->invoke($import, $row['chair'])]->core_user_id,
                'name_snapshot' => $row['chair'],
            ]);
        }
        $schedule = app(PkpaCompreScheduleService::class);
        $changedDisplayName = $people[$nameKey->invoke($import, $document['sessions'][0]['chair'])];
        $changedDisplayName->update(['name' => 'Nama tampilan akun yang berbeda']);
        $input = tempnam(sys_get_temp_dir(), 'pkpa-compre-');
        try {
            file_put_contents($input, json_encode($document, JSON_THROW_ON_ERROR));
            $this->artisan('pkpa:import-compre-2026', ['file' => $input, '--actor' => $coordinator->email])
                ->expectsOutput('Preview lulus. Belum ada perubahan. Gunakan --apply setelah diperiksa.')->assertSuccessful();
        } finally {
            unlink($input);
        }
        $this->assertDatabaseCount('pkpa_compre_sessions', 0);
        $this->assertDatabaseCount('pkpa_compre_examiner_links', 0);
        $ambiguous = $this->user($document['sessions'][0]['chair'], 'penguji');
        try {
            $import->run($document, $schedule, $coordinator, true);
            $this->fail('Expected ambiguous account rejection.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('lebih dari satu akun PKPA aktif', $e->getMessage());
        }
        $this->assertDatabaseCount('pkpa_compre_sessions', 0);
        $ambiguous->update(['status' => 'inactive']);
        $invalid = $document;
        $invalid['sessions'][1]['room'] = $document['sessions'][0]['room'];
        try {
            $import->run($invalid, $schedule, $coordinator, true);
            $this->fail('Expected room collision rejection.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bentrok', $e->getMessage());
        }
        $this->assertDatabaseCount('pkpa_compre_sessions', 0);
        $this->assertDatabaseCount('pkpa_compre_examiner_links', 0);
        $this->assertSame(['total' => 36, 'existing' => 0, 'new' => 36], $import->run($document, $schedule, $coordinator, true));
        $this->assertSame(36, PkpaCompreSession::where('external_domain', PkpaComprePolicy::ALL_DOMAINS)->count());
        $this->assertSame(0, PkpaCompreSession::verified()->count());
        $this->assertSame(12, PkpaCompreExaminerLink::count());
        $this->assertSame(144, PkpaCompreExternalScore::count());
        $this->assertSame(['total' => 36, 'existing' => 36, 'new' => 0], $import->run($document, $schedule, $coordinator, true));
        $this->assertSame(36, PkpaCompreSession::count());
    }

    protected function document(): array
    {
        $times = [
            ['08:00', '09:30'], ['09:30', '11:00'], ['11:00', '12:30'], ['13:30', '15:00'], ['15:00', '16:30'],
        ];
        $rows = [];
        foreach (['2026-12-29', '2026-12-30'] as $date) {
            for ($index = 0; $index < 18; $index++) {
                $room = ($index % 4) + 1;
                [$start, $end] = $times[intdiv($index, 4)];
                $rows[] = [
                    'date' => $date, 'no' => $index + 1, 'room' => 'Ruang '.$room, 'start' => $start, 'end' => $end,
                    'nim' => (string) (26000000000000 + count($rows)), 'student' => 'Peserta Simulasi '.count($rows),
                    'chair' => 'Ketua Simulasi '.$room, 'internal_1' => 'Penguji Satu '.$room,
                    'internal_2' => 'Penguji Dua '.$room, 'external' => 'Penguji Eksternal '.($index % 6),
                ];
            }
        }

        return ['program_id' => 1, 'sources' => ['409/D/A/2026', '410/D/A/2026'], 'sessions' => $rows];
    }

    private function user(string $name, string $role): User
    {
        $user = User::factory()->create(['name' => $name, 'status' => 'active', 'core_user_id' => 260000 + User::count()]);
        $user->roles()->sync(Role::where('name', $role)->pluck('id'));

        return $user;
    }
}
