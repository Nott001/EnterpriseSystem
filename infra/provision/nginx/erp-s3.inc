# Reads from S3 for the Cloudflare edge (ADR 036). Nothing from the viewer goes to S3 except what caching needs: no
# cookies, no origin secret, no body. S3's own headers stay out of the answer, and its 403 for a missing object is a 404.
proxy_pass_request_headers off;
proxy_pass_request_body off;
proxy_set_header If-None-Match $http_if_none_match;
proxy_set_header If-Modified-Since $http_if_modified_since;
proxy_set_header Range $http_range;
proxy_http_version 1.1;
proxy_ssl_server_name on;
proxy_ssl_verify on;
proxy_ssl_verify_depth 4;
proxy_ssl_trusted_certificate /etc/pki/tls/certs/ca-bundle.crt;
proxy_hide_header x-amz-id-2;
proxy_hide_header x-amz-request-id;
proxy_hide_header x-amz-server-side-encryption;
proxy_hide_header x-amz-version-id;
proxy_hide_header x-amz-expiration;
proxy_hide_header Set-Cookie;
# erp-headers.inc sets these; a copy from the store would make two.
proxy_hide_header Strict-Transport-Security;
proxy_hide_header X-Content-Type-Options;
proxy_hide_header Content-Security-Policy;
proxy_hide_header Referrer-Policy;
proxy_hide_header Permissions-Policy;
proxy_hide_header Cross-Origin-Opener-Policy;
proxy_hide_header X-Robots-Tag;
proxy_hide_header X-Frame-Options;
proxy_hide_header X-XSS-Protection;
proxy_intercept_errors on;
error_page 403 404 = @s3_missing;
