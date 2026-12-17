<?php

namespace App\PaisaPilot\Support;

/** Small validators for request fields; each throws the contract's validation error. */
class Fields
{
    public static function text(object $in, string $field, int $max, bool $required = false): string
    {
        $v = $in->$field ?? null;
        if (! is_string($v) || mb_strlen($v) > $max || ($required && trim($v) === '')) {
            throw PpException::invalid([$field => [$required ? "Enter up to $max characters." : "At most $max characters."]]);
        }

        return $v;
    }

    public static function match(object $in, string $field, string $pattern): string
    {
        $v = $in->$field ?? null;
        if (! is_string($v) || ! preg_match($pattern, $v)) {
            throw PpException::invalid([$field => ['Not valid.']]);
        }

        return $v;
    }

    public static function int(object $in, string $field, int $min, int $max = 10_000_000_000_000): int
    {
        $v = $in->$field ?? null;
        if (! is_int($v) || $v < $min || $v > $max) {
            throw PpException::invalid([$field => ['Not valid.']]);
        }

        return $v;
    }

    public static function uuid(object $in, string $field): string
    {
        return self::match($in, $field, '/^[0-9a-fA-F-]{36}$/');
    }
}
