<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_insurance_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auto_insurance_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            /*
             * quoted or declined.
             *
             * A declined row is kept rather than skipped: "we asked six
             * insurers and one would not price this" is a more honest results
             * page than five rows and no explanation of where the sixth went.
             */
            $table->string('status', 20)->default('declined');

            $table->decimal('premium_amount', 12, 2)->nullable();
            $table->string('premium_currency', 3)->nullable();
            $table->unsignedTinyInteger('policy_term_months')->nullable();

            $table->text('coverage_summary')->nullable();
            $table->text('notes')->nullable();

            // The visitor telling us they want this one. Not a purchase - the
            // policy is bought from the insurer - just an expression of
            // interest we can pass on.
            $table->timestamp('interested_at')->nullable();
            $table->timestamp('responded_at')->nullable();

            $table->timestamps();

            $table->unique(['auto_insurance_request_id', 'organization_id'], 'auto_quote_identity_unique');
            // Named, because the generated name would be 67 characters and
            // MySQL's identifier limit is 64.
            $table->index(['auto_insurance_request_id', 'premium_amount'], 'auto_quote_cheapest_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_insurance_quotes');
    }
};
