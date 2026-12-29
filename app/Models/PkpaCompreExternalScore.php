<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PkpaCompreExternalScore extends Model
{
    protected $guarded = ['id'];

    public function hasAssessmentInput(): bool
    {
        return $this->status !== 'draft' || ! empty($this->scores) || $this->total !== null
            || $this->submitted_at !== null || filled($this->strengths) || filled($this->improvements) || filled($this->decision);
    }

    protected function casts(): array
    {
        return ['rubric_snapshot' => 'array', 'scores' => 'array', 'total' => 'decimal:2', 'submitted_at' => 'datetime'];
    }

    public function examinerLink(): BelongsTo
    {
        return $this->belongsTo(PkpaCompreExaminerLink::class, 'examiner_link_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PkpaCompreScoreEvent::class, 'score_id')->orderByDesc('id');
    }

    public function compreSession(): BelongsTo
    {
        return $this->belongsTo(PkpaCompreSession::class, 'compre_session_id');
    }

    public function linkedSession(): HasOne
    {
        return $this->hasOne(PkpaCompreSession::class, 'external_score_id');
    }
}
