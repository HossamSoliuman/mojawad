<?php

namespace App\Models;

use App\Jobs\PrepareAutoShort;
use App\Jobs\RenderVideoClip;
use App\Observers\ContentSubjectObserver;
use Database\Factories\VideoClipFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[ObservedBy(ContentSubjectObserver::class)]
class VideoClip extends Model
{
    /** @use HasFactory<VideoClipFactory> */
    use HasFactory;

    protected $fillable = [
        'tilawa_id',
        'created_by',
        'template',
        'clip_start',
        'clip_duration',
        'overlay_path',
        'caption_ar',
        'subtitles',
        'edit',
        'background_path',
        'output_path',
        'poster_path',
        'status',
        'error',
        'tiktok_url',
        'duration',
    ];

    protected function casts(): array
    {
        return [
            'clip_start' => 'float',
            'clip_duration' => 'integer',
            'subtitles' => 'array',
            'edit' => 'array',
            'duration' => 'integer',
        ];
    }

    public function tilawa(): BelongsTo
    {
        return $this->belongsTo(Tilawa::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeProcessing(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'processing']);
    }

    /**
     * A clip still marked as being made long after any job could still be on
     * it: its worker died, so it can be retried or removed.
     */
    public const STUCK_AFTER_MINUTES = 120;

    public function isAuto(): bool
    {
        return $this->template === 'mosque';
    }

    public function isStuck(): bool
    {
        return $this->status === 'processing'
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /**
     * Whether a queued job may still pick the clip up or is working on it.
     */
    public function isBusy(): bool
    {
        return $this->status === 'processing' && ! $this->isStuck();
    }

    /**
     * Whether the clip is still there, so a job never writes back to a short
     * that was cancelled while it worked.
     */
    public function stillExists(): bool
    {
        return static::query()->whereKey($this->getKey())->exists();
    }

    /**
     * Queue the clip to be made again: an auto short that never found its
     * passage is planned from the start, any other clip is rendered again.
     */
    public function requeue(): void
    {
        $this->update(['status' => 'pending', 'error' => null]);

        if ($this->isAuto() && empty($this->subtitles)) {
            PrepareAutoShort::dispatch($this->id);

            return;
        }

        RenderVideoClip::dispatch($this->id);
    }

    /**
     * Remove the rendered video, poster and overlay from disk.
     */
    public function deleteFiles(): void
    {
        $disk = Storage::disk(config('clips.disk'));

        foreach ([$this->output_path, $this->poster_path, $this->overlay_path] as $path) {
            if ($path) {
                $disk->delete($path);
            }
        }
    }

    public function getOutputUrlAttribute(): ?string
    {
        return $this->output_path
            ? Storage::disk('public')->url($this->output_path)
            : null;
    }

    public function getPosterUrlAttribute(): ?string
    {
        return $this->poster_path
            ? Storage::disk('public')->url($this->poster_path)
            : null;
    }
}
