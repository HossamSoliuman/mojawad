<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Facebook takes a post ahead of time only when it goes live at least ten
 * minutes later. Anything closer has to be published straight away.
 */
final class FacebookSchedule
{
    private const MIN_SECONDS_AHEAD = 630;

    public static function canHold(?CarbonInterface $goesLiveAt): bool
    {
        return $goesLiveAt !== null && $goesLiveAt->getTimestamp() >= now()->getTimestamp() + self::MIN_SECONDS_AHEAD;
    }
}
