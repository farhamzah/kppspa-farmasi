<?php

namespace Tests\Feature;

use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaEnrollmentRequirement;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaPortfolioTemplate;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaPracticeDomainOption;
use App\Models\PkpaPracticeSite;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramDomain;
use App\Models\PkpaRotationRun;
use App\Models\Role;
use App\Models\User;
use App\Services\PkpaCompreExternalService;
use App\Services\PkpaPortfolioSignedDocumentService;
use App\Services\PkpaRotationReportService;
use App\Support\PkpaComprePolicy;
use App\Support\PkpaCompreRubric;
use App\Support\SimplePdfReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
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

    public function test_assigned_supervisor_switches_to_examiner_only_for_verified_panel_work(): void
    {
        [$data, , $users] = $this->fixture();
        $chair = $users[2];
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $session = $schedule->schedule($data, $this->coordinator);
        $this->actingAs($chair)->withSession(['active_role' => 'pembimbing_dalam']);
        $this->post(route('role.set', 'penguji'))->assertForbidden();
        $schedule->verifyEligibility($session, $this->checks(), $this->coordinator);
        $this->get(route('pkpa-compre.internal.index'))->assertForbidden();
        $this->get(route('role.select'))->assertOk()->assertSee('Penguji');
        $this->post(route('role.set', 'penguji'))->assertRedirect(route('penguji.dashboard'));
        $this->get(route('penguji.dashboard'))->assertOk()->assertSee('Sidang Komprehensif')->assertDontSee('Data Alur Lama');
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertSee('Ketua Sidang')->assertSee('Peserta Simulasi');
        $chairScore = $session->internalScores()->where('panel_slot', 'chair')->sole();
        $invitation = route('pkpa-compre.internal.invitation', $chairScore);
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertSee('Jadwal, Undangan')
            ->assertSee('Portofolio dan Nilai')->assertSee('Undangan belum disahkan koordinator')->assertSee('Belum ada PDF portofolio');
        $this->get($invitation)->assertNotFound();
        $this->get(route('pkpa-compre.internal.invitation', $session->internalScores()->where('panel_slot', 'internal_1')->sole()))->assertNotFound();
        $this->get(route('examiner.pkpa-exams.index'))->assertForbidden();
        $this->assertFalse($chair->fresh()->hasRole('penguji'));
        $session->update(['eligibility_snapshot' => []]);
        $this->get(route('pkpa-compre.internal.index'))->assertForbidden();
        $this->get($invitation)->assertForbidden();
    }

    public function test_internal_letters_group_assignments_require_authorization_and_support_bulk_cancellation(): void
    {
        [$data, , $users] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $first = $schedule->schedule($data, $this->coordinator);
        $schedule->verifyEligibility($first, $this->checks(), $this->coordinator);
        [$secondData] = $this->fixture();
        $secondData['internal_one'] = $users[0]->id;
        $secondData['starts_at'] = '2026-12-29T10:00';
        $second = $schedule->schedule($secondData, $this->coordinator);
        $schedule->verifyEligibility($second, $this->checks(), $this->coordinator);
        [$draftData] = $this->fixture();
        $draftData['starts_at'] = '2026-12-29T14:00';
        $schedule->schedule($draftData, $this->coordinator);
        $marks = PkpaCompreExternalScore::all()->toArray();

        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $params = ['program_id' => $this->publication->pkpa_program_id, 'recipient_type' => 'internal'];
        $store = route('management.pkpa-compre.invitation-drafts.store');
        $this->post($store, $params)->assertSessionHasNoErrors();
        $letters = \App\Models\PkpaCompreInvitationDraft::all();
        $this->assertCount(5, $letters);
        $this->post($store, $params)->assertSessionHasNoErrors();
        $this->assertSame(5, \App\Models\PkpaCompreInvitationDraft::count());
        $letter = $letters->first(fn ($item) => $item->schedule_snapshot['assessor_user_id'] === $users[0]->id);
        $this->assertCount(2, $letter->schedule_snapshot['sessions']);
        $this->get(route('management.pkpa-compre.invitation-drafts.index', $params))->assertOk()->assertSee($users[0]->name);
        $this->get(route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $params['program_id']]))
            ->assertOk()->assertDontSee($users[0]->name);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $letter))->assertOk()
            ->assertSee('DRAF / BELUM DISAHKAN')->assertSee('penguji internal / ketua sidang');
        $first->update(['starts_at' => '2026-12-29 08:15:00']);
        $this->post(route('management.pkpa-compre.invitation-drafts.authorize', $letter), ['confirm' => 1])->assertStatus(422);
        $this->assertNull($letter->fresh()->authorized_at);
        $first->update(['starts_at' => '2026-12-29 08:00:00']);
        $score = $first->internalScores()->where('panel_slot', 'internal_1')->sole();
        $url = route('pkpa-compre.internal.invitation', $score);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])->get($url)->assertNotFound();
        $this->post(route('management.pkpa-compre.invitation-drafts.authorize', $letter), ['confirm' => 1])->assertForbidden();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.invitation-drafts.authorize-selected'), $params + [
            'draft_ids' => $letters->modelKeys(), 'confirm' => 1,
        ])->assertSessionHasNoErrors();
        $letter->refresh();
        $number = $letter->letter_number;
        $code = $letter->verification_code;
        $this->post($store, $params)->assertSessionHasNoErrors();
        $this->assertSame($code, $letter->fresh()->verification_code);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji']);
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertSee('Undangan Disahkan')->assertSee($url);
        $this->get($url)->assertOk()->assertSee($number)->assertSee('SUDAH DISAHKAN')
            ->assertSee('Ketua Program Studi Profesi Apoteker')->assertSee('Dekan Fakultas Farmasi')
            ->assertSee('signer=head_of_program')->assertSee('signer=dean')->assertSee('10:00')
            ->assertDontSee('Batalkan Pengesahan')->assertDontSee('DRAF / BELUM DISAHKAN');
        $this->actingAs($users[1])->withSession(['active_role' => 'penguji'])->get($url)->assertNotFound();
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertOk()->assertSee($number);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.invitation-drafts.cancel-selected'), $params + [
            'draft_ids' => $letters->modelKeys(), 'confirm' => 1, 'reason' => 'Perbaikan jadwal undangan',
        ])->assertSessionHasNoErrors();
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertStatus(410);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])->get($url)->assertNotFound();
        $this->assertSame($marks, PkpaCompreExternalScore::all()->toArray());
    }

    public function test_replacement_changes_only_ungraded_assignment_and_revokes_affected_letter(): void
    {
        [$data, , $users] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $session = $schedule->schedule($data, $this->coordinator);
        $schedule->verifyEligibility($session, $this->checks(), $this->coordinator);
        $original = $session->fresh()->toArray();
        $score = $session->internalScores()->where('panel_slot', 'internal_1')->sole();
        $other = $session->internalScores()->where('panel_slot', 'internal_2')->sole()->toArray();
        $replacement = $this->user('penguji');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        app(\App\Services\PkpaCompreInvitationDraftService::class)->fromInternalSchedules($this->publication->pkpa_program_id, $this->coordinator);
        $letter = \App\Models\PkpaCompreInvitationDraft::where('schedule_snapshot->assessor_user_id', $users[0]->id)->sole();
        $this->post(route('management.pkpa-compre.invitation-drafts.authorize', $letter), ['confirm' => 1])->assertRedirect();
        $code = $letter->fresh()->verification_code;
        $payload = ['slot' => 'internal_1', 'score_id' => $score->id, 'version' => $score->version,
            'replacement_user_id' => $replacement->id, 'reason' => 'Penguji berhalangan hadir', 'confirm' => 1];
        $url = route('management.pkpa-compre.sessions.replace-assessor', $session);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()->assertSee('Ganti Penguji');
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])->post($url, $payload)->assertForbidden();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])->from('/profile/core-avatar?viewer=1')
            ->post($url, $payload)->assertSessionHasNoErrors()->assertRedirectToRoute('management.pkpa-compre.sessions.show', $session);
        $this->assertSame($replacement->id, $score->fresh()->assessor_user_id);
        $this->assertSame($original, $session->fresh()->toArray());
        $this->assertSame($other, $session->internalScores()->where('panel_slot', 'internal_2')->sole()->toArray());
        $this->assertSame($users[0]->id, $score->events()->where('action', 'assessor_replaced')->sole()->before['assessor_user_id']);
        $this->assertNull($letter->fresh()->authorized_at);
        $this->assertSame([], $letter->fresh()->schedule_snapshot['sessions']);
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertStatus(410);
        $this->from('/profile/core-avatar?viewer=1')->post($url, $payload)->assertSessionHasErrors('replacement')
            ->assertRedirectToRoute('management.pkpa-compre.sessions.show', $session);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])->get(route('pkpa-compre.internal.show', $score))->assertNotFound();
        $this->post(route('pkpa-compre.internal.save', $score), ['version' => 1, 'action' => 'draft', 'scores' => []])->assertNotFound();
        $this->actingAs($replacement)->withSession(['active_role' => 'penguji'])->get(route('pkpa-compre.internal.show', $score))->assertOk();
    }

    public function test_replacement_rejects_any_existing_marks_duplicate_and_conflicting_assessors(): void
    {
        [$data, , $users] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $session = $schedule->schedule($data, $this->coordinator);
        $score = $session->internalScores()->where('panel_slot', 'internal_1')->sole();
        $replacement = $this->user('penguji');
        $payload = ['slot' => 'internal_1', 'score_id' => $score->id, 'version' => $score->version,
            'replacement_user_id' => $replacement->id, 'reason' => 'Penguji berhalangan hadir', 'confirm' => 1];
        $url = route('management.pkpa-compre.sessions.replace-assessor', $session);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        foreach (['scores' => ['a' => 3], 'strengths' => 'Catatan sudah diisi', 'improvements' => 'Perlu perbaikan', 'total' => 80, 'decision' => 'pass', 'status' => 'submitted'] as $field => $value) {
            $score->update([$field => $value]);
            $before = $score->fresh()->toArray();
            $this->post($url, $payload)->assertSessionHasErrors('replacement');
            $this->assertSame($before, $score->fresh()->toArray());
            $score->update([$field => $field === 'status' ? 'draft' : null]);
        }
        $this->post($url, array_replace($payload, ['replacement_user_id' => $users[1]->id]))->assertSessionHasErrors('replacement');
        $replacement->update(['status' => 'inactive']);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $replacement->update(['status' => 'active']);
        [$secondData] = $this->fixture();
        $secondData['starts_at'] = '2026-12-29T10:00';
        $secondData['internal_one'] = $replacement->id;
        $conflict = $schedule->schedule($secondData, $this->coordinator);
        $conflict->update(['starts_at' => $session->starts_at, 'ends_at' => $session->ends_at]);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $this->assertSame($users[0]->id, $score->fresh()->assessor_user_id);
    }

    public function test_chair_replacement_does_not_change_student_supervisor(): void
    {
        [$data, , $users] = $this->fixture();
        $session = app(\App\Services\PkpaCompreScheduleService::class)->schedule($data, $this->coordinator);
        $chair = $session->internalScores()->where('panel_slot', 'chair')->sole();
        $replacement = $this->user('pembimbing_dalam');
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.replace-assessor', $session), [
            'slot' => 'chair', 'score_id' => $chair->id, 'version' => $chair->version, 'replacement_user_id' => $replacement->id,
            'reason' => 'Ketua berhalangan hadir', 'confirm' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame($replacement->id, $chair->fresh()->assessor_user_id);
        $this->assertTrue($session->enrollment->currentPublishedAssignments()->forSupervisor('internal', $users[2]->core_user_id)->exists());
        $this->assertFalse($session->enrollment->currentPublishedAssignments()->forSupervisor('internal', $replacement->core_user_id)->exists());
    }

    public function test_external_replacement_keeps_old_link_for_other_students_and_blocks_old_score_access(): void
    {
        [$data, $token] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $session = $schedule->schedule($data, $this->coordinator);
        $schedule->verifyEligibility($session, $this->checks(), $this->coordinator);
        $oldLink = $session->externalScore->examinerLink;
        [$secondData] = $this->fixture();
        $secondData['starts_at'] = '2026-12-29T10:00';
        PkpaCompreExternalScore::findOrFail($secondData['external_score_id'])->update(['examiner_link_id' => $oldLink->id]);
        $second = $schedule->schedule($secondData, $this->coordinator);
        $schedule->verifyEligibility($second, $this->checks(), $this->coordinator);
        $otherScore = $second->externalScore->toArray();
        $score = $session->externalScore;
        app(\App\Services\PkpaCompreInvitationDraftService::class)->fromSchedules($this->publication->pkpa_program_id, $this->coordinator);
        $letter = \App\Models\PkpaCompreInvitationDraft::where('recipient_name', $oldLink->examiner_name)->sole();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.invitation-drafts.authorize', $letter), ['confirm' => 1])->assertRedirect();
        $code = $letter->fresh()->verification_code;
        $url = route('management.pkpa-compre.sessions.replace-assessor', $session);
        $payload = ['slot' => 'external', 'score_id' => $score->id, 'version' => $score->version, 'examiner_name' => 'apt. Pengganti Eksternal',
            'institution' => 'Instansi Pengganti', 'expires_at' => '2027-01-05T23:59', 'reason' => 'Penguji lama berhalangan', 'confirm' => 1];
        $score->update(['strengths' => 'Catatan lama']);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $score->update(['strengths' => null]);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $newLink = $score->fresh()->examinerLink;
        $this->assertNotSame($oldLink->id, $newLink->id);
        $this->assertSame($oldLink->token_hash, $oldLink->fresh()->token_hash);
        $this->assertNull($oldLink->fresh()->revoked_at);
        $this->assertSame($otherScore, $second->externalScore->fresh()->toArray());
        $this->assertSame([$second->id], collect($letter->fresh()->schedule_snapshot['sessions'])->pluck('id')->all());
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertStatus(410);
        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect();
        $this->get(route('pkpa-compre.external.score', $score))->assertNotFound();
        $this->post(route('pkpa-compre.external.save', $score), ['version' => 1, 'action' => 'draft', 'scores' => []])->assertNotFound();
        $this->get(route('pkpa-compre.external.score', $second->externalScore))->assertOk();
        $this->get($newLink->shareUrl())->assertRedirect();
        $this->get(route('pkpa-compre.external.score', $score))->assertOk();
        $this->get(route('pkpa-compre.external.score', $second->externalScore))->assertNotFound();
    }

    public function test_external_replacement_can_reuse_matching_link_without_rotating_it(): void
    {
        [$data] = $this->fixture();
        $session = app(\App\Services\PkpaCompreScheduleService::class)->schedule($data, $this->coordinator);
        [$otherData] = $this->fixture();
        $target = PkpaCompreExternalScore::findOrFail($otherData['external_score_id'])->examinerLink;
        $hash = $target->token_hash;
        $score = $session->externalScore;
        $payload = ['slot' => 'external', 'score_id' => $score->id, 'version' => $score->version,
            'replacement_link_id' => $target->id, 'reason' => 'Penguji berhalangan hadir', 'confirm' => 1];
        $url = route('management.pkpa-compre.sessions.replace-assessor', $session);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        foreach (['stage' => 'II', 'exam_date' => '2026-12-30', 'revoked_at' => now(), 'expires_at' => '2026-12-01 10:00:00'] as $field => $value) {
            $previous = $target->getRawOriginal($field);
            $target->update([$field => $value]);
            $this->post($url, $payload)->assertSessionHasErrors('replacement');
            $target->update([$field => $previous]);
        }
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame($target->id, $score->fresh()->examiner_link_id);
        $this->assertSame($hash, $target->fresh()->token_hash);
        $this->assertSame(2, $target->scores()->count());
    }

    public function test_session_forms_return_to_schedule_even_with_avatar_as_previous_url(): void
    {
        [$data] = $this->fixture();
        $session = app(\App\Services\PkpaCompreScheduleService::class)->schedule($data, $this->coordinator);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])->from('/profile/core-avatar?viewer=1');
        $verify = route('management.pkpa-compre.sessions.verify-eligibility', $session);
        $this->post($verify, ['checks' => $this->checks()])->assertSessionHasNoErrors()
            ->assertRedirectToRoute('management.pkpa-compre.sessions.show', $session);
        $this->assertNotNull($session->fresh()->eligibility_snapshot['verified_at']);
        $this->post($verify, ['ia' => 'invalid', 'intent' => 'save-ia'])->assertSessionHasErrors('ia')
            ->assertRedirectToRoute('management.pkpa-compre.sessions.show', $session);
        $batch = route('management.pkpa-compre.sessions.submit-ready');
        $this->post($batch, ['sessions' => [$session->id]])->assertSessionHasNoErrors()
            ->assertRedirectToRoute('management.pkpa-compre.sessions.index');
        $this->post($batch, ['sessions' => ['invalid']])->assertSessionHasErrors('sessions.0')
            ->assertRedirectToRoute('management.pkpa-compre.sessions.index');
        $this->postJson($batch, ['sessions' => ['invalid']])->assertUnprocessable()->assertJsonValidationErrors('sessions.0');
    }

    public function test_conflict_exception_requires_only_consent_and_does_not_relax_normal_booking(): void
    {
        [$firstData, , $users] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $first = $schedule->schedule($firstData, $this->coordinator);
        [$secondData] = $this->fixture();
        $secondData['starts_at'] = '2026-12-29T10:00';
        $second = $schedule->schedule($secondData, $this->coordinator);
        $second->update(['starts_at' => '2026-12-29 08:30:00', 'ends_at' => '2026-12-29 10:00:00']);
        $beforeFirst = $first->fresh()->toArray();
        $beforeSecond = $second->fresh()->toArray();
        $score = $second->internalScores()->where('panel_slot', 'internal_1')->sole();
        $payload = ['slot' => 'internal_1', 'score_id' => $score->id, 'version' => $score->version, 'replacement_user_id' => $users[0]->id,
            'reason' => 'Penggantian penguji mendadak', 'confirm' => 1];
        $url = route('management.pkpa-compre.sessions.replace-assessor', $second);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $this->get(route('management.pkpa-compre.sessions.show', $second))->assertOk()
            ->assertSee('Bentrok jadwal:')->assertSee('Izinkan pengganti menguji pada jadwal yang bentrok')
            ->assertDontSee('name="actual_departure"', false)->assertDontSee('name="conflict_session_id"', false);
        $override = $payload + ['allow_conflict' => 1];
        $this->post($url, array_replace($override, ['reason' => '']))->assertSessionHasErrors('reason');
        $score->update(['strengths' => 'Nilai sudah mulai diisi']);
        $this->post($url, $override)->assertSessionHasErrors('replacement');
        $this->assertSame('Nilai sudah mulai diisi', $score->fresh()->strengths);
        $score->update(['strengths' => null]);
        $this->post($url, $override)->assertSessionHasNoErrors()->assertRedirectToRoute('management.pkpa-compre.sessions.show', $second);
        $this->assertSame($users[0]->id, $score->fresh()->assessor_user_id);
        $this->assertSame($beforeFirst, $first->fresh()->toArray());
        $this->assertSame($beforeSecond, $second->fresh()->toArray());
        $event = $score->events()->where('action', 'assessor_replaced')->sole();
        $this->assertSame($first->id, $event->after['conflict_exception']['conflicts'][0]['session_id']);
        $this->assertSame($this->coordinator->id, $event->after['conflict_exception']['approved_by']);
        $this->assertSame($payload['reason'], $event->after['conflict_exception']['reason']);
        $this->assertArrayNotHasKey('actual_arrival', $event->after['conflict_exception']);
        $this->get(route('management.pkpa-compre.sessions.show', $second))->assertOk()->assertSee('Pengecualian bentrok disetujui');
        [$thirdData] = $this->fixture();
        $thirdData['starts_at'] = '2026-12-29T08:45';
        $thirdData['internal_one'] = $users[0]->id;
        $this->post(route('management.pkpa-compre.sessions.store'), $thirdData + ['allow_conflict' => 1])->assertSessionHasErrors('starts_at');
        $this->assertSame(2, PkpaCompreSession::count());
    }

    public function test_external_conflict_exception_records_all_overlapping_sessions(): void
    {
        [$data] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $target = $schedule->schedule($data, $this->coordinator);
        [$otherData] = $this->fixture();
        $otherData['starts_at'] = '2026-12-29T10:00';
        $other = $schedule->schedule($otherData, $this->coordinator);
        $other->update(['starts_at' => '2026-12-29 08:00:00', 'ends_at' => '2026-12-29 09:30:00']);
        $link = $other->externalScore->examinerLink;
        $score = $target->externalScore;
        $payload = ['slot' => 'external', 'score_id' => $score->id, 'version' => $score->version,
            'replacement_link_id' => $link->id, 'reason' => 'Penggantian aktual', 'confirm' => 1];
        $url = route('management.pkpa-compre.sessions.replace-assessor', $target);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $override = $payload + ['allow_conflict' => 1];
        [$thirdData] = $this->fixture();
        $thirdData['starts_at'] = '2026-12-29T12:00';
        $third = $schedule->schedule($thirdData, $this->coordinator);
        $third->externalScore->update(['examiner_link_id' => $link->id]);
        $third->update(['starts_at' => '2026-12-29 08:00:00', 'ends_at' => '2026-12-29 09:30:00']);
        $this->post($url, $payload)->assertSessionHasErrors('replacement');
        $this->assertNotSame($link->id, $score->fresh()->examiner_link_id);
        $this->post($url, $override)->assertSessionHasNoErrors();
        $this->assertSame($link->id, $score->fresh()->examiner_link_id);
        $conflicts = $score->events()->where('action', 'assessor_replaced')->sole()->after['conflict_exception']['conflicts'];
        $this->assertEqualsCanonicalizing([$other->id, $third->id], array_column($conflicts, 'session_id'));
    }

    public function test_second_stage_requires_only_uploaded_portfolios_and_ia_without_changing_old_sessions(): void
    {
        Storage::fake('local');
        [$data, , $users] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $first = PkpaCompreSession::sole();
        $student = $this->user('mahasiswa');
        $enrollment = $first->enrollment;
        $enrollment->update(['core_user_id' => $student->core_user_id]);
        $this->post(route('management.pkpa-compre.store'), [
            'pkpa_program_id' => $enrollment->pkpa_program_id, 'stage' => 'II', 'exam_date' => '2027-01-28',
            'examiner_name' => 'Penguji Kedua', 'institution' => 'Instansi', 'expires_at' => '2027-01-30 17:00:00',
            'enrollment_ids' => [$enrollment->id],
        ])->assertSessionHasNoErrors();
        $external = PkpaCompreExternalScore::whereHas('examinerLink', fn ($q) => $q->where('stage', 'II'))->sole();
        $data['external_score_id'] = $external->id;
        $data['starts_at'] = '2027-01-28T08:00';
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $second = PkpaCompreSession::where('stage', 'II')->sole();
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasErrors('external_score_id');
        $verify = route('management.pkpa-compre.sessions.verify-eligibility', $second);
        $this->post($verify, ['intent' => 'submit', 'same_rubric' => 1])->assertSessionHasErrors('reports');
        $pdf = SimplePdfReport::table('PDF', [], ['Nama'], [['Simulasi']]);
        foreach (['APT' => 'Apotek'] + PkpaComprePolicy::SECOND_DOMAINS as $code => $name) {
            $run = $this->documentRun($enrollment, $code, $name);
            $template = PkpaPortfolioTemplate::create(['code' => 'PORT-'.$code, 'name' => $name, 'practice_domain_id' => $run->practice_domain_id]);
            $portfolio = $run->currentPortfolio()->create([
                'pkpa_portfolio_template_id' => $template->id, 'pkpa_enrollment_id' => $enrollment->id,
                'pkpa_program_id' => $run->pkpa_program_id, 'practice_domain_id' => $run->practice_domain_id,
                'current_key' => 'RUN:'.$run->id, 'is_current' => true, 'status' => 'draft',
            ]);
            $scans[$code] = app(PkpaPortfolioSignedDocumentService::class)->store($portfolio, UploadedFile::fake()->createWithContent('scan.pdf', $pdf), $student);
        }
        $this->get(route('management.pkpa-compre.sessions.show', $second))->assertOk()->assertSee('2/2 laporan')->assertSee('IA belum diunggah')->assertDontSee('Rubrik Tahap I');
        $this->post($verify, ['intent' => 'submit'])->assertSessionHasErrors('reports');
        $this->post($verify, ['intent' => 'save-ia', 'ia' => 1])->assertSessionHasErrors('ia');
        $this->post(route('management.pkpa-compre.sessions.submit-ready'), ['sessions' => [$second->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, PkpaCompreSession::verified()->count());
        $upload = route('pkpa-compre.ia.store', $enrollment);
        $otherStudent = $this->user('mahasiswa');
        $this->actingAs($otherStudent)->withSession(['active_role' => 'mahasiswa'])
            ->post($upload, ['ia_file' => UploadedFile::fake()->createWithContent('ia.pdf', $pdf)])->assertForbidden();
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($upload, ['ia_file' => UploadedFile::fake()->create('invalid.txt', 10, 'text/plain')])->assertSessionHasErrors('ia_file');
        $this->post($upload, ['ia_file' => UploadedFile::fake()->createWithContent('ia.pdf', $pdf)])->assertSessionHasNoErrors();
        $ia = \App\Models\PkpaCompreIaDocument::sole();
        $this->get(route('pkpa-compre.ia.show', $ia))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($otherStudent)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('pkpa-compre.ia.show', $ia))->assertForbidden();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-compre.sessions.show', $second))->assertOk()->assertSee('Siap Diajukan')->assertSee($ia->download_filename);
        Storage::disk('local')->delete($ia->path);
        $this->post($verify, ['intent' => 'submit'])->assertSessionHasErrors('reports');
        Storage::disk('local')->put($ia->path, $pdf);
        $this->post($verify, ['intent' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame($second->id, PkpaCompreSession::verified()->sole()->id);
        $approvedSnapshot = $second->fresh()->eligibility_snapshot;
        $this->assertSame($ia->id, $approvedSnapshot['ia_document_id']);
        $this->assertSame('stage_ii_uploads_v1', $approvedSnapshot['document_policy']);
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->post($upload, ['ia_file' => UploadedFile::fake()->createWithContent('ia-revisi.pdf', $pdf)])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pkpa_compre_stage_two_ia_documents', 2);
        $this->assertTrue($ia->fresh()->available());
        $this->assertSame($approvedSnapshot, $second->fresh()->eligibility_snapshot);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($verify, ['intent' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame($approvedSnapshot, $second->fresh()->eligibility_snapshot);
        $this->assertEquals($first->eligibility_snapshot, $first->fresh()->eligibility_snapshot);
        $legacySnapshot = ['checks' => ['safa' => true], 'verified_at' => '2026-12-18T10:00:00+07:00', 'verified_by' => $this->coordinator->id];
        $second->update(['eligibility_snapshot' => $legacySnapshot]);
        $this->post($verify, ['intent' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame($legacySnapshot, $second->fresh()->eligibility_snapshot);
        $second->update(['eligibility_snapshot' => $approvedSnapshot]);
        $this->get(route('management.pkpa-compre.sessions.index', ['stage' => 'II']))->assertOk()->assertSee('Tahap II')->assertDontSee('29 Desember 2026');
        $this->get(route('management.pkpa-compre.sessions.invitation', $second))->assertOk()->assertSee('Rumah Sakit dan Industri');
        $chair = $second->internalScores()->where('panel_slot', 'chair')->sole();
        $this->actingAs($users[2])->withSession(['active_role' => 'penguji']);
        $this->get(route('pkpa-compre.internal.show', $chair))->assertOk()->assertSee('Rumah Sakit')->assertSee('Industri');
        $this->get(route('pkpa-compre.internal.portfolio', [$chair, $scans['APT']]))->assertNotFound();
        $this->get(route('pkpa-compre.internal.portfolio', [$chair, $scans['RS']]))->assertOk();
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-exams.index'))->assertOk()->assertSee('Tahap II')->assertSee('2/2 laporan');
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
        $this->actingAs($users[2])->withSession(['active_role' => 'penguji'])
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
        $this->actingAs($users[2])->withSession(['active_role' => 'penguji'])
            ->post(route('pkpa-compre.internal.save', $internal['chair']), $this->score(5, 3))->assertSessionHasNoErrors();
        $this->assertSame(88.0, PkpaComprePolicy::summary($session->fresh('externalScore', 'internalScores'))['numeric']);
        $this->assertDatabaseHas('pkpa_compre_score_events', ['score_id' => $internal['chair']->id, 'actor_type' => 'internal_assessor', 'actor_user_id' => $users[2]->id]);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp'])
            ->get(route('management.pkpa-evaluation.index'))->assertOk()->assertSee('88,00');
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
        $filterUrl = route('management.pkpa-compre.sessions.index', ['q' => 'Peserta Simulasi', 'date' => '2026-12-29', 'status' => 'draft']);
        $this->get($filterUrl)->assertOk()->assertSee($studentName)->assertSee('Periksa Syarat');
        $this->get(route('management.pkpa-compre.sessions.index', ['date' => '2026-12-30', 'status' => 'draft']))
            ->assertOk()->assertSee('Tidak ada jadwal yang cocok dengan filter.')->assertDontSee($studentName);
        $this->get(route('management.pkpa-compre.sessions.index', ['status' => 'verified']))
            ->assertOk()->assertDontSee($studentName);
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
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertSee('Jadwal Sidang Komprehensif')->assertSee('29 Desember 2026')
            ->assertSee('08:00–09:30 WIB')->assertDontSee($token);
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

    public function test_student_uploads_only_portfolio_report_for_compre_documents(): void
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
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get($studentPage)->assertOk()->assertSee('Belum tersedia')->assertSee('Laporan Portofolio per Wahana')->assertSee('Apotek')
            ->assertSee('PBF')->assertSee('Puskesmas')->assertSee('Siapkan Laporan Portofolio')
            ->assertDontSee('Unggah IA')->assertDontSee('Kesiapan Ujian');
        $this->post($studentPage.'/ia/rotasi/'.$run->id)->assertNotFound();
        $academic = route('student.pkpa-academics.show', ['run' => $run, 'asal' => 'sidang']);
        $this->get($academic)->assertOk()->assertSee('Laporan Portofolio per Wahana')->assertSee('Buat Draf Laporan');
        $this->post(route('student.pkpa-rotation-reports.store', $run))->assertSessionHasNoErrors();
        $report = $run->rotationReport()->sole();
        $this->get($academic)->assertOk()->assertSee('Unggah Versi');
        $this->post(route('student.pkpa-rotation-reports.versions.store', $report), [
            'file' => UploadedFile::fake()->create('Laporan-Puskesmas.pdf', 1, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $version = $report->fresh()->currentVersion;
        $this->get($studentPage)->assertOk()->assertSee('Laporan-Puskesmas.pdf')->assertDontSee('Unggah IA');
        $this->get(route('student.pkpa-rotation-reports.versions.download', $version))->assertDownload('Laporan-Puskesmas.pdf');

        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('management.pkpa-compre.report.download', $version))->assertForbidden();
        $this->getJson(route('student.pkpa-rotation-reports.versions.download', $version))->assertJsonValidationErrors('authorization');

        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-compre.sessions.show', $session))->assertOk()
            ->assertSee(PkpaComprePolicy::CHECKS['ia'])->assertSee('Laporan-Puskesmas.pdf')->assertDontSee('IA belum ada');
        $this->get(route('management.pkpa-compre.report.download', $version))->assertDownload('Laporan-Puskesmas.pdf');
        $this->assertArrayNotHasKey('verified_at', $session->fresh()->eligibility_snapshot);
    }

    public function test_portfolio_only_batch_rechecks_uploaded_files_and_does_not_require_ia(): void
    {
        Storage::fake('local');
        PkpaProgram::findOrFail($this->publication->pkpa_program_id)->update(['code' => PkpaComprePolicy::PORTFOLIO_ONLY_PROGRAM]);
        [$first] = $this->fixture();
        [$second] = $this->fixture();
        $second['starts_at'] = '2026-12-29T10:00';
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $first)->assertSessionHasNoErrors();
        $this->post(route('management.pkpa-compre.sessions.store'), $second)->assertSessionHasNoErrors();
        [$ready, $incomplete] = PkpaCompreSession::orderBy('starts_at')->get()->all();
        $student = $this->user('mahasiswa');
        $enrollment = $ready->enrollment;
        $enrollment->update(['core_user_id' => $student->core_user_id]);
        $reports = app(PkpaRotationReportService::class);
        foreach (['APT' => 'Apotek', 'PBF' => 'PBF', 'PEM' => 'Pemerintahan'] as $code => $name) {
            $run = $this->documentRun($enrollment, $code, $name);
            $report = $reports->reportForRun($run, $student);
            $version = $reports->uploadVersion($report, UploadedFile::fake()->create("Laporan-{$code}.pdf", 1, 'application/pdf'), [], $student);
        }

        $verify = route('management.pkpa-compre.sessions.verify-eligibility', $ready);
        $disk = Storage::disk($version->disk);
        $file = $disk->get($version->path);
        $disk->delete($version->path);
        $this->post($verify, ['checks' => $this->checks()])->assertSessionHasErrors('reports');
        $this->assertArrayNotHasKey('verified_at', $ready->fresh()->eligibility_snapshot);
        $this->get(route('management.pkpa-compre.sessions.show', $ready))
            ->assertOk()->assertSee('2/3 laporan')->assertSee('Berkas belum tersedia.')->assertDontSee('Ajukan Sidang');
        $disk->put($version->path, $file);

        $this->post($verify, ['intent' => 'save-ia', 'ia' => 0])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('verified_at', $ready->fresh()->eligibility_snapshot);
        $this->get(route('management.pkpa-compre.sessions.index'))
            ->assertOk()->assertSee('Siap Diajukan')->assertSee('Ajukan 1 Sidang')->assertSee('Laporan Belum Lengkap');
        $this->get(route('management.pkpa-compre.sessions.report.preview'))
            ->assertOk()->assertSee('Siap Diajukan (3/3 laporan)')->assertSee('Draf (0/3 laporan)');
        $this->artisan('pkpa:ajukan-kompre-2026', ['--actor' => $this->coordinator->email])->assertSuccessful();
        $this->assertSame(0, PkpaCompreSession::verified()->count());

        $this->post(route('management.pkpa-compre.sessions.submit-ready'), ['sessions' => [$ready->id, $incomplete->id]])
            ->assertSessionHas('status', '1 sidang diajukan. 1 tidak diajukan; periksa status terbaru.');
        $this->assertSame($ready->id, PkpaCompreSession::verified()->sole()->id);
        $verified = $ready->fresh()->eligibility_snapshot;
        $this->assertSame(['ia' => false, 'safa' => true], $verified['checks']);
        $this->artisan('pkpa:ajukan-kompre-2026', ['--actor' => $this->coordinator->email, '--apply' => true])
            ->expectsOutput('0 jadwal diajukan. Tidak ada undangan atau tautan yang dikirim.')->assertSuccessful();
        $this->assertSame($verified, $ready->fresh()->eligibility_snapshot);
        $this->post($verify, ['intent' => 'save-ia', 'ia' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($ready->fresh()->eligibility_snapshot['checks']['ia']);
        $this->assertSame($verified['verified_at'], $ready->fresh()->eligibility_snapshot['verified_at']);

        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertSee('08:00–09:30 WIB')->assertDontSee('10:00–11:30 WIB');
        $this->post(route('management.pkpa-compre.sessions.submit-ready'), ['sessions' => [$incomplete->id]])->assertForbidden();
    }

    public function test_existing_signed_scans_qualify_without_separate_reports(): void
    {
        $disk = Storage::fake('local');
        PkpaProgram::findOrFail($this->publication->pkpa_program_id)->update(['code' => PkpaComprePolicy::PORTFOLIO_ONLY_PROGRAM]);
        [$data, $token, $users] = $this->fixture();
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->post(route('management.pkpa-compre.sessions.store'), $data)->assertSessionHasNoErrors();
        $session = PkpaCompreSession::sole();
        $student = $this->user('mahasiswa');
        $enrollment = $session->enrollment;
        $enrollment->update(['core_user_id' => $student->core_user_id]);
        $pdf = SimplePdfReport::table('Portofolio simulasi', [], ['Wahana'], [['Data fiktif']]);
        $documents = app(PkpaPortfolioSignedDocumentService::class);
        $scans = [];
        foreach (['APT' => 'Apotek', 'PBF' => 'PBF', 'PEM' => 'Pemerintahan'] as $code => $name) {
            $run = $this->documentRun($enrollment, $code, $name);
            $template = PkpaPortfolioTemplate::create(['code' => 'PORT-'.$code, 'name' => $name, 'practice_domain_id' => $run->practice_domain_id]);
            $portfolio = $run->currentPortfolio()->create([
                'pkpa_portfolio_template_id' => $template->id, 'pkpa_enrollment_id' => $enrollment->id,
                'pkpa_program_id' => $run->pkpa_program_id, 'practice_domain_id' => $run->practice_domain_id,
                'current_key' => 'RUN:'.$run->id, 'is_current' => true, 'status' => 'draft',
            ]);
            $scans[$code] = $documents->store($portfolio, UploadedFile::fake()->createWithContent('scan.pdf', $pdf), $student);
        }
        $oldPbf = $scans['PBF'];
        $scans['PBF'] = $documents->store($oldPbf->portfolio, UploadedFile::fake()->createWithContent('scan.pdf', $pdf), $student);
        $path = $scans['PEM']->path;
        $disk->delete($path);
        $show = route('management.pkpa-compre.sessions.show', $session);
        $this->get($show)->assertOk()->assertSee('2/3 laporan')->assertDontSee('Ajukan Sidang')
            ->assertSee(route('pkpa-signed-documents.show', $scans['PBF']))->assertDontSee(route('pkpa-signed-documents.show', $oldPbf).'"');
        $this->post(route('management.pkpa-compre.sessions.verify-eligibility', $session), ['intent' => 'submit'])
            ->assertSessionHasErrors('reports');
        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa'])
            ->get(route('student.pkpa-exams.index'))->assertOk()
            ->assertSee(route('student.pkpa-portfolios.index', ['run' => $scans['PEM']->portfolio->pkpa_rotation_run_id]));
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $disk->put($path, $pdf);
        $this->get($show)->assertOk()->assertSee('3/3 laporan')->assertSee('Ajukan Sidang');
        $this->get(route('pkpa-signed-documents.show', $scans['PEM']))->assertOk();

        $this->actingAs($student)->withSession(['active_role' => 'mahasiswa']);
        $this->get(route('student.pkpa-exams.index'))->assertOk()->assertSee('Tiga laporan lengkap.')
            ->assertSee(route('pkpa-signed-documents.show', $scans['PEM']))->assertDontSee('Siapkan Laporan Portofolio');
        $this->actingAs($this->user('mahasiswa'))->get(route('pkpa-signed-documents.show', $scans['PEM']))->assertForbidden();
        $this->assertSame(0, PkpaCompreSession::verified()->count());

        $internal = $session->internalScores->keyBy('panel_slot');
        $internalUrl = route('pkpa-compre.internal.portfolio', [$internal['internal_1'], $scans['APT']]);
        $externalUrl = route('pkpa-compre.external.portfolio', [$session->externalScore, $scans['PBF']]);
        $this->actingAs($users[0])->withSession(['active_role' => 'penguji'])->get($internalUrl)->assertNotFound();
        $this->get($externalUrl)->assertStatus(410);
        $this->get(route('pkpa-compre.external.open', $token))->assertRedirect();
        $this->get($externalUrl)->assertNotFound();

        $this->artisan('pkpa:ajukan-kompre-2026', ['--actor' => $this->coordinator->email, '--apply' => true])
            ->expectsOutput('1 jadwal diajukan. Tidak ada undangan atau tautan yang dikirim.')->assertSuccessful();
        $this->assertSame(['ia' => false, 'safa' => true], $session->fresh()->eligibility_snapshot['checks']);
        $this->assertSame($session->id, PkpaCompreSession::verified()->sole()->id);

        $this->get(route('pkpa-compre.internal.show', $internal['internal_1']))->assertOk()->assertSee($internalUrl)
            ->assertSee(route('pkpa-compre.internal.portfolio', [$internal['internal_1'], $scans['PEM']]))
            ->assertSee(route('pkpa-compre.internal.portfolio', [$internal['internal_1'], $scans['PBF']]));
        $this->get(route('pkpa-compre.internal.index'))->assertOk()->assertSee($internalUrl)
            ->assertSee(route('pkpa-compre.internal.portfolio', [$internal['internal_1'], $scans['PBF']]))
            ->assertSee('Undangan belum disahkan koordinator');
        $this->get($internalUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('pkpa-compre.internal.portfolio', [$internal['internal_1'], $oldPbf]))->assertNotFound();
        $this->actingAs($users[1])->withSession(['active_role' => 'penguji'])->get($internalUrl)->assertNotFound();
        $this->actingAs($users[2])->withSession(['active_role' => 'penguji'])
            ->get(route('pkpa-compre.internal.portfolio', [$internal['chair'], $scans['PBF']]))->assertOk();
        $this->get(route('pkpa-compre.external.score', $session->externalScore))->assertOk()->assertSee($externalUrl)
            ->assertDontSee(route('pkpa-signed-documents.show', $scans['PBF']));
        $this->get($externalUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('pkpa-compre.external.portfolio', [$session->externalScore, $oldPbf]))->assertNotFound();
        $this->get(route('pkpa-compre.external.portfolio', [$internal['chair'], $scans['PBF']]))->assertNotFound();
        $session->update(['external_domain' => 'APT']);
        $this->get($externalUrl)->assertNotFound();
        $apotek = route('pkpa-compre.external.portfolio', [$session->externalScore, $scans['APT']]);
        $this->get($apotek)->assertOk();
        $session->externalScore->examinerLink->update(['revoked_at' => now()]);
        $this->get($apotek)->assertStatus(410);
    }

    public function test_schedule_report_uses_the_same_filters_for_preview_print_pdf_and_excel(): void
    {
        [$first, $token] = $this->fixture();
        [$second] = $this->fixture();
        PkpaCompreExternalScore::findOrFail($first['external_score_id'])->update([
            'student_name_snapshot' => 'Peserta Laporan', 'student_number_snapshot' => '00260000000001',
        ]);
        PkpaCompreExternalScore::findOrFail($second['external_score_id'])->update([
            'student_name_snapshot' => 'Peserta Di Luar Filter', 'student_number_snapshot' => '00260000000002',
        ]);
        $this->actingAs($this->coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $store = route('management.pkpa-compre.sessions.store');
        $this->post($store, $first + ['room_number' => 'LT4-RUANG-1'])->assertSessionHasNoErrors();
        $this->post($store, $second + ['room_number' => 'LT4-RUANG-2'])->assertSessionHasNoErrors();
        $query = ['program_id' => $this->publication->pkpa_program_id, 'q' => '00260000000001', 'date' => '2026-12-29', 'status' => 'draft'];
        $preview = route('management.pkpa-compre.sessions.report.preview', $query);
        $pdfUrl = route('management.pkpa-compre.sessions.report.pdf', $query);
        $xlsxUrl = route('management.pkpa-compre.sessions.report.excel', $query);
        $this->get(route('management.pkpa-compre.sessions.index', $query))->assertOk()
            ->assertSee($preview)->assertSee($pdfUrl)->assertSee($xlsxUrl);
        $this->get($preview)->assertOk()->assertSee('Peserta Laporan')->assertSee('Lantai 4, Ruang 1')
            ->assertSee('Penguji Eksternal')->assertSee('Draf (0/2 syarat)')
            ->assertDontSee('Peserta Di Luar Filter')->assertDontSee($token)->assertDontSee('Rekap 60/40');
        $this->get(route('management.pkpa-compre.sessions.report.preview', $query + ['print' => 1]))
            ->assertOk()->assertSee('onload="window.print()"', false)->assertDontSee('Peserta Di Luar Filter');
        $this->get(route('management.pkpa-compre.sessions.report.preview', array_replace($query, ['status' => 'verified'])))
            ->assertOk()->assertSee('Tidak ada jadwal sesuai filter.');

        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('jadwal-sidang-komprehensif-pkpa.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('Peserta Laporan', $pdf->getContent());
        $this->assertStringNotContainsString('Peserta Di Luar Filter', $pdf->getContent());

        $xlsx = $this->get($xlsxUrl)->assertOk()->assertDownload('jadwal-sidang-komprehensif-pkpa.xlsx');
        $book = IOFactory::load($xlsx->baseResponse->getFile()->getPathname());
        $sheet = $book->getActiveSheet();
        $this->assertSame('Peserta Laporan', $sheet->getCell('E4')->getValue());
        $this->assertSame('00260000000001', $sheet->getCell('F4')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F4')->getDataType());
        $this->assertSame('Draf (0/2 syarat)', $sheet->getCell('K4')->getValue());
        $this->assertSame(4, $sheet->getHighestDataRow());
        $book->disconnectWorksheets();

        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa']);
        foreach ([$preview, $pdfUrl, $xlsxUrl] as $url) {
            $this->get($url)->assertForbidden();
        }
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

    public function test_pending_report_distinguishes_draft_schedule_and_unsubmitted_examiners(): void
    {
        [$data] = $this->fixture();
        $schedule = app(\App\Services\PkpaCompreScheduleService::class);
        $session = $schedule->schedule($data, $this->coordinator);
        $program = \App\Models\PkpaProgram::findOrFail($this->publication->pkpa_program_id);
        $report = app(\App\Services\PkpaPendingEvaluationReport::class);
        $this->assertSame('Jadwal masih draf', $report->rows($program, '')->sole()[4]);
        $schedule->verifyEligibility($session, $this->checks(), $this->coordinator);
        $this->assertCount(4, $report->rows($program, ''));
        $session->internalScores()->update(['status' => 'submitted', 'total' => 0]);
        $session->externalScore->update(['status' => 'draft', 'total' => 80]);
        $this->assertSame('Draf belum dikirim', $report->rows($program, '')->sole()[4]);
        $session->externalScore->update(['status' => 'submitted']);
        $this->assertCount(0, $report->rows($program, ''));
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
