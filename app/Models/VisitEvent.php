<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the visitor did, or something the site got wrong. What `value`
 * holds depends on the name: see the constants.
 */
class VisitEvent extends Model
{
    /** Pressed play; value: ms until the sound was heard, null if it never was. */
    public const PLAY = 'play';

    /** Total listening to one recitation in the visit; value: seconds. */
    public const LISTEN = 'listen';

    /** Searched; label: the words, value: how many results came back. */
    public const SEARCH = 'search';

    /** The sound stopped to load; value: ms of silence. */
    public const STALL = 'stall';

    /** The sound could not be played; label: the reason. */
    public const AUDIO_ERROR = 'audio_error';

    /** A script on the page broke; label: the message. */
    public const PAGE_ERROR = 'page_error';

    public const ACTIONS = ['like', 'save', 'follow', 'download', 'share'];

    public const PROBLEMS = [self::AUDIO_ERROR, self::STALL, self::PAGE_ERROR];

    /** Marks a play or listen event of the live radio, which has no recitation. */
    public const RADIO = 'radio';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function tilawa(): BelongsTo
    {
        return $this->belongsTo(Tilawa::class);
    }
}
