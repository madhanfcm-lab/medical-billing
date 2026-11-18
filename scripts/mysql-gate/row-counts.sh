#!/usr/bin/env bash
# row-counts.sh <db>: "table<TAB>count" for every base table (exact COUNT(*)), sorted; used to prove row counts are unchanged.
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"; gate_env
db="$1"; gate_check_name "$db"
for t in $(mysql $MYSQL_HOST_ARGS -N -D "$db" -e "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type='BASE TABLE' ORDER BY 1"); do
    printf '%s\t%s\n' "$t" "$(mysql $MYSQL_HOST_ARGS -N -D "$db" -e "SELECT COUNT(*) FROM \`$t\`")"
done
