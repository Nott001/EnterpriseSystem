#!/usr/bin/env bash
# Plants two forbidden imports, proves the arch test and Deptrac both fail, then removes them.
set -uo pipefail
cd "$(dirname "$0")/../.."
PURITY=backend/modules/Shared/Domain/Canary.php
CROSS=backend/modules/Audit/Domain/Canary.php
cleanup() { rm -f "$PURITY" "$CROSS"; }
trap cleanup EXIT

cat > "$PURITY" <<'PHP'
<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Illuminate\Support\Str;

final class Canary
{
    public function x(): string
    {
        return Str::lower('X');
    }
}
PHP

cat > "$CROSS" <<'PHP'
<?php

declare(strict_types=1);

namespace Modules\Audit\Domain;

use Modules\Settings\Infrastructure\DatabaseSettingsStore;

final class Canary
{
    public function __construct(private readonly DatabaseSettingsStore $store) {}
}
PHP

sleep 3
status=0
strip() { sed 's/\x1b\[[0-9;]*m//g'; }

out="$(docker compose exec -T php ./vendor/bin/pest tests/Architecture/DomainPurityTest.php 2>&1 | strip)"
if grep -q "Expecting 'Modules\\\\Shared\\\\Domain' not to use 'Illuminate'" <<<"$out"; then
  echo "arch test failed as expected: $(grep -m1 -o 'Expecting.*' <<<"$out")"
else
  echo "arch test did not report the forbidden import: canary FAILED"; status=1
fi

out="$(docker compose exec -T php ./vendor/bin/deptrac analyse --no-progress --no-cache 2>&1 | strip)"
if grep -q 'DatabaseSettingsStore' <<<"$out" && ! grep -qE 'Violations +0\b' <<<"$out"; then
  echo "deptrac failed as expected: Audit domain depends on Settings infrastructure"
else
  echo "deptrac did not report the cross-module import: canary FAILED"; status=1
fi
exit $status
