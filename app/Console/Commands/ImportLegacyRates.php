<?php

namespace App\Console\Commands;

use App\Enums\RateType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Copies reference and rate data out of the legacy database.
 *
 * Idempotent: every write is an upsert keyed on the same public identifier the
 * new schema uses, so this can be re-run after a schema change, after a fresh
 * legacy scrape, or after a partial failure, without duplicating anything.
 *
 * It reads the legacy database over a second connection and never writes to
 * it. The old application stays the source of truth until cutover.
 *
 * Two deliberate transformations happen here rather than in a later cleanup:
 *
 *   - RUR becomes RUB. The legacy schema canonicalised the ruble on the
 *     pre-1998 code; the new one uses ISO. See App\Enums\CurrencyCode.
 *   - Nothing personal is copied. This command only touches reference data
 *     and published rates - there is no personal data in its path at all,
 *     which is why it is the right first import to write.
 */
class ImportLegacyRates extends Command
{
    protected $signature = 'import:legacy-rates
                            {--connection=legacy : The connection to read from}
                            {--history-days=90 : How much rate history to bring across}';

    protected $description = 'Copy currencies, organizations and rates from the legacy Findex database';

    public function handle(): int
    {
        $legacy = DB::connection($this->option('connection'));

        try {
            $legacy->getPdo();
        } catch (\Throwable $e) {
            $this->error('Cannot reach the legacy database: '.$e->getMessage());
            $this->line('Set LEGACY_DB_* in .env - see config/database.php.');

            return self::FAILURE;
        }

        $currencies = $this->importCurrencies($legacy);
        $organizations = $this->importOrganizations($legacy);
        $branches = $this->importBranches($legacy);
        $rates = $this->importRates($legacy);
        $history = $this->importHistory($legacy);
        $toggles = $this->importFeatureToggles($legacy);
        $mortgages = $this->importMortgageOffers($legacy);
        $destinations = $this->importTourismDestinations($legacy);

        $this->newLine();
        $this->table(['Table', 'Rows written'], [
            ['currencies', $currencies],
            ['organizations', $organizations],
            ['branches', $branches],
            ['currency_rates', $rates],
            ['currency_rate_history', $history],
            ['feature_toggles', $toggles],
            ['mortgage_offers', $mortgages],
            ['tourism_destinations', $destinations],
        ]);

        return self::SUCCESS;
    }

    private function importCurrencies($legacy): int
    {
        $rows = $legacy->table('currencies')->get()->map(fn ($row) => [
            'code' => $this->canonicalCode($row->code),
            'name' => $row->name,
            'symbol' => $row->symbol,
            'sort_order' => $row->sort_order ?? 0,
            'is_active' => (bool) $row->is_active,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('currencies')->upsert($rows, ['code'], ['name', 'symbol', 'sort_order', 'is_active', 'updated_at']);

        return count($rows);
    }

    private function importOrganizations($legacy): int
    {
        $rows = $legacy->table('organizations')
            ->whereNull('deleted_at')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'slug' => $row->slug,
                'type' => $row->type,
                'website' => $row->website,
                'logo' => $row->logo,
                'description_hy' => $row->description_hy ?? null,
                'description_en' => $row->description_en ?? null,
                'description_ru' => $row->description_ru ?? null,
                'country_code' => $row->country_code ?? 'AM',
                'is_active' => (bool) $row->is_active,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('organizations')->upsert($rows, ['slug'], [
            'name', 'type', 'website', 'logo',
            'description_hy', 'description_en', 'description_ru',
            'country_code', 'is_active', 'updated_at',
        ]);

        return count($rows);
    }

    /**
     * Branches carry no personal data - they are addresses of public counters -
     * so they come across whole, same as the reference tables above.
     *
     * Matched on organization plus name rather than on the legacy id, for the
     * same reason the identity maps exist: the ids do not line up and quietly
     * would not the first time a row is added on one side only.
     */
    private function importBranches($legacy): int
    {
        [$organizations] = $this->identityMaps($legacy);

        $rows = $legacy->table('branches')->get()->map(function ($row) use ($organizations) {
            $organizationId = $organizations[$row->organization_id] ?? null;

            if ($organizationId === null) {
                return null;
            }

            return [
                'organization_id' => $organizationId,
                'name' => $row->name,
                'address' => $row->address,
                'city' => $row->city,
                'latitude' => $row->latitude ?? null,
                'longitude' => $row->longitude ?? null,
                'is_active' => (bool) $row->is_active,
                'opening_hours' => $row->opening_hours ?? null,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->filter()->values()->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('branches')->upsert($rows, ['organization_id', 'name'], [
            'address', 'city', 'latitude', 'longitude', 'is_active', 'opening_hours', 'updated_at',
        ]);

        return count($rows);
    }

    private function importRates($legacy): int
    {
        [$organizations, $currencies] = $this->identityMaps($legacy);

        $rows = [];

        $legacy->table('currency_rates')->orderBy('id')->chunk(500, function ($chunk) use (&$rows, $organizations, $currencies) {
            foreach ($chunk as $row) {
                $organizationId = $organizations[$row->organization_id] ?? null;
                $currencyId = $currencies[$row->currency_id] ?? null;

                // An organization soft-deleted in the legacy database is not
                // copied, so its rates have nowhere to attach. Skipping is
                // correct: the rate of an organization nobody can visit is not
                // a rate.
                if ($organizationId === null || $currencyId === null) {
                    continue;
                }

                $rows[] = [
                    'organization_id' => $organizationId,
                    'currency_id' => $currencyId,
                    'rate_type' => $this->rateType($row->rate_type),
                    'buy_rate' => $row->buy_rate,
                    'sell_rate' => $row->sell_rate,
                    'source_url' => $row->source_url,
                    'scraped_at' => $row->scraped_at,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            }
        });

        foreach (array_chunk($rows, 500) as $batch) {
            DB::table('currency_rates')->upsert(
                $batch,
                ['organization_id', 'currency_id', 'rate_type'],
                ['buy_rate', 'sell_rate', 'source_url', 'scraped_at', 'updated_at'],
            );
        }

        return count($rows);
    }

    /**
     * The legacy history table hangs off currency_rate_id, so a deleted rate
     * row takes its whole history with it - a reading that was true at the
     * time disappears because a current row was cleaned up. The new table
     * carries organization, currency and type on each row instead, which is
     * why this has to join back through the legacy rate to find them.
     */
    private function importHistory($legacy): int
    {
        [$organizations, $currencies] = $this->identityMaps($legacy);
        $since = now()->subDays((int) $this->option('history-days'));
        $written = 0;

        $legacy->table('currency_rate_history as h')
            ->join('currency_rates as r', 'r.id', '=', 'h.currency_rate_id')
            ->where('h.scraped_at', '>=', $since)
            ->orderBy('h.id')
            ->select([
                'h.buy_rate',
                'h.sell_rate',
                'h.scraped_at',
                'h.created_at',
                'h.updated_at',
                'r.organization_id',
                'r.currency_id',
                'r.rate_type',
            ])
            ->chunk(1000, function ($chunk) use (&$written, $organizations, $currencies) {
                $rows = [];

                foreach ($chunk as $row) {
                    $organizationId = $organizations[$row->organization_id] ?? null;
                    $currencyId = $currencies[$row->currency_id] ?? null;

                    if ($organizationId === null || $currencyId === null) {
                        continue;
                    }

                    $rows[] = [
                        'organization_id' => $organizationId,
                        'currency_id' => $currencyId,
                        'rate_type' => $this->rateType($row->rate_type ?? 'cash'),
                        'buy_rate' => $row->buy_rate,
                        'sell_rate' => $row->sell_rate,
                        // scraped_at is when the reading was taken, which is
                        // what recorded_at means. created_at is when the row
                        // was written, which is not the same thing.
                        'recorded_at' => $row->scraped_at,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at ?? $row->created_at,
                    ];
                }

                if ($rows !== []) {
                    DB::table('currency_rate_history')->upsert(
                        $rows,
                        ['organization_id', 'currency_id', 'rate_type', 'recorded_at'],
                        ['buy_rate', 'sell_rate', 'updated_at'],
                    );
                    $written += count($rows);
                }
            });

        return $written;
    }

    /**
     * Which countries each agency will quote for, plus the lead filters and
     * Telegram link that decide whether they can be reached at all.
     *
     * A chat id is an identifier for a business account, not a person, and it
     * is what makes an agency reachable - without it the partner matching
     * would find nobody and every request would be refused.
     */
    private function importTourismDestinations($legacy): int
    {
        [$organizations] = $this->identityMaps($legacy);

        // The reachability and lead-filter columns live on the organization.
        foreach ($legacy->table('organizations')->get() as $row) {
            $id = $organizations[$row->id] ?? null;

            if ($id === null) {
                continue;
            }

            DB::table('organizations')->where('id', $id)->update([
                'min_lead_budget_amd' => $row->min_lead_budget_amd ?? null,
                'min_lead_party_size' => $row->min_lead_party_size ?? null,
                'telegram_chat_id' => $row->telegram_chat_id ?? null,
            ]);
        }

        $rows = $legacy->table('tourism_destinations')->get()->map(function ($row) use ($organizations) {
            $id = $organizations[$row->organization_id] ?? null;

            if ($id === null) {
                return null;
            }

            return [
                'organization_id' => $id,
                'country_code' => strtoupper($row->country_code),
                // The legacy table also had a paused_until; a date in the past
                // meant the pause had lapsed, so it is folded into the flag.
                'is_paused' => (bool) $row->is_paused
                    && ($row->paused_until === null || $row->paused_until > now()->toDateTimeString()),
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->filter()->values()->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('tourism_destinations')->upsert(
            $rows,
            ['organization_id', 'country_code'],
            ['is_paused', 'updated_at'],
        );

        return count($rows);
    }

    /** Which product pages are switched on. Reference data, no personal data. */
    private function importFeatureToggles($legacy): int
    {
        $rows = $legacy->table('feature_toggles')->get()->map(fn ($row) => [
            'key' => $row->key,
            'is_enabled' => (bool) $row->is_enabled,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('feature_toggles')->upsert($rows, ['key'], ['is_enabled', 'updated_at']);

        return count($rows);
    }

    /**
     * Published mortgage offers. Public product terms, nothing personal.
     *
     * The legacy unique key was (organization, currency, rate_type); the new
     * one includes the category, since the same bank can publish a resale and
     * a young-family product at the same rate type and the old key could only
     * hold one of them.
     */
    private function importMortgageOffers($legacy): int
    {
        [$organizations] = $this->identityMaps($legacy);

        $rows = $legacy->table('mortgage_offers')->get()->map(function ($row) use ($organizations) {
            $organizationId = $organizations[$row->organization_id] ?? null;

            if ($organizationId === null) {
                return null;
            }

            return [
                'organization_id' => $organizationId,
                'currency' => strtoupper($row->currency),
                'rate_type' => $row->rate_type,
                'category' => $row->category,
                'interest_rate_min' => $row->interest_rate_min,
                'interest_rate_max' => $row->interest_rate_max,
                'apr_min' => $row->apr_min ?? null,
                'apr_max' => $row->apr_max ?? null,
                'term_min_months' => $row->term_min_months,
                'term_max_months' => $row->term_max_months,
                'min_down_payment_percent' => $row->min_down_payment_percent,
                'min_amount' => $row->min_amount,
                'max_amount' => $row->max_amount,
                'source_url' => $row->source_url,
                'source_tier' => $row->source_tier ?? null,
                'promo_ends_at' => $row->promo_ends_at ?? null,
                'scraped_at' => $row->scraped_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->filter()->values()->all();

        if ($rows === []) {
            return 0;
        }

        DB::table('mortgage_offers')->upsert(
            $rows,
            ['organization_id', 'currency', 'rate_type', 'category'],
            [
                'interest_rate_min', 'interest_rate_max', 'apr_min', 'apr_max',
                'term_min_months', 'term_max_months', 'min_down_payment_percent',
                'min_amount', 'max_amount', 'source_url', 'source_tier',
                'promo_ends_at', 'scraped_at', 'updated_at',
            ],
        );

        return count($rows);
    }

    /**
     * Legacy id -> new id, for both reference tables.
     *
     * Built by matching on the public identifier (slug, code) rather than by
     * assuming the ids line up. They do not, and quietly would not, the first
     * time a row is added on one side only.
     *
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function identityMaps($legacy): array
    {
        $newOrganizations = DB::table('organizations')->pluck('id', 'slug');
        $organizations = $legacy->table('organizations')->pluck('slug', 'id')
            ->mapWithKeys(fn ($slug, $id) => [$id => $newOrganizations[$slug] ?? null])
            ->filter()->all();

        $newCurrencies = DB::table('currencies')->pluck('id', 'code');
        $currencies = $legacy->table('currencies')->pluck('code', 'id')
            ->mapWithKeys(fn ($code, $id) => [$id => $newCurrencies[$this->canonicalCode($code)] ?? null])
            ->filter()->all();

        return [$organizations, $currencies];
    }

    /** The legacy schema stores the ruble as RUR; the new one uses ISO. */
    private function canonicalCode(string $code): string
    {
        return strtoupper($code) === 'RUR' ? 'RUB' : strtoupper($code);
    }

    private function rateType(?string $value): string
    {
        return RateType::tryFromValue($value)?->value ?? RateType::CASH->value;
    }
}
