<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Twenty tenant tables get a real foreign key from organization_id to organizations (ON DELETE RESTRICT).
 * SQLite cannot add a foreign key to an existing table, so there the migration is a no-op and only has to run safely;
 * the constraint assertions run on MySQL (through the gate).
 */
class OrganizationForeignKeysTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2027_03_12_100000_add_missing_organization_foreign_keys.php');
    }

    /** @return list<string> */
    private function tables(): array
    {
        return $this->migration()::TABLES;
    }

    private function requireMysql(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Foreign key assertions need MySQL (SQLite cannot add a foreign key to an existing table); run through scripts/mysql-gate/gate.sh.');
        }
    }

    /** @return array<string, string> table => delete rule, for foreign keys on organization_id */
    private function organizationKeys(): array
    {
        $rows = DB::select(
            'select kcu.TABLE_NAME t, rc.DELETE_RULE r, kcu.CONSTRAINT_NAME n from information_schema.KEY_COLUMN_USAGE kcu
             join information_schema.REFERENTIAL_CONSTRAINTS rc on rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA and rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME and rc.TABLE_NAME = kcu.TABLE_NAME
             where kcu.TABLE_SCHEMA = database() and kcu.COLUMN_NAME = ? and kcu.REFERENCED_TABLE_NAME = ?',
            ['organization_id', 'organizations']
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row->t] = $row->r.'|'.$row->n;
        }

        return $out;
    }

    public function test_the_migration_is_safe_to_run_repeatedly(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();
        $this->assertTrue(true);
        if (DB::getDriverName() === 'sqlite') {
            $migration->down();   // also a no-op there
            $this->assertTrue(Schema::hasTable('inventory_categories'));
        }
    }

    public function test_the_list_names_twenty_existing_tenant_tables(): void
    {
        $this->assertCount(20, array_unique($this->tables()));
        foreach ($this->tables() as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'organization_id'), $table);
        }
    }

    public function test_all_twenty_keys_exist_and_restrict_deletes(): void
    {
        $this->requireMysql();
        $keys = $this->organizationKeys();
        foreach ($this->tables() as $table) {
            $this->assertArrayHasKey($table, $keys, "$table has no foreign key on organization_id");
            $this->assertSame('RESTRICT|'.$table.'_organization_id_foreign', $keys[$table], $table);
        }
    }

    public function test_a_row_for_a_missing_organization_is_rejected_but_null_is_allowed(): void
    {
        $this->requireMysql();
        $now = now();
        $this->expectException(QueryException::class);
        try {
            DB::table('inventory_categories')->insert(['organization_id' => null, 'name' => 'No clinic', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('inventory_categories')->insert(['organization_id' => 987654321, 'name' => 'Ghost clinic', 'created_at' => $now, 'updated_at' => $now]);
        } finally {
            DB::table('inventory_categories')->where('name', 'No clinic')->delete();
        }
    }

    public function test_rolling_back_removes_the_keys_and_running_again_restores_them(): void
    {
        $this->requireMysql();
        $migration = $this->migration();
        try {
            $migration->down();
            $this->assertSame([], array_intersect($this->tables(), array_keys($this->organizationKeys())));
            $migration->up();
            $this->assertSame([], array_diff($this->tables(), array_keys($this->organizationKeys())));
        } finally {
            $migration->up();
        }
    }

    public function test_orphan_rows_stop_the_migration_without_touching_data(): void
    {
        $this->requireMysql();
        $migration = $this->migration();
        $now = now();
        $migration->down();   // the constraint is off, so an orphan can exist (as on a database that predates it)
        $id = DB::table('inventory_categories')->insertGetId(['organization_id' => 987654321, 'name' => 'Orphan', 'created_at' => $now, 'updated_at' => $now]);
        try {
            try {
                $migration->up();
                $this->fail('The migration should have refused to run.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('inventory_categories', $e->getMessage());
                $this->assertStringContainsString('1 row', $e->getMessage());
            }
            $this->assertSame([], array_intersect($this->tables(), array_keys($this->organizationKeys())), 'No constraint may be added when an orphan exists.');
            $this->assertSame(1, DB::table('inventory_categories')->where('id', $id)->where('organization_id', 987654321)->count());
        } finally {
            DB::table('inventory_categories')->where('id', $id)->delete();
            $migration->up();
        }
        $this->assertSame([], array_diff($this->tables(), array_keys($this->organizationKeys())));
    }
}
