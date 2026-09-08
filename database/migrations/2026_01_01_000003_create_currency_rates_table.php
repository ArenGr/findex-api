<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->cascadeOnDelete();
            // Part of the identity of a rate, not an attribute of it: one bank
            // publishes a different USD price at the counter, on a card and by
            // transfer, and all three are current at the same moment.
            $table->string('rate_type')->default('cash');

            // decimal, never float. These are prices; 0.1 + 0.2 must not be a
            // consideration. Four decimal places covers the smallest increment
            // any Armenian bank quotes with room to spare.
            $table->decimal('buy_rate', 10, 4);
            $table->decimal('sell_rate', 10, 4);

            // Where the number came from and when we read it. Nullable because
            // a rate can also be entered by hand from the organization's own
            // dashboard, which has no source URL.
            $table->string('source_url')->nullable();
            $table->timestamp('scraped_at')->nullable();
            $table->timestamps();

            // Current rates only: one row per organization, currency and type,
            // updated in place. History lives in its own table.
            $table->unique(['organization_id', 'currency_id', 'rate_type']);

            // The shape of every rate-board query: one currency, one type,
            // across all organizations.
            $table->index(['currency_id', 'rate_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_rates');
    }
};
