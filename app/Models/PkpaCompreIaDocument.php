<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PkpaCompreIaDocument extends Model
{
    protected $table = 'pkpa_compre_stage_two_ia_documents';

    protected $fillable = ['pkpa_enrollment_id', 'version_number', 'disk', 'path', 'download_filename', 'file_size', 'uploaded_by_core_user_id'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(PkpaEnrollment::class, 'pkpa_enrollment_id');
    }

    public function available(): bool
    {
        return filled($this->path) && Storage::disk($this->disk)->exists($this->path);
    }

    public static function latestForEnrollments(iterable $ids): Collection
    {
        return static::whereIn('pkpa_enrollment_id', $ids)->whereIn('id',
            static::selectRaw('MAX(id)')->groupBy('pkpa_enrollment_id'))
            ->get()->keyBy('pkpa_enrollment_id');
    }
}
