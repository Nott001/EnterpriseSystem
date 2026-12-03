# shellcheck shell=bash
# Shared by deploy.sh and rollback.sh.
BASE=/srv/app

exec 9>/run/erp-release.lock
flock -n 9 || { echo "another release is running" >&2; exit 1; }

# Atomic: the rename replaces the old link in one step.
point() { # link target
  ln -sfn "$2" "$1.new"
  mv -fT "$1.new" "$1"
}

ready() { # port
  local i
  for i in 1 2 3 4 5 6; do
    if [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1:$1/api/v1/health/ready")" = 200 ]; then return 0; fi
    sleep "$((i / 2 + 1))"
  done
  curl -s --max-time 20 "http://127.0.0.1:$1/api/v1/health/ready" | head -c 600 >&2 || true
  return 1
}

go_live() { # release directory
  point "$BASE/current" "$1"
  systemctl reload php-fpm
  systemctl restart erp-queue.service
}
