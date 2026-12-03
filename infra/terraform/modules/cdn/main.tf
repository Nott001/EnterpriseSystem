variable "name" {
  type = string
}

variable "app_domain" {
  type = string
}

variable "origin_domain" {
  type = string
}

variable "web_bucket" {
  type = object({ name = string, arn = string, domain = string })
}

variable "media_bucket" {
  type = object({ name = string, arn = string, domain = string })
}

variable "param_prefix" {
  type = string
}

variable "enabled" {
  description = "Create the distribution. Off while Cloudflare is the edge (ADR 035); the certificate and the origin secret stay."
  type        = bool
  default     = true
}

locals {
  caching_disabled  = "4135ea2d-6df8-44a3-9df3-4b5a84be39ad" # AWS managed CachingDisabled
  caching_optimized = "658327ea-f89d-4fab-a63d-7e88639e58f6" # AWS managed CachingOptimized
  all_viewer_cf     = "33f36d7e-f396-46d9-90e0-52428a34d9dc" # AWS managed AllViewerAndCloudFrontHeaders-2022-06
  csp               = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://${var.app_domain}; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'"
}

# The header value is visible in state and in the distribution config; both are restricted. It is a second layer
# behind the security group, not the only control.
resource "random_password" "origin_verify" {
  length  = 48
  special = false
}

resource "aws_ssm_parameter" "origin_verify" {
  #checkov:skip=CKV_AWS_337:the aws/ssm key is free; a customer key costs money
  name  = "${var.param_prefix}/host/ORIGIN_VERIFY_SECRET"
  type  = "SecureString"
  value = random_password.origin_verify.result
}

resource "aws_acm_certificate" "app" {
  provider          = aws.us_east_1
  domain_name       = var.app_domain
  validation_method = "DNS"
  lifecycle {
    create_before_destroy = true
  }
}

# Waits until the owner has added the validation record in Cloudflare.
resource "aws_acm_certificate_validation" "app" {
  provider        = aws.us_east_1
  certificate_arn = aws_acm_certificate.app.arn
}

resource "aws_cloudfront_origin_access_control" "s3" {
  count                             = var.enabled ? 1 : 0
  name                              = "${var.name}-s3"
  origin_access_control_origin_type = "s3"
  signing_behavior                  = "always"
  signing_protocol                  = "sigv4"
}

resource "aws_cloudfront_function" "spa" {
  count   = var.enabled ? 1 : 0
  name    = "${var.name}-spa"
  runtime = "cloudfront-js-2.0"
  publish = true
  code    = file("${path.module}/spa-rewrite.js")
}

resource "aws_cloudfront_response_headers_policy" "this" {
  count = var.enabled ? 1 : 0
  #checkov:skip=CKV_AWS_259:HSTS is set to VAL-04 exactly; preload is not asked for and is hard to undo
  name = "${var.name}-security"

  security_headers_config {
    content_security_policy {
      content_security_policy = local.csp
      override                = true
    }
    strict_transport_security {
      access_control_max_age_sec = 31536000
      include_subdomains         = true
      override                   = true
    }
    content_type_options {
      override = true
    }
    referrer_policy {
      referrer_policy = "strict-origin-when-cross-origin"
      override        = true
    }
  }

  custom_headers_config {
    items {
      header   = "Permissions-Policy"
      value    = "camera=(), microphone=(), geolocation=()"
      override = true
    }
    items {
      header   = "Cross-Origin-Opener-Policy"
      value    = "same-origin"
      override = true
    }
    # A preview with synthetic data should not be indexed.
    items {
      header   = "X-Robots-Tag"
      value    = "noindex, nofollow"
      override = true
    }
  }
}

resource "aws_cloudfront_distribution" "this" {
  count = var.enabled ? 1 : 0
  #checkov:skip=CKV_AWS_68:WAF costs money and is the first documented upgrade
  #checkov:skip=CKV2_AWS_47:WAF is off by default
  #checkov:skip=CKV_AWS_86:access logs cost money; nginx logs cover the API
  #checkov:skip=CKV_AWS_310:single origin
  #checkov:skip=CKV_AWS_374:no geographic restriction required
  enabled             = true
  is_ipv6_enabled     = true
  http_version        = "http2and3"
  price_class         = "PriceClass_200"
  aliases             = [var.app_domain]
  default_root_object = "index.html"

  origin {
    origin_id                = "web"
    domain_name              = var.web_bucket.domain
    origin_access_control_id = aws_cloudfront_origin_access_control.s3[0].id
  }

  origin {
    origin_id                = "media"
    domain_name              = var.media_bucket.domain
    origin_access_control_id = aws_cloudfront_origin_access_control.s3[0].id
  }

  origin {
    origin_id   = "api"
    domain_name = var.origin_domain
    custom_origin_config {
      http_port              = 80
      https_port             = 443
      origin_protocol_policy = "https-only"
      origin_ssl_protocols   = ["TLSv1.2"]
      origin_read_timeout    = 60
    }
    custom_header {
      name  = "X-Origin-Verify"
      value = random_password.origin_verify.result
    }
  }

  default_cache_behavior {
    target_origin_id           = "web"
    viewer_protocol_policy     = "redirect-to-https"
    allowed_methods            = ["GET", "HEAD"]
    cached_methods             = ["GET", "HEAD"]
    compress                   = true
    cache_policy_id            = local.caching_optimized
    response_headers_policy_id = aws_cloudfront_response_headers_policy.this[0].id
    function_association {
      event_type   = "viewer-request"
      function_arn = aws_cloudfront_function.spa[0].arn
    }
  }

  ordered_cache_behavior {
    path_pattern               = "/media/products/*"
    target_origin_id           = "media"
    viewer_protocol_policy     = "https-only"
    allowed_methods            = ["GET", "HEAD"]
    cached_methods             = ["GET", "HEAD"]
    compress                   = true
    cache_policy_id            = local.caching_optimized
    response_headers_policy_id = aws_cloudfront_response_headers_policy.this[0].id
  }

  ordered_cache_behavior {
    path_pattern               = "/api/*"
    target_origin_id           = "api"
    viewer_protocol_policy     = "https-only"
    allowed_methods            = ["GET", "HEAD", "OPTIONS", "PUT", "POST", "PATCH", "DELETE"]
    cached_methods             = ["GET", "HEAD"]
    compress                   = true
    cache_policy_id            = local.caching_disabled
    origin_request_policy_id   = local.all_viewer_cf
    response_headers_policy_id = aws_cloudfront_response_headers_policy.this[0].id
  }

  viewer_certificate {
    acm_certificate_arn      = aws_acm_certificate_validation.app.certificate_arn
    ssl_support_method       = "sni-only"
    minimum_protocol_version = "TLSv1.2_2021"
  }

  restrictions {
    geo_restriction {
      restriction_type = "none"
    }
  }
}

output "distribution" {
  value = var.enabled ? {
    id     = aws_cloudfront_distribution.this[0].id
    arn    = aws_cloudfront_distribution.this[0].arn
    domain = aws_cloudfront_distribution.this[0].domain_name
  } : null
}

output "certificate_records" {
  value = aws_acm_certificate.app.domain_validation_options
}

output "behaviors" {
  value = flatten([for d in aws_cloudfront_distribution.this : concat(
    [for b in d.default_cache_behavior : { path_pattern = "*", viewer_protocol_policy = b.viewer_protocol_policy, cache_policy_id = b.cache_policy_id }],
    [for b in d.ordered_cache_behavior : { path_pattern = b.path_pattern, viewer_protocol_policy = b.viewer_protocol_policy, cache_policy_id = b.cache_policy_id }],
  )])
}

output "api_behavior" {
  value = one(flatten([for d in aws_cloudfront_distribution.this : [for b in d.ordered_cache_behavior : b if b.path_pattern == "/api/*"]]))
}

output "custom_error_responses" {
  value = flatten(aws_cloudfront_distribution.this[*].custom_error_response)
}

output "csp" {
  value = local.csp
}

output "origin_protocol" {
  value = one(flatten([for d in aws_cloudfront_distribution.this : [for o in d.origin : o.custom_origin_config[0].origin_protocol_policy if o.origin_id == "api"]]))
}

output "minimum_tls" {
  value = one(flatten([for d in aws_cloudfront_distribution.this : d.viewer_certificate[0].minimum_protocol_version]))
}
