<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One stay on the public site, from the first page until half an hour without
 * a sign of life. It carries no name, account or IP address: `visitor` is a
 * random id kept in the browser.
 */
class Visit extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_returning' => 'boolean',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    /**
     * The page the visitor is on, or was on last.
     */
    public function lastPage(): HasOne
    {
        return $this->hasOne(PageView::class)->latestOfMany();
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitEvent::class);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('last_seen_at', '>=', now()->subMinutes((int) config('visits.live_minutes')));
    }

    public function prunable(): Builder
    {
        return static::query()->where('started_at', '<', now()->subDays((int) config('visits.keep_days')));
    }
}
