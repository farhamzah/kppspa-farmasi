<?php

namespace App\Services;

use App\Models\PkpaLogbookAttachment;
use App\Models\PkpaLogbookEntry;
use App\Models\PkpaLogbookReview;
use App\Models\PkpaRotationRun;
use App\Models\User;
use App\Services\Concerns\AuthorizesPkpaRotationActors;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PkpaLogbookService
{
    use AuthorizesPkpaRotationActors;

    public function __construct(private readonly PkpaAuditService $audit, private readonly PkpaRotationProgressService $progress) {}

    public function restoreHiddenSubmittedEntries(PkpaRotationRun $run, ?User $actor): int
    {
        $this->ensureStudentOwnsRun($run, $actor);

        return DB::transaction(function () use ($run, $actor) {
            $entries = PkpaLogbookEntry::onlyTrashed()
                ->where('pkpa_rotation_run_id', $run->id)
                ->where(function ($query) {
                    $query->whereNotIn('status', ['draft', 'revision_requested'])
                        ->orWhereNull('status');
                })
                ->lockForUpdate()
                ->get();

            foreach ($entries as $entry) {
                $entry->restore();
                $this->audit->record($actor, 'pkpa_logbook_restored', $entry->fresh());
            }

            return $entries->count();
        });
    }

    public function save(PkpaRotationRun $run, array $data, ?User $actor): PkpaLogbookEntry
    {
        $this->ensureStudentOwnsRun($run, $actor);
        $this->validateEntry($run, $data);
        $keyDate = Carbon::parse($data['entry_date'] ?? $data['period_start_date'])->toDateString();
        $entryKey = 'RUN:'.$run->id.':'.$keyDate;

        return DB::transaction(function () use ($run, $data, $actor, $entryKey, $keyDate) {
            $entry = isset($data['id'])
                ? PkpaLogbookEntry::withTrashed()->whereKey($data['id'])->lockForUpdate()->first()
                : null;

            if (! $entry) {
                $entry = PkpaLogbookEntry::withTrashed()
                    ->where('pkpa_rotation_run_id', $run->id)
                    ->where('entry_key', $entryKey)
                    ->lockForUpdate()
                    ->first();
            }

            if ($entry && (int) $entry->pkpa_rotation_run_id !== (int) $run->id) {
                throw ValidationException::withMessages(['authorization' => 'Logbook tidak sesuai dengan rotasi yang sedang dibuka.']);
            }

            if ($entry && PkpaLogbookEntry::withTrashed()
                ->where('pkpa_rotation_run_id', $run->id)
                ->where('entry_key', $entryKey)
                ->whereKeyNot($entry->id)
                ->exists()) {
                throw ValidationException::withMessages(['entry_date' => 'Logbook untuk tanggal ini sudah ada.']);
            }

            if ($entry?->trashed()) {
                $entry->restore();
                $entry->refresh();
            }

            if ($entry && ! in_array($entry->status, ['draft', 'revision_requested'], true)) {
                throw ValidationException::withMessages(['logbook' => 'Logbook untuk tanggal ini sudah dikirim dan tidak dapat diubah langsung.']);
            }

            $payload = [
                'entry_date' => $keyDate,
                'period_start_date' => $keyDate,
                'period_end_date' => $keyDate,
                'title' => trim($data['title']),
                'activity_summary' => trim($data['activity_summary']),
                'learning_outcomes' => trim($data['learning_outcomes']),
                'reflection' => trim($data['reflection']),
                'problems_encountered' => array_key_exists('problems_encountered', $data) ? $data['problems_encountered'] : $entry?->problems_encountered,
                'follow_up_plan' => array_key_exists('follow_up_plan', $data) ? $data['follow_up_plan'] : $entry?->follow_up_plan,
                'practice_minutes' => $data['practice_minutes'] ?? null,
                'updated_by_core_user_id' => $actor?->core_user_id,
                'row_version' => ($entry?->row_version ?? 0) + 1,
                'entry_key' => $entryKey,
            ];

            $entry = $entry
                ? tap($entry)->update($payload)
                : PkpaLogbookEntry::create(array_merge($payload, [
                    'pkpa_rotation_run_id' => $run->id,
                    'status' => 'draft',
                    'created_by_core_user_id' => $actor?->core_user_id,
                ]));

            $this->audit->record($actor, 'pkpa_logbook_saved', $entry);

            return $entry->refresh();
        });
    }

    public function submit(PkpaLogbookEntry $entry, ?User $actor): PkpaLogbookEntry
    {
        $run = $entry->rotationRun()->firstOrFail();
        $this->ensureStudentOwnsRun($run, $actor);
        if (! in_array($entry->status, ['draft', 'revision_requested'], true)) {
            throw ValidationException::withMessages(['logbook' => 'Logbook tidak dapat dikirim pada status saat ini.']);
        }
        $run->loadMissing('supervisorHistories', 'currentAssignment.supervisors');
        $hasFieldSupervisor = $run->activeSupervisor('field') !== null
            || $run->currentAssignment?->supervisors->contains(fn ($supervisor) => $supervisor->supervisor_type === 'field' && $supervisor->status === 'assigned');
        if (config('my_pkpa.preceptor_document_validation_enabled') && ! $hasFieldSupervisor) {
            throw ValidationException::withMessages(['preseptor' => 'Preseptor belum ditetapkan. Logbook dapat disimpan sebagai draf dan dikirim setelah preseptor tersedia.']);
        }
        $entry->update(['status' => 'submitted', 'submitted_at' => now(), 'submitted_by_core_user_id' => $actor?->core_user_id, 'row_version' => $entry->row_version + 1]);
        $this->audit->record($actor, 'pkpa_logbook_submitted', $entry);
        $this->progress->snapshot($run, 'logbook_submit');

        return $entry->refresh();
    }

    public function fieldReview(PkpaLogbookEntry $entry, string $action, ?string $comments, ?User $actor): PkpaLogbookEntry
    {
        if (! config('my_pkpa.preceptor_document_validation_enabled')) {
            throw ValidationException::withMessages(['logbook' => 'Validasi logbook dilakukan oleh Pembimbing Dalam.']);
        }
        $run = $entry->rotationRun()->with('supervisorHistories')->firstOrFail();
        $this->ensureFieldSupervisor($run, $actor);
        if (! in_array($action, ['approved', 'revision_requested', 'rejected'], true)) {
            throw ValidationException::withMessages(['action' => 'Aksi review logbook tidak valid.']);
        }
        if (in_array($action, ['revision_requested', 'rejected'], true) && blank($comments)) {
            throw ValidationException::withMessages(['comments' => 'Catatan wajib diisi untuk revisi atau penolakan.']);
        }
        if ($entry->status !== 'submitted') {
            throw ValidationException::withMessages(['logbook' => 'Hanya logbook terkirim yang dapat divalidasi.']);
        }

        $entry->update([
            'status' => $action === 'approved' ? 'field_approved' : $action,
            'field_reviewed_at' => now(),
            'locked_at' => null,
            'row_version' => $entry->row_version + 1,
        ]);
        $this->review($entry, 'field', $action, $comments, $actor);
        $this->progress->snapshot($run, 'logbook_field_review');

        return $entry->refresh();
    }

    public function internalReview(PkpaLogbookEntry $entry, string $action, ?string $comments, ?User $actor): PkpaLogbookEntry
    {
        return DB::transaction(function () use ($entry, $action, $comments, $actor) {
            $entry = PkpaLogbookEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $run = $entry->rotationRun()->with('supervisorHistories')->firstOrFail();
            $this->ensureInternalSupervisor($run, $actor);
            if (! in_array($action, ['approved', 'revision_requested', 'rejected'], true)) {
                throw ValidationException::withMessages(['action' => 'Aksi validasi pembimbing dalam tidak valid.']);
            }
            if (in_array($action, ['revision_requested', 'rejected'], true) && blank($comments)) {
                throw ValidationException::withMessages(['comments' => 'Catatan wajib diisi untuk revisi atau penolakan.']);
            }
            if (! in_array($entry->status, PkpaLogbookEntry::internalReviewStatuses(), true)) {
                throw ValidationException::withMessages(['logbook' => 'Hanya logbook dalam antrean pemeriksaan yang dapat divalidasi.']);
            }

            $entry->update([
                'status' => $action === 'approved' ? 'internal_approved' : $action,
                'internal_reviewed_at' => now(),
                'locked_at' => $action === 'approved' ? now() : null,
                'row_version' => $entry->row_version + 1,
            ]);
            $this->review($entry, 'internal', $action, $comments, $actor);
            $this->progress->snapshot($run, 'logbook_internal_review');

            return $entry->refresh();
        });
    }

    public function storeAttachment(PkpaLogbookEntry $entry, UploadedFile $file, ?User $actor): PkpaLogbookAttachment
    {
        $run = $entry->rotationRun()->firstOrFail();
        $this->ensureStudentOwnsRun($run, $actor);
        if (! in_array($entry->status, ['draft', 'revision_requested'], true)) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran hanya dapat ditambahkan sebelum logbook dikirim.']);
        }
        if ($file->getSize() > ((int) config('my_pkpa.logbook_attachment_max_kb', 5120) * 1024)) {
            throw ValidationException::withMessages(['attachment' => 'Ukuran lampiran melebihi batas.']);
        }
        $allowed = config('my_pkpa.logbook_attachment_allowed_mimes', []);
        if (! in_array($file->getMimeType(), $allowed, true)) {
            throw ValidationException::withMessages(['attachment' => 'Tipe lampiran tidak diizinkan.']);
        }
        $disk = config('my_pkpa.logbook_attachment_disk', 'local');
        $storedName = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs('pkpa-logbooks/'.$entry->id, $storedName, $disk);

        return PkpaLogbookAttachment::create([
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'file',
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename' => $storedName,
            'disk' => $disk,
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'checksum' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by_core_user_id' => $actor?->core_user_id,
        ]);
    }

    public function storeExternalLink(PkpaLogbookEntry $entry, array $data, ?User $actor): PkpaLogbookAttachment
    {
        $run = $entry->rotationRun()->firstOrFail();
        $this->ensureStudentOwnsRun($run, $actor);
        if (! in_array($entry->status, ['draft', 'revision_requested', 'submitted'], true)) {
            throw ValidationException::withMessages(['external_url' => 'Tautan bukti hanya dapat ditambahkan saat logbook masih draf, perlu revisi, atau menunggu validasi preseptor.']);
        }

        $url = $this->normalizeExternalUrl($data['external_url'] ?? null);
        $label = trim((string) ($data['link_label'] ?? ''));

        if ($url === null) {
            throw ValidationException::withMessages(['external_url' => 'Tautan bukti wajib diisi.']);
        }

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', $url)) {
            throw ValidationException::withMessages(['external_url' => 'Tautan bukti harus berupa URL http:// atau https:// yang valid.']);
        }

        return PkpaLogbookAttachment::create([
            'pkpa_logbook_entry_id' => $entry->id,
            'attachment_type' => 'external_link',
            'original_filename' => $label !== '' ? $label : 'Tautan bukti Google Drive',
            'stored_filename' => 'external-link',
            'disk' => 'external',
            'path' => $url,
            'mime_type' => 'text/uri-list',
            'file_size' => 0,
            'checksum' => null,
            'external_url' => $url,
            'link_label' => $label !== '' ? $label : 'Tautan bukti Google Drive',
            'uploaded_by_core_user_id' => $actor?->core_user_id,
        ]);
    }

    public function downloadResponse(PkpaLogbookAttachment $attachment, ?User $actor)
    {
        $this->ensureCanAccessAttachment($attachment, $actor);

        if ($attachment->isExternalLink()) {
            return redirect()->away($attachment->externalDownloadUrl() ?? $attachment->previewUrl() ?? '/');
        }

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }

    public function deleteDraft(PkpaLogbookEntry $entry, ?User $actor): void
    {
        $run = $entry->rotationRun()->with('supervisorHistories')->firstOrFail();
        $this->ensureStudentOwnsRun($run, $actor);

        if (! in_array($entry->status, ['draft', 'revision_requested'], true)) {
            throw ValidationException::withMessages(['logbook' => 'Logbook yang sudah dikirim tidak dapat dihapus langsung.']);
        }

        foreach ($entry->attachments as $attachment) {
            if ($attachment->isFileUpload() && $attachment->disk !== 'external' && $attachment->path) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
            $attachment->delete();
        }

        $entry->delete();
        $this->audit->record($actor, 'pkpa_logbook_deleted', $entry);
    }

    private function review(PkpaLogbookEntry $entry, string $type, string $action, ?string $comments, ?User $actor): void
    {
        PkpaLogbookReview::create([
            'pkpa_logbook_entry_id' => $entry->id,
            'reviewer_type' => $type,
            'reviewer_core_user_id' => $actor?->core_user_id ?? 'system',
            'action' => $action,
            'comments' => $comments,
            'reviewed_at' => now(),
        ]);
        $this->audit->record($actor, 'pkpa_logbook_reviewed', $entry, null, ['type' => $type, 'action' => $action]);
    }

    private function normalizeExternalUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $url = trim($value);
        $url = trim($url, "\"'<>");
        $url = preg_replace('/\s+/', '', $url) ?? $url;

        if ($url === '') {
            return null;
        }

        if (! preg_match('~^[a-z][a-z0-9+.-]*://~i', $url) && preg_match('~^(www\.|drive\.google\.com/|docs\.google\.com/|photos\.app\.goo\.gl/|forms\.gle/)~i', $url)) {
            $url = 'https://'.$url;
        }

        return $url;
    }

    private function validateEntry(PkpaRotationRun $run, array $data): void
    {
        foreach (['title', 'activity_summary', 'learning_outcomes', 'reflection'] as $field) {
            if (blank($data[$field] ?? null)) {
                throw ValidationException::withMessages([$field => 'Kolom ini wajib diisi.']);
            }
        }
        $date = Carbon::parse($data['entry_date'] ?? $data['period_start_date'] ?? null);
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['entry_date' => 'Tanggal logbook tidak boleh melebihi hari ini.']);
        }
        if ($date->lt($run->scheduled_start_date) || $date->gt($run->scheduled_end_date)) {
            throw ValidationException::withMessages(['entry_date' => 'Tanggal logbook harus berada dalam periode rotasi.']);
        }
    }
}
