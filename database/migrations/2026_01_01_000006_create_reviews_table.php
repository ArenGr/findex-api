<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            // Guests review too, so this is nullable and guest_name stands in.
            // Most people who have just been to a counter do not have an
            // account and are not going to make one to say the queue was long.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guest_name')->nullable();

            // A review can name the branch it is about - the same bank is a
            // different experience on two different streets.
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();

            $table->unsignedTinyInteger('rating');
            $table->text('comment');
            $table->timestamps();

            /*
             * One review per account per organization; resubmitting updates it.
             * MySQL treats NULL as distinct in a unique index, so this leaves
             * guest reviews alone - they have no account to deduplicate
             * against, and rate limiting is the abuse guard there instead.
             */
            $table->unique(['organization_id', 'user_id']);

            $table->index(['organization_id', 'created_at']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            /*
             * Both constraints were validated only in a controller before, so
             * any other write path - a seeder, tinker, a future API - could
             * store a rating of 0 or 255, or an anonymous review with nobody's
             * name on it. They are rules about the data, so they live with it.
             *
             * SQLite cannot add a CHECK to an existing table without a full
             * rebuild; it is only used by the test suite, where the same rules
             * are enforced by validation and asserted by tests.
             */
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_between_1_and_5 CHECK (rating BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_guest_name_or_user_id CHECK (user_id IS NOT NULL OR guest_name IS NOT NULL)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
