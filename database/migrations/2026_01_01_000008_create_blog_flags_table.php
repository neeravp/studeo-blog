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
        Schema::create(Tables::name('flags'), function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 36);
            $table->string('flaggable_type', 30);
            $table->unsignedBigInteger('flaggable_id');
            $table->string('reason', 30);
            $table->text('notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['flaggable_type', 'flaggable_id', 'resolved_at'], Tables::indexName('flags', ['flaggable_type', 'flaggable_id', 'resolved_at'], 'index'));
            $table->index(['user_id', 'flaggable_type', 'flaggable_id'], Tables::indexName('flags', ['user_id', 'flaggable_type', 'flaggable_id'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('flags'));
    }
};
