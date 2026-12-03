#!/usr/bin/env bash
# Configures an Amazon Linux 2023 host (spec 13 section 4). Idempotent: runs on every deploy.
set -euo pipefail
umask 022
SRC="$(cd "$(dirname "$0")" && pwd)"
: "${ERP_PARAM_PREFIX:?}"

dnf -q -y install nginx php8.4-fpm php8.4-cli php8.4-gd php8.4-intl php8.4-mbstring php8.4-mysqlnd php8.4-opcache \
  php8.4-bcmath php8.4-sodium php8.4-xml php8.4-zip php8.4-process mariadb114 certbot nftables jq logrotate chrony \
  amazon-cloudwatch-agent dnf-automatic awscli-2 util-linux openssl findutils tar gzip procps-ng >/dev/null

getent group erp >/dev/null || groupadd --system erp
# erp runs the application. erp-deploy runs migrations, so their credentials sit in a process erp cannot inspect.
id erp >/dev/null 2>&1 || useradd --system --gid erp --home-dir /srv/app --no-create-home --shell /sbin/nologin erp
id erp-deploy >/dev/null 2>&1 || useradd --system --user-group --home-dir /nonexistent --no-create-home --shell /sbin/nologin erp-deploy

install -d -m 755 /srv/app /srv/app/releases /etc/erp /etc/pki/erp /etc/nftables
install -d -m 750 -o root -g erp /srv/app/shared
# The application owns what is inside, so root must not create or chown there: it would follow a planted link.
install -d -m 750 -o erp -g erp /srv/app/shared/storage
for d in app/private framework/cache/data framework/sessions framework/views logs; do
  setpriv --reuid=erp --regid=erp --clear-groups mkdir -p -m 750 "/srv/app/shared/storage/$d" || true
done
# Root writes logs here too, so the application may write its file but not replace one.
install -d -m 750 -o root -g erp /var/log/erp
touch /var/log/erp/laravel.log /var/log/erp/jobs.log
chown erp:erp /var/log/erp/laravel.log && chmod 640 /var/log/erp/laravel.log /var/log/erp/jobs.log

install -m 750 "$SRC"/bin/* /usr/local/sbin/
printf '%s\n' "$ERP_PARAM_PREFIX" >/etc/erp/param-prefix
declare -A host app
while IFS=$'\t' read -r k v; do host[$k]="$v"; done < <(/usr/local/sbin/erp-params host)
while IFS=$'\t' read -r k v; do app[$k]="$v"; done < <(/usr/local/sbin/erp-params app)
[[ "${host[ORIGIN_VERIFY_SECRET]}" =~ ^[A-Za-z0-9]{32,}$ && "${app[APP_DOMAIN]}" =~ ^[a-z0-9.-]+$ ]]
[[ "${host[ORIGIN_DOMAIN]}" =~ ^[a-z0-9.-]+$ && "${host[ENV_NAME]}" =~ ^[a-z]+$ ]]
# ADR 035: CloudFront or Cloudflare in front. With Cloudflare, nginx reads the SPA and product images from S3 itself.
EDGE="${host[EDGE]:-cloudfront}"
[[ "$EDGE" =~ ^(cloudfront|cloudflare)$ ]]
WEB_ORIGIN="" MEDIA_ORIGIN="" RESOLVER=""
if [ "$EDGE" = cloudflare ]; then
  WEB_ORIGIN="${host[WEB_ORIGIN]}" MEDIA_ORIGIN="${host[MEDIA_ORIGIN]}"
  RESOLVER="$(awk '$1 == "nameserver" {print $2; exit}' /etc/resolv.conf)"
  [[ "$WEB_ORIGIN" =~ ^https?://[a-z0-9.:-]+(/[a-z0-9-]+)?$ && "$MEDIA_ORIGIN" =~ ^https?://[a-z0-9.:-]+(/[a-z0-9-]+)?$ ]]
  [[ "$RESOLVER" =~ ^[0-9.]+$ ]]
fi
printf '%s\n' "${host[RUNTIME_ROLE_ARN]}" >/etc/erp/runtime-role

render() { # template target mode
  local tmp; tmp="$(mktemp)"
  # shellcheck disable=SC2016 # PHP, not shell
  ORIGIN_VERIFY="${host[ORIGIN_VERIFY_SECRET]}" APP_DOMAIN="${app[APP_DOMAIN]}" ORIGIN_DOMAIN="${host[ORIGIN_DOMAIN]}" ENV="${host[ENV_NAME]}" \
    WEB_ORIGIN="$WEB_ORIGIN" MEDIA_ORIGIN="$MEDIA_ORIGIN" RESOLVER="$RESOLVER" \
    php -r '$s = file_get_contents($argv[1]); foreach (["ORIGIN_VERIFY", "APP_DOMAIN", "ORIGIN_DOMAIN", "ENV", "WEB_ORIGIN", "MEDIA_ORIGIN", "RESOLVER"] as $k) { $s = str_replace("@$k@", getenv($k), $s); } echo $s;' "$1" >"$tmp"
  install -m "$3" "$tmp" "$2"; rm -f "$tmp"
}

# RDS certificate authority (CRY-01). The test passes its own.
if [ -n "${ERP_TEST_CA:-}" ]; then
  install -m 644 "$ERP_TEST_CA" /etc/pki/erp/rds.pem
else
  curl --fail --silent --show-error --max-time 30 -o /etc/pki/erp/rds.pem.new https://truststore.pki.rds.amazonaws.com/ap-southeast-1/ap-southeast-1-bundle.pem
  openssl x509 -noout -in /etc/pki/erp/rds.pem.new
  mv -f /etc/pki/erp/rds.pem.new /etc/pki/erp/rds.pem
fi

install -m 644 "$SRC/nftables.nft" /etc/nftables/erp.nft
nft -f /etc/nftables/erp.nft

# No SSH (INF-02): administration is Session Manager only.
systemctl disable --now sshd.service sshd.socket >/dev/null 2>&1 || true

if [ ! -f /swapfile ]; then
  dd if=/dev/zero of=/swapfile bs=1M count="${ERP_SWAP_MB:-1536}" status=none
  chmod 600 /swapfile
  mkswap /swapfile >/dev/null
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
fi
swapon /swapfile 2>/dev/null || true

sed -i -e 's/^upgrade_type *=.*/upgrade_type = security/' -e 's/^apply_updates *=.*/apply_updates = yes/' /etc/dnf/automatic.conf

install -m 644 "$SRC/php/zz-erp.ini" /etc/php.d/zz-erp.ini
rm -f /etc/php-fpm.d/www.conf /etc/nginx/conf.d/php-fpm.conf /etc/nginx/default.d/php.conf
install -m 644 "$SRC/php/erp-pool.conf" /etc/php-fpm.d/erp.conf
install -m 644 "$SRC/nginx/nginx.conf" /etc/nginx/nginx.conf
install -m 644 "$SRC/nginx/erp-fastcgi.inc" /etc/nginx/erp-fastcgi.inc
render "$SRC/nginx/erp-headers.inc.tmpl" /etc/nginx/erp-headers.inc 644
install -m 644 "$SRC/nginx/edge-$EDGE.inc" /etc/nginx/erp-edge.inc
install -m 644 "$SRC/nginx/erp-s3.inc" /etc/nginx/erp-s3.inc
if [ "$EDGE" = cloudflare ]; then
  render "$SRC/nginx/web-cloudflare.inc.tmpl" /etc/nginx/erp-web.inc 644
else
  install -m 644 "$SRC/nginx/web-cloudfront.inc" /etc/nginx/erp-web.inc
fi
render "$SRC/nginx/erp.conf.tmpl" /etc/nginx/conf.d/erp.conf 600
install -m 644 "$SRC/logrotate.conf" /etc/logrotate.d/erp
render "$SRC/cloudwatch-agent.json.tmpl" /opt/aws/amazon-cloudwatch-agent/etc/amazon-cloudwatch-agent.json 644

# Cloudflare connects with the application's host name, so its "Full (strict)" mode needs that name too (ADR 035).
CERT="/etc/letsencrypt/live/${host[ORIGIN_DOMAIN]}/fullchain.pem"
names=(--domain "${host[ORIGIN_DOMAIN]}")
[ "$EDGE" = cloudfront ] || names+=(--domain "${app[APP_DOMAIN]}")
if [ ! -f "$CERT" ] || { [ "$EDGE" = cloudflare ] && ! openssl x509 -noout -in "$CERT" -checkhost "${app[APP_DOMAIN]}" | grep -q 'does match'; }; then
  certbot certonly --non-interactive --agree-tos --email "${host[ACME_EMAIL]}" --manual --preferred-challenges dns \
    --manual-auth-hook '/usr/local/sbin/erp-dns-hook auth' --manual-cleanup-hook '/usr/local/sbin/erp-dns-hook cleanup' \
    --cert-name "${host[ORIGIN_DOMAIN]}" --expand "${names[@]}"
fi

install -m 644 "$SRC"/systemd/* /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now erp-firewall.service
systemctl start erp-credentials.service
systemctl enable erp-credentials.service
# The distribution's own renewal timer would run without the alarm.
systemctl disable --now certbot-renew.timer >/dev/null 2>&1 || true
nginx -t -q
php-fpm -t 2>/dev/null
systemctl enable nginx php-fpm
systemctl reload-or-restart php-fpm
systemctl reload-or-restart nginx
systemctl enable --now chronyd dnf-automatic.timer erp-credentials.timer erp-dump.timer erp-certbot.timer amazon-cloudwatch-agent
systemctl restart amazon-cloudwatch-agent
