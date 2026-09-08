<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // The public identifier. Route model binding resolves on this, so
            // it is part of the URL contract - /organizations/acba-bank is a
            // page search engines have indexed. Renaming a slug is a 301, not
            // an edit.
            $table->string('slug')->unique();
            $table->string('type')->index();
            // Nullable: an organization can be listed before anyone has found
            // its website, and some exchange points genuinely have none. The
            // legacy schema made this required and had to walk it back.
            $table->string('website')->nullable();
            $table->string('logo')->nullable();

            // Three columns rather than a JSON blob. Each is independently
            // queryable, independently indexable, and a missing translation is
            // a NULL rather than a missing key nobody notices.
            $table->text('description_hy')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ru')->nullable();

            $table->string('country_code', 2)->default('AM')->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // Organizations are referenced by rates, reviews and quote
            // requests. Deleting one for real would orphan history that is
            // still true; deactivating hides it from every listing.
            $table->softDeletes();

            // Every public listing is "active organizations of this type".
            $table->index(['is_active', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
