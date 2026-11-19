<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The 20 clinic tables that got their foreign key last also refuse a row with no clinic at all (organization_id NOT NULL).
 * Runs on SQLite (the column definition is rebuilt there) and on MySQL (through the gate).
 */
class OrganizationNotNullTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2027_03_13_100000_make_organization_id_not_null_on_tenant_tables.php');
    }

    /** @return list<string> */
    private function tables(): array
    {
        return $this->migration()::TABLES;
    }

    private function nullable(string $table): bool
    {
        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === 'organization_id') {
                return (bool) $column['nullable'];
            }
        }
        $this->fail("$table has no organization_id column");
    }

    public function test_the_list_is_the_same_twenty_tables_that_got_their_foreign_key(): void
    {
        $fk = (require database_path('migrations/2027_03_12_100000_add_missing_organization_foreign_keys.php'))::TABLES;

        $this->assertCount(20, array_unique($this->tables()));
        $this->assertEqualsCanonicalizing($fk, $this->tables());
    }

    public function test_all_twenty_columns_are_not_null_after_migrating(): void
    {
        foreach ($this->tables() as $table) {
            $this->assertFalse($this->nullable($table), "$table.organization_id still accepts NULL");
        }
    }

    public function test_a_row_with_no_clinic_is_refused_by_the_database(): void
    {
        $now = now();
        $this->expectException(QueryException::class);

        DB::table('inventory_categories')->insert(['organization_id' => null, 'name' => 'No clinic', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function test_a_row_with_a_clinic_is_still_accepted(): void
    {
        $now = now();
        $orgId = (int) DB::table('organizations')->value('id');

        DB::table('inventory_categories')->insert(['organization_id' => $orgId, 'name' => 'With clinic', 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(1, DB::table('inventory_categories')->where('name', 'With clinic')->count());
    }

    public function test_the_migration_is_safe_to_run_repeatedly_and_rolls_back_and_forward(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();
        foreach ($this->tables() as $table) {
            $this->assertFalse($this->nullable($table), $table);
        }

        try {
            $migration->down();
            foreach ($this->tables() as $table) {
                $this->assertTrue($this->nullable($table), "$table should accept NULL again after down()");
            }
            $migration->down();   // and down() is safe twice
        } finally {
            $migration->up();
        }
        foreach ($this->tables() as $table) {
            $this->assertFalse($this->nullable($table), "$table should be NOT NULL again after up()");
        }
    }

    public function test_existing_rows_with_no_clinic_stop_the_migration_without_touching_data(): void
    {
        $migration = $this->migration();
        $now = now();
        $migration->down();   // the column accepts NULL again, as on a database that predates this migration
        $id = DB::table('inventory_categories')->insertGetId(['organization_id' => null, 'name' => 'Stray', 'created_at' => $now, 'updated_at' => $now]);
        try {
            try {
                $migration->up();
                $this->fail('The migration should have refused to run.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('inventory_categories', $e->getMessage());
                $this->assertStringContainsString('1 row', $e->getMessage());
                $this->assertStringContainsString('No data was changed', $e->getMessage());
            }
            $this->assertTrue($this->nullable('inventory_categories'), 'No column may change while a stray row exists.');
            $this->assertTrue($this->nullable('doctor_schedules'), 'Nothing is changed at all, not even the clean tables.');
            $this->assertSame(1, DB::table('inventory_categories')->where('id', $id)->whereNull('organization_id')->count());
        } finally {
            DB::table('inventory_categories')->where('id', $id)->delete();
            $migration->up();
        }
        $this->assertFalse($this->nullable('inventory_categories'));
    }

    public function test_the_foreign_key_still_works_with_the_stricter_column_on_mysql(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Foreign keys are only added on MySQL; run through scripts/mysql-gate/gate.sh.');
        }
        $now = now();
        $this->expectException(QueryException::class);

        DB::table('inventory_categories')->insert(['organization_id' => 987654321, 'name' => 'Ghost clinic', 'created_at' => $now, 'updated_at' => $now]);
    }
}
