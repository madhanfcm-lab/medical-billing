#!/usr/bin/env bash
# MySQL gate driver. Usage:
#   gate.sh create [suffix]            create a throwaway DB (utf8mb4 / utf8mb4_unicode_ci); prints its name
#   gate.sh migrate <db> [--seed]      migrate (+ RolesAndPermissionsSeeder) on that DB
#   gate.sh artisan <db> <args...>     any artisan command against that DB
#   gate.sh php <db> <file> [args...]  run a PHP script with the connection forced onto that DB
#   gate.sh phpunit <db> [args...]     run phpunit with phpunit-mysql-gate.xml against that DB (DB must be migrated by the tests' RefreshDatabase)
#   gate.sh drop <db>                  drop a DB this tooling created
#   gate.sh list                       list remaining zz_clinic_gate_% databases
#   gate.sh fresh-run <cmd...>         create DB, migrate, run command with GATE_DB exported, ALWAYS drop afterwards
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
gate_env
cmd="${1:-}"; shift || true
case "$cmd" in
    create) gate_create "${1:-}" ;;
    migrate) db="$1"; shift
        gate_run "$db" php artisan migrate --force --no-interaction
        if [[ "${1:-}" == "--seed" ]]; then gate_run "$db" php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction; fi ;;
    artisan) db="$1"; shift; gate_run "$db" php artisan "$@" ;;
    php) db="$1"; shift; gate_run "$db" php "$@" ;;
    phpunit) db="$1"; shift; export GATE_DB_NAME="$db"; gate_run "$db" vendor/bin/phpunit -c phpunit-mysql-gate.xml "$@" ;;
    drop) gate_drop "$1" ;;
    list) gate_mysql "SHOW DATABASES LIKE 'zz\\_clinic\\_gate\\_%'" ;;
    fresh-run) db="$(gate_create)"; export GATE_DB="$db"
        trap 'gate_drop "$db"' EXIT
        gate_run "$db" php artisan migrate --force --no-interaction
        gate_run "$db" php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction
        "$@" ;;
    *) sed -n 2,12p "$0"; exit 1 ;;
esac
