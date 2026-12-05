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
        Schema::create(Tables::name('tags'), function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255)->unique(Tables::indexName('tags', ['name'], 'unique'));
            $table->string('slug', 255)->unique(Tables::indexName('tags', ['slug'], 'unique'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('tags'));
    }
};
