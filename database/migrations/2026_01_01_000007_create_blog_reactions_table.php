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
        Schema::create(Tables::name('reactions'), function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 36);
            $table->string('reactable_type', 30);
            $table->unsignedBigInteger('reactable_id');
            $table->string('scope', 20);
            $table->string('type', 20);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'reactable_type', 'reactable_id', 'scope'], Tables::indexName('reactions', ['user_id', 'reactable_type', 'reactable_id', 'scope'], 'unique'));
            $table->index(['reactable_type', 'reactable_id', 'type'], Tables::indexName('reactions', ['reactable_type', 'reactable_id', 'type'], 'index'));
            $table->index(['user_id', 'scope', 'created_at'], Tables::indexName('reactions', ['user_id', 'scope', 'created_at'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('reactions'));
    }
};
