variable "name" {
  type = string
}

variable "account_id" {
  type = string
}

variable "disposable" {
  type = bool
}

variable "dump_retention_days" {
  type = number
}

variable "edge" {
  description = "cloudfront or cloudflare (ADR 035)."
  type        = string
}

variable "distribution_arn" {
  description = "Null without CloudFront."
  type        = string
}

variable "s3_endpoint_id" {
  type = string
}

variable "trail_arn" {
  type = string
}

locals {
  buckets = toset(["web", "media", "exports", "backups", "artifacts"])
  # What the edge may read: the SPA, and only product images from media. Employee photos and logos stay private.
  edge_read = { web = "*", media = "media/products/*" }
  # Days after which current objects expire, by bucket and prefix.
  expiry = {
    exports   = { "" = 1 }
    backups   = { "dumps/" = var.dump_retention_days, "cloudtrail/" = 400 }
    artifacts = { "releases/" = 90 }
    web       = {}
    media     = {}
  }
}

resource "aws_s3_account_public_access_block" "this" {
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket" "this" {
  #checkov:skip=CKV_AWS_145:SSE-S3 is the spec 13 choice
  #checkov:skip=CKV_AWS_18:access logging is not used at this scale
  #checkov:skip=CKV_AWS_144:single region (DATA-07)
  #checkov:skip=CKV2_AWS_62:no event consumers
  for_each            = local.buckets
  bucket              = "${var.name}-${each.key}-${var.account_id}"
  force_destroy       = var.disposable
  object_lock_enabled = each.key == "backups" && !var.disposable
}

resource "aws_s3_bucket_versioning" "this" {
  for_each = local.buckets
  bucket   = aws_s3_bucket.this[each.key].id
  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_object_lock_configuration" "backups" {
  count  = var.disposable ? 0 : 1
  bucket = aws_s3_bucket.this["backups"].id
  rule {
    default_retention {
      mode = "GOVERNANCE"
      days = var.dump_retention_days
    }
  }
  depends_on = [aws_s3_bucket_versioning.this]
}

resource "aws_s3_bucket_server_side_encryption_configuration" "this" {
  for_each = local.buckets
  bucket   = aws_s3_bucket.this[each.key].id
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

resource "aws_s3_bucket_public_access_block" "this" {
  for_each                = local.buckets
  bucket                  = aws_s3_bucket.this[each.key].id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

# Flysystem always sends `ACL: private`. BucketOwnerEnforced rejects that header, so the buckets the application
# writes to keep ACLs enabled; Block Public Access still refuses every public ACL.
resource "aws_s3_bucket_ownership_controls" "this" {
  #checkov:skip=CKV2_AWS_65:see the comment above
  for_each = local.buckets
  bucket   = aws_s3_bucket.this[each.key].id
  rule {
    object_ownership = contains(["media", "exports", "backups"], each.key) ? "BucketOwnerPreferred" : "BucketOwnerEnforced"
  }
}

resource "aws_s3_bucket_lifecycle_configuration" "this" {
  for_each = local.buckets
  bucket   = aws_s3_bucket.this[each.key].id

  rule {
    id     = "old-versions"
    status = "Enabled"
    filter {}
    noncurrent_version_expiration {
      noncurrent_days = each.key == "exports" ? 1 : 30
    }
    abort_incomplete_multipart_upload {
      days_after_initiation = 1
    }
  }

  dynamic "rule" {
    for_each = local.expiry[each.key]
    content {
      id     = "expire-${replace(rule.key, "/", "")}"
      status = "Enabled"
      filter {
        prefix = rule.key
      }
      expiration {
        days = rule.value
      }
    }
  }
  depends_on = [aws_s3_bucket_versioning.this]
}

data "aws_iam_policy_document" "bucket" {
  for_each = local.buckets

  statement {
    sid       = "TlsOnly"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.this[each.key].arn, "${aws_s3_bucket.this[each.key].arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }

  dynamic "statement" {
    for_each = [for p in [lookup(local.edge_read, each.key, null)] : p if p != null && var.edge == "cloudfront"]
    content {
      sid       = "CloudFrontRead"
      actions   = ["s3:GetObject"]
      resources = ["${aws_s3_bucket.this[each.key].arn}/${statement.value}"]
      principals {
        type        = "Service"
        identifiers = ["cloudfront.amazonaws.com"]
      }
      condition {
        test     = "StringEquals"
        variable = "aws:SourceArn"
        values   = [var.distribution_arn]
      }
    }
  }

  # ADR 035: nginx on the host reads the same objects, anonymously, and only through the VPC's S3 gateway endpoint.
  # A policy limited to aws:SourceVpce is not public, so Block Public Access stays on.
  dynamic "statement" {
    for_each = [for p in [lookup(local.edge_read, each.key, null)] : p if p != null && var.edge == "cloudflare"]
    content {
      sid       = "EdgeRead"
      actions   = ["s3:GetObject"]
      resources = ["${aws_s3_bucket.this[each.key].arn}/${statement.value}"]
      principals {
        type        = "*"
        identifiers = ["*"]
      }
      condition {
        test     = "StringEquals"
        variable = "aws:SourceVpce"
        values   = [var.s3_endpoint_id]
      }
    }
  }

  dynamic "statement" {
    for_each = each.key == "backups" ? [1] : []
    content {
      sid       = "CloudTrailAcl"
      actions   = ["s3:GetBucketAcl"]
      resources = [aws_s3_bucket.this[each.key].arn]
      principals {
        type        = "Service"
        identifiers = ["cloudtrail.amazonaws.com"]
      }
      condition {
        test     = "StringEquals"
        variable = "aws:SourceArn"
        values   = [var.trail_arn]
      }
    }
  }

  dynamic "statement" {
    for_each = each.key == "backups" ? [1] : []
    content {
      sid       = "CloudTrailWrite"
      actions   = ["s3:PutObject"]
      resources = ["${aws_s3_bucket.this[each.key].arn}/cloudtrail/AWSLogs/${var.account_id}/*"]
      principals {
        type        = "Service"
        identifiers = ["cloudtrail.amazonaws.com"]
      }
      condition {
        test     = "StringEquals"
        variable = "aws:SourceArn"
        values   = [var.trail_arn]
      }
      condition {
        test     = "StringEquals"
        variable = "s3:x-amz-acl"
        values   = ["bucket-owner-full-control"]
      }
    }
  }
}

resource "aws_s3_bucket_policy" "this" {
  for_each   = local.buckets
  bucket     = aws_s3_bucket.this[each.key].id
  policy     = data.aws_iam_policy_document.bucket[each.key].json
  depends_on = [aws_s3_bucket_public_access_block.this]
}

output "buckets" {
  # Names are built here, not read back, so policies can be checked before the buckets exist.
  value = { for k in local.buckets : k => {
    name   = aws_s3_bucket.this[k].bucket
    arn    = "arn:aws:s3:::${var.name}-${k}-${var.account_id}"
    domain = aws_s3_bucket.this[k].bucket_regional_domain_name
  } }
}

output "public_access" {
  value = aws_s3_bucket_public_access_block.this
}

output "encrypted" {
  value = keys(aws_s3_bucket_server_side_encryption_configuration.this)
}

output "tls_only" {
  value = [for k, p in data.aws_iam_policy_document.bucket : k if p.statement[0].sid == "TlsOnly" && p.statement[0].effect == "Deny"]
}

output "ownership" {
  value = { for k, o in aws_s3_bucket_ownership_controls.this : k => o.rule[0].object_ownership }
}

output "edge_read" {
  description = "The statement that lets the edge read each bucket."
  value = { for k, p in data.aws_iam_policy_document.bucket : k => one([for st in p.statement : {
    sid       = st.sid
    resources = tolist(st.resources)
    principal = one(flatten([for pr in st.principals : tolist(pr.identifiers)]))
    vpce      = one(flatten([for c in st.condition : tolist(c.values) if c.variable == "aws:SourceVpce"]))
  } if contains(["CloudFrontRead", "EdgeRead"], st.sid)]) if anytrue([for st in p.statement : contains(["CloudFrontRead", "EdgeRead"], st.sid)]) }
}

output "policy_id" {
  description = "Depend on this before creating the trail."
  value       = aws_s3_bucket_policy.this["backups"].id
}
