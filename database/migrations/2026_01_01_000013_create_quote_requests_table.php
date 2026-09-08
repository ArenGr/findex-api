<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();

            /*
             * Guests file most of these. Somebody planning one holiday is not
             * going to make an account first, so a contact address stands in
             * for one - and is required when there is no account to notify
             * through as replies arrive.
             */
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('guest_email')->nullable();

            /*
             * How a guest gets back to their own request.
             *
             * The old application minted a fresh signed URL per link. That
             * works when the pages and the signer are the same application;
             * with a separate frontend the signature would have to be over a
             * URL the API does not own. A token on the row is the same
             * guarantee - unguessable, scoped to one request - and it can be
             * revoked, which a signature cannot.
             */
            $table->string('access_token', 64)->unique();

            // Which language to write to this traveller in. Captured at
            // submission because that is when they told us.
            $table->string('locale', 5)->default('hy');

            $table->string('departure_location')->nullable();

            /*
             * Where they want to go. The list is the answer; the single column
             * is the first of them, kept because every index and every partner
             * match reads one country at a time and a JSON search cannot use
             * an index.
             */
            $table->char('destination_country', 2)->nullable();
            $table->json('destination_countries')->nullable();

            // "Surprise me." A traveller open to suggestions names no country
            // at all, and every agency serving any destination is a candidate.
            $table->boolean('open_to_suggestions')->default(false);

            $table->string('hotel_name')->nullable();

            $table->date('check_in');
            $table->date('check_out');
            // Null means exact - travelling those days and no others, which is
            // the default and so is not stored as a value of its own.
            $table->string('date_flexibility', 10)->nullable();

            $table->unsignedTinyInteger('adults');
            $table->unsignedTinyInteger('children')->default(0);
            /*
             * Wiped from expired requests by a scheduled command. A child's age
             * is the most personal thing on this row and it stops being needed
             * the moment the trip is booked or the request lapses.
             */
            $table->json('child_ages')->nullable();

            $table->string('flight_preference', 20)->default('flexible');
            $table->string('hotel_preference', 10)->default('any');
            $table->string('meal_preference', 20)->default('any');
            // What matters most to them, at most three. More than that is not
            // a priority list.
            $table->json('priorities')->nullable();
            $table->boolean('insurance')->default(false);

            // A range, not a number: nobody has a single figure in mind, and
            // asking for one gets a made-up answer.
            $table->decimal('budget_min_amd', 12, 2)->nullable();
            $table->decimal('budget_max_amd', 12, 2)->nullable();
            $table->string('budget_currency', 3)->default('AMD');

            $table->text('notes')->nullable();

            $table->string('status', 20)->default('submitted')->index();
            $table->timestamp('expires_at');
            $table->timestamp('review_prompted_at')->nullable();

            $table->timestamps();

            $table->index(['destination_country', 'expires_at']);
            $table->index(['user_id', 'status']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            // Somebody has to be reachable, or an answer has nowhere to go.
            DB::statement('ALTER TABLE quote_requests ADD CONSTRAINT quote_requests_contactable CHECK (user_id IS NOT NULL OR guest_email IS NOT NULL)');
            // A trip that ends before it starts is not a trip.
            DB::statement('ALTER TABLE quote_requests ADD CONSTRAINT quote_requests_dates_ordered CHECK (check_out > check_in)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_requests');
    }
};
