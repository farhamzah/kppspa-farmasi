<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PkpaCompreInvitationDraft extends Model
{
    public function isInternal(): bool
    {
        return ($this->schedule_snapshot['recipient_type'] ?? 'external') === 'internal';
    }

    public static function approvedForScore(PkpaCompreExternalScore $score): ?self
    {
        return static::where('pkpa_program_id', $score->compreSession->enrollment->pkpa_program_id)
            ->where('schedule_snapshot->recipient_type', 'internal')
            ->where('schedule_snapshot->assessor_user_id', $score->assessor_user_id)
            ->where('schedule_snapshot->stage', $score->compreSession->stage)
            ->whereNotNull('authorized_at')->whereNotNull('verification_code')
            ->get()->first(fn ($letter) => collect($letter->schedule_snapshot['sessions'] ?? [])
                ->contains(fn ($session) => (int) $session['id'] === (int) $score->compreSession->id));
    }

    protected $fillable = ['pkpa_program_id', 'roster_code', 'recipient_key', 'recipient_name', 'schedule_snapshot', 'created_by'];

    protected function letterNumber(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn (?string $value) => $value === null ? null : preg_replace('/\/R[0-9]+$/', '', $value),
        );
    }

    protected function casts(): array
    {
        return ['schedule_snapshot' => 'array', 'authorization_snapshot' => 'array', 'authorization_history' => 'array', 'issued_on' => 'date', 'authorized_at' => 'datetime'];
    }
}
