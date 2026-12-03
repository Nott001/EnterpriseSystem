# Laravel's front controller only. $realpath_root-style resolution happens in PHP, so a symlink switch takes effect
# with the php-fpm reload.
fastcgi_pass php;
fastcgi_param SCRIPT_FILENAME $erp_root/index.php;
fastcgi_param SCRIPT_NAME /index.php;
fastcgi_param DOCUMENT_ROOT $erp_root;
fastcgi_param REQUEST_METHOD $request_method;
fastcgi_param REQUEST_URI $request_uri;
fastcgi_param QUERY_STRING $query_string;
fastcgi_param CONTENT_TYPE $content_type;
fastcgi_param CONTENT_LENGTH $content_length;
fastcgi_param SERVER_PROTOCOL $server_protocol;
fastcgi_param SERVER_NAME $server_name;
fastcgi_param SERVER_PORT 443;
fastcgi_param HTTPS on;
fastcgi_param REMOTE_ADDR $client_ip;
fastcgi_param HTTP_PROXY "";
fastcgi_param HTTP_X_ORIGIN_VERIFY "";
fastcgi_read_timeout 40s;
fastcgi_hide_header X-Powered-By;
fastcgi_hide_header Content-Security-Policy;
fastcgi_hide_header Strict-Transport-Security;
fastcgi_hide_header X-Content-Type-Options;
fastcgi_hide_header Referrer-Policy;
fastcgi_hide_header Permissions-Policy;
fastcgi_hide_header Cross-Origin-Opener-Policy;
