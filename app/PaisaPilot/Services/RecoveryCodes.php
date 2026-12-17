<?php

namespace App\PaisaPilot\Services;

use Illuminate\Support\Facades\DB;

/** Ten single-use codes of about 50 bits, shown once; only keyed hashes are kept. No e-mail or SMS is involved. */
class RecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';   // Crockford: no I, L, O, U

    /** @return list<string> the new codes; any older ones stop working */
    public function replace(int $userId): array
    {
        $codes = [];
        for ($i = 0; $i < self::COUNT; $i++) {
            $c = '';
            for ($j = 0; $j < 10; $j++) {
                $c .= self::ALPHABET[random_int(0, 31)];
            }
            $codes[] = substr($c, 0, 5).'-'.substr($c, 5);
        }
        DB::transaction(function () use ($userId, $codes) {
            DB::table('pp_recovery_codes')->where('user_id', $userId)->delete();
            DB::table('pp_recovery_codes')->insert(array_map(fn ($c) => ['user_id' => $userId, 'code_hash' => $this->hash($c), 'created_at' => now()], $codes));
        }, 3);

        return $codes;
    }

    /** Mark the code used; false when it is not one of this person's unused codes. */
    public function consume(int $userId, string $code): bool
    {
        return DB::table('pp_recovery_codes')->where('user_id', $userId)->where('code_hash', $this->hash($code))->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    public function left(int $userId): int
    {
        return DB::table('pp_recovery_codes')->where('user_id', $userId)->whereNull('used_at')->count();
    }

    private function hash(string $code): string
    {
        $plain = strtr(strtoupper(str_replace(['-', ' '], '', $code)), ['O' => '0', 'I' => '1', 'L' => '1']);

        return hash_hmac('sha256', $plain, config('paisapilot.secret') ?: (string) config('app.key'));
    }
}
