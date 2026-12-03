# Client IP with Cloudflare in front (ADR 035). Cloudflare sets CF-Connecting-IP itself and replaces any value a
# client sends; only Cloudflare reaches this host, and only with the origin secret. CloudFront's header is ignored.
# Installed as /etc/nginx/erp-edge.inc by provision.sh.
map $http_cf_connecting_ip $viewer_ip { default ""; "~^(?<addr>[0-9a-fA-F:.]+)$" $addr; }
