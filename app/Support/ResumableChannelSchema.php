<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Additive recovery of the known channel schema; never deletes/reconciles business rows. */
final class ResumableChannelSchema
{
    public static function create(string $table, Closure $definition): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $definition);

            return;
        }
        // CREATE TABLE is atomic, but subsequent MySQL index/FK DDL may have failed.
        // Unknown/incomplete columns require operator inspection, not guessed values.
        $blueprint = new Blueprint(DB::connection(), $table);
        $blueprint->create();
        $definition($blueprint);
        $columns = array_map(fn ($column) => $column->name, $blueprint->getColumns());
        if (! Schema::hasColumns($table, $columns)) {
            throw new RuntimeException("Incomplete columns in {$table}. Preserve evidence and follow CHANNEL_MIGRATION_RECOVERY.md; no automatic data repair.");
        }
        $blueprint->toSql(); // Compile only, including fluent column indexes; execute nothing.
        foreach ($blueprint->getCommands() as $command) {
            if (in_array($command->name, ['index', 'unique', 'primary'], true)) {
                self::index($table, $command->columns, $command->index, $command->name);
            } elseif ($command->name === 'foreign') {
                self::foreign($table, $command->columns[0], $command->on, $command->onDelete ?? 'restrict');
            }
        }
    }

    public static function columns(string $table, array $definitions): void
    {
        if (! Schema::hasTable($table)) {
            throw new RuntimeException("Missing prerequisite table {$table}; resume migrations in order.");
        }
        foreach ($definitions as $column => $definition) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, $definition);
            }
        }
    }

    public static function index(string $table, array $columns, ?string $name = null, string $type = 'index'): void
    {
        $indexes = collect(Schema::getIndexes($table));
        if ($indexes->contains(fn ($i) => $i['columns'] === $columns && ($type === 'index' || ($type === 'primary' ? $i['primary'] : $i['unique'])))) {
            return;
        }
        if ($name && $indexes->contains('name', $name)) {
            throw new RuntimeException("Unexpected index {$name}; manual schema review required.");
        }
        if ($type !== 'index') {
            $query = DB::table($table)->select($columns)->groupBy($columns)->havingRaw('COUNT(*) > 1');
            foreach ($columns as $column) {
                $query->whereNotNull($column);
            }
            if ($query->exists()) {
                throw new RuntimeException("Duplicate keys in {$table}; evidence retained, no automatic deduplication.");
            }
        }
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->{$type}($columns, $name));
    }

    public static function foreign(string $table, string $column, string $parent, string $onDelete): void
    {
        $keys = collect(Schema::getForeignKeys($table))->filter(fn ($fk) => $fk['columns'] === [$column]);
        foreach ($keys as $fk) {
            if ($fk['foreign_table'] !== $parent || $fk['foreign_columns'] !== ['id'] || strtolower($fk['on_delete']) !== strtolower($onDelete)) {
                throw new RuntimeException("Unexpected FK {$table}.{$column}; inspect before repair.");
            }
        }
        if ($keys->isNotEmpty()) {
            return;
        }
        if (DB::table($table)->whereNotNull($column)->whereNotExists(fn ($q) => $q->selectRaw('1')->from($parent)->whereColumn($parent.'.id', $table.'.'.$column))->exists()) {
            throw new RuntimeException("Orphan FK {$table}.{$column}; preserve history and inspect manually.");
        }
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreign($column)->references('id')->on($parent)->onDelete($onDelete));
    }

    public static function nullableHistoryForeign(string $column, string $parent): void
    {
        self::nullableForeign('contact_channel_histories', $column, $parent);
    }

    public static function nullableForeign(string $table, string $column, string $parent): void
    {
        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);
        $keys = collect(Schema::getForeignKeys($table))->filter(fn ($fk) => $fk['columns'] === [$column]);
        foreach ($keys as $fk) {
            if ($fk['foreign_table'] !== $parent || $fk['foreign_columns'] !== ['id'] || ! in_array(strtolower($fk['on_delete']), ['cascade', 'set null'], true)) {
                throw new RuntimeException("Unrecognized history FK {$column}; manual review required.");
            }
            if (! $definition['nullable'] || strtolower($fk['on_delete']) !== 'set null') {
                Schema::table($table, fn (Blueprint $b) => $b->dropForeign($fk['name'] ?: [$column]));
            }
        }
        if (! $definition['nullable']) {
            Schema::table($table, fn (Blueprint $b) => $b->unsignedBigInteger($column)->nullable()->change());
        }
        self::foreign($table, $column, $parent, 'set null');
    }

    public static function trigger(string $sql): void
    {
        $driver = DB::getDriverName();
        $existing = $driver === 'sqlite'
            ? DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'contacts_reserve_phone')->value('sql')
            : DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())->where('TRIGGER_NAME', 'contacts_reserve_phone')->value('ACTION_STATEMENT');
        if ($existing === null) {
            DB::unprepared($sql);

            return;
        }
        $body = fn ($value) => preg_replace('/\s+/', ' ', strtoupper(trim(substr($value, stripos($value, 'BEGIN')), " \t\r\n;")));
        if ($body($existing) !== $body($sql)) {
            throw new RuntimeException('Existing deduplication trigger differs. It was NOT dropped or replaced; inspect on staging.');
        }
    }
}
