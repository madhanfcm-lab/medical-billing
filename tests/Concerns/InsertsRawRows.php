<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inserts one valid-enough row into ANY table with plain queries: every NOT NULL column without a default gets a dummy
 * value of the right type (the first allowed value for enum-style CHECK columns). Foreign keys are deferred, so the row
 * does not need real parents. Used to prove evidence in a table without a factory for each of the 50 tables.
 * SQLite only (tests).
 */
trait InsertsRawRows
{
    /** @param  array<string, mixed>  $values */
    protected function rawRow(string $table, ?int $organizationId, array $values = []): int
    {
        $mysql = DB::getDriverName() === 'mysql';
        $sql = $mysql ? '' : (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        $row = [];
        foreach (Schema::getColumns($table) as $col) {
            $name = $col['name'];
            if (! empty($col['auto_increment']) || array_key_exists($name, $values)) {
                continue;
            }
            if ($name === 'organization_id' && $organizationId !== null) {
                $row[$name] = $organizationId;

                continue;
            }
            if ($col['nullable'] || $col['default'] !== null) {
                continue;
            }
            $row[$name] = $this->dummy($col['type_name'], $name, $sql, (string) ($col['type'] ?? ''));
        }

        if ($mysql) {
            // The dummy ids (1) may not exist: MySQL checks foreign keys at once, so switch the check off for this one insert only.
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        } else {
            DB::statement('PRAGMA defer_foreign_keys = ON');
        }
        try {
            return (int) DB::table($table)->insertGetId($row + $values);
        } finally {
            if ($mysql) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    }

    private function dummy(string $type, string $column, string $createSql, string $fullType = ''): mixed
    {
        if (preg_match('/^enum\(\s*\'([^\']*)\'/i', $fullType, $m)) {
            return $m[1];   // MySQL enum: first allowed value
        }
        if (preg_match('/"'.preg_quote($column, '/').'"\s+in\s*\(\s*\'([^\']*)\'/i', $createSql, $m)) {
            return $m[1];   // enum-style CHECK constraint: first allowed value
        }
        $type = strtolower($type);

        return match (true) {
            str_contains($type, 'int') => 1,
            str_contains($type, 'bool') => 0,
            str_contains($type, 'decimal'), str_contains($type, 'numeric'), str_contains($type, 'float'), str_contains($type, 'double'), str_contains($type, 'real') => 0,
            $type === 'date' => now()->toDateString(),
            str_contains($type, 'time') => now()->toDateTimeString(),
            str_contains($type, 'json') => '{}',
            default => 'x',
        };
    }
}
