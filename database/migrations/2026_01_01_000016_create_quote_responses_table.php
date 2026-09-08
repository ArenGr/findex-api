<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            /*
             * How an agency answers without an account.
             *
             * The row and its token are created when the request fans out, so
             * the link an agency would use exists whether or not that
             * particular notification got through. A delivery that failed can
             * be retried against a response that is already there rather than
             * creating a second one.
             */
            $table->string('response_token', 64)->unique();

            $table->string('status', 20)->default('pending');
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('reminded_at')->nullable();

            // The agency's covering note, and how the traveller reaches them
            // once they have decided. Held on the response rather than the
            // organization: a quote may name a specific person to call.
            $table->text('reply_text')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_whatsapp', 30)->nullable();
            $table->string('contact_telegram', 50)->nullable();
            $table->string('contact_instagram', 50)->nullable();

            // An agency that puts a deadline on its price. Optional - not
            // everyone works to one, and an offer without it never expires.
            $table->timestamp('valid_until')->nullable();

            $table->timestamps();

            // One response per agency per request; a second notification must
            // reuse the first rather than opening a parallel conversation.
            $table->unique(['quote_request_id', 'organization_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_responses');
    }
};
