<?php

/*
| Which address serves which surface (see README.md, "Host separation"). Separation is OFF unless HOST_SEPARATION is true (or
| APP_ENV=production and it is not set), so a plain http://127.0.0.1:8002 run and the /clinic-name path sites behave as before.
| Hosts are bare host names without scheme or port.
*/
return [
    'enforce' => (bool) env('HOST_SEPARATION', env('APP_ENV') === 'production'),

    // The product's own website; "www." of it redirects here.
    'marketing' => strtolower((string) env('HOST_MARKETING', 'yourproduct.localhost')),
    // The clinic application, sign-in, patient portal, REST API and the Razorpay webhook.
    'app' => strtolower((string) env('HOST_APP', 'app.yourproduct.localhost')),
    // The platform owner's panel.
    'admin' => strtolower((string) env('HOST_ADMIN', 'admin.yourproduct.localhost')),
];
