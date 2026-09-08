<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            // ISO 4217. Fixed-width because it is: a 3-char column makes the
            // shape of the value part of the schema rather than a convention.
            $table->char('code', 3)->unique();
            $table->string('name');
            $table->string('symbol', 8)->nullable();
            // The order currencies are offered in - USD first, then EUR, and
            // so on. A display concern that belongs in data rather than in a
            // hard-coded list, because it changes without a deploy.
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // The listing query is "active currencies, in order" - one index
            // answers it without a filesort.
            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
