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
        Schema::create(Tables::name('reputation_ledgers'), function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 36);
            $table->string('actor_id', 36)->nullable();
            $table->integer('points');
            $table->string('action', 50);
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], Tables::indexName('reputation_ledgers', ['user_id', 'created_at'], 'index'));
            $table->index(['user_id', 'actor_id', 'reference_type', 'reference_id'], Tables::indexName('reputation_ledgers', ['user_id', 'actor_id', 'reference_type', 'reference_id'], 'index'));
            $table->index(['action', 'created_at'], Tables::indexName('reputation_ledgers', ['action', 'created_at'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('reputation_ledgers'));
    }
};
