<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Small migration helpers; no runtime tenant resolution or authorization. */
final class TenantSchema
{
    public static function isMariaDb(): bool
    {
        return DatabaseCompatibility::isMariaDb(DB::selectOne('SELECT VERSION() AS version')->version);
    }

    public static function statement(string $sql): void
    {
        DB::statement(DatabaseCompatibility::checkDdl($sql, self::isMariaDb()));
    }

    public static function create(string $name, Closure $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($name, $columns): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'id'], $name.'_tenant_id_uq');
            $columns($table);
            $table->timestamps();
        });
    }

    public static function foreign(Blueprint $table, string $column, string $parent, string $onDelete = 'restrict'): void
    {
        $table->foreign(['tenant_id', $column], $table->getTable().'_'.$column.'_fk')
            ->references(['tenant_id', 'id'])->on($parent)->onDelete($onDelete);
    }

    public static function check(string $table, string $name, string $expression): void
    {
        $expression = DatabaseCompatibility::checkExpression($expression, self::isMariaDb());
        DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$name` CHECK ($expression)");
    }

    public static function owner(Blueprint $table, string $column): void
    {
        $role = str_replace('_id', '_role', $column);
        $table->string($role, 32)->default('owner');
        $table->foreign(['tenant_id', $column, $role], $table->getTable().'_'.$column.'_fk')
            ->references(['tenant_id', 'id', 'role'])->on('users')->restrictOnDelete();
    }

    public static function values(string $table, string $column, array $values): void
    {
        $allowed = implode(', ', array_map(fn (string $value): string => DB::getPdo()->quote($value), $values));
        self::check($table, $table.'_'.$column.'_ck', "CAST(`$column` AS BINARY) IN ($allowed)");
    }
}
