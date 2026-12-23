<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PkpaPortfolioSignedDocument extends Model
{
    protected $fillable = ['pkpa_rotation_portfolio_id', 'version_number', 'disk', 'path', 'download_filename',
        'file_size', 'checksum', 'content_checksum', 'uploaded_by_core_user_id', 'signatures_confirmed_at'];

    protected function casts(): array
    {
        return ['version_number' => 'integer', 'file_size' => 'integer', 'signatures_confirmed_at' => 'datetime'];
    }

    public function available(): bool
    {
        return filled($this->path) && Storage::disk($this->disk)->exists($this->path);
    }

    public function pdfResponse(bool $download = false): StreamedResponse
    {
        abort_unless($this->available(), 404);

        return Storage::disk($this->disk)->response($this->path, $this->download_filename, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $download ? 'attachment' : 'inline');
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(PkpaRotationPortfolio::class, 'pkpa_rotation_portfolio_id');
    }
}
