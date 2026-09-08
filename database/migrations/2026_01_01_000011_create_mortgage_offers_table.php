<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mortgage_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            // Not a currencies foreign key: mortgages are quoted in a handful
            // of currencies that have nothing to do with the exchange board's
            // tracked set, and a loan in a currency nobody exchanges is still
            // a loan.
            $table->string('currency', 3);

            $table->string('rate_type');

            /*
             * Which product this is - 'secondary_market', 'primary_market',
             * 'young_family', 'nmc'. Offers are never ranked across
             * categories: a subsidised young-family rate and an open-market
             * resale rate answer different questions, and putting them in one
             * table implies a choice that is not on offer.
             */
            $table->string('category')->nullable()->index();

            /*
             * The headline nominal rate. Nullable, unlike the legacy schema.
             *
             * The ranker has always had a branch for an offer with no rate at
             * all - it goes to a separate "incomplete" list rather than being
             * ranked on a number that does not exist - but the old column was
             * NOT NULL, so that branch could never run. Two situations make it
             * real: a bank that publishes only the effective rate, and a
             * half-successful scrape that captured one figure and not the
             * other. Better an offer listed as incomplete than one silently
             * dropped or invented.
             */
            $table->decimal('interest_rate_min', 5, 2)->nullable();
            $table->decimal('interest_rate_max', 5, 2)->nullable();

            /*
             * The legally published effective rate - փաստացի տոկոսադրույք.
             * It folds in fees and mandatory insurance and is the only fair
             * basis for ranking. Banks print it one page deeper than the
             * headline nominal, which is why it is captured separately and is
             * nullable: plenty of offers do not have one collected yet.
             */
            $table->decimal('apr_min', 5, 2)->nullable();
            $table->decimal('apr_max', 5, 2)->nullable();

            $table->unsignedSmallInteger('term_min_months')->nullable();
            $table->unsignedSmallInteger('term_max_months')->nullable();
            $table->decimal('min_down_payment_percent', 5, 2)->nullable();
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->decimal('max_amount', 14, 2)->nullable();

            $table->string('source_url')->nullable();

            /*
             * How much the figure can be trusted: an official page beats an
             * official PDF beats an aggregator beats a news snippet. Feeds
             * the ranking so a stale news-derived rate never quietly outranks
             * a fresh official one.
             */
            $table->string('source_tier')->nullable();

            // Many headline rates are time-boxed. An expired promotion is not
            // part of today's market and must not be rankable.
            $table->date('promo_ends_at')->nullable();

            $table->timestamp('scraped_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'currency', 'rate_type', 'category'], 'mortgage_offers_identity_unique');
            $table->index(['category', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mortgage_offers');
    }
};
