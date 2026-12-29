<?php

namespace App\Support;

/**
 * Why a background photo was refused. A photo should carry only light and
 * mood, since the meaning belongs to the ayat.
 */
enum PhotoFlaw: string
{
    case Meaning = 'meaning';
    case Busy = 'busy';
    case Mood = 'mood';
    case Colours = 'colours';
    case Dark = 'dark';
    case Bright = 'bright';
    case Quality = 'quality';
    case Artificial = 'artificial';
    case Text = 'text';
    case Repeated = 'repeated';

    public function label(): string
    {
        return match ($this) {
            self::Meaning => __('Shows something with a meaning'),
            self::Busy => __('Too many details'),
            self::Mood => __('Mood does not suit the theme'),
            self::Colours => __('Colours are not nice'),
            self::Dark => __('Too dark'),
            self::Bright => __('Too bright'),
            self::Quality => __('Low quality'),
            self::Artificial => __('Looks artificial'),
            self::Text => __('Subtitles would be hard to read'),
            self::Repeated => __('Looks like another photo'),
        };
    }
}
