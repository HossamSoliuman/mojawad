<?php

namespace App\Models;

use App\Support\PhotoFlaw;
use App\Support\ShortTheme;
use Database\Factories\ShortPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What is known about a background photo: its theme, where it came from and
 * what the admin thinks of it. The file itself is found by its key (see
 * ShortBackgrounds). A removed photo keeps its row, so what was wrong with it
 * still guides the choice of the next ones.
 */
class ShortPhoto extends Model
{
    /** @use HasFactory<ShortPhotoFactory> */
    use HasFactory;

    public const ACCEPTED = 'accepted';

    public const REFUSED = 'refused';

    protected $fillable = ['key', 'theme', 'source', 'verdict', 'flaws', 'note', 'removed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'theme' => ShortTheme::class,
            'flaws' => 'array',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * What is wrong with the photo, in words.
     *
     * @return list<string>
     */
    public function flawLabels(): array
    {
        return array_values(array_map(
            fn (PhotoFlaw $flaw) => $flaw->label(),
            array_filter(array_map(PhotoFlaw::tryFrom(...), $this->flaws ?? [])),
        ));
    }
}
