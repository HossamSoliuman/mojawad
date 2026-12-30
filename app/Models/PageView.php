<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A page opened during a visit and how fast it came up. `soft` pages were
 * swapped in without a full load, so they have `ready_ms` in place of the
 * load timings.
 */
class PageView extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'soft' => 'boolean',
            'cls' => 'float',
            'viewed_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
