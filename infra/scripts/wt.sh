#!/usr/bin/env bash
# Run a command in the php or node container against a git worktree instead of the main checkout.
# Usage: infra/scripts/wt.sh <worktree-dir> <php|node|playwright> <command...>
#        infra/scripts/wt.sh <worktree-dir> e2e [playwright args...]
#   e2e builds the worktree's SPA with the gallery, serves it from a temporary nginx container
#   (erp-nginx-wt-<name>, same config and headers as the real one) and runs Playwright against it.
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
  e2e)
    build_log="$(mktemp)"
    if ! docker compose --profile tools run --rm -T --no-deps \
      -v "$WT/frontend:/work/frontend" -v "$WT/shared:/work/shared:ro" \
      node sh -c "VITE_ENABLE_GALLERY=true npm run build" >"$build_log" 2>&1; then
      cat "$build_log" >&2
      rm -f "$build_log"
      exit 1
    fi
    rm -f "$build_log"
    CN="erp-nginx-wt-${NAME}"
    docker rm -f "$CN" >/dev/null 2>&1 || true
    docker compose run -d --no-deps --name "$CN" -v "$WT/frontend/dist:/var/www/frontend/dist:ro" nginx >/dev/null
    sleep 2
    status=0
    docker compose --profile tools run --rm -T --no-deps -e E2E_BASE_URL="https://$CN" \
      -v "$WT/frontend:/work/frontend" -v "$WT/shared:/work/shared:ro" \
      playwright npx playwright test "$@" || status=$?
    docker rm -f "$CN" >/dev/null 2>&1 || true
    exit $status ;;
  *) echo "service must be php, node, playwright or e2e" >&2; exit 2 ;;
esac
