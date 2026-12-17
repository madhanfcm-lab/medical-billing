<?php

namespace App\PaisaPilot\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Reading and writing one person's records. Every query is limited to the given user id. */
class RecordStore
{
    public function find(int $userId, string $store, string $id): ?object
    {
        return DB::table(RecordSchema::STORES[$store])->where('user_id', $userId)->where('id', $id)->first();
    }

    /** The contract's Change shape. */
    public function change(string $store, object $row): array
    {
        return ['store' => $store, 'id' => $row->id, 'rev' => (int) $row->rev, 'deleted' => $row->deleted_at !== null, 'data' => json_decode($row->data)];
    }

    /** Row values for a record: the data as sent plus the columns the server checks. */
    public function row(int $userId, string $store, object $data, int $rev, ?string $mutationId): array
    {
        $key = fn (string $s) => mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s))), 0, 80);
        $columns = match ($store) {
            'accounts' => ['name_key' => $key($data->name), 'archived' => $data->archived],
            'categories' => ['kind' => $data->kind, 'name_key' => $key($data->name), 'archived' => $data->archived],
            'transactions' => [
                'type' => $data->type, 'amount' => $data->amount, 'date' => $data->date, 'account_id' => $data->accountId,
                'to_account_id' => $data->toAccountId ?? null, 'category_id' => $data->categoryId ?? null, 'linked_emi_id' => $data->linkedEmiId ?? null,
                'emi_payment_id' => $data->emiPaymentId ?? null, 'reversal_of' => $data->reversalOf ?? null,
                'counterparty_key' => isset($data->counterparty) ? $key($data->counterparty) : null, 'receipt_sha256' => $data->receiptRef->sha256 ?? null,
            ],
            'budgets' => ['month' => $data->month, 'category_id' => $data->categoryId ?? null],
            'emiPayments' => [
                'loan_id' => $data->loanId, 'installment_number' => $data->installmentNumber ?? null, 'amount' => $data->amount,
                'status' => $data->status, 'account_id' => $data->accountId, 'transaction_id' => $data->transactionId,
            ],
            'templates' => ['account_id' => $data->accountId, 'category_id' => $data->categoryId],
            default => [],
        };

        return $columns + [
            'user_id' => $userId, 'id' => $data->id, 'data' => self::json($data), 'rev' => $rev,
            'last_mutation_id' => $mutationId, 'deleted_at' => null, 'server_updated_at' => now()->format('Y-m-d H:i:s.v'),
        ];
    }

    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Key order does not make two records different. */
    public static function same(object $a, object $b): bool
    {
        $sort = function (mixed $v) use (&$sort) {
            if (is_object($v)) {
                $v = get_object_vars($v);
                ksort($v);

                return (object) array_map($sort, $v);
            }

            return is_array($v) ? array_map($sort, $v) : $v;
        };

        return self::json($sort($a)) === self::json($sort($b));
    }

    public function count(int $userId): int
    {
        return array_sum(array_map(
            fn ($table) => DB::table($table)->where('user_id', $userId)->whereNull('deleted_at')->count(),
            array_values(RecordSchema::STORES),
        ));
    }

    /** Remove the whole online copy (database rows; call deleteFiles once the transaction has committed). */
    public function purge(int $userId): void
    {
        foreach ([...array_values(RecordSchema::STORES), 'pp_mutations', 'pp_history', 'pp_receipts'] as $table) {
            DB::table($table)->where('user_id', $userId)->delete();
        }
        $imports = DB::table('pp_imports')->where('user_id', $userId)->pluck('id');
        DB::table('pp_import_chunks')->whereIn('import_id', $imports)->delete();
        DB::table('pp_imports')->where('user_id', $userId)->delete();
    }

    public function deleteFiles(int $userId): void
    {
        Storage::disk('local')->deleteDirectory("paisapilot/$userId");
    }
}
