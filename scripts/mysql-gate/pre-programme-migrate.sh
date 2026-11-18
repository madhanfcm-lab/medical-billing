#!/usr/bin/env bash
# Migrate a throwaway DB to the PRE-PROGRAMME schema: the migrations of git commit bdc8377 (everything up to 2026_12_10_100001),
# extracted into a temporary directory and applied with --path/--realpath. Usage: pre-programme-migrate.sh <db> [commit]
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
gate_env
db="$1"; commit="${2:-bdc8377}"
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
( cd "$GATE_ROOT" && git archive "$commit" database/migrations | tar -x -C "$tmp" )
gate_run "$db" php artisan migrate --force --no-interaction --realpath --path="$tmp/database/migrations"
