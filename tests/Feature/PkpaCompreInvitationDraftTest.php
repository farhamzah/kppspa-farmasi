<?php

namespace Tests\Feature;

use App\Models\PkpaCompreInvitationDraft;
use App\Models\PkpaProgram;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PkpaCompreInvitationDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_invitation_drafts_are_private_and_do_not_require_saved_sessions(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $coordinator = $this->user('koordinator_kp');
        $program = PkpaProgram::create(['code' => 'PKPA-2026-G1', 'name' => 'PKPA Simulasi']);
        $document = $this->roster($program);
        $file = tempnam(sys_get_temp_dir(), 'pkpa-invite-');
        $args = ['file' => $file, '--actor' => $coordinator->email, '--undangan-eksternal' => true];
        try {
            file_put_contents($file, json_encode($document, JSON_THROW_ON_ERROR));
            $this->artisan('pkpa:import-compre-2026', $args)->assertSuccessful();
            $this->assertDatabaseCount('pkpa_compre_invitation_drafts', 0);
            $this->artisan('pkpa:import-compre-2026', $args + ['--apply' => true])->assertSuccessful();
            $this->artisan('pkpa:import-compre-2026', $args + ['--apply' => true])->assertSuccessful();
            $this->assertDatabaseCount('pkpa_compre_invitation_drafts', 11);
            $this->assertDatabaseCount('pkpa_compre_sessions', 0);
            $this->assertDatabaseCount('pkpa_compre_examiner_links', 0);
            $document['sessions'][0]['room'] = 'Ruang 5';
            file_put_contents($file, json_encode($document, JSON_THROW_ON_ERROR));
            $this->artisan('pkpa:import-compre-2026', $args + ['--apply' => true])->assertFailed();
            $this->assertDatabaseCount('pkpa_compre_invitation_drafts', 11);
        } finally {
            unlink($file);
        }

        $drafts = PkpaCompreInvitationDraft::all();
        $draft = $drafts->first(fn ($row) => collect($row->schedule_snapshot['sessions'])->pluck('date')->unique()->count() === 2);
        $url = route('management.pkpa-compre.invitation-drafts.show', $draft);
        $this->get($url)->assertRedirectToRoute('login');
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa'])->get($url)->assertForbidden();
        $this->actingAs($coordinator)->withSession(['active_role' => 'koordinator_kp']);
        $this->get(route('management.pkpa-compre.index', ['program_id' => $program->id]))->assertOk()->assertSee('Surat Undangan Eksternal');
        $this->get(route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $program->id]))
            ->assertOk()->assertSee('11 draf tersimpan')->assertSee($draft->recipient_name);
        $this->get(route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $program->id, 'q' => 'Tidak ditemukan']))
            ->assertOk()->assertSee('Tidak ada penguji yang cocok')->assertDontSee($draft->recipient_name);
        $this->get($url)->assertOk()->assertSee('DRAF / BELUM DISAHKAN')->assertSee('29 Des 2026')->assertSee('30 Des 2026')
            ->assertSee('logo-ubp-karawang.png')->assertSee('TERAKREDITASI LAM-PTKes')->assertSee('info@ubpkarawang.ac.id')
            ->assertSee('belum memiliki nomor surat resmi, tanda tangan, atau QR validasi')->assertDontSee($document['sessions'][0]['nim']);
        $this->inspectDrafts($drafts);
    }

    protected function roster(PkpaProgram $program): array
    {
        $rows = [];
        foreach (['2026-12-29', '2026-12-30'] as $day => $date) {
            for ($index = 0; $index < 18; $index++) {
                $key = $index % 6;
                $rows[] = [
                    'date' => $date, 'no' => $index + 1, 'room' => 'Ruang 1', 'start' => '08:00', 'end' => '09:30',
                    'nim' => (string) (26000000000000 + count($rows)), 'student' => 'Peserta Simulasi '.count($rows),
                    'chair' => 'Ketua Simulasi', 'internal_1' => 'Penguji Satu', 'internal_2' => 'Penguji Dua',
                    'external' => 'Penguji Eksternal '.($key === 0 ? 0 : $day * 5 + $key),
                ];
            }
        }

        return ['program_id' => $program->id, 'sources' => ['409/D/A/2026', '410/D/A/2026'], 'sessions' => $rows];
    }

    public function test_coordinator_can_authorize_once_and_public_validation_excludes_private_links(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $actor = $this->user('koordinator_kp');
        $program = PkpaProgram::create(['code' => 'ISSUE', 'name' => 'Simulasi']);
        $draft = PkpaCompreInvitationDraft::create([
            'pkpa_program_id' => $program->id, 'roster_code' => 'test', 'recipient_key' => 'examiner',
            'recipient_name' => 'Penguji Contoh', 'created_by' => $actor->id,
            'schedule_snapshot' => ['sources' => ['Jadwal'], 'location' => 'Gedung B', 'sessions' => [
                ['date' => '2026-12-29', 'start' => '08:00', 'end' => '09:30', 'room' => 'Ruang 1', 'student' => 'Mahasiswa Privat'],
            ]],
        ]);
        $url = route('management.pkpa-compre.invitation-drafts.authorize', $draft);
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa'])
            ->post($url, ['confirm' => 1])->assertForbidden();
        $this->actingAs($actor)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url)->assertSessionHasErrors('confirm');
        $this->assertNull($draft->fresh()->authorized_at);
        $this->post($url, ['confirm' => 1])->assertRedirectToRoute('management.pkpa-compre.invitation-drafts.show', $draft);
        $draft->refresh();
        $this->assertSame('2026-12-22', $draft->issued_on->toDateString());
        $this->assertSame($actor->id, (int) $draft->authorized_by);
        $number = $draft->letter_number;
        $code = $draft->verification_code;
        $this->post($url, ['confirm' => 1])->assertRedirect();
        $this->assertSame($number, $draft->fresh()->letter_number);
        $this->assertSame($code, $draft->fresh()->verification_code);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))->assertOk()
            ->assertSee($number)->assertSee('22 Desember 2026')->assertSee('QR Validasi Surat')
            ->assertSee('<title>Undangan-Penguji-penguji-contoh-'.\Illuminate\Support\Str::slug(str_replace('/', '-', $number)).'</title>', false)
            ->assertSee('size: A4 portrait', false)
            ->assertDontSee('DRAF / BELUM DISAHKAN');
        auth()->logout();
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertOk()
            ->assertSee($number)->assertDontSee('Mahasiswa Privat')->assertDontSee('data-assessment-qr');
        $this->get(route('pkpa-compre.invitation.verify', (string) \Illuminate\Support\Str::uuid()))->assertNotFound();
        $cancelUrl = route('management.pkpa-compre.invitation-drafts.cancel', $draft);
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa'])
            ->post($cancelUrl, ['reason' => 'Perbaikan jabatan', 'confirm' => 1])->assertForbidden();
        $this->actingAs($actor)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($cancelUrl, ['confirm' => 1])->assertSessionHasErrors('reason');
        $snapshot = $draft->schedule_snapshot;
        $this->post($cancelUrl, ['reason' => 'Perbaikan jabatan', 'confirm' => 1])->assertRedirect();
        $draft->refresh();
        $this->assertNull($draft->authorized_at);
        $this->assertSame($snapshot, $draft->schedule_snapshot);
        $this->assertSame($code, $draft->authorization_history[$code]['verification_code']);
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertStatus(410);
        $this->post($url, ['confirm' => 1])->assertRedirect();
        $draft->refresh();
        $this->assertSame($number, $draft->letter_number);
        $this->assertNotSame($code, $draft->verification_code);
        $this->get(route('management.pkpa-compre.invitation-drafts.show', $draft))->assertOk()
            ->assertSee('Ketua Program Studi Profesi Apoteker')->assertSee('signer=head_of_program', false)
            ->assertSee('signer=dean', false)->assertSee('SUDAH DISAHKAN');
        $this->get(route('pkpa-compre.invitation.verify', $code))->assertStatus(410);
    }

    public function test_bulk_authorization_is_scoped_and_preserves_issued_letters(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $actor = $this->user('koordinator_kp');
        $program = PkpaProgram::create(['code' => 'BULK', 'name' => 'Simulasi']);
        $other = PkpaProgram::create(['code' => 'OTHER', 'name' => 'Lain']);
        $drafts = collect([$program, $program, $other])->map(fn ($p, $i) => PkpaCompreInvitationDraft::create([
            'pkpa_program_id' => $p->id, 'roster_code' => 'test', 'recipient_key' => 'examiner'.$i,
            'recipient_name' => 'Penguji '.$i, 'created_by' => $actor->id,
            'schedule_snapshot' => ['sessions' => [['date' => '2026-12-29']]],
        ]));
        $url = route('management.pkpa-compre.invitation-drafts.authorize-selected');
        $payload = ['program_id' => $program->id, 'draft_ids' => $drafts->take(2)->pluck('id')->all(), 'confirm' => 1];
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa'])->post($url, $payload)->assertForbidden();
        $this->actingAs($actor)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($url, array_diff_key($payload, ['confirm' => true]))->assertSessionHasErrors('confirm');
        $this->post($url, array_replace($payload, ['draft_ids' => $drafts->pluck('id')->all()]))->assertStatus(422);
        $this->assertSame(0, PkpaCompreInvitationDraft::whereNotNull('authorized_at')->count());
        $this->post($url, $payload)->assertRedirect();
        $codes = PkpaCompreInvitationDraft::orderBy('id')->pluck('verification_code')->all();
        $this->assertSame(2, PkpaCompreInvitationDraft::whereNotNull('authorized_at')->count());
        $this->post($url, $payload)->assertRedirect();
        $this->assertSame($codes, PkpaCompreInvitationDraft::orderBy('id')->pluck('verification_code')->all());
        $this->assertNull($drafts->last()->fresh()->authorized_at);
        $cancelUrl = route('management.pkpa-compre.invitation-drafts.cancel-selected');
        $cancel = $payload + ['reason' => 'Perbaikan tata letak'];
        $this->actingAs($this->user('mahasiswa'))->withSession(['active_role' => 'mahasiswa'])
            ->post($cancelUrl, $cancel)->assertForbidden();
        $this->actingAs($actor)->withSession(['active_role' => 'koordinator_kp']);
        $this->post($cancelUrl, array_diff_key($cancel, ['reason' => true]))->assertSessionHasErrors('reason');
        $this->post($cancelUrl, array_replace($cancel, ['draft_ids' => $drafts->pluck('id')->all()]))->assertStatus(422);
        $this->assertSame(2, PkpaCompreInvitationDraft::whereNotNull('authorized_at')->count());
        $this->post($cancelUrl, $cancel)->assertRedirect();
        $this->assertSame(0, PkpaCompreInvitationDraft::whereNotNull('authorized_at')->count());
        $this->post($cancelUrl, $cancel)->assertRedirect();
        foreach ($drafts->take(2) as $draft) {
            $this->assertCount(1, $draft->fresh()->authorization_history);
        }
        $this->assertNull($drafts->last()->fresh()->authorization_history);
    }

    protected function inspectDrafts(iterable $drafts): void {}

    public function test_legacy_revision_suffix_is_hidden_without_changing_stored_number(): void
    {
        $draft = new PkpaCompreInvitationDraft();
        $draft->setRawAttributes(['letter_number' => '0005/UND-PKPA/FF-UBP/XII/2026/R4'], true);
        $this->assertSame('0005/UND-PKPA/FF-UBP/XII/2026', $draft->letter_number);
        $this->assertSame('0005/UND-PKPA/FF-UBP/XII/2026/R4', $draft->getRawOriginal('letter_number'));
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'profile_completed' => true, 'core_user_id' => 260000 + User::count()]);
        $user->roles()->sync(Role::where('name', $role)->pluck('id'));

        return $user;
    }
}
