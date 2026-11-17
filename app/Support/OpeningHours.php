<?php

namespace App\Support;

use Carbon\Carbon;

/** Turns hours typed for people ("Monday – Saturday | 9:30 AM – 9:00 PM") into the form search engines read. */
class OpeningHours
{
    private const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    /**
     * @param  list<array{days: string, time: string}>  $rows
     * @return list<array<string, mixed>> schema.org OpeningHoursSpecification, leaving out any row that cannot be understood
     */
    public static function schema(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $days = self::days((string) ($row['days'] ?? ''));
            [$opens, $closes] = self::times((string) ($row['time'] ?? ''));
            if ($days && $opens && $closes) {
                $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => count($days) === 1 ? $days[0] : $days, 'opens' => $opens, 'closes' => $closes];
            }
        }

        return $out;
    }

    /** Whether it is open at $now (default: now), or null when the hours typed cannot be understood. */
    public static function isOpen(array $rows, ?\DateTimeInterface $now = null): ?bool
    {
        $specs = self::schema($rows);
        if (! $specs) {
            return null;
        }
        $now = $now ? Carbon::instance($now) : now();
        $day = $now->englishDayOfWeek;
        $time = $now->format('H:i');
        foreach ($specs as $s) {
            if (in_array($day, (array) $s['dayOfWeek'], true) && $time >= $s['opens'] && $time < $s['closes']) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function days(string $text): array
    {
        $keys = array_keys(self::DAYS);
        preg_match_all('/\b(mon|tue|wed|thu|fri|sat|sun)[a-z]*/i', $text, $m);
        $found = array_map(fn ($d) => strtolower($d), $m[1] ?? []);
        if (! $found) {
            return [];
        }
        $range = preg_match('/[–—-]|\bto\b/i', $text) && count($found) === 2;
        if ($range) {
            [$from, $to] = [array_search($found[0], $keys, true), array_search($found[1], $keys, true)];
            $slice = $from <= $to ? array_slice($keys, $from, $to - $from + 1) : array_merge(array_slice($keys, $from), array_slice($keys, 0, $to + 1));

            return array_map(fn ($k) => self::DAYS[$k], $slice);
        }

        return array_map(fn ($k) => self::DAYS[$k], array_unique($found));
    }

    /** @return array{0: ?string, 1: ?string} "09:30", "21:00" */
    private static function times(string $text): array
    {
        if (! preg_match_all('/(\d{1,2})(?::(\d{2}))?\s*(am|pm)/i', $text, $m, PREG_SET_ORDER) || count($m) < 2) {
            return [null, null];
        }
        $to24 = function (array $t) {
            $h = (int) $t[1] % 12 + (strtolower($t[3]) === 'pm' ? 12 : 0);

            return sprintf('%02d:%02d', $h, (int) ($t[2] ?? 0));
        };

        return [$to24($m[0]), $to24($m[1])];
    }
}
