<?php

/*
| Audited record types added by modules. Each file in config/audit_modules/ returns
| ['types' => ['alias' => 'Label shown to people'], 'morph' => ['alias' => \\App\\Models\\Something::class]].
| (The core types stay in App\\Models\\ActivityLog::TYPES and the morph map in AppServiceProvider.)
*/
// People and clinical records keep their class name as the stored type (a short morph alias would change what spatie roles are stored against).
$types = [
    \App\Models\Visit::class => 'Visit',
    \App\Models\Patient::class => 'Patient',
    \App\Models\User::class => 'User',
    \App\Models\Employee::class => 'Employee',
];
$morph = [];
foreach (glob(__DIR__.'/audit_modules/*.php') ?: [] as $file) {
    $module = require $file;
    $types += $module['types'] ?? [];
    $morph += $module['morph'] ?? [];
}

return ['types' => $types, 'morph' => $morph];
