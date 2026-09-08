<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which organization a staff account belongs to.
     *
     * Added now, ahead of the dashboards themselves, because the travel
     * partner matching needs it: an agency is reachable either through a
     * connected Telegram chat or through somebody who can open the dashboard
     * and read the inbox. Leaving the second half out until the dashboards
     * land would mean an agency working that way silently received nothing -
     * which is the bug the old application had and fixed.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('email')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};
