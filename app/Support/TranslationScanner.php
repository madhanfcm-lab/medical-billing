<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Phase 9: finds the translatable strings in the application and measures how many each language covers.
 *
 *  - "used" keys are the English strings passed to __('...') in Blade views, PHP (flash messages, enum labels, validation text)
 *    and the browser scripts' t('...').
 *  - "unwrapped" are plain-text fragments left in a Blade view outside __(): they are shown in English in every language.
 *  - Translated means the key exists in lang/<locale>.json with a non-empty value different from nothing (a value equal to the
 *    English key is allowed: loan words such as "UHID" or "EMI" are deliberately kept as they are).
 */
class TranslationScanner
{
    public function __construct(private ?string $root = null)
    {
        $this->root ??= base_path();
    }

    /** @return array<string, array<int, string>> key => files that use it (relative paths) */
    public function usedKeys(): array
    {
        $found = [];
        $scan = function (string $dir, array $exts) use (&$found) {
            if (! File::isDirectory($dir)) {
                return;
            }
            foreach (File::allFiles($dir) as $file) {
                $name = $file->getFilename();
                $ok = false;
                foreach ($exts as $e) {
                    $ok = $ok || str_ends_with($name, $e);
                }
                if (! $ok) {
                    continue;
                }
                $rel = ltrim(str_replace($this->root, '', $file->getPathname()), '/');
                if (str_contains($rel, 'Http/Controllers/Api') || str_contains($rel, 'Http/Resources')) {
                    continue;
                }
                $src = File::get($file->getPathname());
                foreach ($this->extract($src) as $key) {
                    $found[$key][$rel] = $rel;
                }
                // menu labels are passed to __() at render time: ['Patients', 'bi-people', ...] and 'title' => 'Front desk'
                if (str_ends_with($rel, 'partials/sidebar.blade.php') || str_starts_with($rel, 'config/nav/')) {
                    preg_match_all('/\[\s*\'((?:[^\'\\\\]|\\\\.)+)\',\s*\'bi-/', $src, $nav);
                    preg_match_all('/\'title\'\s*=>\s*\'((?:[^\'\\\\]|\\\\.)+)\'/', $src, $titles);
                    foreach (array_merge($nav[1], $titles[1]) as $label) {
                        $found[str_replace("\\'", "'", $label)][$rel] = $rel;
                    }
                }
            }
        };
        $scan($this->root.'/resources/views', ['.blade.php']);
        $scan($this->root.'/app', ['.php']);
        $scan($this->root.'/public/js', ['.js']);
        $scan($this->root.'/config/nav', ['.php']);

        // Enum labels that are built from the stored value (ucfirst($this->value)) cannot be seen in the source: ask the enums.
        $previous = app()->getLocale();
        app()->setLocale('en');
        foreach (glob($this->root.'/app/Enums/*.php') ?: [] as $file) {
            $class = 'App\\Enums\\'.basename($file, '.php');
            if (! enum_exists($class) || ! method_exists($class, 'label')) {
                continue;
            }
            foreach ($class::cases() as $case) {
                $found[$case->label()]['app/Enums/'.basename($file)] = 'app/Enums/'.basename($file);
            }
        }
        app()->setLocale($previous);

        return array_map('array_values', $found);
    }

    /** Strings the browser scripts translate with window.t('...') (in public/js and in page scripts inside views). @return list<string> */
    public function scriptKeys(): array
    {
        $keys = [];
        foreach ([$this->root.'/public/js', $this->root.'/resources/views'] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                if (! preg_match('/\.(js|blade\.php)$/', $file->getFilename())) {
                    continue;
                }
                if (preg_match_all('/window\.t\(\s*\'((?:[^\'\\\\]|\\\\.)+)\'/', File::get($file->getPathname()), $m)) {
                    foreach ($m[1] as $k) {
                        $keys[] = str_replace("\\'", "'", $k);
                    }
                }
            }
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /** @return list<string> */
    public function extract(string $src): array
    {
        $keys = [];
        if (preg_match_all('/(?<![\w>$])(?:__|trans|t)\(\s*\'((?:[^\'\\\\]|\\\\.)+)\'/', $src, $m)) {
            foreach ($m[1] as $k) {
                $keys[] = str_replace(["\\'", '\\\\'], ["'", '\\'], $k);
            }
        }
        if (preg_match_all('/(?<![\w>$])(?:__|trans)\(\s*"((?:[^"\\\\$]|\\\\.)+)"/', $src, $m)) {
            foreach ($m[1] as $k) {
                $keys[] = stripcslashes($k);
            }
        }

        // Only plain sentences are translation keys; 'validation.required' style group keys are looked up in lang/<locale>/*.php.
        return array_values(array_filter($keys, fn ($k) => ! preg_match('/^[a-z_]+(\.[a-z0-9_*-]+)+$/', $k)));
    }

    /** @return array<string, string> */
    public function dictionary(string $locale): array
    {
        $file = $this->root.'/lang/'.$locale.'.json';

        return File::exists($file) ? (json_decode(File::get($file), true) ?: []) : [];
    }

    /** Text left in a Blade view outside __(). @return array<string, list<string>> file => fragments */
    public function unwrapped(): array
    {
        $out = [];
        foreach (File::allFiles($this->root.'/resources/views') as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $rel = ltrim(str_replace($this->root.'/resources/views', '', $file->getPathname()), '/');
            if (str_starts_with($rel, 'mail/')) {
                continue;
            }
            $frags = $this->fragments(File::get($file->getPathname()));
            if ($frags) {
                $out[$rel] = $frags;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return list<string> */
    public function fragments(string $blade): array
    {
        $s = preg_replace('/\{\{--.*?--\}\}/s', ' ', $blade);
        $s = preg_replace('#<(script|style|textarea|pre)\b.*?</\1>#is', ' ', $s);
        $s = preg_replace('/@php\b(?!\s*\().*?@endphp/s', ' ', $s);
        $s = preg_replace('/<\?php.*?\?>/s', ' ', $s);
        $s = preg_replace('/\{!!.*?!!\}/s', "\x01", $s);
        $s = preg_replace('/\{\{.*?\}\}/s', "\x01", $s);
        $s = $this->stripDirectives($s);
        $parts = preg_split('/<[A-Za-z\/!][^>]*>/', $s);
        $frags = [];
        foreach ($parts as $p) {
            foreach (preg_split('/[\x01\x02]/', $p) as $seg) {
                $t = trim(html_entity_decode(preg_replace('/\s+/', ' ', $seg)));
                // A fragment is "text" when it has a real word in it (not a symbol, number or lone abbreviation).
                if (strlen($t) >= 3 && preg_match('/[A-Za-z]{3}/', $t) && ! str_contains($t, '@')) {
                    $frags[] = $t;
                }
            }
        }

        return $frags;
    }

    private function stripDirectives(string $s): string
    {
        $res = '';
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            if ($s[$i] === '@' && ($i === 0 || ! ctype_alnum($s[$i - 1])) && preg_match('/\G@@?[A-Za-z]+/', $s, $m, 0, $i)) {
                $j = $i + strlen($m[0]);
                $k = $j;
                while ($k < $n && ($s[$k] === ' ' || $s[$k] === "\t")) {
                    $k++;
                }
                if ($k < $n && $s[$k] === '(') {
                    $depth = 0;
                    $q = null;
                    for ($p = $k; $p < $n; $p++) {
                        $c = $s[$p];
                        if ($q) {
                            if ($c === '\\') {
                                $p++;
                            } elseif ($c === $q) {
                                $q = null;
                            }
                        } elseif ($c === "'" || $c === '"') {
                            $q = $c;
                        } elseif ($c === '(') {
                            $depth++;
                        } elseif ($c === ')' && --$depth === 0) {
                            break;
                        }
                    }
                    $j = $p + 1;
                }
                $res .= "\x02";
                $i = $j - 1;

                continue;
            }
            $res .= $s[$i];
        }

        return $res;
    }

    /**
     * Per-area coverage for every non-default locale.
     *
     * @return array{areas: array<string, array<string, mixed>>, totals: array<string, mixed>, unwrapped: array<string, int>}
     */
    public function report(): array
    {
        $used = $this->usedKeys();
        $locales = array_values(array_filter(Locales::codes(), fn ($c) => $c !== Locales::default()));
        $dicts = [];
        foreach ($locales as $l) {
            $dicts[$l] = $this->dictionary($l);
        }
        $areas = [];
        foreach ($used as $key => $files) {
            foreach ($files as $f) {
                $area = $this->area($f);
                $areas[$area]['keys'][$key] = true;
            }
        }
        ksort($areas);
        $rows = [];
        $total = ['keys' => 0];
        $allKeys = array_keys($used);
        foreach ($areas as $area => $data) {
            $keys = array_keys($data['keys']);
            $row = ['keys' => count($keys)];
            foreach ($locales as $l) {
                $have = count(array_filter($keys, fn ($k) => isset($dicts[$l][$k]) && $dicts[$l][$k] !== ''));
                $row[$l] = ['translated' => $have, 'percent' => $keys ? round($have * 100 / count($keys), 1) : 100.0];
            }
            $rows[$area] = $row;
        }
        $total['keys'] = count($allKeys);
        foreach ($locales as $l) {
            $have = count(array_filter($allKeys, fn ($k) => isset($dicts[$l][$k]) && $dicts[$l][$k] !== ''));
            $total[$l] = ['translated' => $have, 'percent' => $allKeys ? round($have * 100 / count($allKeys), 1) : 100.0];
        }
        $unwrapped = array_map('count', $this->unwrapped());

        return ['areas' => $rows, 'totals' => $total, 'unwrapped' => $unwrapped, 'locales' => $locales];
    }

    /** Which part of the application a source file belongs to. */
    public function area(string $relPath): string
    {
        if (preg_match('#^resources/views/([^/]+)/#', $relPath, $m)) {
            return 'views/'.$m[1];
        }
        if (str_starts_with($relPath, 'resources/views/')) {
            return 'views/(root)';
        }
        if (str_starts_with($relPath, 'app/Enums')) {
            return 'enums';
        }
        if (str_starts_with($relPath, 'app/')) {
            return 'php (messages)';
        }
        if (str_starts_with($relPath, 'public/js')) {
            return 'scripts';
        }

        return 'config';
    }
}
