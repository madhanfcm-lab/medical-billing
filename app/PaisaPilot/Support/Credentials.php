<?php

namespace App\PaisaPilot\Support;

use Illuminate\Support\Facades\DB;

/** Rules for sign-in names, passwords and device descriptions. */
class Credentials
{
    public static function username(mixed $v): string
    {
        $u = is_string($v) ? strtolower($v) : '';
        if (! preg_match('/^[a-z0-9_.]{3,30}$/', $u)) {
            throw PpException::invalid(['username' => ['Use 3 to 30 letters, numbers, dots or underscores.']]);
        }

        return $u;
    }

    public static function email(mixed $v): string
    {
        $e = is_string($v) ? strtolower(trim($v)) : '';
        if (strlen($e) > 190 || ! filter_var($e, FILTER_VALIDATE_EMAIL)) {
            throw PpException::invalid(['email' => ['Enter a valid email address.']]);
        }

        return $e;
    }

    public static function phone(mixed $v): string
    {
        return self::normalPhone(is_string($v) ? $v : '')
            ?? throw PpException::invalid(['phone' => ['Enter a 10-digit mobile number, or start with + and the country code.']]);
    }

    /** A bare 10-digit number is taken to be Indian, so the same number always matches however it is typed. */
    public static function normalPhone(string $v): ?string
    {
        $p = preg_replace('/[\s()-]/', '', $v);

        return match (true) {
            (bool) preg_match('/^(?:\+91|91|0)?([6-9]\d{9})$/', $p, $m) => '+91'.$m[1],
            (bool) preg_match('/^\+(?!91)\d{8,15}$/', $p) => $p,
            default => null,
        };
    }

    /** The account an email address, mobile number or (older accounts) username belongs to. */
    public static function find(string $identifier): ?object
    {
        $id = strtolower(trim($identifier));
        $users = fn () => DB::table('pp_users');
        if (str_contains($id, '@')) {
            return $users()->where('email', $id)->first();
        }
        $phone = self::normalPhone($id);

        return ($phone ? $users()->where('phone', $phone)->first() : null) ?? $users()->where('username', $id)->first();
    }

    public static function newPassword(mixed $password, mixed $confirmation, string $username): string
    {
        $error = match (true) {
            ! is_string($password) || mb_strlen($password) < 10 => 'Use at least 10 characters.',
            strlen($password) > 72 => 'Use at most 72 bytes.',   // bcrypt silently ignores anything longer
            strtolower($password) === $username => 'The password cannot be your username.',
            default => null,
        };
        if ($error) {
            throw PpException::invalid(['password' => [$error]]);
        }
        if ($password !== $confirmation) {
            throw PpException::invalid(['passwordConfirmation' => ['The passwords do not match.']]);
        }

        return $password;
    }

    public static function name(mixed $v): string
    {
        $n = is_string($v) ? trim($v) : '';
        if ($n === '' || mb_strlen($n) > 60) {
            throw PpException::invalid(['name' => ['Enter a name of up to 60 characters.']]);
        }

        return $n;
    }

    public static function device(mixed $d): object
    {
        $ok = is_object($d)
            && is_string($d->uuid ?? null) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $d->uuid)
            && is_string($d->name ?? null) && $d->name !== '' && mb_strlen($d->name) <= 80
            && in_array($d->platform ?? null, ['android', 'web'], true)
            && is_string($d->appVersion ?? null) && mb_strlen($d->appVersion) <= 20
            && count(get_object_vars($d)) === 4;
        if (! $ok) {
            throw PpException::invalid(['device' => ['uuid, name, platform and appVersion are required.']]);
        }

        return $d;
    }
}
