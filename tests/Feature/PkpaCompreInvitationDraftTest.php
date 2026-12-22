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

    protected function inspectDrafts(iterable $drafts): void {}

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'profile_completed' => true, 'core_user_id' => 260000 + User::count()]);
        $user->roles()->sync(Role::where('name', $role)->pluck('id'));

        return $user;
    }
}
