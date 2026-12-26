<?php

namespace Tests\Feature;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreScoreEvent;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaProgram;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaCompreExternalService;
use App\Support\PkpaComprePolicy;
use App\Support\PkpaCompreRubric;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PkpaCompreExternalAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private PkpaProgram $program;

    private PkpaEnrollment $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->coordinator = User::factory()->create(['core_user_id' => 260001, 'status' => 'active', 'profile_completed' => true]);
        $this->coordinator->roles()->sync(Role::where('name', 'koordinator_kp')->pluck('id'));
        $this->program = PkpaProgram::create(['code' => 'COMPRE-2026', 'name' => 'Program Kompre', 'status' => 'active']);
        $this->student = PkpaEnrollment::create(['pkpa_program_id' => $this->program->id, 'core_user_id' => 'COMPRE-STUDENT', 'student_name_snapshot' => 'Mahasiswa Satu', 'student_number' => '260001', 'status' => 'active']);
    }

    private function assignment(): array
    {
        [$link, $token] = app(PkpaCompreExternalService::class)->issue($this->assignmentData(), $this->coordinator);
        $start = $link->exam_date->copy()->setTime(8, 0);
        PkpaCompreSession::create([
            'pkpa_enrollment_id' => $this->student->id, 'external_score_id' => $link->scores()->sole()->id,
            'stage' => 'T'.$link->id, 'external_domain' => PkpaComprePolicy::ALL_DOMAINS,
            'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(PkpaComprePolicy::DURATION),
            'room' => 'Ruang Sidang Gedung B', 'created_by' => $this->coordinator->id,
            'eligibility_snapshot' => ['verified_at' => now()->toIso8601String()],
        ]);

        return [$link, $token];
    }

    public function test_invitation_drafts_can_be_created_from_existing_schedules_without_changing_scores(): void
    {
        [$link, $token] = $this->assignment();
        $session = PkpaCompreSession::where('external_score_id', $link->scores()->sole()->id)->sole();
        $session->update(['stage' => 'I', 'eligibility_snapshot' => []]);
        $url = route('management.pkpa-compre.invitation-drafts.store');
        $this->post($url, ['program_id' => $this->program->id])->assertRedirectToRoute('login');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post($url, ['program_id' => $this->program->id])->assertRedirect();
        $draft = \App\Models\PkpaCompreInvitationDraft::sole();
        $this->assertSame('Mahasiswa Satu', $draft->schedule_snapshot['sessions'][0]['student']);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))
            ->assertOk()->assertSee('Draf - belum diajukan')->assertSee('logo-ubp-karawang.png')
            ->assertSee('Cetak / Simpan PDF')->assertSee($token)->assertSee('data-assessment-qr', false)
            ->assertSee('bukan validasi surat');
        $this->post($url, ['program_id' => $this->program->id])->assertRedirect();
        $this->assertDatabaseCount('pkpa_compre_invitation_drafts', 1);
        $this->assertSame($token, $link->fresh()->share_token);
        $this->assertNull($link->scores()->sole()->total);
        $session->update(['eligibility_snapshot' => ['verified_at' => now()->toIso8601String()]]);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))
            ->assertOk()->assertSee('Jadwal tampil')->assertDontSee('Draf - belum diajukan');
        $link->update(['expires_at' => now()->subMinute()]);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))->assertOk()->assertDontSee($token);
        $link->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))->assertOk()->assertDontSee($token);
        $link->update(['revoked_at' => null, 'examiner_name' => 'Penguji berbeda']);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))->assertOk()->assertDontSee($token);
    }

    public function test_replacing_link_returns_to_examiner_even_when_previous_url_is_avatar(): void
    {
        [$link, $token] = $this->assignment();
        $show = route('management.pkpa-compre.show', $link);
        $replace = route('management.pkpa-compre.replace', $link);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->from('/profile/core-avatar?viewer=1')
            ->post($replace, ['reason' => 'Bagikan', 'expires_at' => now()->addDays(8)->toDateTimeString()])
            ->assertRedirect($show);
        $newToken = $link->fresh()->share_token;
        $this->assertNotSame($token, $newToken);
        $this->get($show)->assertOk()->assertSee($newToken);
        $this->get($show)->assertOk()->assertSee($newToken);
        $this->from('/profile/core-avatar?viewer=1')->post($replace, ['reason' => ''])
            ->assertRedirect($show)->assertSessionHasErrors(['reason', 'expires_at']);
        $this->assertSame($newToken, $link->fresh()->share_token);
    }

    public function test_coordinator_can_copy_links_without_reissuing_or_changing_scores(): void
    {
        [$link, $token] = $this->assignment();
        $this->assertSame($token, $link->fresh()->share_token);
        $this->assertNotSame($token, $link->fresh()->getRawOriginal('share_token'));
        $this->assertArrayNotHasKey('share_token', $link->toArray());
        $before = $link->scores()->sole()->toArray();
        $url = route('management.pkpa-compre.index', ['program_id' => $this->program->id]);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get($url)->assertOk()->assertSee('Salin tautan')->assertSee('Salin pesan WA')
            ->assertSee(route('pkpa-compre.external.open', $token));
        $this->assertSame($before, $link->scores()->sole()->toArray());
        $this->assertSame($token, $link->fresh()->share_token);
        $link->update(['share_token' => null]);
        $this->get($url)->assertOk()->assertSee('Tautan lama tidak tersimpan')->assertDontSee($token);
        $replacement = app(PkpaCompreExternalService::class)->changeLink($link, $this->coordinator, 'Ganti untuk dibagikan', now()->addDays(8)->toDateTimeString());
        $this->assertSame($replacement, $link->fresh()->share_token);
        $this->get($url)->assertOk()->assertSee($replacement)->assertDontSee($token);
        app(PkpaCompreExternalService::class)->changeLink($link, $this->coordinator, 'Cabut');
        $this->assertNull($link->fresh()->shareUrl());
        $this->get($url)->assertOk()->assertDontSee($replacement);
    }

    private function assignmentData(): array
    {
        return ['pkpa_program_id' => $this->program->id, 'exam_label' => 'Komprehensif Tahap I', 'exam_date' => now()->addDay()->toDateString(),
            'examiner_name' => 'Penguji Eksternal', 'institution' => 'Instansi Penguji', 'expires_at' => now()->addDays(7)->toDateTimeString(), 'enrollment_ids' => [$this->student->id]];
    }

    private function payload(int $version = 1): array
    {
        return ['version' => $version, 'action' => 'submit', 'confirm' => '1', 'decision' => 'pass', 'strengths' => 'Analisis baik',
            'scores' => array_fill_keys(array_column(PkpaCompreRubric::definition()['criteria'], 'code'), 4)];
    }

    private function enter(string $token): void
    {
        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect(route('pkpa-compre.external.index'));
    }

    public function test_coordinator_issues_hashed_link_without_creating_accounts_and_can_review_it(): void
    {
        $users = User::count();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post(route('management.pkpa-compre.store'), $this->assignmentData())->assertRedirect()->assertSessionHas('issued_link');
        $link = PkpaCompreExaminerLink::firstOrFail();
        $token = basename(session('issued_link'));
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertSame($users, User::count());
        $this->assertStringNotContainsString($token, json_encode(PkpaCompreScoreEvent::all()));
        $this->assertStringNotContainsString('token_hash', $link->toJson());
        $this->get(route('management.pkpa-compre.index'))->assertOk()->assertSee('Penguji Eksternal');
        $this->get(route('management.pkpa-compre.show', $link))->assertOk()->assertSee('Mahasiswa Satu');
    }

    public function test_guest_uses_link_without_account_and_only_sees_assigned_students(): void
    {
        [$link, $token] = $this->assignment();
        PkpaEnrollment::create(['pkpa_program_id' => $this->program->id, 'core_user_id' => 'OTHER', 'student_name_snapshot' => 'Tidak Ditugaskan', 'status' => 'active']);
        $this->enter($token);
        $this->get(route('pkpa-compre.external.index'))->assertOk()->assertSee('Mahasiswa Satu')->assertDontSee('Tidak Ditugaskan')->assertSee('Portofolio dan Nilai')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get(route('pkpa-compre.external.score', $link->scores()->first()))->assertOk()->assertSee('Kirim Nilai Final');
    }

    public function test_unscheduled_students_are_not_visible_to_external_examiners(): void
    {
        [$link, $token] = app(PkpaCompreExternalService::class)->issue($this->assignmentData(), $this->coordinator);
        $this->enter($token);
        $this->get(route('pkpa-compre.external.index'))->assertOk()
            ->assertSee('Belum ada jadwal yang terverifikasi.')->assertDontSee('Mahasiswa Satu');
        $this->get(route('pkpa-compre.external.score', $link->scores()->sole()))->assertNotFound();
        $this->post(route('pkpa-compre.external.save', $link->scores()->sole()), $this->payload())->assertNotFound();
    }

    public function test_invalid_missing_expired_and_revoked_capabilities_are_denied(): void
    {
        $this->get(route('pkpa-compre.external.index'))->assertStatus(410);
        $this->get(route('pkpa-compre.external.open', str_repeat('a', 64)))->assertStatus(410);
        [$link, $token] = $this->assignment();
        $link->update(['expires_at' => now()->subSecond()]);
        $this->get(route('pkpa-compre.external.open', $token))->assertStatus(410);
        $link->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->get(route('pkpa-compre.external.open', $token))->assertStatus(410);
    }

    public function test_other_examiners_scores_cannot_be_read_or_written(): void
    {
        [, $token] = $this->assignment();
        [$other] = $this->assignment();
        $otherScore = $other->scores()->firstOrFail();
        $this->enter($token);
        $this->get(route('pkpa-compre.external.score', $otherScore))->assertNotFound();
        $this->post(route('pkpa-compre.external.save', $otherScore), $this->payload())->assertNotFound();
        $this->assertSame('draft', $otherScore->fresh()->status);
    }

    public function test_drafts_allow_partial_or_empty_scores_and_final_requires_every_criterion_and_confirmation(): void
    {
        [$link, $token] = $this->assignment();
        $score = $link->scores()->firstOrFail();
        $this->enter($token);
        $url = route('pkpa-compre.external.save', $score);
        $this->post($url, ['version' => 1, 'action' => 'draft'])->assertSessionHasNoErrors();
        $this->assertNull($score->fresh()->total);
        $this->post($url, ['version' => 2, 'action' => 'submit', 'scores' => ['mastery' => 5]])->assertSessionHasErrors(['confirm', 'decision', 'scores.analysis']);
        $this->assertSame(2, $score->fresh()->version);
        $this->post($url, ['version' => 2, 'action' => 'draft', 'scores' => ['mastery' => 3]])->assertSessionHasNoErrors();
        $this->assertSame(['mastery' => 3], $score->fresh()->scores);
    }

    public function test_final_uses_server_weights_is_locked_and_does_not_publish_any_program_grade(): void
    {
        [$link, $token] = $this->assignment();
        $score = $link->scores()->firstOrFail();
        $this->enter($token);
        $this->post(route('pkpa-compre.external.save', $score), $this->payload() + ['total' => 100, 'status' => 'released'])->assertSessionHasNoErrors();
        $score->refresh();
        $this->assertSame('80.00', $score->total);
        $this->assertSame('submitted', $score->status);
        $this->assertNotNull($score->submitted_at);
        $this->post(route('pkpa-compre.external.save', $score), $this->payload(2))->assertSessionHasErrors('score');
        $this->get(route('pkpa-compre.external.score', $score))->assertOk()->assertSee('Final terkunci')->assertDontSee('Kirim Nilai Final');
        $this->assertDatabaseCount('pkpa_rotation_grade_results', 0);
        $this->assertSame('active', $this->student->fresh()->status);
    }

    public function test_out_of_range_unknown_keys_and_stale_versions_are_rejected(): void
    {
        [$link, $token] = $this->assignment();
        $score = $link->scores()->firstOrFail();
        $this->enter($token);
        $payload = $this->payload();
        $payload['scores']['mastery'] = 6;
        $this->post(route('pkpa-compre.external.save', $score), $payload)->assertSessionHasErrors('scores.mastery');
        $payload = $this->payload();
        $payload['scores']['injected'] = 5;
        $this->post(route('pkpa-compre.external.save', $score), $payload)->assertSessionHasErrors('scores');
        $this->post(route('pkpa-compre.external.save', $score), ['version' => 1, 'action' => 'draft'])->assertSessionHasNoErrors();
        $this->post(route('pkpa-compre.external.save', $score), $this->payload())->assertSessionHasErrors('score');
        $this->assertSame('draft', $score->fresh()->status);
    }

    public function test_coordinator_reopens_and_all_before_after_scores_remain_in_audit(): void
    {
        [$link, $token] = $this->assignment();
        $score = $link->scores()->firstOrFail();
        $this->enter($token);
        $this->post(route('pkpa-compre.external.save', $score), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.reopen', $score), [])->assertSessionHasErrors('reason');
        $this->post(route('management.pkpa-compre.reopen', $score), ['reason' => 'Penguji meminta koreksi skor.'])->assertSessionHasNoErrors();
        $this->assertSame('correction', $score->fresh()->status);
        $this->get(route('pkpa-compre.external.score', $score))->assertOk()->assertSee('Penguji meminta koreksi skor.');
        $payload = $this->payload(3);
        $payload['scores']['mastery'] = 5;
        $this->post(route('pkpa-compre.external.save', $score), $payload)->assertSessionHasNoErrors();
        $this->assertSame('85.00', $score->fresh()->total);
        $event = $score->events()->where('action', 'submitted')->firstOrFail();
        $this->assertSame('80.00', $event->before['total']);
        $this->assertSame('85.00', $event->after['total']);
        $this->assertSame('external_link_holder', $event->actor_type);
        $this->assertNull($event->actor_user_id);
        $this->assertSame($this->coordinator->id, $score->events()->where('action', 'reopened')->firstOrFail()->actor_user_id);
    }

    public function test_rotation_revocation_and_expiry_invalidate_existing_sessions_and_posts(): void
    {
        [$link, $token] = $this->assignment();
        $score = $link->scores()->firstOrFail();
        $this->enter($token);
        $service = app(PkpaCompreExternalService::class);
        $new = $service->changeLink($link, $this->coordinator, 'Ganti tautan', now()->addDay()->toDateTimeString());
        $this->get(route('pkpa-compre.external.index'))->assertStatus(410);
        $this->post(route('pkpa-compre.external.save', $score), $this->payload())->assertStatus(410);
        $this->get(route('pkpa-compre.external.open', $token))->assertStatus(410);
        $this->enter($new);
        $this->get(route('pkpa-compre.external.index'))->assertOk();
        $link->refresh()->update(['expires_at' => now()->subSecond()]);
        $this->post(route('pkpa-compre.external.save', $score), $this->payload())->assertStatus(410);
        $link->update(['expires_at' => now()->addDay()]);
        $service->changeLink($link, $this->coordinator, 'Cabut');
        $this->get(route('pkpa-compre.external.index'))->assertStatus(410);
        $this->assertDatabaseCount('pkpa_compre_external_scores', 1);
    }

    public function test_management_requires_login_and_role_and_cannot_assign_other_program_students(): void
    {
        $this->get(route('management.pkpa-compre.index'))->assertRedirect(route('login'));
        $studentUser = User::factory()->create(['core_user_id' => 260002, 'status' => 'active', 'profile_completed' => true]);
        $studentUser->roles()->sync(Role::where('name', 'mahasiswa')->pluck('id'));
        $this->actingAs($studentUser)->withSession(['active_role' => 'mahasiswa'])->get(route('management.pkpa-compre.index'))->assertForbidden();
        $otherProgram = PkpaProgram::create(['code' => 'OTHER-PROGRAM', 'name' => 'Lain']);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->post(route('management.pkpa-compre.store'), array_replace($this->assignmentData(), ['pkpa_program_id' => $otherProgram->id]))->assertSessionHasErrors('enrollment_ids');
        $this->assertDatabaseCount('pkpa_compre_examiner_links', 0);
    }

    public function test_finishing_external_session_removes_access(): void
    {
        [, $token] = $this->assignment();
        $this->enter($token);
        $this->post(route('pkpa-compre.external.close'))->assertRedirect('/');
        $this->get(route('pkpa-compre.external.index'))->assertStatus(410);
    }

    public function test_bulk_link_management_is_scoped_and_preserves_scores(): void
    {
        [$one, $token] = $this->assignment();
        [$two] = $this->assignment();
        $before = $one->scores()->sole()->toArray();
        $url = route('management.pkpa-compre.manage-selected');
        $data = ['program_id' => $this->program->id, 'link_ids' => [$one->id, $two->id],
            'action' => 'replace', 'reason' => 'Penggantian kolektif', 'confirm' => 1,
            'expires_at' => now()->addDays(2)->toDateTimeString()];
        $this->post($url, $data)->assertRedirectToRoute('login');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, array_diff_key($data, ['confirm' => 1]))->assertSessionHasErrors('confirm');
        $other = PkpaProgram::create(['code' => 'OTHER', 'name' => 'Other']);
        $this->post($url, array_replace($data, ['program_id' => $other->id]))->assertStatus(422);
        $this->assertSame(hash('sha256', $token), $one->fresh()->token_hash);
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirectToRoute('management.pkpa-compre.index', ['program_id' => $this->program->id]);
        $this->assertNotSame(hash('sha256', $token), $one->fresh()->token_hash);
        $this->assertNotNull($two->fresh()->shareUrl());
        $this->assertSame($before, $one->scores()->sole()->toArray());
        $this->post($url, array_replace($data, ['action' => 'revoke', 'expires_at' => '']))->assertSessionHasNoErrors();
        $this->assertNotNull($one->fresh()->revoked_at);
        $this->assertNotNull($two->fresh()->revoked_at);
        $this->assertSame($before, $one->scores()->sole()->toArray());
        $this->assertDatabaseCount('pkpa_compre_sessions', 2);
    }

    public function test_coordinator_can_replace_and_revoke_links_without_erasing_scores(): void
    {
        [$link, $token] = $this->assignment();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.replace', $link), ['reason' => 'Perpanjang akses', 'expires_at' => now()->addDays(2)->toDateTimeString()])
            ->assertSessionHasNoErrors()->assertSessionHas('issued_link');
        $this->assertNotSame(hash('sha256', $token), $link->fresh()->token_hash);
        $this->post(route('management.pkpa-compre.revoke', $link), ['reason' => 'Sidang selesai'])->assertSessionHasNoErrors();
        $this->assertNotNull($link->fresh()->revoked_at);
        $this->assertDatabaseCount('pkpa_compre_external_scores', 1);
        $this->assertDatabaseHas('pkpa_compre_score_events', ['action' => 'link_revoked', 'actor_user_id' => $this->coordinator->id]);
    }
}
