# Security and shape assertions for the whole stack, with mocked providers (no AWS calls).
mock_provider "aws" {
  mock_data "aws_iam_policy_document" { defaults = { json = "{}" } }
  mock_data "aws_caller_identity" { defaults = { account_id = "111122223333" } }
  mock_data "aws_availability_zones" { defaults = { names = ["ap-southeast-1a", "ap-southeast-1b"] } }
  mock_data "aws_ec2_managed_prefix_list" { defaults = { id = "pl-31a34658" } }
  mock_data "aws_ssm_parameter" { defaults = { value = "ami-0123456789abcdef0", insecure_value = "ami-0123456789abcdef0" } }
  mock_resource "aws_acm_certificate" { defaults = { arn = "arn:aws:acm:us-east-1:111122223333:certificate/00000000-0000-0000-0000-000000000000" } }
  mock_resource "aws_acm_certificate_validation" { defaults = { certificate_arn = "arn:aws:acm:us-east-1:111122223333:certificate/00000000-0000-0000-0000-000000000000" } }
  mock_resource "aws_cloudfront_distribution" { defaults = { arn = "arn:aws:cloudfront::111122223333:distribution/E1", id = "E1" } }
  mock_resource "aws_cloudfront_function" { defaults = { arn = "arn:aws:cloudfront::111122223333:function/spa" } }
  mock_resource "aws_sns_topic" { defaults = { arn = "arn:aws:sns:ap-southeast-1:111122223333:alerts" } }
  mock_resource "aws_iam_role" { defaults = { arn = "arn:aws:iam::111122223333:role/mock", unique_id = "AROAMOCK", id = "mock" } }
  mock_resource "aws_iam_openid_connect_provider" { defaults = { arn = "arn:aws:iam::111122223333:oidc-provider/token.actions.githubusercontent.com" } }
  mock_resource "aws_s3_bucket" { defaults = { arn = "arn:aws:s3:::mock", bucket_regional_domain_name = "mock.s3.ap-southeast-1.amazonaws.com" } }
  mock_resource "aws_db_instance" { defaults = { arn = "arn:aws:rds:ap-southeast-1:111122223333:db:mock", address = "db.internal" } }
  mock_resource "aws_instance" { defaults = { arn = "arn:aws:ec2:ap-southeast-1:111122223333:instance/i-0123456789abcdef0", id = "i-0123456789abcdef0" } }
  mock_resource "aws_ssm_document" { defaults = { arn = "arn:aws:ssm:ap-southeast-1:111122223333:document/mock" } }
  mock_resource "aws_ce_anomaly_monitor" { defaults = { arn = "arn:aws:ce::111122223333:anomalymonitor/mock" } }
  mock_resource "aws_cloudwatch_log_group" { defaults = { arn = "arn:aws:logs:ap-southeast-1:111122223333:log-group:mock" } }
  mock_resource "aws_vpc_endpoint" { defaults = { id = "vpce-0123456789abcdef0" } }
}
mock_provider "aws" {
  alias = "us_east_1"
  mock_resource "aws_acm_certificate" { defaults = { arn = "arn:aws:acm:us-east-1:111122223333:certificate/00000000-0000-0000-0000-000000000000" } }
  mock_resource "aws_acm_certificate_validation" { defaults = { certificate_arn = "arn:aws:acm:us-east-1:111122223333:certificate/00000000-0000-0000-0000-000000000000" } }
}
mock_provider "random" {}

variables {
  app_domain  = "erp.example.com"
  mail_domain = "example.com"
  alert_email = "alerts@example.com"
  github_repo = "example-org/example-repo"
  github_ids  = { owner = 111, repo = 222 }
  edge        = "cloudfront"
}

run "network" {
  command = apply
  assert {
    condition     = jsonencode(module.network.app_ingress) == jsonencode([{ cidr = null, from_port = 443, prefix_list_id = "pl-31a34658", protocol = "tcp", to_port = 443 }])
    error_message = "INF-03: the only ingress is 443 from the CloudFront prefix list."
  }
  assert {
    condition     = module.network.db_ingress_source == module.network.app_security_group_id
    error_message = "INF-01: MySQL only from the app security group."
  }
  assert {
    condition     = alltrue([for d in module.network.rule_descriptions : can(regex("^[a-zA-Z0-9. _\\-:/()#,@\\[\\]+=&;{}!$*]{0,255}$", d))])
    error_message = "EC2 refuses security group descriptions with other characters, such as an apostrophe."
  }
}

run "host" {
  command = apply
  assert {
    condition     = module.compute.instance.metadata_options[0].http_tokens == "required" && module.compute.instance.metadata_options[0].http_put_response_hop_limit == 1
    error_message = "INF-02: IMDSv2 required."
  }
  assert {
    condition     = module.compute.instance.root_block_device[0].encrypted
    error_message = "CRY-02: encrypted root volume."
  }
  assert {
    condition     = module.compute.instance.instance_type == "t3.micro" && module.compute.instance.credit_specification[0].cpu_credits == "standard"
    error_message = "t3.micro without paid burst credits."
  }
  assert {
    condition     = module.compute.document_parameters == { ReleaseId = "^[A-Za-z0-9._-]{1,64}$", Sha256 = "^[a-f0-9]{64}$", Action = "^(deploy|rollback)$" }
    error_message = "The SSM document accepts only anchored, shell-safe parameters."
  }
}

run "database" {
  command = apply
  assert {
    condition     = module.database.instance.publicly_accessible == false && module.database.instance.storage_encrypted && module.database.instance.multi_az == false
    error_message = "INF-01, CRY-02: private, encrypted, Single-AZ."
  }
  assert {
    condition     = startswith(module.database.instance.engine_version, "8.4")
    error_message = "ADR 005: MySQL 8.4."
  }
  assert {
    condition     = module.database.parameters["require_secure_transport"] == "1" && module.database.parameters["time_zone"] == "UTC"
    error_message = "CRY-01, 01b: TLS required and UTC."
  }
  assert {
    condition     = module.database.instance.backup_retention_period == 1
    error_message = "ADR 032 item 6."
  }
}

run "buckets" {
  command = apply
  assert {
    condition     = toset(keys(module.storage.buckets)) == toset(["web", "media", "exports", "backups", "artifacts"])
    error_message = "Expected buckets."
  }
  assert {
    condition     = alltrue([for b in module.storage.public_access : b.block_public_acls && b.block_public_policy && b.ignore_public_acls && b.restrict_public_buckets])
    error_message = "Block Public Access on every bucket."
  }
  assert {
    condition     = length(module.storage.public_access) == 5 && length(module.storage.encrypted) == 5 && length(module.storage.tls_only) == 5
    error_message = "Encryption and a TLS-only policy on every bucket."
  }
  assert {
    condition     = module.storage.ownership["media"] == "BucketOwnerPreferred" && module.storage.ownership["backups"] == "BucketOwnerPreferred"
    error_message = "Flysystem sends ACL: private; BucketOwnerEnforced would reject every upload."
  }
}

run "cdn" {
  command = apply
  assert {
    condition     = module.cdn.api_behavior.cache_policy_id == "4135ea2d-6df8-44a3-9df3-4b5a84be39ad"
    error_message = "API caching is disabled."
  }
  assert {
    condition     = alltrue([for b in module.cdn.behaviors : contains(["redirect-to-https", "https-only"], b.viewer_protocol_policy)])
    error_message = "HTTPS only."
  }
  assert {
    condition     = length(module.cdn.custom_error_responses) == 0
    error_message = "Distribution-wide error pages would corrupt API errors (ADR 032 item 13)."
  }
  assert {
    condition     = module.cdn.csp == "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://erp.example.com; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'"
    error_message = "VAL-03."
  }
  assert {
    condition     = module.cdn.origin_protocol == "https-only" && module.cdn.minimum_tls == "TLSv1.2_2021"
    error_message = "CRY-01."
  }
}

run "iam" {
  command = apply
  assert {
    condition     = module.iam.deploy_subjects == ["repo:example-org/example-repo:environment:preview", "repo:example-org@111/example-repo@222:environment:preview"]
    error_message = "ADR 032 item 16, in GitHub's classic and immutable (owner and repository ID) subject formats."
  }
  assert {
    condition     = module.iam.plan_subjects == ["repo:example-org/example-repo:pull_request", "repo:example-org@111/example-repo@222:pull_request"]
    error_message = "ADR 032 item 16, in both subject formats."
  }
  assert {
    condition = alltrue([for s in concat(module.iam.runtime_statements, module.iam.deploy_statements) :
    !contains(s.actions, "*") && (!contains(s.resources, "*") || s.sid == "ReadCommandResult")])
    error_message = "INF-04: no wildcard action or resource on the runtime and deploy roles."
  }
  assert {
    condition     = length([for s in module.iam.runtime_statements : s if anytrue([for a in s.actions : startswith(a, "ssm:")])]) == 0
    error_message = "ADR 032 item 11: the application identity cannot read secrets."
  }
  assert {
    condition     = length([for s in module.iam.runtime_statements : s if s.sid == "AddAuditExports" && jsonencode(s.actions) == jsonencode(["s3:PutObject", "s3:PutObjectAcl"])]) == 1
    error_message = "The application can add audit exports but not read or delete them."
  }
}

run "monitoring" {
  command = apply
  assert {
    condition     = length(module.monitoring.alarm_names) == 10
    error_message = "All ten alarms, and no more (free tier)."
  }
  assert {
    condition     = alltrue([for r in values(module.monitoring.log_retention) : r == 90])
    error_message = "LOG-04: 90 days."
  }
  assert {
    condition     = toset(module.budget.thresholds) == toset(["1", "5", "10", "25", "50", "90"])
    error_message = "INF-06 and ADR 033."
  }
}

run "cloudfront_edge" {
  command = apply
  assert {
    condition     = toset(keys(module.storage.edge_read)) == toset(["web", "media"]) && alltrue([for k, s in module.storage.edge_read : s.sid == "CloudFrontRead" && s.principal == "cloudfront.amazonaws.com"])
    error_message = "CloudFront reads only the web bucket and product images."
  }
  assert {
    condition     = jsonencode(module.storage.edge_read["media"].resources) == jsonencode(["arn:aws:s3:::mock/media/products/*"]) && jsonencode(module.storage.edge_read["web"].resources) == jsonencode(["arn:aws:s3:::mock/*"])
    error_message = "Employee photos and logos stay private."
  }
  assert {
    condition     = length([for s in module.iam.deploy_statements : s if s.sid == "Invalidate"]) == 1
    error_message = "The deploy role clears the CloudFront page cache."
  }
  assert {
    condition     = aws_ssm_parameter.config["host/EDGE"].value == "cloudfront"
    error_message = "The host renders nginx for the edge in use."
  }
}

# ADR 036: Cloudflare in front while AWS has not verified the account for CloudFront.
run "cloudflare_edge" {
  command = apply
  variables {
    edge = "cloudflare"
  }
  assert {
    condition     = module.cdn.distribution == null
    error_message = "No CloudFront distribution."
  }
  assert {
    condition = alltrue([for r in module.network.app_ingress : r.prefix_list_id == null && r.from_port == 443 && r.to_port == 443 && r.protocol == "tcp"]) && toset([for r in module.network.app_ingress : r.cidr]) == toset([
      "173.245.48.0/20", "103.21.244.0/22", "103.22.200.0/22", "103.31.4.0/22", "141.101.64.0/18", "108.162.192.0/18", "190.93.240.0/20", "188.114.96.0/20",
      "197.234.240.0/22", "198.41.128.0/17", "162.158.0.0/15", "104.16.0.0/13", "104.24.0.0/14", "172.64.0.0/13", "131.0.72.0/22",
    ])
    error_message = "INF-03 (ADR 036): 443 only from Cloudflare's published IPv4 ranges."
  }
  assert {
    condition     = toset(keys(module.storage.edge_read)) == toset(["web", "media"]) && alltrue([for k, s in module.storage.edge_read : s.sid == "EdgeRead" && s.vpce == "vpce-0123456789abcdef0"])
    error_message = "The host reads the SPA and product images only through the S3 gateway endpoint."
  }
  assert {
    condition     = jsonencode(module.storage.edge_read["media"].resources) == jsonencode(["arn:aws:s3:::mock/media/products/*"]) && jsonencode(module.storage.edge_read["web"].resources) == jsonencode(["arn:aws:s3:::mock/*"])
    error_message = "Employee photos and logos stay private."
  }
  assert {
    condition     = length([for s in module.iam.deploy_statements : s if s.sid == "Invalidate"]) == 0
    error_message = "No distribution to invalidate."
  }
  assert {
    condition     = output.github_variables.CLOUDFRONT_ID == ""
    error_message = "The deploy skips the invalidation."
  }
  assert {
    condition     = aws_ssm_parameter.config["host/EDGE"].value == "cloudflare" && aws_ssm_parameter.config["host/WEB_ORIGIN"].value == "https://erp-preview-web-111122223333.s3.ap-southeast-1.amazonaws.com" && aws_ssm_parameter.config["host/MEDIA_ORIGIN"].value == "https://erp-preview-media-111122223333.s3.ap-southeast-1.amazonaws.com"
    error_message = "The host knows the edge and where to read the SPA and product images."
  }
  assert {
    condition     = one([for r in output.cloudflare_records : r if r.name == "erp.example.com"]).type == "A (proxied)"
    error_message = "The app record is proxied by Cloudflare."
  }
}

run "prod_refuses_disposable_settings" {
  command = plan
  variables {
    env  = "prod"
    edge = "cloudflare"
  }
  expect_failures = [var.disposable, var.backup_retention_days, var.edge]
}
