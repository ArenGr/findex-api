<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_response_id')->constrained()->cascadeOnDelete();

            /*
             * One option within an agency's answer.
             *
             * An agency rarely has exactly one thing to offer - a cheaper
             * hotel and a nicer one, with and without flights - and forcing
             * them to pick one before the traveller has seen either is how a
             * marketplace loses the offer that would have been taken.
             */
            $table->decimal('price_amount', 12, 2);
            $table->string('price_currency', 3);

            $table->string('offered_hotel_name')->nullable();
            $table->unsignedTinyInteger('hotel_stars')->nullable();

            $table->boolean('flight_included')->nullable();
            $table->string('flight_type', 20)->nullable();
            $table->text('flight_details')->nullable();

            $table->string('meal_plan', 20)->nullable();
            $table->boolean('transfer_included')->nullable();
            $table->boolean('insurance_included')->nullable();
            $table->text('inclusions')->nullable();

            $table->string('promo_code')->nullable();
            $table->string('promo_note')->nullable();

            // When the traveller said this is the one. The offer is not
            // deleted or hidden afterwards - the others stay visible, because
            // a decision people can still see the alternatives to is one they
            // can explain to themselves later.
            $table->timestamp('selected_at')->nullable();

            $table->timestamps();

            $table->index(['quote_response_id', 'price_amount']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            // A free holiday is not an offer; a negative price is a bug.
            DB::statement('ALTER TABLE quote_suggestions ADD CONSTRAINT quote_suggestions_price_positive CHECK (price_amount > 0)');
            DB::statement('ALTER TABLE quote_suggestions ADD CONSTRAINT quote_suggestions_stars_range CHECK (hotel_stars IS NULL OR hotel_stars BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_suggestions');
    }
};
