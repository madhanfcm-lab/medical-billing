<?php

return [
    /*
    | First clinic admin, created by the AdminUserSeeder ONLY when ADMIN_EMAIL is set: a fresh install has no default login.
    | With no ADMIN_PASSWORD a random one is generated and printed once. Read through config() (not env()) so it still
    | works when the configuration is cached in production.
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    | The platform owner's login (manages customers at /platform). Created by the seeder only when an e-mail is set;
    | with no password a local install gets a demo one and production gets a random one, printed once.
    */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Platform Owner'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
    | Self-service sign-up for new clinics at /start. Off by default so a single-clinic install has no public sign-up page.
    | `default_branch_limit` is how many branches a new clinic starts with (you charge per branch).
    */
    'allow_signup' => env('ALLOW_SIGNUP', false),
    'default_branch_limit' => (int) env('DEFAULT_BRANCH_LIMIT', 1),
    'trial_days' => (int) env('TRIAL_DAYS', 14),

    /*
    | Your price for one branch for one month (rupees), used when a customer has no price of its own, and the contact
    | shown to clinics whose subscription has lapsed.
    */
    'price_per_branch' => (float) env('PRICE_PER_BRANCH', 0),
    'support_contact' => env('SUPPORT_CONTACT', ''),

    /*
    | You, as the seller: printed on every subscription invoice you send. `gst_percent` > 0 means the price you charge
    | already includes that GST, and the invoice shows the split. `payment_instructions` is shown to customers who want
    | to pay by cash, UPI, bank transfer or cheque instead of online.
    */
    'platform' => [
        'name' => env('PLATFORM_NAME', env('APP_NAME', 'Clinic Billing')),
        'address' => env('PLATFORM_ADDRESS', ''),
        'gstin' => env('PLATFORM_GSTIN', ''),
        'gst_percent' => (float) env('PLATFORM_GST_PERCENT', 0),
        'payment_instructions' => env('PAYMENT_INSTRUCTIONS', ''),
    ],

    /*
    | Online payment (Razorpay). Leave the keys blank and the "Pay online" buttons simply do not appear;
    | customers can still pay you directly and you record it.
    */
    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'api' => 'https://api.razorpay.com/v1',
    ],

    /*
    | Each clinic on its own address, clinicname.<base_domain>. Needs a wildcard DNS record and certificate pointing here.
    | Leave blank to keep one address for everyone.
    */
    'base_domain' => env('BASE_DOMAIN'),

    /*
    | Each clinic's sign-in also works under its name in the path: yourapp.com/harya/login (yourapp.com/harya goes there). This is what works on a plain address such as http://127.0.0.1:8000 (no wildcard DNS needed).
    */
    'path_sites' => (bool) env('PATH_SITES', true),

    /*
    | Preferred-time windows of an enquiry, and the time each one is booked at (kept from the old website enquiry form: existing
    | enquiries store the window's label).
    */
    'enquiry_time_slots' => [
        'Morning (10:00 AM - 01:00 PM)' => '10:00',
        'Afternoon (02:00 PM - 05:00 PM)' => '14:00',
        'Evening (05:00 PM - 09:00 PM)' => '17:30',
    ],

    /*
    | The bare address (yourapp.com/) always shows the Coming soon page: the clinics' sites live under their own names. The old
    | "clinic" value (first clinic at the bare address) was removed so that an address naming no clinic can never show another
    | clinic's website. Any other value is treated as "coming_soon".
    */
    'root_page' => env('ROOT_PAGE', 'coming_soon'),

    /* New clinics that sign themselves up must confirm their e-mail before they can use the system. */
    'require_email_verification' => (bool) env('REQUIRE_EMAIL_VERIFICATION', false),
];
