<?php

namespace App\PaisaPilot\Services;

/**
 * Shape checks for the records the app sends. Mirrors finance-manager/src/domain/schemas.ts; returns the first problem, or
 * null. Money is always whole paise.
 */
class RecordSchema
{
    public const STORES = [
        'accounts' => 'pp_accounts', 'transactions' => 'pp_transactions', 'categories' => 'pp_categories', 'budgets' => 'pp_budgets',
        'loans' => 'pp_loans', 'emiPayments' => 'pp_emi_payments', 'templates' => 'pp_templates', 'householdShares' => 'pp_household_shares',
    ];

    private const MAX_PAISE = 10_000_000_000_000;

    public static function check(string $store, object $r): ?string
    {
        // field => rule; a leading "?" marks an optional field
        $spec = match ($store) {
            'accounts' => [
                'name' => 'name:60', 'type' => 'in:cash,wallet,savings,current,credit_card,other', 'openingBalance' => 'paise', 'openingDate' => 'date',
                'allowOverdraft' => 'bool', '?creditLimit' => 'positive', '?statementDay' => 'int:1,31', '?dueDay' => 'int:1,31', 'notes' => 'text:500', 'archived' => 'bool',
            ],
            'transactions' => [
                'type' => 'in:expense,income,transfer,refund,adjustment,lend,lend_return', 'amount' => 'positive', 'date' => 'date', 'time' => 'time', 'accountId' => 'id',
                '?toAccountId' => 'id', '?direction' => 'in:in,out', '?counterparty' => 'name:60', '?categoryId' => 'id', 'merchant' => 'text:100',
                'description' => 'text:200', 'notes' => 'text:1000', 'tags' => 'tags', '?receiptRef' => 'receipt', '?linkedEmiId' => 'id', '?emiPaymentId' => 'id',
                '?reference' => 'text:60', '?paymentMethod' => 'in:cash,upi,debit_card,credit_card,net_banking,cheque,wallet,other', '?reversalOf' => 'id',
                '?recurringTemplateId' => 'id',
            ],
            'categories' => ['name' => 'name:40', 'kind' => 'in:expense,income', 'system' => 'bool', 'archived' => 'bool'],
            'budgets' => ['month' => 'month', '?categoryId' => 'id', 'amount' => 'positive'],
            'loans' => [
                'name' => 'name:80', 'lender' => 'text:80', 'type' => 'in:home,personal,vehicle,education,consumer,credit-card,other', 'model' => 'in:reducing,flat,manual',
                'principal' => 'positive', 'rateBp' => 'int:0,10000', 'emiAmount' => 'positive', 'frequency' => 'in:weekly,fortnightly,monthly,quarterly,half-yearly,yearly',
                'startDate' => 'date', 'firstDueDate' => 'date', 'installmentCount' => 'int:1,1200', 'schedule' => 'schedule', 'confirmations' => 'confirmations',
                'cancelled' => 'bool', 'archived' => 'bool', 'notes' => 'text:1000', 'reminderDaysBefore' => 'int:0,30',
            ],
            'emiPayments' => [
                'loanId' => 'id', 'kind' => 'in:installment,prepayment', '?installmentNumber' => 'int:1,1200', 'amount' => 'positive', 'date' => 'date',
                'accountId' => 'id', 'transactionId' => 'id', 'status' => 'in:active,reversed', 'notes' => 'text:500', '?reversedAt' => 'timestamp',
            ],
            'templates' => [
                'name' => 'name:60', 'amount' => 'positive', 'accountId' => 'id', 'categoryId' => 'id', 'merchant' => 'text:100', 'description' => 'text:200',
                'dayOfMonth' => 'int:1,31', 'active' => 'bool',
            ],
            'householdShares' => ['transactionId' => 'id', 'householdId' => 'id', '?title' => 'text:100', '?note' => 'text:200', 'active' => 'bool'],
        };
        $spec = ['id' => 'id'] + $spec + ['createdAt' => 'timestamp', 'updatedAt' => 'timestamp'];

        $fields = get_object_vars($r);
        foreach ($spec as $key => $rule) {
            $optional = $key[0] === '?';
            $key = ltrim($key, '?');
            if (! array_key_exists($key, $fields)) {
                if (! $optional) {
                    return "$key is missing";
                }

                continue;
            }
            if (! self::passes($rule, $fields[$key])) {
                return "$key is not valid";
            }
            unset($fields[$key]);
        }
        if ($fields) {
            return array_key_first($fields).' is not an accepted field';
        }

        return match ($store) {
            'transactions' => self::transaction($r),
            'accounts' => self::account($r),
            'loans' => self::loan($r),
            default => null,
        };
    }

    private static function loan(object $l): ?string
    {
        if ($l->firstDueDate < $l->startDate) {
            return 'the first due date is before the start date';
        }
        if (count($l->schedule) !== $l->installmentCount) {
            return 'the schedule does not match the installment count';
        }
        for ($i = 1; $i < count($l->schedule); $i++) {
            if ($l->schedule[$i]->dueDate <= $l->schedule[$i - 1]->dueDate) {
                return 'due dates must be increasing';
            }
        }

        return null;
    }

    private static function account(object $a): ?string
    {
        if ($a->type === 'credit_card') {
            return isset($a->creditLimit) && $a->openingBalance <= 0 && $a->openingBalance >= -$a->creditLimit ? null : 'credit card limit or opening balance is not valid';
        }

        return isset($a->creditLimit) || isset($a->statementDay) || isset($a->dueDay) ? 'only credit cards have a limit or cycle days' : null;
    }

    private static function transaction(object $t): ?string
    {
        $categoryType = in_array($t->type, ['expense', 'income', 'refund'], true);
        $lending = in_array($t->type, ['lend', 'lend_return'], true);

        return match (true) {
            $t->type === 'transfer' && (! isset($t->toAccountId) || $t->toAccountId === $t->accountId) => 'a transfer needs a different destination account',
            $t->type !== 'transfer' && isset($t->toAccountId) => 'only transfers have a destination account',
            ($t->type === 'transfer' || $lending) && isset($t->categoryId) => 'this type has no category',
            ($t->type === 'adjustment') !== isset($t->direction) => 'direction belongs to adjustments only',
            $categoryType && ! isset($t->categoryId) => 'a category is required',
            $lending && ! isset($t->counterparty) => 'a person is required',
            isset($t->linkedEmiId) && $t->type !== 'expense' => 'only expenses can be linked to an EMI',
            default => null,
        };
    }

    private static function passes(string $rule, mixed $v): bool
    {
        [$name, $arg] = array_pad(explode(':', $rule, 2), 2, '');

        return match ($name) {
            'id' => is_string($v) && preg_match('/^[\x21-\x7E]{1,80}$/', $v) === 1,
            'text' => is_string($v) && mb_strlen($v) <= (int) $arg,
            'name' => is_string($v) && trim($v) !== '' && mb_strlen($v) <= (int) $arg,
            'bool' => is_bool($v),
            'paise' => is_int($v) && abs($v) <= self::MAX_PAISE,
            'positive' => is_int($v) && $v > 0 && $v <= self::MAX_PAISE,
            'int' => is_int($v) && $v >= (int) explode(',', $arg)[0] && $v <= (int) explode(',', $arg)[1],
            'in' => is_string($v) && in_array($v, explode(',', $arg), true),
            'date' => self::date($v),
            'time' => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1,
            'month' => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) === 1,
            'timestamp' => is_string($v) && strlen($v) <= 40 && strtotime($v) !== false,
            'tags' => is_array($v) && count($v) <= 10 && array_reduce($v, fn ($ok, $t) => $ok && is_string($t) && trim($t) !== '' && mb_strlen($t) <= 30, true),
            'receipt' => is_object($v) && count(get_object_vars($v)) === 4 && is_string($v->name ?? null) && mb_strlen($v->name) <= 120
                && in_array($v->mime ?? null, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)
                && is_string($v->sha256 ?? null) && preg_match('/^[a-f0-9]{64}$/', $v->sha256) === 1 && is_int($v->size ?? null),
            'schedule' => self::schedule($v),
            'confirmations' => is_array($v) && array_reduce($v, fn ($ok, $c) => $ok && is_object($c) && count(get_object_vars($c)) === 4
                && self::passes('id', $c->id ?? null) && self::date($c->date ?? null) && is_int($c->amount ?? null) && $c->amount >= 0 && self::passes('text:200', $c->note ?? null), true),
            default => false,
        };
    }

    private static function date(mixed $v): bool
    {
        return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function schedule(mixed $rows): bool
    {
        if (! is_array($rows) || $rows === [] || count($rows) > 1200) {
            return false;
        }
        foreach ($rows as $i => $row) {
            if (! is_object($row) || count(get_object_vars($row)) !== 5 || ($row->number ?? null) !== $i + 1 || ! self::date($row->dueDate ?? null)
                || ! self::passes('positive', $row->amount ?? null) || ! is_int($row->principal ?? null) || ! is_int($row->interest ?? null)
                || $row->principal < 0 || $row->interest < 0 || $row->principal + $row->interest !== $row->amount) {
                return false;
            }
        }

        return true;
    }
}
