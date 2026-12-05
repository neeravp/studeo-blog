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
        Schema::create(Tables::name('post_tag'), function (Blueprint $table): void {
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('tag_id')->index(Tables::indexName('post_tag', ['tag_id'], 'index'));
            $table->primary(['post_id', 'tag_id']);

            $table->foreign('post_id', Tables::indexName('post_tag', ['post_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('posts'))
                ->cascadeOnDelete();

            $table->foreign('tag_id', Tables::indexName('post_tag', ['tag_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('tags'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('post_tag'));
    }
};
