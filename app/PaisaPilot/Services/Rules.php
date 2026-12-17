<?php

namespace App\PaisaPilot\Services;

use Illuminate\Support\Facades\DB;

/**
 * Cross-record rules (contract 3.6), checked on the state after a whole mutation or import, inside its transaction. Only
 * what needs a view across devices lives here: balances are deliberately not enforced, the money has already moved.
 */
class Rules
{
    /** store.field => the store it points at */
    private const REFERENCES = [
        ['transactions', 'account_id', 'accounts'], ['transactions', 'to_account_id', 'accounts'], ['transactions', 'category_id', 'categories'],
        ['transactions', 'linked_emi_id', 'loans'], ['transactions', 'emi_payment_id', 'emiPayments'], ['transactions', 'reversal_of', 'transactions'],
        ['emiPayments', 'loan_id', 'loans'], ['emiPayments', 'account_id', 'accounts'],
        ['templates', 'account_id', 'accounts'], ['templates', 'category_id', 'categories'], ['budgets', 'category_id', 'categories'],
    ];

    /**
     * @param  array<string, list<string>>  $put  ids written, per store
     * @param  array<string, list<string>>  $deleted  ids removed, per store
     * @param  array<string, list<string>>  $previous  related keys of the versions being replaced: lent persons, loans, refunded expenses
     * @return array{0: string, 1: string}|null [code, message]
     */
    public function check(int $userId, array $put, array $deleted, array $previous = []): ?array
    {
        return $this->references($userId, $put, $deleted)
            ?? $this->emi($userId, $put, $deleted, $previous)
            ?? $this->refunds($userId, $put, $previous)
            ?? $this->lending($userId, $put, $previous)
            ?? $this->duplicates($userId, $put);
    }

    private function live(int $userId, string $store)
    {
        return DB::table(RecordSchema::STORES[$store])->where('user_id', $userId)->whereNull('deleted_at');
    }

    /** @return list<mixed> */
    private function values(int $userId, string $store, array $ids, string $column, ?string $by = 'id'): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $out = array_merge($out, $this->live($userId, $store)->whereIn($by, $chunk)->pluck($column)->all());
        }

        return array_values(array_unique(array_filter($out, fn ($v) => $v !== null)));
    }

    private function references(int $userId, array $put, array $deleted): ?array
    {
        foreach (self::REFERENCES as [$store, $column, $target]) {
            // what the written records point at must exist
            $wanted = $this->values($userId, $store, $put[$store] ?? [], $column);
            if ($wanted && count($this->values($userId, $target, $wanted, 'id')) !== count($wanted)) {
                return ['missing_reference', "A record refers to something in $target that does not exist."];
            }
            // and nothing may keep pointing at what was removed
            foreach (array_chunk($deleted[$target] ?? [], 500) as $chunk) {
                if ($this->live($userId, $store)->whereIn($column, $chunk)->exists()) {
                    return ['record_in_use', "Something in $target is still used by $store."];
                }
            }
        }
        foreach (array_chunk($put['transactions'] ?? [], 500) as $chunk) {
            $hashes = $this->live($userId, 'transactions')->whereIn('id', $chunk)->whereNotNull('receipt_sha256')->distinct()->pluck('receipt_sha256');
            if ($hashes->isNotEmpty() && DB::table('pp_receipts')->where('user_id', $userId)->whereIn('sha256', $hashes)->count() !== $hashes->count()) {
                return ['missing_reference', 'A receipt has not been uploaded.'];
            }
        }

        return null;
    }

    private function emi(int $userId, array $put, array $deleted, array $previous): ?array
    {
        $payments = array_merge(
            $put['emiPayments'] ?? [],
            $this->values($userId, 'emiPayments', array_merge($put['transactions'] ?? [], $deleted['transactions'] ?? []), 'id', 'transaction_id'),
            $this->values($userId, 'transactions', $put['transactions'] ?? [], 'emi_payment_id'),
        );
        $broken = ['emi_pair_broken', 'An EMI payment and its transaction do not match.'];
        foreach (array_chunk(array_values(array_unique($payments)), 500) as $chunk) {
            foreach ($this->live($userId, 'emiPayments')->whereIn('id', $chunk)->get() as $p) {
                $txn = $this->live($userId, 'transactions')->where('id', $p->transaction_id)->first();
                if ($p->status !== 'active') {
                    if ($txn) {
                        return $broken;
                    }

                    continue;
                }
                if (! $txn || $txn->emi_payment_id !== $p->id || $txn->linked_emi_id !== $p->loan_id || (int) $txn->amount !== (int) $p->amount
                    || $txn->account_id !== $p->account_id || $txn->date !== json_decode($p->data)->date) {
                    return $broken;
                }
            }
        }

        $loans = array_unique(array_merge($put['loans'] ?? [], $previous['loans'] ?? [], $this->values($userId, 'emiPayments', $put['emiPayments'] ?? [], 'loan_id')));
        foreach ($loans as $loanId) {
            $row = $this->live($userId, 'loans')->where('id', $loanId)->first();
            if (! $row) {
                continue;
            }
            $loan = json_decode($row->data);
            $due = [];
            foreach ($loan->schedule as $line) {
                $due[$line->number] = $line->amount;
            }
            $active = fn () => $this->live($userId, 'emiPayments')->where('loan_id', $loanId)->where('status', 'active');
            $paid = $active()->whereNotNull('installment_number')->groupBy('installment_number')->selectRaw('installment_number, sum(amount) as total')->pluck('total', 'installment_number');
            foreach ($paid as $number => $total) {
                if ((int) $total > ($due[$number] ?? 0)) {
                    return ['installment_overpaid', "Installment $number would be paid more than once."];
                }
            }
            if ((int) $active()->whereNull('installment_number')->sum('amount') > $loan->principal) {
                return ['installment_overpaid', 'Extra payments exceed the loan principal.'];
            }
        }

        return null;
    }

    private function refunds(int $userId, array $put, array $previous): ?array
    {
        $originals = array_unique(array_merge(
            $this->values($userId, 'transactions', $put['transactions'] ?? [], 'reversal_of'),
            $put['transactions'] ?? [],
            $previous['refunded'] ?? [],
        ));
        foreach (array_chunk(array_values($originals), 500) as $chunk) {
            $totals = $this->live($userId, 'transactions')->where('type', 'refund')->whereIn('reversal_of', $chunk)
                ->groupBy('reversal_of')->selectRaw('reversal_of, sum(amount) as total')->pluck('total', 'reversal_of');
            foreach ($totals as $id => $total) {
                $expense = $this->live($userId, 'transactions')->where('id', $id)->first();
                if (! $expense || $expense->type !== 'expense' || (int) $total > (int) $expense->amount) {
                    return ['refund_exceeds_expense', 'Refunds would exceed the original expense.'];
                }
            }
        }

        return null;
    }

    private function lending(int $userId, array $put, array $previous): ?array
    {
        $people = array_unique(array_merge($this->values($userId, 'transactions', $put['transactions'] ?? [], 'counterparty_key'), $previous['people'] ?? []));
        foreach ($people as $person) {
            $sum = fn (string $type) => (int) $this->live($userId, 'transactions')->where('counterparty_key', $person)->where('type', $type)->sum('amount');
            if ($sum('lend_return') > $sum('lend')) {
                return ['repayment_exceeds_lent', 'A person would have returned more than was lent.'];
            }
        }

        return null;
    }

    private function duplicates(int $userId, array $put): ?array
    {
        foreach (['accounts' => ['name_key'], 'categories' => ['kind', 'name_key']] as $store => $columns) {
            foreach (array_chunk($put[$store] ?? [], 500) as $chunk) {
                foreach ($this->live($userId, $store)->whereIn('id', $chunk)->where('archived', false)->get() as $row) {
                    $query = $this->live($userId, $store)->where('archived', false)->where('id', '!=', $row->id);
                    foreach ($columns as $c) {
                        $query->where($c, $row->{$c});
                    }
                    if ($query->exists()) {
                        return ['duplicate_name', 'That name is already used.'];
                    }
                }
            }
        }
        foreach (array_chunk($put['budgets'] ?? [], 500) as $chunk) {
            foreach ($this->live($userId, 'budgets')->whereIn('id', $chunk)->get() as $b) {
                if ($this->live($userId, 'budgets')->where('id', '!=', $b->id)->where('month', $b->month)->where('category_id', $b->category_id)->exists()) {
                    return ['duplicate_budget', 'A budget for that month and category already exists.'];
                }
            }
        }

        return null;
    }
}
