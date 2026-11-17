<?php

/*
| Audited record types added by modules. Each file in config/audit_modules/ returns
| ['types' => ['alias' => 'Label shown to people'], 'morph' => ['alias' => \\App\\Models\\Something::class]].
| (The core types stay in App\\Models\\ActivityLog::TYPES and the morph map in AppServiceProvider.)
*/
$types = [];
$morph = [];
foreach (glob(__DIR__.'/audit_modules/*.php') ?: [] as $file) {
    $module = require $file;
    $types += $module['types'] ?? [];
    $morph += $module['morph'] ?? [];
}

return ['types' => $types, 'morph' => $morph];
