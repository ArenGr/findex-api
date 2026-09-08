<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('city')->nullable();

            // Nullable: a branch is fully usable for the city filter without
            // coordinates. Only "find nearby" needs them, and a branch without
            // them simply shows no distance rather than being dropped.
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->boolean('is_active')->default(true);

            /*
             * One JSON column rather than a branch_hours table: hours are only
             * ever read whole ("is this open now", "what does it say for
             * Tuesday") and never queried across branches, so seven rows per
             * branch would buy joins nobody would use.
             *
             * Shape is {"mon": ["09:00","18:00"], ..., "sun": null}, where null
             * means closed that day and a missing key means we do not know -
             * which is a different claim, and the UI says nothing rather than
             * guessing. See App\Support\OpeningHours.
             */
            $table->json('opening_hours')->nullable();

            $table->timestamps();

            /*
             * A branch is identified by its organization, its name and where
             * it stands. Name alone is not enough - the legacy data has one
             * organization with two branches of the same name at different
             * addresses - and name plus city is far from enough, since most
             * branches are in Yerevan and many share a generic name.
             *
             * Address is nullable and MySQL treats NULLs as distinct, so this
             * does not constrain branches whose address is unknown. That is
             * the right trade: a branch with no address is under-specified
             * anyway, and there is nothing to deduplicate it against.
             */
            $table->unique(['organization_id', 'name', 'address'], 'branches_identity_unique');

            $table->index(['organization_id', 'is_active']);
            // The city filter lists distinct cities and then filters on one.
            $table->index(['is_active', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
