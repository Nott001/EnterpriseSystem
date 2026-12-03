# Client IP with CloudFront in front. CloudFront sets this header itself ("address:port"), so a viewer cannot spoof
# it. X-Forwarded-For is ignored. Installed as /etc/nginx/erp-edge.inc by provision.sh.
map $http_cloudfront_viewer_address $viewer_ip { default ""; "~^(?<addr>[0-9a-fA-F:.]+):[0-9]+$" $addr; }
