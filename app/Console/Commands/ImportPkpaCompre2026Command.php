<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PkpaCompreInvitationDraftService;
use App\Services\PkpaCompreRosterImportService;
use App\Services\PkpaCompreScheduleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ImportPkpaCompre2026Command extends Command
{
    protected $signature = 'pkpa:import-compre-2026
        {file : Jalur JSON daftar undangan, di luar direktori publik}
        {--actor= : Email akun Koordinator PKPA aktif}
        {--undangan-eksternal : Siapkan draf surat saja, tanpa impor jadwal}
        {--apply : Simpan sebagai draf setelah preview diperiksa}';

    protected $description = 'Periksa dan impor jadwal Sidang Komprehensif 29-30 Desember 2026 dari dua undangan.';

    public function handle(PkpaCompreRosterImportService $import, PkpaCompreScheduleService $schedule, PkpaCompreInvitationDraftService $invitations): int
    {
        try {
            $file = (string) $this->argument('file');
            if (! is_file($file) || ! is_readable($file) || filesize($file) > 262144) {
                throw new RuntimeException('Pilih file JSON lokal yang dapat dibaca, maksimal 256 KB.');
            }
            $document = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($document)) {
                throw new RuntimeException('Dokumen JSON harus memuat daftar undangan.');
            }
            Validator::make($document, [
                'program_id' => ['required', 'integer'],
                'sources' => ['required', 'array', 'size:2'],
                'sessions' => ['required', 'array', 'list', 'size:36'],
                'sessions.*.date' => ['required', 'in:2026-12-29,2026-12-30'],
                'sessions.*.no' => ['required', 'integer', 'between:1,18'],
                'sessions.*.room' => ['required', 'regex:/^Ruang [1-5]$/'],
                'sessions.*.start' => ['required', 'date_format:H:i'],
                'sessions.*.end' => ['required', 'date_format:H:i'],
                'sessions.*.nim' => ['required', 'string', 'regex:/^[0-9]{12,20}$/'],
                'sessions.*.student' => ['required', 'string', 'max:200'],
                'sessions.*.chair' => ['required', 'string', 'max:200'],
                'sessions.*.internal_1' => ['required', 'string', 'max:200'],
                'sessions.*.internal_2' => ['required', 'string', 'max:200'],
                'sessions.*.external' => ['required', 'string', 'max:200'],
            ])->validate();
            $actor = User::where('email', $this->option('actor'))->where('status', 'active')
                ->whereHas('roles', fn ($q) => $q->where('name', 'koordinator_kp'))->first();
            if (! $actor) {
                throw new RuntimeException('Isi --actor dengan email akun Koordinator PKPA aktif.');
            }
            $apply = (bool) $this->option('apply');
            if ($this->option('undangan-eksternal')) {
                $result = $invitations->fromRoster($document, $actor, $apply, $import);
                $this->table(['Draf sudah ada', $apply ? 'Draf surat disimpan' : 'Siap disimpan'], [[$result['existing'], $result['new']]]);
                $this->info($apply
                    ? 'Draf tersimpan di Surat Undangan Eksternal. Tidak ditandatangani, tidak dikirim, dan tidak mengubah jadwal.'
                    : 'Preview draf lulus. Tidak ada data yang disimpan. Gunakan --apply setelah diperiksa.');

                return self::SUCCESS;
            }
            $result = $import->run($document, $schedule, $actor, $apply);
            $this->table(['29 Desember', '30 Desember', 'Sudah cocok', $apply ? 'Draf disimpan' : 'Siap disimpan sebagai draf'], [
                [18, 18, $result['existing'], $result['new']],
            ]);
            $this->info($apply
                ? 'Tidak ada syarat yang dicentang dan tidak ada undangan atau tautan yang dikirim.'
                : 'Preview lulus. Belum ada perubahan. Gunakan --apply setelah diperiksa.');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Impor dihentikan. Tidak ada sesi atau draf surat baru disimpan.');
            $message = $error instanceof ValidationException ? implode(PHP_EOL, $error->validator->errors()->all()) : $error->getMessage();
            $this->line($message);

            return self::FAILURE;
        }
    }
}
