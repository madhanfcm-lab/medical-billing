<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;
use Closure;
use Illuminate\Support\Facades\App;

/** Phase 9: the languages the interface is available in (config/i18n.php) and small helpers around the active one. */
class Locales
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return config('i18n.locales', ['en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr', 'font' => null, 'fullcalendar' => 'en']]);
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function supports(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::all());
    }

    public static function default(): string
    {
        return config('i18n.default', 'en');
    }

    public static function current(): string
    {
        return App::getLocale();
    }

    public static function info(?string $code = null): array
    {
        return self::all()[$code ?? self::current()] ?? self::all()[self::default()];
    }

    public static function dir(): string
    {
        return self::info()['dir'] ?? 'ltr';
    }

    /** Google Fonts family for the active script, or null for English. */
    public static function font(): ?string
    {
        return self::info()['font'] ?? null;
    }

    /** Render a Blade view to a dompdf PDF in English, whatever language the screen is in (see inEnglish). */
    public static function pdfView(string $view, array $data = []): PDF
    {
        return self::inEnglish(fn () => \Barryvdh\DomPDF\Facade\Pdf::loadView($view, $data));
    }

    /** Run something (a PDF render) in English: dompdf cannot shape Tamil/Devanagari, so printable PDFs always stay English. */
    public static function inEnglish(Closure $fn): mixed
    {
        $before = App::getLocale();
        App::setLocale('en');
        try {
            return $fn();
        } finally {
            App::setLocale($before);
        }
    }
}
