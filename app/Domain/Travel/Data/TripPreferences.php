<?php

namespace App\Domain\Travel\Data;

/**
 * The vocabulary a travel request is written in.
 *
 * Every option a traveller can pick lives here rather than being spelled out
 * in a validation rule, a form and a notification separately - the three ways
 * those drifted apart in the old application.
 */
final class TripPreferences
{
    /**
     * The destinations Findex actively brokers. Not a limit on where somebody
     * may ask to go - the form accepts any country - but the set the home page
     * and the typical-price figures are built around.
     */
    public const FEATURED_DESTINATIONS = ['AE', 'EG', 'GE', 'GR', 'TH', 'CY', 'IT', 'FR', 'ES'];

    /**
     * Whether flights belong in the quote at all.
     *
     * "Flexible" is the useful middle the other two cannot express: the
     * traveller will take whichever works out cheaper and wants the agency to
     * advise.
     */
    public const FLIGHT_INCLUDED = 'included';

    public const FLIGHT_NOT_NEEDED = 'not_needed';

    public const FLIGHT_FLEXIBLE = 'flexible';

    public const FLIGHT_PREFERENCES = [self::FLIGHT_INCLUDED, self::FLIGHT_NOT_NEEDED, self::FLIGHT_FLEXIBLE];

    /**
     * Minimum hotel class, not an exact one. "4" means four stars or better,
     * which is how somebody picking it means it.
     */
    public const HOTEL_ANY = 'any';

    public const HOTEL_PREFERENCES = [self::HOTEL_ANY, '3', '4', '5'];

    public const MEAL_ANY = 'any';

    public const MEAL_PREFERENCES = ['any', 'breakfast', 'half_board', 'full_board', 'all_inclusive'];

    /** At most three. More than three is not a priority list. */
    public const PRIORITIES = [
        'lowest_price',
        'best_value',
        'better_hotel',
        'direct_flight',
        'good_location',
        'all_inclusive',
    ];

    public const MAX_PRIORITIES = 3;

    /** Null means exact - those days and no others. */
    public const DATE_FLEXIBILITY_OPTIONS = ['plus_3', 'plus_7', 'month'];

    /**
     * A budget is asked for as a band, not a number.
     *
     * Nobody has a single figure in mind, and asking for one gets a made-up
     * answer that then filters out agencies who would have quoted. Amounts are
     * AMD per person.
     */
    public const BUDGET_BANDS = [
        'under_300k' => [null, 300_000],
        '300k_600k' => [300_000, 600_000],
        '600k_1m' => [600_000, 1_000_000],
        '1m_2m' => [1_000_000, 2_000_000],
        'over_2m' => [2_000_000, null],
    ];

    public const BUDGET_CURRENCIES = ['AMD', 'USD', 'EUR', 'RUB'];

    /**
     * Past a handful this stops being a trip and starts being a survey - and
     * every extra destination widens the set of agencies it fans out to.
     */
    public const MAX_DESTINATIONS = 5;

    public const MAX_CHILDREN = 8;

    public const MAX_CHILD_AGE = 17;

    public const MAX_ADULTS = 20;

    /** How long a request stays open for answers. */
    public const OPEN_FOR_DAYS = 14;
}
