#!/usr/bin/env bash
# Provisioning and release test (spec 13): a clean Amazon Linux 2023 container, a throwaway MySQL 8.4 and MinIO, and
# the real nginx, php-fpm and release scripts. AWS, systemd and certbot are stubs. Never touches the dev stack.
# Usage: run-host-test.sh [vendor directory]   (default backend/vendor)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
VENDOR="$(cd "${1:-$ROOT/backend/vendor}" && pwd)"
AL2023=amazonlinux:2023@sha256:edd3297df7d444ab9a7896b763d5305d4bab57d2fb3943e831c1713b97d32d9d
image() { grep -oE "image: $1[^ ]*" "$ROOT/docker-compose.yml" | head -1 | cut -d" " -f2; }
NET="erp-hosttest-$$"
# The Docker VM's disk grows on the host: a full disk stops the engine and every other container with it.
free_mb() { df -Pm "$ROOT" | awk 'NR == 2 {print $4}'; }
echo "host test: $(free_mb) MB free"
[ "$(free_mb)" -ge 8000 ] || { echo "host test needs 8 GB free, found $(free_mb) MB" >&2; exit 2; }
CERTS="$(mktemp -d "$ROOT/.hosttest.XXXXXX")" # in the repository: Docker Desktop shares it
cleanup() {
  [ -z "${DOG:-}" ] || kill "$DOG" 2>/dev/null || true
  docker rm -f "$NET-host" "$NET-db" "$NET-s3" >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
  rm -rf "$CERTS"
}
trap cleanup EXIT
trap 'exit 130' INT TERM
(
  while sleep 2; do
    if [ "$(free_mb)" -lt 5000 ]; then
      echo "host test stopped: less than 5 GB free" >&2
      docker exec "$NET-host" du -xhd3 / 2>/dev/null | sort -h | tail -12 >&2
      docker ps -s --filter "name=$NET" --format '{{.Names}} {{.Size}}' >&2
      docker rm -f "$NET-host" "$NET-db" "$NET-s3" >/dev/null 2>&1
      exit
    fi
  done
) &
DOG=$!

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=db.internal" -addext "subjectAltName=DNS:db.internal" \
  -keyout "$CERTS/key.pem" -out "$CERTS/cert.pem" 2>/dev/null
chmod 644 "$CERTS/key.pem"; chmod 755 "$CERTS"

docker network create "$NET" >/dev/null
docker run -d --name "$NET-db" --network "$NET" --network-alias db.internal --tmpfs /var/lib/mysql:size=400m \
  -v "$CERTS:/certs:ro" -e MYSQL_ROOT_PASSWORD=rootpw-for-test -e MYSQL_ROOT_HOST=% "$(image mysql:8.4)" \
  --ssl-ca=/certs/cert.pem --ssl-cert=/certs/cert.pem --ssl-key=/certs/key.pem --require-secure-transport=ON \
  --performance-schema=OFF --innodb-buffer-pool-size=64M --innodb-redo-log-capacity=16M --skip-log-bin >/dev/null
docker run -d --name "$NET-s3" --network "$NET" --network-alias s3.internal --tmpfs /data \
  -e MINIO_ROOT_USER=testuser -e MINIO_ROOT_PASSWORD=testpassword "$(image cgr.dev/chainguard/minio)" server /data >/dev/null

docker run --rm --name "$NET-host" --memory 1200m --network "$NET" --cap-add NET_ADMIN -e ERP_SWAP_MB=1 \
  -v "$ROOT/infra:/src/infra:ro" -v "$ROOT/backend:/src/backend:ro" -v "$VENDOR:/src/vendor:ro" -v "$CERTS/cert.pem:/src/ca.pem:ro" \
  "$AL2023" bash /src/infra/tests/host-test.sh
