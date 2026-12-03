#!/usr/bin/env bash
# Runs inside the container started by run-host-test.sh.
set -uo pipefail
fails=0
# Disk use per section: the runner disk is shared with Docker.
section() { echo "== $1 ($(df -Pm / | awk 'NR == 2 {print $4}') MB free)"; }
ok() { printf 'ok    %s\n' "$1"; }
bad() { printf 'FAIL  %s\n' "$1"; fails=$((fails + 1)); }
check() { local n="$1"; shift; if "$@" >/tmp/check.out 2>&1; then ok "$n"; else bad "$n"; tail -15 /tmp/check.out; fi; }
refute() { local n="$1"; shift; if "$@" >/tmp/check.out 2>&1; then bad "$n"; else ok "$n"; fi; }
is() { if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (expected '$3', got '$2')"; fi; }

# fixture secrets are random per run, so nothing here looks like a real credential.
r() { head -c 64 /dev/urandom | sha256sum | cut -c1-40; }
mkdir -p /stub/params/{app,deploy,host} /opt/stubs
cp /src/infra/tests/stubs/* /opt/stubs/ && chmod +x /opt/stubs/*
export PATH="/opt/stubs:$PATH" ERP_PARAM_PREFIX=/app/preview ERP_ARTIFACTS=artifacts ERP_TEST_CA=/src/ca.pem
p() { printf '%s\n' "$2" >"/stub/params/$1"; }
VERIFY="$(r)"
p app/APP_DOMAIN erp.example.com; p app/MAIL_FROM_ADDRESS no-reply@example.com; p app/DB_HOST db.internal
p app/AWS_BUCKET media; p app/AWS_BACKUPS_BUCKET backups; p app/AWS_EXPORTS_BUCKET exports
p app/DB_PASSWORD "$(r)"; p app/DB_RETENTION_PASSWORD "$(r)"; p app/BLIND_INDEX_KEY "$(r)"; p app/APP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
p app/AWS_ENDPOINT http://s3.internal:9000; p app/AWS_USE_PATH_STYLE_ENDPOINT true
p deploy/DB_ADMIN_PASSWORD rootpw-for-test; p deploy/DB_MIGRATOR_PASSWORD "$(r)"; p deploy/DB_READONLY_PASSWORD "$(r)"
p host/ORIGIN_VERIFY_SECRET "$VERIFY"; p host/ORIGIN_DOMAIN origin.erp.example.com
p host/RUNTIME_ROLE_ARN arn:aws:iam::111122223333:role/erp-preview-runtime; p host/ACME_EMAIL a@example.com; p host/ENV_NAME preview
export ERP_DB_ADMIN_USER=root # RDS uses erp_admin

section "provisioning"
dnf -q -y install openssl procps-ng jq tar gzip util-linux findutils >/dev/null 2>&1
check "provisions a clean host" /src/infra/provision/provision.sh
check "provisions again without changes failing" /src/infra/provision/provision.sh
check "nginx config" nginx -t
# A t3 host has a 64-byte default, which cannot hold the origin secret; the test machine may have a larger one.
check "map hash size does not depend on the CPU" grep -qE '^ *map_hash_bucket_size 128;' /etc/nginx/nginx.conf
check "php-fpm config" php-fpm -t
for e in gd intl mbstring pdo_mysql bcmath sodium zip pcntl "Zend OPcache" xml; do check "extension $e" bash -c "php -m | grep -qix '$e'"; done
check "PHP 8.4" bash -c "php -r 'exit(PHP_MAJOR_VERSION.PHP_MINOR_VERSION===\"84\"?0:1);'"
check "no sshd" bash -c '! rpm -q openssh-server || grep -q "disable --now sshd" /stub/systemctl.log'
check "firewall rules parse" nft -c -f /etc/nftables/erp.nft
check "the firewall blocks the application user from instance metadata" grep -qE 'skuid != 0 ip daddr 169\.254\.169\.254 .*reject' /etc/nftables/erp.nft
check "shell-free web pool" bash -c 'php-fpm -tt 2>&1 | grep -E "disable_functions.*exec.*proc_open"'
is "runtime credentials are group-readable only" "$(stat -c '%a %U:%G' /run/erp/aws-credentials)" "440 root:erp"

section "releases"
make_release() { # id [version dir to overlay]
  local d; d="$(mktemp -d)"
  mkdir -p "$d/backend"
  tar -C /src/backend --exclude=./vendor --exclude=./storage/logs --exclude=./.env --exclude=./tests -cf - . | tar -C "$d/backend" -xf -
  rm -f "$d/backend/bootstrap/cache/"*.php
  # The autoloader must be a real copy, because Composer finds the application relative to it. Packages stay links:
  # a full copy for every release would need several gigabytes. Their one copy is inside PHP's open_basedir.
  mkdir "$d/backend/vendor"
  ln -s /srv/app/test-vendor/* "$d/backend/vendor/"
  rm "$d/backend/vendor/composer" "$d/backend/vendor/autoload.php"
  cp -r /src/vendor/composer /src/vendor/autoload.php "$d/backend/vendor/"
  # Same contents as a real release (deploy.yml): Terraform's provider cache alone is over a gigabyte in CI.
  tar -C /src -cf - --exclude=infra/terraform --exclude=infra/tests --exclude=infra/certs infra | tar -C "$d" -xf -
  echo "$d"
}
current() { readlink -f /srv/app/current 2>/dev/null; }
mig() { mariadb -h db.internal -u root -prootpw-for-test --ssl-ca=/src/ca.pem erp_preview -N -e "$1"; }
for _ in $(seq 60); do mariadb -h db.internal -uroot -prootpw-for-test --ssl-ca=/src/ca.pem -e 'select 1' >/dev/null 2>&1 && break; sleep 2; done
# The buckets, made with the S3 API of the stand-in.
# shellcheck disable=SC2016 # PHP, not shell
AWS_ACCESS_KEY_ID=testuser AWS_SECRET_ACCESS_KEY=testpassword php -r '
require "/src/vendor/autoload.php"; $c=new Aws\S3\S3Client(["region"=>"ap-southeast-1","version"=>"latest","endpoint"=>"http://s3.internal:9000","use_path_style_endpoint"=>true]);
foreach(["media","backups","exports"] as $b) $c->createBucket(["Bucket"=>$b]);' || bad "buckets"

cp -r /src/vendor /srv/app/test-vendor
A="$(make_release)"
check "first deploy" "$A/infra/deploy/deploy.sh" "$A" v0.1.0
first="$(current)"
check "current points at the release" test -f "$first/backend/artisan"
# Most checks below ask that something is refused, which proves nothing without a running release.
[ "$fails" = 0 ] || { echo "host test: stopped, no release to test"; exit 1; }
is "env file mode and owner" "$(stat -c '%a %U' /srv/app/shared/.env)" "400 erp"
refute "env file has no privileged database credentials" grep -qE 'MIGRATOR|ADMIN|ROOT_PASSWORD|READONLY' /srv/app/shared/.env
refute "config cache has no migrator or root password" grep -rqF -e "$(cat /stub/params/deploy/DB_MIGRATOR_PASSWORD)" -e rootpw-for-test "$first/backend/bootstrap/cache"
refute "the application user cannot write its own code" runuser -u erp -- test -w "$first/backend/app"
refute "the application user cannot write the cached config" runuser -u erp -- test -w "$first/backend/bootstrap/cache/config.php"
refute "other users cannot read the cached config" runuser -u nobody -- cat "$first/backend/bootstrap/cache/config.php"
is "migrations ran" "$(mig 'select count(*)>10 from migrations')" 1
is "reference data seeded" "$(mig 'select count(*)>5 from iam_roles')" 1
refute "app_rw cannot update the audit log (LOG-01)" mariadb -h db.internal -u app_rw -p"$(cat /stub/params/app/DB_PASSWORD)" --ssl-ca=/src/ca.pem erp_preview -e 'update aud_logs set reason=1'
refute "app_rw cannot drop tables" mariadb -h db.internal -u app_rw -p"$(cat /stub/params/app/DB_PASSWORD)" --ssl-ca=/src/ca.pem erp_preview -e 'drop table sessions'
refute "app_migrator cannot grant" mariadb -h db.internal -u app_migrator -p"$(cat /stub/params/deploy/DB_MIGRATOR_PASSWORD)" --ssl-ca=/src/ca.pem -e "grant select on erp_preview.* to 'app_readonly'@'%'"
refute "a connection without TLS is refused" mariadb -h db.internal -u app_rw -p"$(cat /stub/params/app/DB_PASSWORD)" --skip-ssl erp_preview -e 'select 1'

# A compromised application must not turn root's own housekeeping against the host.
refute "the application user cannot swap log files" runuser -u erp -- test -w /var/log/erp
check "the application user can write its log" runuser -u erp -- test -w /var/log/erp/laravel.log
refute "no readable secret file during a release" grep -qvE '^[0-7]00 ' /stub/secret-modes
check "secret files were looked at" test -s /stub/secret-modes
mkdir /victim
runuser -u erp -- sh -c 'cd /srv/app/shared/storage/app && mv private private.old && ln -s /victim private'
/src/infra/provision/provision.sh >/dev/null 2>&1
is "provisioning does not follow the application's links" "$(stat -c %U /victim)" root
runuser -u erp -- sh -c 'cd /srv/app/shared/storage/app && rm private && mv private.old private'

section "edge"
code() { curl -sk -o /tmp/body -D /tmp/head -w '%{http_code}' --resolve erp.example.com:443:127.0.0.1 "$@"; }
V=(-H "X-Origin-Verify: $VERIFY" -H 'CloudFront-Viewer-Address: 203.0.113.9:4711')
is "rejects without the origin secret" "$(code https://erp.example.com/api/v1/health)" 403
is "rejects a wrong origin secret" "$(code -H 'X-Origin-Verify: nope' -H 'CloudFront-Viewer-Address: 203.0.113.9:1' https://erp.example.com/api/v1/health)" 403
is "rejects a missing viewer address" "$(code -H "X-Origin-Verify: $VERIFY" https://erp.example.com/api/v1/health)" 403
is "health through the front door" "$(code "${V[@]}" https://erp.example.com/api/v1/health)" 200
check "version is the release" grep -q 'v0.1.0' /tmp/body
for h in content-security-policy strict-transport-security x-content-type-options referrer-policy permissions-policy cross-origin-opener-policy; do
  is "one $h header" "$(grep -ci "^$h:" /tmp/head)" 1
done
refute "no version banners" grep -qiE '^(x-powered-by:|server: nginx/)' /tmp/head
is "unknown API route stays a JSON 404" "$(code "${V[@]}" https://erp.example.com/api/v1/nope)" 404
check "as problem+json" grep -qi 'application/problem+json' /tmp/head
is "readiness is hidden from viewers" "$(code "${V[@]}" https://erp.example.com/api/v1/health/ready)" 404
is "even with a spoofed forwarded address" "$(code "${V[@]}" -H 'X-Forwarded-For: 127.0.0.1' https://erp.example.com/api/v1/health/ready)" 404
is "IPv6 viewer address" "$(code -H "X-Origin-Verify: $VERIFY" -H 'CloudFront-Viewer-Address: 2001:db8::1:4711' https://erp.example.com/api/v1/health)" 200
is "readiness on loopback (DB and S3 with runtime credentials)" "$(curl -s -o /tmp/body -w '%{http_code}' http://127.0.0.1:8080/api/v1/health/ready)" 200
is "only the front controller runs" "$(code "${V[@]}" https://erp.example.com/index.php)" 404
is "no dotfiles" "$(code "${V[@]}" https://erp.example.com/.env)" 404
head -c 2000000 /dev/zero >/tmp/big
is "1 MB body limit" "$(code "${V[@]}" -X POST -H 'Content-Type: application/json' --data-binary @/tmp/big https://erp.example.com/api/v1/auth/login)" 413
is "wrong host is refused" "$(curl -sk -o /dev/null -w '%{http_code}' --resolve other.example.com:443:127.0.0.1 "${V[@]}" https://other.example.com/api/v1/health)" 000
curl -sk --resolve erp.example.com:443:127.0.0.1 "${V[@]}" 'https://erp.example.com/api/v1/health?reason=private-words' >/dev/null
refute "access log has no query strings (LOG-04)" grep -q private-words /var/log/nginx/access.log
check "access log is JSON" bash -c 'tail -1 /var/log/nginx/access.log | jq -e .status'
many=0; for _ in $(seq 60); do [ "$(code "${V[@]}" -X POST -H 'Content-Type: application/json' -d '{}' https://erp.example.com/api/v1/auth/login)" = 429 ] && many=1; done
is "login is rate limited at the edge" "$many" 1
gets=0; for _ in $(seq 60); do [ "$(code "${V[@]}" https://erp.example.com/api/v1/auth/me)" = 429 ] && grep -q EDGE /tmp/body && gets=1; done
is "reading the session is not limited by the login rule" "$gets" 0
# The upload locations must match the local template, or uploads break only in the cloud.
norm() { grep -E '^ *location .*/(logo|photo|image)' "$1" | tr -d ' {' | sort; }
is "upload limits match the local nginx template" "$(norm /src/infra/provision/nginx/erp.conf.tmpl)" "$(norm /src/infra/nginx/templates/default.conf.template)"

section "failure and rollback"
B="$(make_release)"
check "second deploy" "$B/infra/deploy/deploy.sh" "$B" v0.2.0
second="$(current)"
refute "second differs from first" test "$first" = "$second"
check "queue workers restarted" bash -c 'grep -q "restart erp-queue" /stub/systemctl.log'
C="$(make_release)"
cat >"$C/backend/modules/Audit/Database/Migrations/2099_01_01_000001_audit_broken.php" <<'PHP'
<?php
return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new RuntimeException('broken'); } };
PHP
refute "a failed migration fails the deploy" "$C/infra/deploy/deploy.sh" "$C" v0.3.0
is "and leaves the live release alone" "$(current)" "$second"
D="$(make_release)"; echo '<?php http_response_code(500); echo "x";' >"$D/backend/public/index.php"
refute "a failed health check fails the deploy" "$D/infra/deploy/deploy.sh" "$D" v0.4.0
is "and leaves the live release alone (health)" "$(current)" "$second"
check "failed releases are removed" bash -c '! ls /srv/app/releases | grep -qE "v0.3.0|v0.4.0"'
refute "rejects an unsafe release id" "$D/infra/deploy/deploy.sh" "$D" 'x;id'
p app/EVIL 'a"
INJECTED=1'
F="$(make_release)"
refute "rejects a parameter that would break out of the env file" "$F/infra/deploy/deploy.sh" "$F" v0.5.0
rm /stub/params/app/EVIL
start=$(date +%s)
check "rollback" /srv/app/current/infra/deploy/rollback.sh
is "returns to the first release" "$(current)" "$first"
code "${V[@]}" https://erp.example.com/api/v1/health >/dev/null
check "and serves it" grep -q v0.1.0 /tmp/body
check "in under five minutes" test $(($(date +%s) - start)) -lt 300
for i in 1 2 3 4 5; do G="$(make_release)"; "$G/infra/deploy/deploy.sh" "$G" "v1.0.$i" >/tmp/d.out 2>&1 || { bad "deploy v1.0.$i"; tail -5 /tmp/d.out; }; done
is "keeps five releases" "$(find /srv/app/releases -mindepth 1 -maxdepth 1 | wc -l)" 5

section "password rotation and jobs"
p app/DB_PASSWORD "$(r)"; p deploy/DB_MIGRATOR_PASSWORD "$(r)"
H="$(make_release)"; check "deploy applies rotated passwords" "$H/infra/deploy/deploy.sh" "$H" v1.1.0
check "daily dump" /usr/local/sbin/erp-job dump /usr/local/sbin/erp-dump
check "dump is a gzip with the tables" bash -c 'gzip -dc /stub/uploaded | grep -q "CREATE TABLE .hr_employees"'
check "and is complete" bash -c 'gzip -dc /stub/uploaded | tail -1 | grep -q "Dump completed"'
refute "a failing job fails" /usr/local/sbin/erp-job probe false
check "and is logged for the alarm" bash -c 'tail -1 /var/log/erp/jobs.log | jq -e ".job==\"probe\" and .result==\"failed\""'
check "audit export reaches the backups bucket with runtime credentials" runuser -u erp -- env AWS_SHARED_CREDENTIALS_FILE=/run/erp/aws-credentials php /srv/app/current/backend/artisan audit:export
# The command of docs/runbooks/restore.md: another database, without the cached configuration.
# shellcheck disable=SC2016 # expanded by the inner shell
drill='set -a; . /srv/app/shared/.env; DB_HOST="$1"; APP_CONFIG_CACHE=/nonexistent/config.php; set +a; php /srv/app/current/backend/artisan audit:verify'
check "restore drill: audit chain of a chosen database" runuser -u erp -- bash -c "$drill" sh db.internal
refute "restore drill: the chosen database is the one that is read" runuser -u erp -- bash -c "$drill" sh nowhere.internal
refute "no secret in any log" grep -rqF -e rootpw-for-test -e "$(cat /stub/params/app/DB_PASSWORD)" -e "$VERIFY" /var/log /tmp/d.out

section "edge: cloudflare (ADR 036)"
# The SPA and two media objects in the S3 stand-in; anonymous reads stand in for the gateway endpoint condition.
# shellcheck disable=SC2016 # PHP, not shell
AWS_ACCESS_KEY_ID=testuser AWS_SECRET_ACCESS_KEY=testpassword php -r '
require "/src/vendor/autoload.php"; $c=new Aws\S3\S3Client(["region"=>"ap-southeast-1","version"=>"latest","endpoint"=>"http://s3.internal:9000","use_path_style_endpoint"=>true]);
$c->createBucket(["Bucket"=>"web"]);
$c->putObject(["Bucket"=>"web","Key"=>"index.html","Body"=>"<!doctype html><div id=\"app\"></div><script src=\"/assets/app-1.js\"></script>","ContentType"=>"text/html","CacheControl"=>"no-cache"]);
$c->putObject(["Bucket"=>"web","Key"=>"assets/app-1.js","Body"=>"console.log(1)","ContentType"=>"text/javascript"]);
$c->putObject(["Bucket"=>"media","Key"=>"media/products/p.png","Body"=>"png","ContentType"=>"image/png"]);
$c->putObject(["Bucket"=>"media","Key"=>"media/employees/e.png","Body"=>"secret-face","ContentType"=>"image/png"]);
$read=fn($b,$prefix)=>json_encode(["Version"=>"2012-10-17","Statement"=>[["Effect"=>"Allow","Principal"=>["AWS"=>["*"]],"Action"=>["s3:GetObject"],"Resource"=>["arn:aws:s3:::$b/$prefix"]]]]);
$c->putBucketPolicy(["Bucket"=>"web","Policy"=>$read("web","*")]);
$c->putBucketPolicy(["Bucket"=>"media","Policy"=>$read("media","media/products/*")]);' || bad "web and media objects"
p host/EDGE cloudflare; p host/WEB_ORIGIN http://s3.internal:9000/web; p host/MEDIA_ORIGIN http://s3.internal:9000/media
check "provisions for Cloudflare" /src/infra/provision/provision.sh
check "nginx config (Cloudflare)" nginx -t
check "the certificate also names the application" bash -c 'openssl x509 -noout -in /etc/letsencrypt/live/origin.erp.example.com/fullchain.pem -checkhost erp.example.com | grep -q "does match"'
CF=(-H "X-Origin-Verify: $VERIFY" -H 'CF-Connecting-IP: 203.0.113.9')
is "API through Cloudflare" "$(code "${CF[@]}" https://erp.example.com/api/v1/health)" 200
is "rejects Cloudflare without the origin secret" "$(code -H 'CF-Connecting-IP: 203.0.113.9' https://erp.example.com/api/v1/health)" 403
is "rejects a missing client address" "$(code -H "X-Origin-Verify: $VERIFY" https://erp.example.com/api/v1/health)" 403
is "ignores CloudFront's header behind Cloudflare" "$(code -H "X-Origin-Verify: $VERIFY" -H 'CloudFront-Viewer-Address: 203.0.113.9:1' https://erp.example.com/api/v1/health)" 403
is "IPv6 client address" "$(code -H "X-Origin-Verify: $VERIFY" -H 'CF-Connecting-IP: 2001:db8::1' https://erp.example.com/api/v1/health)" 200
is "rejects the SPA without the origin secret" "$(code -H 'CF-Connecting-IP: 203.0.113.9' https://erp.example.com/)" 403
is "SPA shell" "$(code "${CF[@]}" https://erp.example.com/)" 200
check "is the application page" grep -q 'id="app"' /tmp/body
for h in content-security-policy strict-transport-security x-content-type-options referrer-policy permissions-policy cross-origin-opener-policy x-robots-tag; do
  is "SPA: one $h header" "$(grep -ci "^$h:" /tmp/head)" 1
done
refute "no S3 headers" grep -qi '^x-amz-' /tmp/head
is "client route loads the shell" "$(code "${CF[@]}" https://erp.example.com/employees/new)" 200
check "with the application page" grep -q 'id="app"' /tmp/body
is "asset" "$(code "${CF[@]}" https://erp.example.com/assets/app-1.js)" 200
check "as JavaScript" grep -qi '^content-type: text/javascript' /tmp/head
is "missing asset is a 404, not the page" "$(code "${CF[@]}" https://erp.example.com/assets/nope.js)" 404
is "product image" "$(code "${CF[@]}" https://erp.example.com/media/products/p.png)" 200
is "employee photos stay private" "$(code "${CF[@]}" https://erp.example.com/media/employees/e.png)" 404
refute "and are not leaked" grep -q secret-face /tmp/body
is "no writes to the buckets" "$(code "${CF[@]}" -X PUT --data x https://erp.example.com/assets/x.js)" 404
is "unknown API route stays a JSON 404 (Cloudflare)" "$(code "${CF[@]}" https://erp.example.com/api/v1/nope)" 404
check "as problem+json (Cloudflare)" grep -qi 'application/problem+json' /tmp/head
many=0; for _ in $(seq 60); do [ "$(code "${CF[@]}" -X POST -H 'Content-Type: application/json' -d '{}' https://erp.example.com/api/v1/auth/login)" = 429 ] && many=1; done
is "login is rate limited by client address (Cloudflare)" "$many" 1
refute "no origin secret in any log (Cloudflare)" grep -rqF -e "$VERIFY" /var/log

echo; if [ "$fails" = 0 ]; then echo "host test: all passed"; else echo "host test: $fails failed"; exit 1; fi
