<?php

declare(strict_types=1);

namespace Studeo\Blog\Console;

final class CustomBlogAbilityStubs
{
    public static function migration(): string
    {
        return <<<'PHP'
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
        $tableName = Tables::name('custom_abilities');

        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique(Tables::indexName('custom_abilities', ['key'], 'unique'));
            $table->string('label', 255);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true)->index(Tables::indexName('custom_abilities', ['enabled'], 'index'));
            $table->timestamps();
        });

        $connection = Schema::getConnection();
        $connection->getSchemaBuilder();
        $grammar = $connection->getSchemaGrammar();
        $table = $grammar->wrapTable($tableName);
        $column = $grammar->wrap('key');
        $constraint = $grammar->wrap(Tables::indexName('custom_abilities', ['key', 'namespace'], 'check'));

        $expression = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => "convert({$column} using utf8mb4) collate utf8mb4_bin like 'app.blog._%'",
            default => "{$column} like 'app.blog._%'",
        };

        $connection->statement("alter table {$table} add constraint {$constraint} check ({$expression})");
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('custom_abilities'));
    }
};
PHP."\n";
    }

    public static function model(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Studeo\Blog\Services\CustomBlogAbilityService;
use Studeo\Blog\Support\Tables;

class CustomBlogAbility extends Model
{
    protected $fillable = [
        'key',
        'label',
        'description',
        'enabled',
    ];

    public function getTable(): string
    {
        return Tables::name('custom_abilities');
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $ability): void {
            app(CustomBlogAbilityService::class)->validatedAttributes($ability->getAttributes());
        });

        static::updating(function (self $ability): void {
            if ($ability->isDirty('key')) {
                throw new LogicException('Custom ability keys cannot be changed after creation.');
            }
        });
    }
}
PHP."\n";
    }
}
