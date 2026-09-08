<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Reading the opening hours stored on a branch.
 *
 * Three states, never two: open, closed, and no hours on file. A branch we
 * know nothing about is not a closed one, and saying "closed" about a branch
 * we simply have no data for sends someone away from an open door. Every
 * method here returns null for "we do not know" and leaves the caller to
 * decide what to say about it.
 *
 * The free-text parser that produces this shape from what banks print on their
 * websites lives with the scrapers, not here - this is only the reading side,
 * which is all the API needs until branch scraping is migrated.
 */
class OpeningHours
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * Armenia does not observe daylight saving, but the application runs on
     * UTC - so "open now" has to be asked in Yerevan's own time or every
     * branch appears to close four hours early.
     */
    public const TIMEZONE = 'Asia/Yerevan';

    /** @param array<string, mixed>|null $hours */
    public function __construct(private readonly ?array $hours) {}

    public function known(): bool
    {
        return is_array($this->hours) && $this->hours !== [];
    }

    /**
     * Opening and closing time for a given day, or null when shut - and just
     * as readily null when there are no hours on file at all, so callers that
     * care about the difference must check known() first.
     *
     * @return array{0: string, 1: string}|null
     */
    public function on(CarbonInterface $moment): ?array
    {
        if (! $this->known()) {
            return null;
        }

        $day = strtolower($moment->copy()->setTimezone(self::TIMEZONE)->format('D'));
        $hours = $this->hours[$day] ?? null;

        return is_array($hours) && count($hours) === 2 ? array_values($hours) : null;
    }

    /** Null when we have no hours - see the class note. */
    public function isOpenAt(?CarbonInterface $moment = null): ?bool
    {
        if (! $this->known()) {
            return null;
        }

        $moment = ($moment ?? Carbon::now())->copy()->setTimezone(self::TIMEZONE);
        $hours = $this->on($moment);

        if ($hours === null) {
            return false;
        }

        [$opens, $closes] = $hours;
        $minutes = (int) $moment->format('G') * 60 + (int) $moment->format('i');

        return $minutes >= self::toMinutes($opens) && $minutes < self::toMinutes($closes);
    }

    /**
     * The week collapsed into the runs a person would actually read -
     * "mon-fri 09:30-17:30", "sat 10:00-14:00" - rather than seven near
     * identical lines.
     *
     * Days are returned as keys, not names, so the client translates them. A
     * day the organization never published is left out of its run entirely: it
     * is neither open nor closed as far as we know.
     *
     * @return array<int, array{from: string, to: string, hours: array{0: string, 1: string}|null}>
     */
    public function weekly(): array
    {
        if (! $this->known()) {
            return [];
        }

        $runs = [];

        foreach (self::DAYS as $day) {
            if (! array_key_exists($day, $this->hours)) {
                continue;
            }

            $hours = $this->hours[$day];
            $hours = is_array($hours) && count($hours) === 2 ? array_values($hours) : null;

            $last = $runs === [] ? null : $runs[count($runs) - 1];

            // Extend a run only if it ends on the day before this one - a gap
            // in the middle of the week must not be spanned.
            if ($last !== null && $last['hours'] === $hours && self::isNextDay($last['to'], $day)) {
                $runs[count($runs) - 1]['to'] = $day;

                continue;
            }

            $runs[] = ['from' => $day, 'to' => $day, 'hours' => $hours];
        }

        return $runs;
    }

    private static function isNextDay(string $previous, string $day): bool
    {
        return array_search($day, self::DAYS, true) === array_search($previous, self::DAYS, true) + 1;
    }

    /** "18:00" as minutes past midnight. */
    private static function toMinutes(string $time): int
    {
        [$hour, $minute] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hour) * 60 + (int) $minute;
    }
}
