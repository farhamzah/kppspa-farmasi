<?php

namespace App\Models;

use App\Support\PkpaPreceptorAssessment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PkpaPreceptorAssessmentLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['access_digest'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(PkpaPracticeSite::class, 'practice_site_id');
    }

    public function scores(): BelongsToMany
    {
        return $this->belongsToMany(PkpaRotationComponentScore::class, 'pkpa_preceptor_link_scores', 'link_id', 'score_id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->revoked_at === null;
    }

    public function matches(PkpaRotationComponentScore $score): bool
    {
        $run = $score->assessment?->rotationRun;

        return $run
            && (int) $run->pkpa_program_id === (int) $this->pkpa_program_id
            && (int) $run->practice_site_id === (int) $this->practice_site_id
            && PkpaPreceptorAssessment::keyFor($run) === $this->rubric_key
            && PkpaPreceptorAssessment::recipientKey($score) === $this->recipient_key;
    }

    public function permits(PkpaRotationComponentScore $score): bool
    {
        return $this->isOpen()
            && $this->matches($score)
            && PkpaPreceptorAssessment::readyForLink($score)
            && $this->scores()->whereKey($score->getKey())->exists();
    }
}
