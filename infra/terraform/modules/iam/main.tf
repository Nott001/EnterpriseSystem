variable "name" {
  type = string
}

variable "env" {
  type = string
}

variable "region" {
  type = string
}

variable "account_id" {
  type = string
}

variable "param_prefix" {
  type = string
}

variable "github_repo" {
  type = string
}

variable "github_ids" {
  description = "Numeric owner and repository IDs, for GitHub's immutable subject format."
  type        = object({ owner = number, repo = number })
}

variable "mail_from" {
  type = string
}

variable "ses_identity_arn" {
  type = string
}

variable "state_bucket_arn" {
  type = string
}

variable "bucket_arns" {
  type = map(string)
}

variable "distribution_arn" {
  description = "Null without CloudFront (ADR 036)."
  type        = string
}

variable "instance_arn" {
  type = string
}

variable "document_name" {
  type = string
}

locals {
  # GitHub's classic subject, and the immutable one with numeric IDs (repo:owner@id/name@id:...), which newer
  # repositories send. The IDs pin the repository even if a name is reused after a rename or deletion.
  owner_repo       = split("/", var.github_repo)
  subject_prefixes = ["repo:${var.github_repo}", "repo:${local.owner_repo[0]}@${var.github_ids.owner}/${local.owner_repo[1]}@${var.github_ids.repo}"]
  deploy_subjects  = [for p in local.subject_prefixes : "${p}:environment:${var.env}"]
  plan_subjects    = [for p in local.subject_prefixes : "${p}:pull_request"]
  oidc             = "token.actions.githubusercontent.com"

  # The application's identity (ADR 032 item 11): its own objects and outgoing mail. No parameters, no deletes on
  # backups, no reads of dumps or the audit archive.
  runtime_statements = [
    { sid = "AppFiles", actions = ["s3:GetObject", "s3:PutObject", "s3:PutObjectAcl", "s3:DeleteObject"],
    resources = ["${var.bucket_arns["media"]}/media/*"], condition = null },
    { sid = "AppFilesList", actions = ["s3:ListBucket"], resources = [var.bucket_arns["media"], var.bucket_arns["exports"]], condition = null },
    { sid = "Exports", actions = ["s3:GetObject", "s3:PutObject", "s3:PutObjectAcl", "s3:DeleteObject"],
    resources = ["${var.bucket_arns["exports"]}/*"], condition = null },
    { sid = "AddAuditExports", actions = ["s3:PutObject", "s3:PutObjectAcl"], resources = ["${var.bucket_arns["backups"]}/audit/*"], condition = null },
    { sid = "Readiness", actions = ["s3:GetObject"], resources = ["${var.bucket_arns["media"]}/healthcheck"], condition = null },
    { sid = "SendMail", actions = ["ses:SendEmail", "ses:SendRawEmail"], resources = [var.ses_identity_arn],
    condition = { test = "StringEquals", variable = "ses:FromAddress", values = [var.mail_from] } },
  ]

  deploy_statements = concat([
    { sid = "WebList", actions = ["s3:ListBucket"], resources = [var.bucket_arns["web"]], condition = null },
    { sid = "WebSync", actions = ["s3:PutObject"], resources = ["${var.bucket_arns["web"]}/*"], condition = null },
    { sid = "Artifacts", actions = ["s3:PutObject"], resources = ["${var.bucket_arns["artifacts"]}/releases/*"], condition = null },
    # A rollback puts back the page of the earlier release.
    { sid = "ReadPages", actions = ["s3:GetObject"], resources = ["${var.bucket_arns["artifacts"]}/releases/*.index.html"], condition = null },
    { sid = "RunRelease", actions = ["ssm:SendCommand"],
    resources = [var.instance_arn, "arn:aws:ssm:${var.region}:${var.account_id}:document/${var.document_name}"], condition = null },
    # GetCommandInvocation has no resource-level permission.
    { sid = "ReadCommandResult", actions = ["ssm:GetCommandInvocation"], resources = ["*"], condition = null },
    ], var.distribution_arn == null ? [] : [
    { sid = "Invalidate", actions = ["cloudfront:CreateInvalidation"], resources = [var.distribution_arn], condition = null },
  ])
}

# --- host (root) ---

data "aws_iam_policy_document" "ec2" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["ec2.amazonaws.com"]
    }
  }
}

resource "aws_iam_role" "host" {
  name               = "${var.name}-host"
  assume_role_policy = data.aws_iam_policy_document.ec2.json
}

# Written out instead of AmazonSSMManagedInstanceCore, which would allow reading every parameter in the account.
data "aws_iam_policy_document" "host" {
  #checkov:skip=CKV_AWS_356:Session Manager and metrics actions have no resource-level permissions
  #checkov:skip=CKV_AWS_111:Session Manager actions have no resource-level permissions
  statement {
    sid = "SessionManager"
    actions = [
      "ssm:UpdateInstanceInformation", "ssm:ListAssociations", "ssm:ListInstanceAssociations",
      "ssm:UpdateInstanceAssociationStatus", "ssmmessages:CreateControlChannel", "ssmmessages:CreateDataChannel",
      "ssmmessages:OpenControlChannel", "ssmmessages:OpenDataChannel", "ec2messages:AcknowledgeMessage",
      "ec2messages:DeleteMessage", "ec2messages:FailMessage", "ec2messages:GetEndpoint", "ec2messages:GetMessages",
      "ec2messages:SendReply",
    ]
    resources = ["*"]
  }
  statement {
    sid       = "Documents"
    actions   = ["ssm:GetDocument", "ssm:DescribeDocument"]
    resources = ["arn:aws:ssm:${var.region}:${var.account_id}:document/${var.document_name}"]
  }
  statement {
    sid       = "Parameters"
    actions   = ["ssm:GetParametersByPath"]
    resources = [for p in ["app", "deploy", "host"] : "arn:aws:ssm:${var.region}:${var.account_id}:parameter${var.param_prefix}/${p}"]
  }
  statement {
    sid       = "Releases"
    actions   = ["s3:GetObject"]
    resources = ["${var.bucket_arns["artifacts"]}/releases/*"]
  }
  statement {
    sid       = "Dumps"
    actions   = ["s3:PutObject"]
    resources = ["${var.bucket_arns["backups"]}/dumps/*"]
  }
  statement {
    sid       = "AppIdentity"
    actions   = ["sts:AssumeRole"]
    resources = ["arn:aws:iam::${var.account_id}:role/${var.name}-runtime"]
  }
  statement {
    sid       = "Logs"
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents", "logs:DescribeLogStreams"]
    resources = ["arn:aws:logs:${var.region}:${var.account_id}:log-group:/app/${var.env}/*"]
  }
  statement {
    sid       = "Metrics"
    actions   = ["cloudwatch:PutMetricData"]
    resources = ["*"]
    condition {
      test     = "StringEquals"
      variable = "cloudwatch:namespace"
      values   = ["erp/${var.env}"]
    }
  }
}

resource "aws_iam_role_policy" "host" {
  role   = aws_iam_role.host.id
  policy = data.aws_iam_policy_document.host.json
}

# --- application ---

data "aws_iam_policy_document" "runtime_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "AWS"
      identifiers = [aws_iam_role.host.arn]
    }
  }
}

resource "aws_iam_role" "runtime" {
  name                 = "${var.name}-runtime"
  assume_role_policy   = data.aws_iam_policy_document.runtime_trust.json
  max_session_duration = 3600
}

data "aws_iam_policy_document" "runtime" {
  dynamic "statement" {
    for_each = local.runtime_statements
    content {
      sid       = statement.value.sid
      actions   = statement.value.actions
      resources = statement.value.resources
      dynamic "condition" {
        for_each = statement.value.condition == null ? [] : [statement.value.condition]
        content {
          test     = condition.value.test
          variable = condition.value.variable
          values   = condition.value.values
        }
      }
    }
  }
}

resource "aws_iam_role_policy" "runtime" {
  role   = aws_iam_role.runtime.id
  policy = data.aws_iam_policy_document.runtime.json
}

# --- GitHub ---

resource "aws_iam_openid_connect_provider" "github" {
  url            = "https://${local.oidc}"
  client_id_list = ["sts.amazonaws.com"]
}

data "aws_iam_policy_document" "github" {
  for_each = { deploy = local.deploy_subjects, plan = local.plan_subjects }
  statement {
    actions = ["sts:AssumeRoleWithWebIdentity"]
    principals {
      type        = "Federated"
      identifiers = [aws_iam_openid_connect_provider.github.arn]
    }
    condition {
      test     = "StringEquals"
      variable = "${local.oidc}:aud"
      values   = ["sts.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "${local.oidc}:sub"
      values   = each.value
    }
  }
}

resource "aws_iam_role" "deploy" {
  name               = "${var.name}-deploy"
  assume_role_policy = data.aws_iam_policy_document.github["deploy"].json
}

data "aws_iam_policy_document" "deploy" {
  dynamic "statement" {
    for_each = local.deploy_statements
    content {
      sid       = statement.value.sid
      actions   = statement.value.actions
      resources = statement.value.resources
    }
  }
}

resource "aws_iam_role_policy" "deploy" {
  role   = aws_iam_role.deploy.id
  policy = data.aws_iam_policy_document.deploy.json
}

# Plans run with -refresh=false, so this role only needs the state file and public AMI parameters.
resource "aws_iam_role" "plan" {
  name               = "${var.name}-plan"
  assume_role_policy = data.aws_iam_policy_document.github["plan"].json
}

data "aws_iam_policy_document" "plan" {
  #checkov:skip=CKV_AWS_356:describe calls have no resource-level permissions
  statement {
    sid       = "State"
    actions   = ["s3:GetObject"]
    resources = ["${var.state_bucket_arn}/${var.env}/terraform.tfstate"]
  }
  statement {
    sid       = "StateList"
    actions   = ["s3:ListBucket"]
    resources = [var.state_bucket_arn]
  }
  statement {
    sid       = "PublicAmi"
    actions   = ["ssm:GetParameter"]
    resources = ["arn:aws:ssm:${var.region}::parameter/aws/service/*"]
  }
  statement {
    sid       = "Describe"
    actions   = ["ec2:DescribeAvailabilityZones", "ec2:DescribeManagedPrefixLists", "ec2:GetManagedPrefixListEntries"]
    resources = ["*"]
  }
}

resource "aws_iam_role_policy" "plan" {
  role   = aws_iam_role.plan.id
  policy = data.aws_iam_policy_document.plan.json
}

resource "aws_iam_account_password_policy" "this" {
  minimum_password_length        = 16
  require_lowercase_characters   = true
  require_uppercase_characters   = true
  require_numbers                = true
  require_symbols                = true
  password_reuse_prevention      = 24
  max_password_age               = 90
  allow_users_to_change_password = true
}

output "host_role_name" {
  value = aws_iam_role.host.name
}

output "role_arns" {
  value = { runtime = aws_iam_role.runtime.arn, deploy = aws_iam_role.deploy.arn, plan = aws_iam_role.plan.arn }
}

output "deploy_subjects" {
  value = local.deploy_subjects
}

output "plan_subjects" {
  value = local.plan_subjects
}

output "runtime_statements" {
  value = local.runtime_statements
}

output "deploy_statements" {
  value = local.deploy_statements
}
