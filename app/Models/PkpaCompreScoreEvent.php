<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PkpaCompreScoreEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }
}
