#!/usr/bin/env bash
# Real parallel-process checks against a throwaway DB: concurrency.sh <db> [rounds] [scenario i|ii|iii|iv|v]
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"; gate_env
gate_run "$1" php scripts/mysql-gate/concurrency/run.php "${2:-3}" "${3:-}"
