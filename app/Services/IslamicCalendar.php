<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use IntlCalendar;

/**
 * Decides what the home hero chip shows beside the next prayer, and when.
 *
 * Today and tomorrow are each split at Maghrib, because an Islamic night
 * belongs to the day after it. For every part, each occasion is scored by
 * its weight and how close it is: what happens today or tonight beats any
 * countdown, a near countdown beats a far one, and only the strongest
 * occasion of each season survives. The Hijri date has a fixed middle
 * score, so a big day comes before it and a distant countdown after it.
 * Dates follow the Umm al-Qura calendar.
 */
class IslamicCalendar
{
    private const MAX_OCCASIONS = 2;

    private const DATE_SCORE = 50;

    private const TODAY_BOOST = 1.1;

    private const TONIGHT_BOOST = 1.2;

    /**
     * @var array<int, string>
     */
    private const MONTHS = [
        1 => 'Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Akhir', 'Jumada al-Ula', 'Jumada al-Akhirah',
        'Rajab', 'Shaban', 'Ramadan', 'Shawwal', 'Dhu al-Qadah', 'Dhu al-Hijjah',
    ];

    /**
     * Yearly occasions: their Hijri start, how many days they last (zero
     * when only the countdown matters), how many days ahead the countdown
     * starts competing, their weight, their season, whether their first
     * night starts at the previous Maghrib, and the title and value shown
     * while they last.
     *
     * @var array<string, array{month: int, day: int, days: int, lead: int, weight: int, group: string, icon: string, night: bool, name: string, during?: array{0: string, 1: ?string}}>
     */
    private const OCCASIONS = [
        'rajab' => ['month' => 7, 'day' => 1, 'days' => 1, 'lead' => 30, 'weight' => 55, 'group' => 'rajab', 'icon' => 'fa-moon', 'night' => false, 'name' => 'Rajab', 'during' => ['Rajab', 'Begins today']],
        'ramadan' => ['month' => 9, 'day' => 1, 'days' => 1, 'lead' => 90, 'weight' => 100, 'group' => 'ramadan', 'icon' => 'fa-moon', 'night' => true, 'name' => 'Ramadan', 'during' => ['Ramadan Kareem', null]],
        'last_ten' => ['month' => 9, 'day' => 21, 'days' => 0, 'lead' => 20, 'weight' => 80, 'group' => 'ramadan', 'icon' => 'fa-star', 'night' => true, 'name' => 'Last ten nights'],
        'eid_fitr' => ['month' => 10, 'day' => 1, 'days' => 3, 'lead' => 30, 'weight' => 100, 'group' => 'ramadan', 'icon' => 'fa-star-and-crescent', 'night' => false, 'name' => 'Eid al-Fitr', 'during' => ['Eid al-Fitr Mubarak', null]],
        'dhul_hijjah' => ['month' => 12, 'day' => 1, 'days' => 0, 'lead' => 30, 'weight' => 80, 'group' => 'hajj', 'icon' => 'fa-kaaba', 'night' => false, 'name' => 'First ten of Dhu al-Hijjah'],
        'arafah' => ['month' => 12, 'day' => 9, 'days' => 1, 'lead' => 10, 'weight' => 100, 'group' => 'hajj', 'icon' => 'fa-kaaba', 'night' => false, 'name' => 'Day of Arafah', 'during' => ['Day of Arafah', 'Today']],
        'eid_adha' => ['month' => 12, 'day' => 10, 'days' => 4, 'lead' => 10, 'weight' => 100, 'group' => 'hajj', 'icon' => 'fa-star-and-crescent', 'night' => false, 'name' => 'Eid al-Adha', 'during' => ['Eid al-Adha Mubarak', null]],
        'new_year' => ['month' => 1, 'day' => 1, 'days' => 1, 'lead' => 15, 'weight' => 60, 'group' => 'muharram', 'icon' => 'fa-calendar-check', 'night' => false, 'name' => 'Hijri New Year', 'during' => ['Hijri New Year', ':year AH']],
        'ashura' => ['month' => 1, 'day' => 10, 'days' => 1, 'lead' => 10, 'weight' => 70, 'group' => 'muharram', 'icon' => 'fa-sun', 'night' => false, 'name' => 'Ashura', 'during' => ['Ashura', 'Today']],
    ];

    private const WHITE_DAYS_WEIGHT = 40;

    private const KAHF_WEIGHT = 45;

    private const RAMADAN_NIGHT_WEIGHT = 90;

    private ?IntlCalendar $calendar = null;

    /**
     * The chip's slides for each part of today and tomorrow at the
     * location, as epoch-ms windows the browser switches between.
     *
     * @return list<array{from: int, until: int, slides: list<array{key: string, icon: string, title: string, value: ?string, note: ?string}>}>
     */
    public function timeline(PrayerTimes $times, ?CarbonInterface $now = null): array
    {
        if (! class_exists(IntlCalendar::class)) {
            return [];
        }

        $local = CarbonImmutable::instance($now ?? now())->setTimezone($times->timezone);
        $today = CarbonImmutable::create($local->year, $local->month, $local->day, 0, 0, 0, 'UTC');
        $segments = [];

        foreach ([$today, $today->addDay()] as $day) {
            $start = $this->localMidnight($day, $times->timezone);
            $end = $this->localMidnight($day->addDay(), $times->timezone);
            $maghrib = ($times->forDate($day)['maghrib'] ?? null)?->getTimestampMs();
            $hijri = $this->hijri($day);

            if ($maghrib === null) {
                $segments[] = ['from' => $start, 'until' => $end, 'slides' => $this->slides($day, $hijri, false)];

                continue;
            }

            $segments[] = ['from' => $start, 'until' => $maghrib, 'slides' => $this->slides($day, $hijri, false)];
            $segments[] = ['from' => $maghrib, 'until' => $end, 'slides' => $this->slides($day, $hijri, true)];
        }

        return $segments;
    }

    /**
     * The Hijri date plus the strongest occasion of up to two seasons.
     *
     * @param  array{year: int, month: int, day: int}  $hijri
     * @return list<array{key: string, icon: string, title: string, value: ?string, note: ?string}>
     */
    private function slides(CarbonImmutable $day, array $hijri, bool $evening): array
    {
        $candidates = [$this->slide(
            'hijri', 'fa-calendar-days', $hijri['day'].' '.__(self::MONTHS[$hijri['month']]),
            __(':year AH', ['year' => $hijri['year']]), $this->civilDate($day), self::DATE_SCORE, 'date',
        )];

        foreach (self::OCCASIONS as $key => $occasion) {
            $candidates[] = $this->occasion($key, $occasion, $day, $hijri, $evening);
        }

        $candidates[] = $this->whiteDays($hijri);
        $candidates[] = $this->ramadanNight($day, $evening);
        $candidates[] = $this->kahf($day, $evening);

        $candidates = array_filter($candidates);
        usort($candidates, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $slides = [];
        $seasons = [];
        $occasions = 0;

        foreach ($candidates as $candidate) {
            $group = $candidate['group'];

            if (isset($seasons[$group]) || ($group !== 'date' && $occasions === self::MAX_OCCASIONS)) {
                continue;
            }

            $seasons[$group] = true;
            $occasions += $group === 'date' ? 0 : 1;
            unset($candidate['score'], $candidate['group']);
            $slides[] = $candidate;
        }

        return $slides;
    }

    /**
     * A yearly occasion as today's greeting, tonight's notice or a countdown.
     *
     * @param  array{month: int, day: int, days: int, lead: int, weight: int, group: string, icon: string, night: bool, name: string, during?: array{0: string, 1: ?string}}  $occasion
     * @param  array{year: int, month: int, day: int}  $hijri
     * @return array{key: string, icon: string, title: string, value: ?string, note: ?string, score: float, group: string}|null
     */
    private function occasion(string $key, array $occasion, CarbonImmutable $day, array $hijri, bool $evening): ?array
    {
        $start = $this->gregorian($hijri['year'], $occasion['month'], $occasion['day']);
        $elapsed = $this->daysBetween($start, $day);

        if ($elapsed >= $occasion['days']) {
            $start = $this->gregorian($hijri['year'] + 1, $occasion['month'], $occasion['day']);
            $elapsed = $this->daysBetween($start, $day);
        }

        if ($elapsed >= 0) {
            [$title, $value] = $occasion['during'];

            return $this->slide(
                $key, $occasion['icon'], __($title), $value ? __($value, ['year' => $hijri['year']]) : null,
                null, $occasion['weight'] * self::TODAY_BOOST, $occasion['group'],
            );
        }

        $daysLeft = -$elapsed;

        if ($daysLeft > $occasion['lead']) {
            return null;
        }

        $tonight = $daysLeft === 1 && $evening && $occasion['night'];

        return $this->slide(
            $key,
            $occasion['icon'],
            __($occasion['name']),
            match (true) {
                $tonight => __('Tonight'),
                $daysLeft === 1 => __('Tomorrow'),
                default => trans_choice('in :count day|in :count days', $daysLeft),
            },
            $daysLeft > 1 ? $this->civilDate($start) : null,
            $occasion['weight'] * ($tonight ? self::TONIGHT_BOOST : 1 - $daysLeft / ($occasion['lead'] + 1)),
            $occasion['group'],
        );
    }

    /**
     * The 13th to 15th of each month, except Ramadan and the days of
     * Tashreeq, announced the day before.
     *
     * @param  array{year: int, month: int, day: int}  $hijri
     * @return array{key: string, icon: string, title: string, value: ?string, note: ?string, score: float, group: string}|null
     */
    private function whiteDays(array $hijri): ?array
    {
        if (in_array($hijri['month'], [9, 12], true) || $hijri['day'] < 12 || $hijri['day'] > 15) {
            return null;
        }

        $tomorrow = $hijri['day'] === 12;

        return $this->slide(
            'white_days', 'fa-sun', __('White days'), __($tomorrow ? 'Tomorrow' : 'Today'), null,
            $tomorrow ? self::WHITE_DAYS_WEIGHT / 2 : self::WHITE_DAYS_WEIGHT * self::TODAY_BOOST, 'white_days',
        );
    }

    /**
     * After Maghrib, the odd nights of Ramadan's last ten.
     *
     * @return array{key: string, icon: string, title: string, value: ?string, note: ?string, score: float, group: string}|null
     */
    private function ramadanNight(CarbonImmutable $day, bool $evening): ?array
    {
        if (! $evening) {
            return null;
        }

        $night = $this->hijri($day->addDay());

        if ($night['month'] !== 9 || $night['day'] < 21 || $night['day'] % 2 === 0) {
            return null;
        }

        return $this->slide(
            'ramadan_night', 'fa-star', __('Night :day of Ramadan', ['day' => $night['day']]), __('Tonight'), null,
            self::RAMADAN_NIGHT_WEIGHT * self::TONIGHT_BOOST, 'ramadan',
        );
    }

    /**
     * Surah Al-Kahf from Maghrib on Thursday until Maghrib on Friday.
     *
     * @return array{key: string, icon: string, title: string, value: ?string, note: ?string, score: float, group: string}|null
     */
    private function kahf(CarbonImmutable $day, bool $evening): ?array
    {
        if (! ($day->isThursday() && $evening) && ! ($day->isFriday() && ! $evening)) {
            return null;
        }

        return $this->slide(
            'kahf', 'fa-book-quran', __('Surah Al-Kahf'), __($evening ? 'Tonight' : 'Today'), null,
            self::KAHF_WEIGHT, 'friday',
        );
    }

    /**
     * @return array{key: string, icon: string, title: string, value: ?string, note: ?string, score: float, group: string}
     */
    private function slide(string $key, string $icon, string $title, ?string $value, ?string $note, float $score, string $group): array
    {
        return compact('key', 'icon', 'title', 'value', 'note', 'score', 'group');
    }

    /**
     * @return array{year: int, month: int, day: int}
     */
    private function hijri(CarbonImmutable $day): array
    {
        $calendar = $this->calendar();
        $calendar->setTime($day->setTime(12, 0)->getTimestampMs());

        return [
            'year' => $calendar->get(IntlCalendar::FIELD_YEAR),
            'month' => $calendar->get(IntlCalendar::FIELD_MONTH) + 1,
            'day' => $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH),
        ];
    }

    /**
     * The civil day (as UTC midnight) a Hijri date falls on.
     */
    private function gregorian(int $year, int $month, int $day): CarbonImmutable
    {
        $calendar = $this->calendar();
        $calendar->clear();
        $calendar->set(IntlCalendar::FIELD_YEAR, $year);
        $calendar->set(IntlCalendar::FIELD_MONTH, $month - 1);
        $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, $day);
        $calendar->set(IntlCalendar::FIELD_HOUR_OF_DAY, 12);

        return CarbonImmutable::createFromTimestampMs($calendar->getTime(), 'UTC')->startOfDay();
    }

    private function calendar(): IntlCalendar
    {
        return $this->calendar ??= IntlCalendar::createInstance('UTC', '@calendar=islamic-umalqura');
    }

    private function daysBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 86400);
    }

    private function localMidnight(CarbonImmutable $day, string $timezone): int
    {
        return CarbonImmutable::create($day->year, $day->month, $day->day, 0, 0, 0, $timezone)->getTimestampMs();
    }

    private function civilDate(CarbonImmutable $day): string
    {
        return $day->locale(app()->getLocale())->translatedFormat('l j F');
    }
}
