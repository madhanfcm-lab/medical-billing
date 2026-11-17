<?php

// Mobile / integration API: signing in to /api/v1 needs this permission on top of the rights each endpoint checks.
// Admin always gets it; the front desk and doctors get it so the clinic's own mobile app works for them. Remove it from a role to switch the API off for that role.
return [
    'permissions' => ['api.access'],
    'roles' => [
        'receptionist' => ['api.access'],
        'doctor' => ['api.access'],
    ],
];
