<?php

namespace App\Support;

/**
 * What the ayat of a short are about (their siyaq). Every background photo
 * belongs to one theme, and a short stands on a photo of its own theme.
 */
enum ShortTheme: string
{
    case General = 'general';
    case Paradise = 'paradise';
    case Warning = 'warning';
    case Judgement = 'judgement';
    case Mercy = 'mercy';
    case Worship = 'worship';
    case Creation = 'creation';
    case Stories = 'stories';

    public function label(): string
    {
        return match ($this) {
            self::General => __('General theme'),
            self::Paradise => __('Paradise and promise'),
            self::Warning => __('Warning and threat'),
            self::Judgement => __('Day of Judgement'),
            self::Mercy => __('Mercy and comfort'),
            self::Worship => __('Prayer and worship'),
            self::Creation => __('Signs of creation'),
            self::Stories => __('Stories of the prophets'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::General => 'fas fa-mosque',
            self::Paradise => 'fas fa-leaf',
            self::Warning => 'fas fa-cloud-bolt',
            self::Judgement => 'fas fa-scale-balanced',
            self::Mercy => 'fas fa-cloud-sun',
            self::Worship => 'fas fa-person-praying',
            self::Creation => 'fas fa-mountain-sun',
            self::Stories => 'fas fa-scroll',
        };
    }

    /**
     * What belongs to the theme, as told to the AI that chooses it.
     */
    public function meaning(): string
    {
        return match ($this) {
            self::General => 'rulings, contracts, family and social law, manners, or a passage none of the other themes fits',
            self::Paradise => 'targhib: Paradise, its gardens, rivers and delights, good tidings and the reward promised to the believers',
            self::Warning => 'tarhib: Hellfire, punishment, threats and warnings to disbelievers, hypocrites and wrongdoers',
            self::Judgement => 'the Last Day: the Hour, the Trumpet, the sky and the mountains torn apart, resurrection and reckoning; also death and the passing of this world',
            self::Mercy => 'mercy and forgiveness, repentance, comfort, patience, relief after hardship, trust in Allah',
            self::Worship => 'supplication, prayer, remembrance, night worship, fasting, Hajj, the Quran itself and those who worship',
            self::Creation => 'the greatness, oneness and attributes of Allah, and His signs in the heavens, the earth, the seas, rain, night and day and living things',
            self::Stories => 'the stories of the prophets, of the righteous and of earlier nations',
        };
    }

    /**
     * @return list<array{value: string, label: string, icon: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $theme) => [
            'value' => $theme->value,
            'label' => $theme->label(),
            'icon' => $theme->icon(),
        ], self::cases());
    }
}
