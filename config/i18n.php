<?php

/**
 * Phase 9: languages the interface is available in. English is the default and the fallback for any missing string.
 * 'font' is the Google Fonts family that carries the script (Inter, the base font, has no Tamil or Devanagari glyphs).
 * Add a language by adding a row here and a lang/<code>.json + lang/<code>/*.php set.
 */
return [
    'default' => 'en',
    'cookie' => 'clinic_locale',
    'locales' => [
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr', 'font' => null, 'fullcalendar' => 'en'],
        'ta' => ['name' => 'Tamil', 'native' => 'தமிழ்', 'dir' => 'ltr', 'font' => 'Noto Sans Tamil', 'fullcalendar' => 'ta'],
        'hi' => ['name' => 'Hindi', 'native' => 'हिन्दी', 'dir' => 'ltr', 'font' => 'Noto Sans Devanagari', 'fullcalendar' => 'hi'],
    ],
];
