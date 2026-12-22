<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PkpaCompreSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'eligibility_snapshot' => 'array'];
    }

    public function externalScore(): BelongsTo
    {
        return $this->belongsTo(PkpaCompreExternalScore::class, 'external_score_id');
    }

    public function internalScores(): HasMany
    {
        return $this->hasMany(PkpaCompreExternalScore::class, 'compre_session_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(PkpaEnrollment::class, 'pkpa_enrollment_id')->withTrashed();
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->whereNotNull('eligibility_snapshot->verified_at');
    }

    public function roomLabel(): string
    {
        if (preg_match('/^(.+) \/ LT(\d+)-RUANG-(\d+)$/', $this->room, $parts)) {
            return $parts[1].', Lantai '.$parts[2].', Ruang '.$parts[3];
        }

        return $this->room;
    }
}
