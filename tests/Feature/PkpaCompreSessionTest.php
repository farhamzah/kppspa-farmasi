<?php

namespace Tests\Feature;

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
use App\Services\PkpaCompreExternalService;
use App\Support\PkpaComprePolicy;
use App\Support\PkpaCompreRubric;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->get(route('management.pkpa-compre.sessions.index'))->assertOk()->assertSee('Implementation Arrangement');
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $session = PkpaCompreSession::with('internalScores')->sole();
        $this->assertEquals(90, $session->starts_at->diffInMinutes($session->ends_at));
        $this->assertSame(['APT', 'PKM', 'chair'], $session->internalScores->pluck('panel_slot')->all());
        $this->assertSame($this->coordinator->id, $session->eligibility_snapshot['verified_by']);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()->assertSee('Menunggu empat nilai final');
        $this->get(route('management.pkpa-compre.sessions.invitation', $session))->assertOk()->assertSee('DRAF / BELUM DITERBITKAN')->assertDontSee($token);

        $internal = $session->internalScores->keyBy('panel_slot');
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])
            ->get(route('pkpa-compre.internal.show', $internal['PKM']))->assertNotFound();
        $this->get(route('pkpa-compre.internal.show', $internal['APT']))->assertOk()->assertSee('Apotek');
        $this->post(route('pkpa-compre.internal.save', $internal['APT']), $this->score(4))->assertSessionHasNoErrors();
        $this->actingAs($users[1])->withSession(['active_role' => 'penguji'])
            ->post(route('pkpa-compre.internal.save', $internal['PKM']), $this->score(3))->assertSessionHasNoErrors();
        $this->actingAs($users[2])->withSession(['active_role' => 'pembimbing_dalam'])
            ->post(route('pkpa-compre.internal.save', $internal['chair']), $this->score(4))->assertSessionHasNoErrors();
        $this->assertNull(PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores')));

        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect();
        $this->get(route('pkpa-compre.external.score', $session->externalScore))->assertOk()->assertSee('/ PBF')->assertSee('09:30');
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

    public function test_checklist_ownership_duplicate_slots_and_schedule_conflicts_are_enforced(): void
    {
        [$first] = $this->fixture();
        [$second] = $this->fixture();
        $url = route('management.pkpa-compre.sessions.store');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, array_replace($first, ['checks' => []]))->assertSessionHasErrors('checks.ia');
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
            'core_user_id' => fake()->uuid(), 'student_name_snapshot' => 'Mahasiswa Uji', 'status' => 'active']);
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
            'external_score_id' => $link->scores()->sole()->id, 'external_domain' => 'PBF',
            'internal_one' => $users[0]->id, 'internal_two' => $users[1]->id, 'chair' => $users[2]->id,
            'starts_at' => '2026-12-29T08:00', 'checks' => array_fill_keys(array_keys(PkpaComprePolicy::CHECKS), '1'),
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
}
