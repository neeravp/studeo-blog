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
        Schema::create(Tables::name('images'), function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 36)->index(Tables::indexName('images', ['user_id'], 'index'));
            $table->string('disk', 64);
            $table->string('directory', 255)->unique(Tables::indexName('images', ['directory'], 'unique'));
            $table->string('preset', 64);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('imageable_type', 30)->nullable();
            $table->unsignedBigInteger('imageable_id')->nullable();
            $table->timestamps();

            $table->index(['imageable_type', 'imageable_id'], Tables::indexName('images', ['imageable_type', 'imageable_id'], 'index'));
            $table->index(['imageable_id', 'created_at'], Tables::indexName('images', ['imageable_id', 'created_at'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('images'));
    }
};
