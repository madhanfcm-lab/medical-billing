<?php

// Boots the application for a gate script and REFUSES to continue unless the connection is a throwaway gate database.
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS d')->d;
if (! preg_match('/^zz_clinic_gate_\d{14}(_[a-z0-9]+)?$/', (string) $db) || config('database.default') !== 'mysql') {
    fwrite(STDERR, "REFUSED: connected to '{$db}', not a zz_clinic_gate_* database\n");
    exit(2);
}

return $app;
