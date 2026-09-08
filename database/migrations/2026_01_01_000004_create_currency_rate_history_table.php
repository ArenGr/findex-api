<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_rate_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->cascadeOnDelete();
            $table->string('rate_type')->default('cash');
            $table->decimal('buy_rate', 10, 4);
            $table->decimal('sell_rate', 10, 4);
            // The moment the rate was true, which is not the moment the row was
            // written - a scrape that runs at 03:00 records the rate the bank
            // published at some point before that.
            $table->timestamp('recorded_at');
            $table->timestamps();

            // A chart is "this currency and type, over this window", either for
            // one organization or across all of them.
            $table->index(['currency_id', 'rate_type', 'recorded_at']);
            $table->index(['organization_id', 'currency_id', 'recorded_at'], 'crh_org_currency_recorded_index');

            // A scrape run that finds an unchanged rate should not add a row.
            // Enforced here rather than trusted to the writer.
            $table->unique(
                ['organization_id', 'currency_id', 'rate_type', 'recorded_at'],
                'crh_unique_reading'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_rate_history');
    }
};
