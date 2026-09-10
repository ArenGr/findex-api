<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('role')->default(3)->after('email');
            $table->foreignId('writer_id')->nullable()->after('organization_id')
                ->constrained()->nullOnDelete();
            $table->string('locale', 5)->nullable()->after('writer_id');
            $table->string('avatar')->nullable()->after('locale');
            $table->timestamp('banned_at')->nullable()->after('avatar');

            // OAuth subject ids. Nullable and unique, so two accounts can never
            // claim the same Google or Apple identity.
            $table->string('google_id')->nullable()->unique()->after('banned_at');
            $table->string('apple_id')->nullable()->unique()->after('google_id');

            // The frontend is a separate origin, so a Laravel signed URL cannot
            // be followed there. The token on the row is the credential.
            $table->string('email_verification_token', 64)->nullable()->unique()
                ->after('email_verified_at');
            $table->timestamp('email_verification_sent_at')->nullable()
                ->after('email_verification_token');

            $table->index('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('writer_id');
            $table->dropIndex(['role']);
            $table->dropColumn([
                'role', 'locale', 'avatar', 'banned_at', 'google_id', 'apple_id',
                'email_verification_token', 'email_verification_sent_at',
            ]);
        });
    }
};
