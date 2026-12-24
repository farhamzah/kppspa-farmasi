<?php

namespace App\Support;

use App\Models\PkpaAttendanceRecord;
use App\Models\PkpaLogbookEntry;
use App\Models\PkpaRotationRun;
use Illuminate\Support\Collection;

final class PkpaDailyActivity
{
    public const EXEMPT_TYPES = ['permit', 'sick', 'institution_closed'];

    public const TYPES = ['present' => 'Hadir', 'permit' => 'Izin', 'sick' => 'Sakit', 'institution_closed' => 'Tempat tutup'];

    public function __construct(
        public readonly PkpaRotationRun $run,
        public readonly string $date,
        public readonly ?PkpaAttendanceRecord $attendance,
        public readonly ?PkpaLogbookEntry $logbook,
    ) {}

    public static function forRun(PkpaRotationRun $run, bool $includeDrafts = false): Collection
    {
        $attendance = $run->attendanceRecords->toBase()
            ->reject(fn ($record) => ! $includeDrafts && $record->submission_status === 'draft')
            ->keyBy(fn ($record) => $record->attendance_date->toDateString());
        $entries = $run->logbookEntries->toBase()
            ->reject(fn ($entry) => ! $includeDrafts && $entry->status === 'draft')
            ->keyBy(fn ($entry) => $entry->entry_date->toDateString());

        return $attendance->keys()->merge($entries->keys())->unique()->sortDesc()->values()
            ->map(fn ($date) => new self($run, $date, $attendance->get($date), $entries->get($date)));
    }

    public function attendanceReady(): bool
    {
        return $this->attendance?->submission_status === 'submitted';
    }

    public function logbookReady(): bool
    {
        return in_array($this->logbook?->status, PkpaLogbookEntry::internalReviewStatuses(), true);
    }

    public function exempt(): bool
    {
        return in_array($this->attendance?->attendance_type, self::EXEMPT_TYPES, true);
    }

    public function corrections(): Collection
    {
        return $this->attendance?->correctionRequests->where('status', 'submitted') ?? collect();
    }

    public function pending(): bool
    {
        return $this->attendanceReady() || $this->logbookReady() || $this->corrections()->isNotEmpty();
    }

    public function complete(): bool
    {
        return $this->attendance?->submission_status === 'approved'
            && ($this->logbook?->status === 'internal_approved' || (! $this->logbook && $this->exempt()))
            && $this->corrections()->isEmpty();
    }

    public function outstandingLabel(): string
    {
        $reasons = [];
        if ($this->corrections()->isNotEmpty()) {
            $reasons[] = 'Koreksi presensi diajukan';
        }
        if ($this->attendance?->submission_status !== 'approved') {
            $reasons[] = 'Presensi: '.$this->attendanceLabel();
        }
        if ($this->logbook?->status !== 'internal_approved' && ($this->logbook || ! $this->exempt())) {
            $reasons[] = 'Logbook: '.$this->logbookLabel();
        }

        return implode(' / ', $reasons);
    }

    public function attendanceLabel(): string
    {
        return match ($this->attendance?->submission_status) {
            'approved' => 'Disetujui',
            'submitted' => 'Perlu diperiksa',
            'revision_requested' => 'Perlu revisi',
            'rejected' => 'Ditolak',
            'draft' => 'Draf',
            default => 'Belum dikirim',
        };
    }

    public function logbookLabel(): string
    {
        return match (true) {
            $this->logbookReady() => 'Perlu diperiksa',
            $this->logbook?->status === 'internal_approved' => 'Disetujui',
            $this->logbook?->status === 'revision_requested' => 'Perlu revisi',
            $this->logbook?->status === 'rejected' => 'Ditolak',
            $this->logbook?->status === 'draft' => 'Draf',
            $this->logbook?->status === 'submitted' => 'Menunggu Preseptor',
            ! $this->logbook && $this->exempt() => 'Tidak wajib',
            default => $this->logbook?->status ?? 'Belum dikirim',
        };
    }

    // Bind the selection to the exact non-draft versions displayed to the reviewer.
    public function selection(): string
    {
        return implode(':', [$this->run->id, $this->date, $this->attendance?->id ?? 0,
            $this->attendance?->row_version ?? 0, $this->logbook?->id ?? 0, $this->logbook?->row_version ?? 0]);
    }
}
