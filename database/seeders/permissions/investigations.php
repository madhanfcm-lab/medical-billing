<?php

// Investigations (internal lab / imaging / ECG requests): doctors request and record results, reception bills, a lab technician records results,
// the admin also keeps the catalogue. Nothing here talks to an outside laboratory.
return [
    'permissions' => ['investigations.view', 'investigations.request', 'investigations.result', 'investigations.bill', 'investigations.manage'],
    'roles' => [
        'doctor' => ['investigations.view', 'investigations.request', 'investigations.result'],
        'receptionist' => ['investigations.view', 'investigations.bill'],
        'lab_technician' => ['dashboard.view', 'patients.view', 'investigations.view', 'investigations.result'],
    ],
];
