<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PkpaCompreInvitationDraft extends Model
{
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
