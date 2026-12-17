<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Paisa Pilot personal sync: one table per app store, plus idempotency, history, first-upload and receipt tables. */
return new class extends Migration
{
    private const RECORDS = [
        'pp_accounts', 'pp_transactions', 'pp_categories', 'pp_budgets', 'pp_loans', 'pp_emi_payments', 'pp_templates', 'pp_household_shares',
    ];

    public function up(): void
    {
        // App record ids are case sensitive. The collation names are MySQL's; SQLite already compares exactly.
        $mysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $id = function (Blueprint $t, string $name) use ($mysql) {
            $column = $t->string($name, 80);

            return $mysql ? $column->charset('ascii')->collation('ascii_bin') : $column;
        };

        foreach (self::RECORDS as $table) {
            Schema::create($table, function (Blueprint $t) use ($table, $id) {
                $t->unsignedBigInteger('user_id');
                $id($t, 'id');
                $t->longText('data');
                $t->unsignedBigInteger('rev');
                $t->char('last_mutation_id', 36)->nullable();
                $t->dateTime('deleted_at')->nullable();
                $t->dateTime('server_updated_at', 3);
                match ($table) {
                    'pp_accounts' => [$t->string('name_key', 80), $t->boolean('archived')],
                    'pp_categories' => [$t->string('kind', 10), $t->string('name_key', 80), $t->boolean('archived')],
                    'pp_transactions' => [
                        $t->string('type', 12), $t->bigInteger('amount'), $t->string('date', 10),
                        $id($t, 'account_id'), $id($t, 'to_account_id')->nullable(), $id($t, 'category_id')->nullable(),
                        $id($t, 'linked_emi_id')->nullable(), $id($t, 'emi_payment_id')->nullable(), $id($t, 'reversal_of')->nullable(),
                        $t->string('counterparty_key', 80)->nullable(), $t->char('receipt_sha256', 64)->nullable(),
                    ],
                    'pp_budgets' => [$t->string('month', 7), $id($t, 'category_id')->nullable()],
                    'pp_emi_payments' => [
                        $id($t, 'loan_id'), $t->unsignedInteger('installment_number')->nullable(), $t->bigInteger('amount'),
                        $t->string('status', 10), $id($t, 'account_id'), $id($t, 'transaction_id'),
                    ],
                    'pp_templates' => [$id($t, 'account_id'), $id($t, 'category_id')],
                    default => null,
                };
                $t->primary(['user_id', 'id']);
                $t->index(['user_id', 'rev']);
                if ($table === 'pp_transactions') {
                    foreach (['account_id', 'to_account_id', 'category_id', 'linked_emi_id', 'emi_payment_id', 'reversal_of', 'counterparty_key'] as $c) {
                        $t->index(['user_id', $c]);
                    }
                }
                if ($table === 'pp_emi_payments') {
                    $t->index(['user_id', 'loan_id']);
                    $t->index(['user_id', 'transaction_id']);
                }
            });
        }

        Schema::create('pp_mutations', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->char('mutation_id', 36);
            $t->unsignedBigInteger('rev');
            $t->string('status', 20)->default('applied');
            $t->longText('response')->nullable();           // used by the household flow
            $t->timestamp('created_at')->nullable();
            $t->primary(['user_id', 'mutation_id']);
        });

        Schema::create('pp_history', function (Blueprint $t) use ($id) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('store', 20);
            $id($t, 'record_id');
            $t->unsignedBigInteger('rev');
            $t->longText('data');
            $t->boolean('deleted');
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['user_id', 'store', 'record_id']);
        });

        Schema::create('pp_imports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('user_id')->index();
            $t->text('counts');
            $t->char('checksum', 64);
            $t->unsignedInteger('chunks');
            $t->dateTime('expires_at');
        });

        Schema::create('pp_import_chunks', function (Blueprint $t) {
            $t->uuid('import_id');
            $t->unsignedInteger('n');
            $t->longText('payload');
            $t->primary(['import_id', 'n']);
        });

        Schema::create('pp_receipts', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->char('sha256', 64);
            $t->string('mime', 40);
            $t->unsignedInteger('size');
            $t->string('path', 120);
            $t->timestamp('created_at')->nullable();
            $t->primary(['user_id', 'sha256']);
        });
    }

    public function down(): void
    {
        foreach ([...self::RECORDS, 'pp_mutations', 'pp_history', 'pp_imports', 'pp_import_chunks', 'pp_receipts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
