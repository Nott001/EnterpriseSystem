#!/usr/bin/env bash
# Run a command in the php or node container against a git worktree instead of the main checkout.
# Usage: infra/scripts/wt.sh <worktree-dir> <php|node|playwright> <command...>
# The php run uses the worktree's own test schema: ERP_TEST_DB=erp_test_<basename of worktree>.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WT="$(cd "$1" && pwd)"; SERVICE="$2"; shift 2
NAME="$(basename "$WT" | tr -cd 'a-z0-9')"
cd "$ROOT"
case "$SERVICE" in
  php)
    exec docker compose run --rm -T --no-deps \
      -e ERP_TEST_DB="erp_test_${NAME}" \
      -v "$WT/backend:/var/www/backend" -v "$WT/shared:/var/www/shared:ro" \
      -v "$WT/infra/db:/var/www/infra/db:ro" -v "$WT/docs:/var/www/docs:ro" \
      php "$@" ;;
  node|playwright)
    exec docker compose --profile tools run --rm -T --no-deps \
      -v "$WT/frontend:/work/frontend" -v "$WT/shared:/work/shared:ro" \
      "$SERVICE" "$@" ;;
  *) echo "service must be php, node or playwright" >&2; exit 2 ;;
esac
