<?php

/*
| Appearance of the public website: what the admin can choose (Website → Appearance) and the ready-made presets.
| Everything the site's CSS uses comes out of these few choices (see App\Services\ThemeService).
*/

return [
    'defaults' => [
        'preset' => 'navy-gold',
        'primary' => '#0B1B33', 'accent' => '#C9952B', 'tone' => 'warm',
        'primary_dark' => null, 'accent_dark' => null,
        'mode' => 'system', 'show_toggle' => true,
        'glass' => true, 'glass_intensity' => 55, 'glass_zones' => ['header', 'mbar', 'badges', 'tabs', 'modals'],
        'radius' => 'soft', 'font' => 'classic',
        'motion' => 'full', 'page_transitions' => true,
    ],

    'presets' => [
        'navy-gold' => ['label' => 'Navy & Gold', 'hint' => 'The current look: deep navy with warm gold.', 'primary' => '#0B1B33', 'accent' => '#C9952B', 'tone' => 'warm'],
        'teal-clinical' => ['label' => 'Teal Clinical', 'hint' => 'Fresh and clinical: deep teal with a soft coral touch.', 'primary' => '#0E4D55', 'accent' => '#D9822B', 'tone' => 'cool'],
        'midnight-premium' => ['label' => 'Midnight Premium', 'hint' => 'Dark indigo with rich champagne gold.', 'primary' => '#17163A', 'accent' => '#C8A24A', 'tone' => 'neutral'],
        'soft-pearl' => ['label' => 'Soft Pearl', 'hint' => 'Calm slate with a warm bronze accent.', 'primary' => '#33475B', 'accent' => '#B07A4F', 'tone' => 'warm'],
    ],

    // Background tone: hue and a touch of chroma for the page background (OKLCH).
    'tones' => [
        'warm' => ['label' => 'Warm', 'h' => 85, 'c' => 0.012],
        'neutral' => ['label' => 'Neutral', 'h' => 250, 'c' => 0.004],
        'cool' => ['label' => 'Cool', 'h' => 240, 'c' => 0.014],
    ],

    // Corner radius: small / medium (controls) / large (cards) / extra large.
    'radius' => [
        'sharp' => ['label' => 'Sharp', 'sm' => '3px', 'md' => '6px', 'lg' => '8px', 'xl' => '12px'],
        'soft' => ['label' => 'Soft', 'sm' => '8px', 'md' => '12px', 'lg' => '20px', 'xl' => '28px'],
        'round' => ['label' => 'Round', 'sm' => '12px', 'md' => '18px', 'lg' => '28px', 'xl' => '40px'],
    ],

    'fonts' => [
        'classic' => ['label' => 'Classic: DM Serif Display + Manrope', 'heading' => "'DM Serif Display', Georgia, 'Times New Roman', serif", 'body' => "'Manrope', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif", 'google' => 'family=DM+Serif+Display&family=Manrope:wght@400;500;600;700;800'],
        'editorial' => ['label' => 'Editorial: Fraunces + Inter', 'heading' => "'Fraunces', Georgia, serif", 'body' => "'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif", 'google' => 'family=Fraunces:opsz,wght@9..144,400;9..144,500&family=Inter:wght@400;500;600;700;800'],
        'elegant' => ['label' => 'Elegant: Playfair Display + Plus Jakarta Sans', 'heading' => "'Playfair Display', Georgia, serif", 'body' => "'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif", 'google' => 'family=Playfair+Display:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800'],
        'warm' => ['label' => 'Warm: Lora + Nunito Sans', 'heading' => "'Lora', Georgia, serif", 'body' => "'Nunito Sans', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif", 'google' => 'family=Lora:wght@400;500;600&family=Nunito+Sans:wght@400;600;700;800'],
    ],

    // Where liquid glass can be used. Long text, forms, FAQ answers and the footer are always solid.
    'glass_zones' => [
        'header' => 'Header (once you scroll)',
        'mbar' => 'Mobile bottom bar (Call / WhatsApp / Book)',
        'badges' => 'Floating badges on the hero photo',
        'tabs' => 'Tabs, filter pills and segmented controls',
        'modals' => 'Photo viewer, floating buttons and menus',
    ],
];
