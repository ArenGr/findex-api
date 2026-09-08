<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('writer_id')->constrained()->cascadeOnDelete();

            $table->string('title');
            $table->string('slug')->unique();

            /*
             * The language this article is written in - not a translation key.
             * An article exists in one language only; there is no Armenian
             * version of an English piece, and pretending otherwise is what
             * would put the same words under three URLs.
             */
            $table->string('language', 5)->index();

            $table->text('excerpt')->nullable();

            /*
             * Plain text, not HTML and not Markdown. The writer dashboard
             * accepts a string and the page splits it on blank lines into
             * paragraphs, which means there has never been a way to inject
             * markup through an article and there should not start being one.
             * A rich body would need a sanitiser and an editor; this needs
             * neither.
             */
            $table->text('body');

            $table->string('featured_image')->nullable();

            $table->string('status')->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();

            // Approved articles are live immediately - there is no separate
            // publish or schedule step, so approved and published are the
            // same state and this is when it happened.
            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->index(['writer_id', 'status']);
            // The listing query: published articles in one language, newest
            // first.
            $table->index(['status', 'language', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
