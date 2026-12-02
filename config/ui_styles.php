<?php

/*
| The selectable visual styles of the staff app, patient portal and sign-in pages (public/css/themes.css holds the colours).
| "classic" is the original teal design and is what everyone sees until they choose another. Light and Dark remain a separate switch.
| `swatches` are for the picker only (the real colours are CSS tokens); `glass` marks the style that uses frosted surfaces.
*/
return [
    'default' => 'classic',

    'styles' => [
        'classic' => ['name' => 'Classic Teal', 'tagline' => 'The original design', 'swatches' => ['#0f4349', '#0d9488', '#eef3f6', '#ffffff', '#14b8a6']],
        'apple' => ['name' => 'Apple Clean', 'tagline' => 'White and soft grey with a refined blue', 'swatches' => ['#f5f5f7', '#ffffff', '#0071e3', '#1d1d1f', '#8e8e93']],
        'indigo' => ['name' => 'Midnight Indigo', 'tagline' => 'Deep blue and indigo with cool blue accents', 'swatches' => ['#0b0e2a', '#1f2447', '#4f46e5', '#818cf8', '#f1f2fa']],
        'warm' => ['name' => 'Warm Minimal', 'tagline' => 'Ivory and stone with muted bronze', 'swatches' => ['#f4efe6', '#fffdf8', '#8f5f2a', '#e0b27a', '#2a2420']],
        'ocean' => ['name' => 'Modern Ocean', 'tagline' => 'Deep ocean blue, cyan and cool white', 'swatches' => ['#04233a', '#0369a1', '#22d3ee', '#edf5fa', '#ffffff']],
        'glass' => ['name' => 'Liquid Glass', 'tagline' => 'Frosted, floating, layered surfaces', 'glass' => true, 'swatches' => ['#e6ecf6', '#ffffff', '#2b63e8', '#c4a7ff', '#7ad2e0']],
    ],
];
