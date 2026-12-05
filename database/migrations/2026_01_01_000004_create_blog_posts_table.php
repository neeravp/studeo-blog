<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Studeo\Blog\Support\Tables;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Tables::name('posts'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id')->index(Tables::indexName('posts', ['category_id'], 'index'));
            $table->string('author_id', 36);
            $table->string('title', 255);
            $table->string('slug', 255)->unique(Tables::indexName('posts', ['slug'], 'unique'));
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->unsignedBigInteger('featured_image_id')->nullable()->index(Tables::indexName('posts', ['featured_image_id'], 'index'));
            $table->timestamp('published_at')->nullable()->index(Tables::indexName('posts', ['published_at'], 'index'));
            $table->string('status', 30)->default('active')->index(Tables::indexName('posts', ['status'], 'index'));
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('dislikes_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->boolean('first_published_awarded')->default(false);
            $table->timestamps();

            $table->index(['is_enabled', 'status', 'published_at'], Tables::indexName('posts', ['is_enabled', 'status', 'published_at'], 'index'));
            $table->index(['is_pinned', 'published_at'], Tables::indexName('posts', ['is_pinned', 'published_at'], 'index'));
            $table->index(['author_id', 'published_at'], Tables::indexName('posts', ['author_id', 'published_at'], 'index'));

            $table->foreign('category_id', Tables::indexName('posts', ['category_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('categories'))
                ->cascadeOnDelete();

            $table->foreign('featured_image_id', Tables::indexName('posts', ['featured_image_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('images'))
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('posts'));
    }
};
