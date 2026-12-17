<?php

namespace App\PaisaPilot\Services;

use App\PaisaPilot\Support\Epoch;
use App\PaisaPilot\Support\PpException;
use Illuminate\Support\Facades\DB;

/** Applies client mutations: one database transaction each, under a lock on the person's row, all changes or none. */
class SyncEngine
{
    public function __construct(private readonly RecordStore $records, private readonly Rules $rules) {}

    /** @return array<string, mixed> the contract's Result */
    public function apply(int $userId, object $mutation, int $epoch): array
    {
        $id = $mutation->mutationId;
        try {
            return DB::transaction(function () use ($userId, $mutation, $id, $epoch) {
                Epoch::require($userId, $epoch);
                $head = (int) DB::table('pp_users')->where('id', $userId)->lockForUpdate()->value('head_rev');
                $done = DB::table('pp_mutations')->where('user_id', $userId)->where('mutation_id', $id)->first();
                if ($done) {
                    return ['mutationId' => $id, 'status' => 'duplicate', 'rev' => (int) $done->rev];
                }

                $rev = $head + 1;
                $writes = $conflicts = [];
                foreach ($mutation->changes as $c) {
                    $row = $this->records->find($userId, $c->store, $c->id);
                    $live = $row && $row->deleted_at === null;
                    $identical = $c->op === 'delete' ? ! $live : ($live && RecordStore::same(json_decode($row->data), $c->data));
                    if ($identical) {
                        continue;
                    }
                    $current = $row ? (int) $row->rev : 0;
                    $chained = $row && isset($c->baseMutationId) && $row->last_mutation_id === $c->baseMutationId;
                    if ($c->baseRev !== $current && ! $chained) {
                        $conflicts[] = $row ? $this->records->change($c->store, $row) : ['store' => $c->store, 'id' => $c->id, 'rev' => 0, 'deleted' => true, 'data' => null];

                        continue;
                    }
                    $writes[] = [$c, $row];
                }
                if ($conflicts) {
                    return ['mutationId' => $id, 'status' => 'conflict', 'current' => $conflicts];
                }

                $put = $deleted = $previous = [];
                foreach ($writes as [$c, $row]) {
                    $table = RecordSchema::STORES[$c->store];
                    if ($row) {
                        $this->remember($userId, $c->store, $row);
                        $this->related($c->store, $row, $previous);
                    }
                    if ($c->op === 'delete') {
                        DB::table($table)->where('user_id', $userId)->where('id', $c->id)
                            ->update(['deleted_at' => now(), 'rev' => $rev, 'last_mutation_id' => $id, 'server_updated_at' => now()->format('Y-m-d H:i:s.v')]);
                        $deleted[$c->store][] = $c->id;
                    } else {
                        $values = $this->records->row($userId, $c->store, $c->data, $rev, $id);
                        $row ? DB::table($table)->where('user_id', $userId)->where('id', $c->id)->update($values) : DB::table($table)->insert($values);
                        $put[$c->store][] = $c->id;
                    }
                }

                if ($writes) {
                    if ($broken = $this->rules->check($userId, $put, $deleted, $previous)) {
                        // roll everything back, then report what the server actually holds
                        throw new PpException(422, $broken[0], $broken[1]);
                    }
                    DB::table('pp_users')->where('id', $userId)->update(['head_rev' => $rev]);
                } else {
                    $rev = $head;
                }
                DB::table('pp_mutations')->insert(['user_id' => $userId, 'mutation_id' => $id, 'rev' => $rev, 'created_at' => now()]);

                return ['mutationId' => $id, 'status' => 'applied', 'rev' => $rev];
            }, 3);
        } catch (PpException $e) {
            if ($e->error === 'data_epoch_mismatch') {
                throw $e;   // nothing in this push may be applied
            }

            return $this->rejected($userId, $mutation, $e->error, $e->getMessage());
        }
    }

    public function rejected(int $userId, object $mutation, string $code, string $message): array
    {
        $current = [];
        foreach ($mutation->changes as $c) {
            if (is_object($c) && isset(RecordSchema::STORES[$c->store ?? '']) && is_string($c->id ?? null) && ($row = $this->records->find($userId, $c->store, $c->id))) {
                $current[] = $this->records->change($c->store, $row);
            }
        }

        return ['mutationId' => $mutation->mutationId, 'status' => 'rejected', 'code' => $code, 'message' => $message, 'current' => $current];
    }

    /** Keep the version that is about to be replaced (recovery from a bad bulk change). */
    private function remember(int $userId, string $store, object $row): void
    {
        DB::table('pp_history')->insert([
            'user_id' => $userId, 'store' => $store, 'record_id' => $row->id, 'rev' => $row->rev,
            'data' => $row->data, 'deleted' => $row->deleted_at !== null, 'created_at' => now(),
        ]);
    }

    /** What the old version took part in must be re-checked too: e.g. deleting a loan of money changes a person's total. */
    private function related(string $store, object $row, array &$previous): void
    {
        if ($store === 'transactions') {
            if ($row->counterparty_key !== null) {
                $previous['people'][] = $row->counterparty_key;
            }
            if ($row->reversal_of !== null) {
                $previous['refunded'][] = $row->reversal_of;
            }
        }
        if ($store === 'emiPayments') {
            $previous['loans'][] = $row->loan_id;
        }
    }
}
