<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PkpaCompreExaminerLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'share_token', 'contact'];

    protected function casts(): array
    {
        return ['exam_date' => 'date', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'share_token' => 'encrypted'];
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

    public function shareUrl(): ?string
    {
        if (! $this->isAvailable() || ! $this->share_token) {
            return null;
        }

        return route('pkpa-compre.external.open', $this->share_token);
    }

    public function shareMessage(): string
    {
        return "Yth. {$this->examiner_name},\nBerikut tautan penilaian {$this->exam_label}.\nTanggal: {$this->exam_date->format('d/m/Y')}\n".$this->shareUrl()."\nTautan berlaku sampai {$this->expires_at->format('d/m/Y H:i')} WIB.\nMohon simpan tautan ini secara pribadi. Terima kasih.";
    }
}
