#!/usr/bin/env bash
# Switches back to the release before the live one. Database migrations stay: they are backward compatible for one
# release (expand/contract, 01b section 9).
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=infra/deploy/lib.sh
. "$HERE/lib.sh"
LIVE="$(readlink -f "$BASE/current")"
PREV="$(find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d | sort | awk -v live="$LIVE" '$0 == live {print prev} {prev = $0}')"
[ -n "$PREV" ] || { echo "there is no earlier release" >&2; exit 1; }
go_live "$PREV"
if ! ready 8080; then
  go_live "$LIVE"
  echo "the earlier release is not healthy; staying on $(basename "$LIVE")" >&2
  exit 1
fi
echo "rolled back to $(basename "$PREV")"
