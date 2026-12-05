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
        Schema::create(Tables::name('comments'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('author_id', 36)->index(Tables::indexName('comments', ['author_id'], 'index'));
            $table->text('body');
            $table->string('status', 30)->default('active')->index(Tables::indexName('comments', ['status'], 'index'));
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('dislikes_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['post_id', 'status', 'created_at'], Tables::indexName('comments', ['post_id', 'status', 'created_at'], 'index'));

            $table->foreign('post_id', Tables::indexName('comments', ['post_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('posts'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('comments'));
    }
};
