<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\Households;
use App\PaisaPilot\Services\RecordStore;
use App\PaisaPilot\Support\Fields;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\PpException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared expenses (copies of chosen fields) and household budgets. Every write carries a mutationId and baseRev. */
class ExpenseController
{
    public function __construct(private readonly Households $households) {}

    public static function expense(object $e): array
    {
        return [
            'id' => $e->id, 'payerUserId' => (int) $e->payer_user_id, 'amount' => (int) $e->amount, 'date' => $e->date, 'time' => $e->time,
            'categoryKey' => $e->category_key, 'categoryName' => $e->category_name, 'title' => $e->title, 'note' => $e->note,
            'status' => $e->status, 'rev' => (int) $e->rev, 'updatedAt' => Carbon::parse($e->updated_at)->utc()->toIso8601ZuluString(),
        ];
    }

    public static function budget(object $b): array
    {
        return [
            'id' => $b->id, 'month' => $b->month, 'categoryKey' => $b->category_key, 'categoryName' => $b->category_name,
            'amount' => (int) $b->amount, 'deleted' => $b->deleted_at !== null, 'rev' => (int) $b->rev,
        ];
    }

    public function put(Request $request, string $h, string $id): JsonResponse
    {
        $in = Input::body($request, ['mutationId', 'baseRev', 'amount', 'date', 'time', 'categoryKey', 'categoryName', 'title', 'note']);
        $values = [
            'amount' => Fields::int($in, 'amount', 1),
            'date' => Fields::match($in, 'date', '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/'),
            'time' => Fields::match($in, 'time', '/^([01]\d|2[0-3]):[0-5]\d$/'),
            'category_key' => Fields::text($in, 'categoryKey', 80, true),
            'category_name' => Fields::text($in, 'categoryName', 40, true),
            'title' => Fields::text($in, 'title', 100),
            'note' => Fields::text($in, 'note', 200),
        ];

        return $this->once($request, $h, $in, [], function (int $rev, int $me) use ($h, $id, $values, $in) {
            $row = DB::table('pp_shared_expenses')->where('household_id', $h)->where('id', $id)->first();
            if ($row && (int) $row->payer_user_id !== $me) {
                throw new PpException(403, 'forbidden', 'Only the person who paid can change this entry.');
            }
            if ($row && $row->status === 'removed_by_admin') {
                throw new PpException(409, 'removed_by_admin', 'An admin removed this entry from the household.');
            }
            if ($row && $row->status === 'active' && $values == array_intersect_key((array) $row, $values)) {
                return [self::expense($row), false];
            }
            if (Fields::int($in, 'baseRev', 0) !== ($row ? (int) $row->rev : 0)) {
                throw new PpException(409, 'conflict', 'This entry changed elsewhere.', ['current' => $row ? self::expense($row) : null]);
            }
            $set = $values + ['payer_user_id' => $me, 'status' => 'active', 'rev' => $rev, 'updated_at' => now()->format('Y-m-d H:i:s.v')];
            DB::table('pp_shared_expenses')->updateOrInsert(['household_id' => $h, 'id' => $id], $set);

            return [self::expense(DB::table('pp_shared_expenses')->where('household_id', $h)->where('id', $id)->first()), true];
        });
    }

    public function remove(Request $request, string $h, string $id): JsonResponse
    {
        $in = Input::body($request, ['mutationId', 'baseRev']);

        return $this->once($request, $h, $in, [], function (int $rev, int $me, object $household, object $member) use ($h, $id, $in) {
            $query = DB::table('pp_shared_expenses')->where('household_id', $h)->where('id', $id);
            $row = (clone $query)->first();
            if (! $row) {
                throw new PpException(404, 'not_found', 'Not found.');
            }
            $mine = (int) $row->payer_user_id === $me;
            if (! $mine && ! in_array($member->role, ['owner', 'admin'], true)) {
                throw new PpException(403, 'forbidden', 'You cannot remove another person’s entry.');
            }
            $status = $mine ? 'removed' : 'removed_by_admin';
            if ($row->status === 'removed_by_admin' || $row->status === $status) {
                return [self::expense($row), false];
            }
            // an admin's removal applies whatever the payer changed meanwhile; the payer's own removal must be up to date
            if ($mine && Fields::int($in, 'baseRev', 0) !== (int) $row->rev) {
                throw new PpException(409, 'conflict', 'This entry changed elsewhere.', ['current' => self::expense($row)]);
            }
            (clone $query)->update(['status' => $status, 'rev' => $rev, 'updated_at' => now()->format('Y-m-d H:i:s.v')]);
            if (! $mine) {
                $this->households->notify((int) $row->payer_user_id, 'expense_removed_by_admin', $h, ['expenseId' => $id, 'title' => $row->title, 'amount' => (int) $row->amount, 'date' => $row->date]);
            }

            return [self::expense((clone $query)->first()), true];
        });
    }

    public function putBudget(Request $request, string $h, string $id): JsonResponse
    {
        $in = Input::body($request, ['mutationId', 'baseRev', 'month', 'categoryKey', 'categoryName', 'amount']);
        $values = [
            'month' => Fields::match($in, 'month', '/^\d{4}-(0[1-9]|1[0-2])$/'),
            'category_key' => Fields::text($in, 'categoryKey', 80),
            'category_name' => Fields::text($in, 'categoryName', 40),
            'amount' => Fields::int($in, 'amount', 1),
        ];
        if (strlen($id) > 80) {
            throw PpException::invalid(['id' => ['Too long.']]);
        }

        return $this->once($request, $h, $in, ['owner', 'admin'], function (int $rev) use ($h, $id, $values, $in) {
            $query = DB::table('pp_household_budgets')->where('household_id', $h)->where('id', $id);
            $row = (clone $query)->first();
            if (Fields::int($in, 'baseRev', 0) !== ($row ? (int) $row->rev : 0)) {
                throw new PpException(409, 'conflict', 'This budget changed elsewhere.', ['current' => $row ? self::budget($row) : null]);
            }
            $duplicate = DB::table('pp_household_budgets')->where('household_id', $h)->where('id', '!=', $id)->whereNull('deleted_at')
                ->where('month', $values['month'])->where('category_key', $values['category_key'])->exists();
            if ($duplicate) {
                throw new PpException(409, 'duplicate_budget', 'A budget for that month and category already exists.');
            }
            DB::table('pp_household_budgets')->updateOrInsert(['household_id' => $h, 'id' => $id], $values + ['rev' => $rev, 'deleted_at' => null]);

            return [self::budget((clone $query)->first()), true];
        });
    }

    public function removeBudget(Request $request, string $h, string $id): JsonResponse
    {
        $in = Input::body($request, ['mutationId', 'baseRev']);

        return $this->once($request, $h, $in, ['owner', 'admin'], function (int $rev) use ($h, $id, $in) {
            $query = DB::table('pp_household_budgets')->where('household_id', $h)->where('id', $id);
            $row = (clone $query)->first();
            if (! $row || $row->deleted_at !== null) {
                return [(object) [], false];
            }
            if (Fields::int($in, 'baseRev', 0) !== (int) $row->rev) {
                throw new PpException(409, 'conflict', 'This budget changed elsewhere.', ['current' => self::budget($row)]);
            }
            (clone $query)->update(['deleted_at' => now(), 'rev' => $rev]);

            return [(object) [], true];
        });
    }

    /** Under the household lock: a repeated mutationId returns the stored answer; role is checked at the time of sending. */
    private function once(Request $request, string $h, object $in, array $roles, Closure $work): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $mutationId = Fields::uuid($in, 'mutationId');

        $data = $this->households->write($h, $me, $roles, function (int $rev, object $household, object $member) use ($me, $mutationId, $work) {
            $done = DB::table('pp_mutations')->where('user_id', $me)->where('mutation_id', $mutationId)->first();
            if ($done) {
                return [json_decode((string) $done->response), false];
            }
            [$result, $changed] = $work($rev, $me, $household, $member);
            DB::table('pp_mutations')->insert([
                'user_id' => $me, 'mutation_id' => $mutationId, 'rev' => $changed ? $rev : (int) $household->head_rev,
                'response' => RecordStore::json($result), 'created_at' => now(),
            ]);

            return [$result, $changed];
        });

        return response()->json(['data' => $data]);
    }
}
