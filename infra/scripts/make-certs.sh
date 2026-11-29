#!/usr/bin/env bash
# Generates local development TLS material (never committed; infra/certs/ is git-ignored).
#   dev-ca.{key,crt}        local development certificate authority (10 years)
#   localhost.{key,crt}     nginx certificate: localhost, nginx, 127.0.0.1
#   mysql-server.{key,crt}  MySQL server certificate: mysql
# Idempotent: existing files are kept. Uses openssl only.
set -euo pipefail

DIR="$(cd "$(dirname "$0")/../.." && pwd)/infra/certs"
mkdir -p "$DIR"
cd "$DIR"

if [[ ! -f dev-ca.key ]]; then
  openssl req -x509 -new -nodes -newkey rsa:3072 -sha256 -days 3650 \
    -subj "/CN=ERP-lite Local Development CA" \
    -keyout dev-ca.key -out dev-ca.crt
  echo "created dev CA"
fi

issue() {
  local name="$1" cn="$2" san="$3"
  [[ -f "$name.crt" ]] && return 0
  openssl req -new -nodes -newkey rsa:2048 -sha256 -subj "/CN=$cn" \
    -keyout "$name.key" -out "$name.csr"
  printf 'subjectAltName=%s\nextendedKeyUsage=serverAuth\nkeyUsage=digitalSignature,keyEncipherment\n' "$san" > "$name.ext"
  openssl x509 -req -in "$name.csr" -CA dev-ca.crt -CAkey dev-ca.key -CAcreateserial \
    -days 825 -sha256 -extfile "$name.ext" -out "$name.crt"
  rm -f "$name.csr" "$name.ext"
  echo "created $name certificate"
}

issue localhost localhost "DNS:localhost,DNS:nginx,IP:127.0.0.1"
issue mysql-server mysql "DNS:mysql"

# Development-only keys: containers run as other UIDs (nginx, mysql) and must read them.
chmod 644 localhost.key mysql-server.key
chmod 600 dev-ca.key
