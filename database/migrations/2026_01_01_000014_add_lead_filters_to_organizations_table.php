<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            /*
             * What an agency considers worth their time.
             *
             * Both are opt-in and null by default: an agency that has set no
             * floor receives everything, which is the right default for
             * somebody who has not thought about it. A stated floor is honoured
             * strictly - see TravelPartnerMatching for why a lead carrying no
             * information at all does not clear one.
             */
            $table->decimal('min_lead_budget_amd', 12, 2)->nullable()->after('is_active');
            $table->unsignedTinyInteger('min_lead_party_size')->nullable()->after('min_lead_budget_amd');

            // How an agency is reached. Without one of these, or a dashboard
            // account, a request sent to them goes nowhere.
            $table->string('telegram_chat_id')->nullable()->after('min_lead_party_size');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['min_lead_budget_amd', 'min_lead_party_size', 'telegram_chat_id']);
        });
    }
};
