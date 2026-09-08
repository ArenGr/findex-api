<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tourism_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            // ISO 3166-1 alpha-2. Which countries this agency will quote for.
            $table->char('country_code', 2);

            // An agency can step back from a destination for a season without
            // deleting it and losing the record that they serve it.
            $table->boolean('is_paused')->default(false);

            $table->timestamps();

            $table->unique(['organization_id', 'country_code']);
            $table->index(['country_code', 'is_paused']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tourism_destinations');
    }
};
