<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_quote_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exchange_quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->string('response_token', 64)->unique();

            /*
             * A letter, not a name.
             *
             * Offers are presented as A, B, C while the requester decides, and
             * only the one they accept names the office. An office quoting
             * against a competitor by name would be bidding against a
             * signboard rather than against the market.
             */
            $table->string('offer_letter', 2)->nullable();

            $table->string('status', 20)->default('pending');

            /*
             * What the office had posted when it quoted, and what it will
             * actually do. Keeping both is the entire value of the exercise -
             * "0.5 better than their board" is the fact a requester is
             * comparing, and a rate alone does not carry it.
             */
            $table->decimal('posted_rate', 12, 4)->nullable();
            $table->decimal('offered_rate', 12, 4)->nullable();

            $table->text('reply_text')->nullable();

            $table->timestamp('responded_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('reminded_at')->nullable();

            /*
             * What happened afterwards, reported by the office: the customer
             * came and it was done, or they did not. Worth recording because
             * an office whose accepted offers never complete is one whose
             * quotes are not real.
             */
            $table->string('outcome', 20)->nullable()->index();
            $table->timestamp('outcome_at')->nullable();

            $table->timestamps();

            $table->unique(['exchange_quote_request_id', 'organization_id'], 'exchange_response_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_quote_responses');
    }
};
