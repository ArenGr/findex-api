<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_insurance_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('guest_email')->nullable();
            $table->string('access_token', 64)->unique();
            $table->string('locale', 5)->default('hy');

            /*
             * The plate is stored; the owner's ID number is not, and there is
             * deliberately no column for it.
             *
             * Insurers resolve the vehicle and the owner's bonus-malus class
             * out of the Motor Insurers' Bureau registry themselves, so the ID
             * is only ever an input to that lookup - once a premium comes
             * back, nothing here reads it again. Keeping it would be retention
             * with no purpose, and an owner's ID number is not a thing to
             * leave lying around waiting for a database to leak.
             *
             * The same goes for the bank account number one insurer's
             * calculator demands. See App\Domain\Insurance\Data.
             */
            $table->string('vehicle_plate', 20);

            $table->string('owner_type', 20)->default('individual');
            $table->unsignedTinyInteger('contract_term_months');

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE auto_insurance_requests ADD CONSTRAINT auto_insurance_contactable CHECK (user_id IS NOT NULL OR guest_email IS NOT NULL)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_insurance_requests');
    }
};
