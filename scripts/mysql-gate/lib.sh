#!/usr/bin/env bash
# Shared safety helpers for the MySQL gate. Source this file; never run it directly.
# Connection details are read from .env ONLY to build the environment of child commands; nothing is written back and the
# password is never printed. Only databases named zz_clinic_gate_<14-digit timestamp>[_suffix] are ever created or dropped.
set -euo pipefail

GATE_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
GATE_REGISTRY="${GATE_REGISTRY:-${TMPDIR:-/tmp}/clinic-gate-created.txt}"
GATE_NAME_RE='^zz_clinic_gate_[0-9]{14}(_[a-z0-9]+)?$'

gate_envval() { grep -E "^$1=" "$GATE_ROOT/.env" | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

gate_env() {
    # The test tooling creates and drops throwaway databases, which the application's own MySQL user may not do: it uses the
    # dedicated GATE_DB_* login (limited to databases named zz_clinic_gate_*), and falls back to DB_* only if that is not set.
    export DB_HOST="$(gate_envval DB_HOST)" DB_PORT="$(gate_envval DB_PORT)" DB_USERNAME="$(gate_envval GATE_DB_USERNAME)"
    export DB_PASSWORD="$(gate_envval GATE_DB_PASSWORD)"
    [[ -n "$DB_USERNAME" ]] || { export DB_USERNAME="$(gate_envval DB_USERNAME)"; export DB_PASSWORD="$(gate_envval DB_PASSWORD)"; }
    export MYSQL_PWD="$DB_PASSWORD" MYSQL_HOST_ARGS="-h$DB_HOST -P$DB_PORT -u$DB_USERNAME"
    export DB_CONNECTION=mysql DB_URL="" APP_ENV=testing CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
    export MAIL_MAILER=array BROADCAST_CONNECTION=null PULSE_ENABLED=false TELESCOPE_ENABLED=false BCRYPT_ROUNDS=4
}

gate_mysql() { # gate_mysql <sql>   (server-level connection, no default database)
    mysql $MYSQL_HOST_ARGS -N -e "$1"
}

gate_check_name() {
    [[ "${1:-}" =~ $GATE_NAME_RE ]] || { echo "REFUSED: '${1:-}' is not a zz_clinic_gate_<timestamp> database name" >&2; exit 2; }
}

# create a throwaway database, record it, print its name
gate_create() {
    local suffix="${1:-}" name
    name="zz_clinic_gate_$(date +%Y%m%d%H%M%S)${suffix:+_$suffix}"
    gate_check_name "$name"
    if [[ -n "$(gate_mysql "SHOW DATABASES LIKE '$name'")" ]]; then echo "REFUSED: $name already exists" >&2; exit 2; fi
    gate_mysql "CREATE DATABASE \`$name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" >&2
    echo "$name" >> "$GATE_REGISTRY"
    echo "$name"
}

# drop a database only if it matches the pattern AND this tooling created it (registry) AND it still exists with that exact name
gate_drop() {
    local name="$1"
    gate_check_name "$name"
    grep -qx "$name" "$GATE_REGISTRY" 2>/dev/null || { echo "REFUSED: $name was not created by this tooling" >&2; exit 2; }
    [[ "$(gate_mysql "SHOW DATABASES LIKE '$name'")" == "$name" ]] || { echo "$name does not exist (already dropped)" >&2; return 0; }
    gate_mysql "DROP DATABASE \`$name\`" >&2
    echo "dropped $name" >&2
}

# run a command with the connection forced onto a throwaway database; prints SELECT DATABASE() before and after
gate_run() { # gate_run <db> <cmd...>
    local db="$1"; shift
    gate_check_name "$db"
    export DB_DATABASE="$db"
    echo "[identity before] SELECT DATABASE() = $(mysql $MYSQL_HOST_ARGS -N -D "$db" -e 'SELECT DATABASE()')" >&2
    ( cd "$GATE_ROOT" && "$@" )
    local rc=$?
    echo "[identity after]  SELECT DATABASE() = $(mysql $MYSQL_HOST_ARGS -N -D "$db" -e 'SELECT DATABASE()')" >&2
    return $rc
}
