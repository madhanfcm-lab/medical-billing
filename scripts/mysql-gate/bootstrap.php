<?php

// PHPUnit bootstrap for phpunit-mysql-gate.xml: refuse to run unless the connection points at a throwaway gate database.
require __DIR__.'/../../vendor/autoload.php';

$db = getenv('DB_DATABASE') ?: '';
if (getenv('DB_CONNECTION') !== 'mysql' || ! preg_match('/^zz_clinic_gate_\d{14}(_[a-z0-9]+)?$/', $db)) {
    fwrite(STDERR, "REFUSED: DB_DATABASE='{$db}' is not a zz_clinic_gate_<timestamp> database (use scripts/mysql-gate/gate.sh phpunit <db>).\n");
    exit(2);
}
