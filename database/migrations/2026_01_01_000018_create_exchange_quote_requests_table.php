<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_quote_requests', function (Blueprint $table) {
            $table->id();

            /*
             * A short code, said out loud.
             *
             * Unlike a travel request, this one is transacted in person within
             * the hour: somebody walks into an office and has to identify
             * which request they are. A 48-character token is not something
             * anybody reads off a phone at a counter.
             */
            $table->string('public_code', 16)->unique();

            // The long secret that actually authorises access. The code
            // identifies; this proves.
            $table->string('access_token', 64)->unique();

            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            /*
             * Guests give an address and nothing else.
             *
             * No name, because the office never sees one - offers come back to
             * a page, not to a person's inbox at an office's initiative. Asking
             * for a name and showing it to nobody is asking for data with no
             * use.
             */
            $table->string('guest_email')->nullable();

            $table->string('locale', 5)->default('hy');

            $table->foreignId('currency_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);

            /*
             * Which side the requester is on, named by the column an office
             * would quote from: buy_rate means the office is buying, so the
             * requester is selling their foreign currency.
             */
            $table->string('rate_field', 20);

            // Where they would rather transact. Optional - plenty of people
            // will travel across town for a better rate on a large amount.
            $table->string('preferred_city')->nullable();

            $table->text('notes')->nullable();

            // Short, and enforced. See config('exchange-quotes.valid_for_minutes').
            $table->timestamp('expires_at');

            $table->timestamps();

            $table->index(['currency_id', 'expires_at']);
            $table->index(['user_id', 'expires_at']);
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE exchange_quote_requests ADD CONSTRAINT exchange_requests_contactable CHECK (user_id IS NOT NULL OR guest_email IS NOT NULL)');
            DB::statement('ALTER TABLE exchange_quote_requests ADD CONSTRAINT exchange_requests_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_quote_requests');
    }
};
