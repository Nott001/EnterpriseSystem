#!/usr/bin/env bash
# deploy.sh <unpacked release> <release id>: runs as root on the host, started by the SSM document (spec 13 section 5).
set -euo pipefail
umask 022
STAGED="$1"; ID="$2"
[[ "$ID" =~ ^[A-Za-z0-9._-]{1,64}$ ]] || { echo "unsafe release id" >&2; exit 1; }
: "${ERP_PARAM_PREFIX:?}"
# shellcheck source=infra/deploy/lib.sh
. "$STAGED/infra/deploy/lib.sh"

"$STAGED/infra/provision/provision.sh"

NEW="$BASE/releases/$(date -u +%Y%m%dT%H%M%S%N)-$ID"
TMP="$(mktemp -d)"; chmod 700 "$TMP"
LIVE=no
finish() {
  rm -rf "$TMP" "$BASE/candidate"
  if [ "$LIVE" = no ]; then rm -rf "$NEW"; echo "release $ID was not activated" >&2; fi
}
trap finish EXIT

declare -A app deploy
while IFS=$'\t' read -r k v; do app[$k]="$v"; done < <(/usr/local/sbin/erp-params app)
while IFS=$'\t' read -r k v; do deploy[$k]="$v"; done < <(/usr/local/sbin/erp-params deploy)

# Application env file: only the app group, and only values that cannot break out of their quotes.
app[APP_NAME]="${app[APP_NAME]:-OmniProduct}"
app[APP_ENV]=staging
app[APP_DEBUG]=false
app[APP_VERSION]="$ID"
app[APP_URL]="https://${app[APP_DOMAIN]}"
app[MEDIA_CDN]="${app[APP_DOMAIN]}"
app[DB_DATABASE]=erp_preview
app[DB_USERNAME]=app_rw
app[DB_RETENTION_USERNAME]=app_retention
app[DB_SSL_CA]=/etc/pki/erp/rds.pem
app[LOG_CHANNEL]=json
app[LOG_STREAM]=/var/log/erp/laravel.log
app[SESSION_DRIVER]=database
app[CACHE_STORE]=database
app[QUEUE_CONNECTION]=database
app[FILESYSTEM_DISK]=s3
app[AWS_DEFAULT_REGION]=ap-southeast-1
app[MAIL_MAILER]=ses
for k in "${!app[@]}"; do
  [[ "$k" =~ ^[A-Z][A-Z0-9_]*$ && "${app[$k]}" =~ ^[A-Za-z0-9\ ._:/+=,@-]*$ ]] || { echo "parameter $k has unsafe characters" >&2; exit 1; }
  printf '%s="%s"\n' "$k" "${app[$k]}"
done >"$TMP/env"
chmod 600 "$TMP/env"
for k in "${!deploy[@]}"; do
  [[ "${deploy[$k]}" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "parameter $k has unsafe characters" >&2; exit 1; }
done
[[ "${app[DB_PASSWORD]}" =~ ^[A-Za-z0-9]+$ ]] || { echo "DB_PASSWORD has unsafe characters" >&2; exit 1; }
# Spec 12 (ADR 037): the retention job's own database user. Terraform stores its password with the app group.
[[ "${app[DB_RETENTION_PASSWORD]:-}" =~ ^[A-Za-z0-9]+$ ]] || { echo "DB_RETENTION_PASSWORD is missing or unsafe: run terraform apply" >&2; exit 1; }

mkdir "$NEW"
cp -a "$STAGED/." "$NEW/"
chown -R root:root "$NEW"
chmod -R u=rwX,go=rX "$NEW"
rm -rf "$NEW/backend/storage" "$NEW/backend/.env"
CACHE="$NEW/backend/bootstrap/cache"
mkdir -p "$CACHE"

# 1. Database and users. Passwords are set on every deploy, so a rotation in SSM takes effect here.
ADMIN="${ERP_DB_ADMIN_USER:-erp_admin}"
: >"$TMP/my.cnf"; : >"$TMP/app.cnf"; chmod 600 "$TMP/my.cnf" "$TMP/app.cnf"
printf '[client]\nhost=%s\nuser=%s\npassword="%s"\nssl-ca=/etc/pki/erp/rds.pem\nssl-verify-server-cert\n' \
  "${app[DB_HOST]}" "$ADMIN" "${deploy[DB_ADMIN_PASSWORD]}" >"$TMP/my.cnf"
for attempt in $(seq 30); do
  mariadb --defaults-extra-file="$TMP/my.cnf" -e 'SELECT 1' >/dev/null 2>"$TMP/db.err" && break
  [ "$attempt" = 30 ] && { cat "$TMP/db.err" >&2; exit 1; }
  sleep 2
done
mariadb --defaults-extra-file="$TMP/my.cnf" <<SQL
CREATE DATABASE IF NOT EXISTS erp_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS 'app_migrator'@'%' IDENTIFIED BY '${deploy[DB_MIGRATOR_PASSWORD]}' REQUIRE SSL;
CREATE USER IF NOT EXISTS 'app_rw'@'%'       IDENTIFIED BY '${app[DB_PASSWORD]}'             REQUIRE SSL;
CREATE USER IF NOT EXISTS 'app_readonly'@'%' IDENTIFIED BY '${deploy[DB_READONLY_PASSWORD]}' REQUIRE SSL;
CREATE USER IF NOT EXISTS 'app_retention'@'%' IDENTIFIED BY '${app[DB_RETENTION_PASSWORD]}' REQUIRE SSL;
ALTER USER 'app_migrator'@'%' IDENTIFIED BY '${deploy[DB_MIGRATOR_PASSWORD]}' REQUIRE SSL;
ALTER USER 'app_readonly'@'%' IDENTIFIED BY '${deploy[DB_READONLY_PASSWORD]}' REQUIRE SSL;
ALTER USER 'app_retention'@'%' IDENTIFIED BY '${app[DB_RETENTION_PASSWORD]}' REQUIRE SSL;
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW, LOCK TABLES
  ON erp_preview.* TO 'app_migrator'@'%';
SQL

# The live release still uses the old app_rw password, so a rotation keeps both valid. The owner discards the old one
# when the rollback window is over (docs/runbooks/key-rotation.md).
sed -e 's/^user=.*/user=app_rw/' -e "s/^password=.*/password=\"${app[DB_PASSWORD]}\"/" "$TMP/my.cnf" >"$TMP/app.cnf"
if ! mariadb --defaults-extra-file="$TMP/app.cnf" -e 'SELECT 1' >/dev/null 2>&1; then
  mariadb --defaults-extra-file="$TMP/my.cnf" <<<"ALTER USER 'app_rw'@'%' IDENTIFIED BY '${app[DB_PASSWORD]}' RETAIN CURRENT PASSWORD;"
fi

# 2. Migrate, grant and seed as erp-deploy. The release has no env file yet: everything comes from this process
# environment, which the application user cannot read.
chown -R erp-deploy:erp-deploy "$CACHE"
install -d -m 700 -o erp-deploy "$TMP/work" && chmod 711 "$TMP"
for d in framework/cache/data framework/views logs; do install -d -m 700 -o erp-deploy "$TMP/work/$d"; done
artisan() {
  (
    set -a
    # shellcheck disable=SC1091
    . "$TMP/env"
    # shellcheck disable=SC2034 # exported by set -a
    DB_MIGRATOR_USERNAME=app_migrator DB_MIGRATOR_PASSWORD="${deploy[DB_MIGRATOR_PASSWORD]}"
    # shellcheck disable=SC2034
    DB_ADMIN_USERNAME="$ADMIN" MYSQL_ROOT_PASSWORD="${deploy[DB_ADMIN_PASSWORD]}"
    # shellcheck disable=SC2034
    LOG_STREAM=php://stderr LARAVEL_STORAGE_PATH="$TMP/work"
    set +a
    cd "$NEW/backend" && setpriv --reuid=erp-deploy --regid=erp-deploy --clear-groups php artisan "$@" --no-interaction
  )
}
artisan package:discover
artisan migrate --database=migrator --force
artisan db:grants --database=erp_preview
artisan db:seed --database=migrator --force

# 3. Application configuration and caches, then lock the cache: the application cannot change its own config.
ln -s "$BASE/shared/storage" "$NEW/backend/storage"
chown -R erp:erp "$CACHE"
for c in config:cache route:cache event:cache; do
  # shellcheck disable=SC2016 # expanded by the inner shell
  (cd "$NEW/backend" && env -i PATH="$PATH" sh -c 'set -a; . "$1"; set +a; shift; exec setpriv --reuid=erp --regid=erp --clear-groups php artisan "$@"' sh "$TMP/env" "$c" --no-interaction)
done
chown -R root:erp "$CACHE"
find "$CACHE" -type d -exec chmod 750 {} +
find "$CACHE" -type f -exec chmod 440 {} +

# 4. Health check on the new release before anyone uses it.
point "$BASE/candidate" "$NEW"
systemctl reload php-fpm
ready 8081 || { echo "health check failed" >&2; exit 1; }

# 5. Switch. If the live check fails, go straight back.
OLD="$(readlink -f "$BASE/current" 2>/dev/null || true)"
install -m 400 -o erp -g erp "$TMP/env" "$BASE/shared/.env.new" && mv -f "$BASE/shared/.env.new" "$BASE/shared/.env"
go_live "$NEW"
if ! ready 8080; then
  [ -n "$OLD" ] && [ -d "$OLD" ] && go_live "$OLD"
  echo "live check failed; returned to the previous release" >&2
  exit 1
fi
LIVE=yes
systemctl enable --now erp-queue.service erp-scheduler.timer

# 6. Keep the five newest releases, and never remove the live one.
find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d | sort -r | tail -n +6 | while read -r old; do
  [ "$old" = "$(readlink -f "$BASE/current")" ] || rm -rf "$old"
done
echo "release $ID is live"
