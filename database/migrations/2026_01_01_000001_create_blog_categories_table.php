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
        Schema::create(Tables::name('categories'), function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255)->unique(Tables::indexName('categories', ['name'], 'unique'));
            $table->string('slug', 255)->unique(Tables::indexName('categories', ['slug'], 'unique'));
            $table->text('description')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_enabled')->default(true)->index(Tables::indexName('categories', ['is_enabled'], 'index'));
            $table->timestamps();

            $table->index(['is_pinned', 'order', 'name'], Tables::indexName('categories', ['is_pinned', 'order', 'name'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('categories'));
    }
};
