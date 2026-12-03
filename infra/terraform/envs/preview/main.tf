terraform {
  # Bucket given at init: terraform init -backend-config=bucket=<state bucket>
  backend "s3" {
    key          = "preview/terraform.tfstate"
    region       = "ap-southeast-1"
    encrypt      = true
    use_lockfile = true
  }
}

locals {
  region        = "ap-southeast-1" # DATA-07
  name          = "erp-${var.env}"
  param_prefix  = "/app/${var.env}"
  origin_domain = "origin.${var.app_domain}"
  account_id    = data.aws_caller_identity.me.account_id
  mail_from     = "no-reply@${var.mail_domain}"
  tags          = { app = "erp-lite", env = var.env }

  # Built from names, so modules that need each other's ARN do not form a cycle.
  trail_arn   = "arn:aws:cloudtrail:${local.region}:${local.account_id}:trail/${local.name}"
  bucket_arns = { for k in ["web", "media", "exports", "backups", "artifacts"] : k => "arn:aws:s3:::${local.name}-${k}-${local.account_id}" }
}

provider "aws" {
  region = local.region
  default_tags {
    tags = local.tags
  }
}

provider "aws" {
  alias  = "us_east_1"
  region = "us-east-1"
  default_tags {
    tags = local.tags
  }
}

data "aws_caller_identity" "me" {}

module "network" {
  source = "../../modules/network"
  name   = local.name
  edge   = var.edge
}

module "storage" {
  source              = "../../modules/storage"
  name                = local.name
  account_id          = local.account_id
  disposable          = var.disposable
  dump_retention_days = 7
  edge                = var.edge
  distribution_arn    = try(module.cdn.distribution.arn, null)
  s3_endpoint_id      = module.network.s3_endpoint_id
  trail_arn           = local.trail_arn
}

module "database" {
  source                = "../../modules/database"
  name                  = local.name
  param_prefix          = local.param_prefix
  subnet_ids            = module.network.private_subnet_ids
  security_group_id     = module.network.db_security_group_id
  disposable            = var.disposable
  backup_retention_days = var.backup_retention_days
  secrets_version       = var.secrets_version
}

module "cdn" {
  source = "../../modules/cdn"
  providers = {
    aws           = aws
    aws.us_east_1 = aws.us_east_1
  }
  name          = local.name
  app_domain    = var.app_domain
  origin_domain = local.origin_domain
  web_bucket    = module.storage.buckets["web"]
  media_bucket  = module.storage.buckets["media"]
  param_prefix  = local.param_prefix
  enabled       = var.edge == "cloudfront"
}

module "iam" {
  source       = "../../modules/iam"
  name         = local.name
  env          = var.env
  region       = local.region
  account_id   = local.account_id
  param_prefix = local.param_prefix
  github_repo  = var.github_repo
  github_ids   = var.github_ids
  mail_from    = local.mail_from
  # In the sandbox SES also authorizes against the recipient identity; the policy pins the From address.
  ses_identity_arn = "arn:aws:ses:${local.region}:${local.account_id}:identity/*"
  state_bucket_arn = "arn:aws:s3:::erp-lite-tfstate-${local.account_id}"
  bucket_arns      = local.bucket_arns
  distribution_arn = try(module.cdn.distribution.arn, null)
  instance_arn     = module.compute.instance.arn
  document_name    = "${local.name}-release"
}

module "compute" {
  source             = "../../modules/compute"
  name               = local.name
  subnet_id          = module.network.public_subnet_id
  security_group_id  = module.network.app_security_group_id
  instance_role_name = module.iam.host_role_name
  artifacts_bucket   = module.storage.buckets["artifacts"].name
  param_prefix       = local.param_prefix
}

module "monitoring" {
  source            = "../../modules/monitoring"
  name              = local.name
  env               = var.env
  region            = local.region
  account_id        = local.account_id
  alert_email       = var.alert_email
  instance_id       = module.compute.instance.id
  db_identifier     = local.name
  db_arn            = module.database.instance.arn
  backups_bucket    = module.storage.buckets["backups"].name
  backups_policy_id = module.storage.policy_id
}

module "budget" {
  source          = "../../modules/budget"
  name            = local.name
  alert_email     = var.alert_email
  anomaly_monitor = var.anomaly_monitor
}

# --- email (SES sandbox, ADR 032 item 7) ---

resource "aws_sesv2_email_identity" "this" {
  email_identity = var.mail_domain
  dkim_signing_attributes {
    next_signing_key_length = "RSA_2048_BIT"
  }
}

resource "aws_sesv2_email_identity_mail_from_attributes" "this" {
  email_identity   = aws_sesv2_email_identity.this.email_identity
  mail_from_domain = "mail.${var.mail_domain}"
}

# --- plain configuration read by the host ---

resource "aws_ssm_parameter" "config" {
  #checkov:skip=CKV2_AWS_34:not secret
  for_each = {
    "app/APP_DOMAIN"         = var.app_domain
    "app/MAIL_FROM_ADDRESS"  = local.mail_from
    "app/DB_HOST"            = module.database.instance.address
    "app/AWS_BUCKET"         = module.storage.buckets["media"].name
    "app/AWS_EXPORTS_BUCKET" = module.storage.buckets["exports"].name
    "app/AWS_BACKUPS_BUCKET" = module.storage.buckets["backups"].name
    "host/ORIGIN_DOMAIN"     = local.origin_domain
    "host/RUNTIME_ROLE_ARN"  = module.iam.role_arns.runtime
    "host/ACME_EMAIL"        = var.alert_email
    "host/ENV_NAME"          = var.env
    # ADR 036: which edge nginx trusts, and where it reads the SPA and product images when Cloudflare is in front.
    "host/EDGE"         = var.edge
    "host/WEB_ORIGIN"   = "https://${module.storage.buckets["web"].name}.s3.${local.region}.amazonaws.com"
    "host/MEDIA_ORIGIN" = "https://${module.storage.buckets["media"].name}.s3.${local.region}.amazonaws.com"
  }
  name  = "${local.param_prefix}/${each.key}"
  type  = "String"
  value = each.value
}
