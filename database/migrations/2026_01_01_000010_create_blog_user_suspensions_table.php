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
        Schema::create(Tables::name('user_suspensions'), function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 36);
            $table->text('reason');
            $table->timestamp('suspended_until')->nullable()->index(Tables::indexName('user_suspensions', ['suspended_until'], 'index'));
            $table->timestamps();

            $table->index(['user_id', 'suspended_until'], Tables::indexName('user_suspensions', ['user_id', 'suspended_until'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('user_suspensions'));
    }
};
