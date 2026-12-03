#!/usr/bin/env bash
# smoke.sh <base URL> [expected version]: checks a live release from the outside (spec 13 section 5, step 5).
set -uo pipefail
URL="${1%/}"; VERSION="${2:-}"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fails=0
want() { if [ "$2" = "$3" ]; then echo "ok    $1"; else echo "FAIL  $1 (expected '$3', got '$2')"; fails=$((fails + 1)); fi; }
get() { curl -s --proto '=https' --max-time 20 -o "$T/body" -D "$T/head" -w '%{http_code}' "$URL$1" || true; }
headers() {
  for h in content-security-policy strict-transport-security x-content-type-options referrer-policy permissions-policy cross-origin-opener-policy; do
    want "$1: one $h header" "$(grep -ci "^$h:" "$T/head")" 1
  done
}
type_is() { want "$1" "$(grep -i '^content-type:' "$T/head" | tail -1 | tr -d '\r' | sed -e 's/^[^:]*: *//' -e 's/;.*//')" "$2"; }

want "health" "$(get /api/v1/health)" 200
headers api
if [ -n "$VERSION" ]; then want "version" "$(jq -r .version "$T/body" 2>/dev/null)" "$VERSION"; fi
want "unknown API route" "$(get /api/v1/no-such-route)" 404
type_is "unknown API route stays problem+json" application/problem+json
want "readiness is hidden" "$(get /api/v1/health/ready)" 404
want "session needs a login" "$(get /api/v1/auth/me)" 401
want "login page" "$(get /login)" 200
type_is "login page is the application" text/html
want "login page has the application root" "$(grep -c 'id="app"' "$T/body")" 1
headers web
script="$(grep -oE '/assets/[A-Za-z0-9_.-]+\.js' "$T/body" | head -1)"
want "application script" "$(get "${script:-/missing.js}")" 200
type_is "application script is JavaScript" "$(grep -ioE '(text|application)/javascript' "$T/head" | head -1 | grep . || echo text/javascript)"
want "missing asset is not the page" "$(get /assets/no-such-file.js | grep -cE '^(403|404)$')" 1
[ "$fails" = 0 ] || { echo "smoke test: $fails failed"; exit 1; }
echo "smoke test: all passed"
