# With CloudFront in front, CloudFront serves the SPA and product images from S3; this host answers the API only.
location / { return 404; }
