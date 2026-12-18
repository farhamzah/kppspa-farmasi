<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PkpaCompreExaminerLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'contact'];

    protected function casts(): array
    {
        return ['exam_date' => 'date', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(PkpaProgram::class, 'pkpa_program_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(PkpaCompreExternalScore::class, 'examiner_link_id');
    }

    public function isAvailable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
