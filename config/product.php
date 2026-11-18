<?php

/*
| The product's public identity, shown on the marketing website. Everything is optional and read from the environment:
| a blank value is simply not shown (nothing here is invented). The name is a temporary, configurable placeholder.
*/
return [
    'name' => env('PRODUCT_NAME', 'Clinic Platform'),
    'tagline' => env('PRODUCT_TAGLINE', 'Appointments, billing, payments and records for small and mid-sized clinics.'),
    'legal_name' => env('PRODUCT_LEGAL_NAME', ''),
    'contact_email' => env('PRODUCT_CONTACT_EMAIL', ''),
    'phone' => env('PRODUCT_PHONE', ''),
    'address' => env('PRODUCT_ADDRESS', ''),
    'whatsapp' => env('PRODUCT_WHATSAPP', ''),
    'demo_email' => env('PRODUCT_DEMO_EMAIL', ''),   // where new demo requests are e-mailed (they are always saved too)
    'support_hours' => env('PRODUCT_SUPPORT_HOURS', ''),
    'jurisdiction' => env('PRODUCT_JURISDICTION', ''),
    'social' => [
        'LinkedIn' => env('PRODUCT_SOCIAL_LINKEDIN', ''),
        'X' => env('PRODUCT_SOCIAL_X', ''),
        'Facebook' => env('PRODUCT_SOCIAL_FACEBOOK', ''),
        'Instagram' => env('PRODUCT_SOCIAL_INSTAGRAM', ''),
        'YouTube' => env('PRODUCT_SOCIAL_YOUTUBE', ''),
    ],
    // False until a lawyer has reviewed the Privacy Policy and Terms: the pages then carry a visible draft notice.
    'legal_reviewed' => (bool) env('PRODUCT_LEGAL_REVIEWED', false),
    // Free text shown on Pricing (e.g. "from Rs 999 per branch per month"); when blank the configured per-branch price is used.
    'price_text' => env('PRODUCT_PRICE_TEXT', ''),
    // The price of the clinic-website add-on, only when you want it shown; otherwise Pricing says "available separately".
    'website_addon_price_text' => env('PRODUCT_WEBSITE_ADDON_PRICE_TEXT', ''),
    'brand_color' => env('PRODUCT_BRAND_COLOR', '#0f766e'),
];
