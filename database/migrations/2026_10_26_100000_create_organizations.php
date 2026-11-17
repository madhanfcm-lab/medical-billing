<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every table whose rows belong to one customer (organization). Child rows (invoice items, instalments…) follow their parent. */
    private const TABLES = [
        'branches', 'users', 'doctors', 'departments', 'services', 'patients', 'visits', 'invoices', 'payments', 'emi_plans',
        'follow_ups', 'employees', 'attendances', 'salary_payments', 'activity_logs', 'appointments', 'settings', 'number_sequences',
    ];

    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->unsignedSmallInteger('max_branches')->default(1);   // what the customer pays for: one price per branch
            $table->boolean('is_active')->default(true);
            $table->date('trial_ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_super_admin')->default(false));

        // Everything that exists today is the first customer, with no branch limit.
        $name = DB::table('settings')->where('key', 'hospital_name')->value('value') ?: 'My Clinic';
        $first = DB::table('organizations')->insertGetId([
            'name' => $name, 'max_branches' => 1000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            });
            DB::table($name)->update(['organization_id' => $first]);
        }

        // Numbers, codes and names only have to be unique inside one organization.
        $this->scopeUnique('settings', ['key'], ['organization_id', 'key']);
        $this->scopeUnique('number_sequences', ['type', 'year'], ['organization_id', 'type', 'year']);
        $this->scopeUnique('departments', ['name'], ['organization_id', 'name']);
        $this->scopeUnique('services', ['name', 'category'], ['organization_id', 'name', 'category']);
        $this->scopeUnique('branches', ['code'], ['organization_id', 'code']);
        $this->scopeUnique('employees', ['employee_code'], ['organization_id', 'employee_code']);
        $this->scopeUnique('patients', ['uhid'], ['organization_id', 'uhid']);
        $this->scopeUnique('invoices', ['invoice_number'], ['organization_id', 'invoice_number']);
        $this->scopeUnique('payments', ['receipt_number'], ['organization_id', 'receipt_number']);
        $this->scopeUnique('emi_plans', ['plan_number'], ['organization_id', 'plan_number']);
        $this->scopeUnique('appointments', ['booking_number'], ['organization_id', 'booking_number']);
    }

    /** Adding customers cannot be undone safely (their data would collide), so this migration is one-way. */
    public function down(): void
    {
        throw new RuntimeException('The organizations migration cannot be rolled back.');
    }

    private function scopeUnique(string $table, array $old, array $new): void
    {
        Schema::table($table, function (Blueprint $t) use ($old, $new) {
            $t->dropUnique($old);
            $t->unique($new);
        });
    }
};
