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

variable "alert_email" {
  type = string
}

variable "instance_id" {
  type = string
}

variable "db_identifier" {
  type = string
}

variable "db_arn" {
  type = string
}

variable "backups_bucket" {
  type = string
}

variable "backups_policy_id" {
  type = string
}

locals {
  namespace = "erp/${var.env}"
  groups    = ["laravel", "nginx/access", "nginx/error", "php-fpm", "jobs"]

  # Metric filters on existing log records (ADR 022).
  filters = {
    http_5xx = { group = "nginx/access", pattern = "{ $.status >= 500 }" }
    lockouts = { group = "laravel", pattern = "{ ($.context.security_alert = \"ACCOUNT_LOCKED\") || ($.context.security_alert = \"REPEATED_LOCKOUT\") }" }
    super    = { group = "laravel", pattern = "{ $.context.security_alert = \"SUPER_ADMIN_LOGIN\" }" }
    audit    = { group = "laravel", pattern = "{ ($.context.security_alert = \"AUDIT_CHAIN_INVALID\") || ($.context.security_alert = \"AUDIT_EXPORT_FAILED\") }" }
    # Backup, certificate, credential and update jobs on the host share one alarm, to stay within ten.
    jobs = { group = "jobs", pattern = "{ $.result = \"failed\" }" }
  }

  host = { InstanceId = var.instance_id }
  db   = { DBInstanceIdentifier = var.db_identifier }

  alarms = {
    ec2-status  = { ns = "AWS/EC2", metric = "StatusCheckFailed", dims = local.host, op = "GreaterThanThreshold", value = 0, period = 60, count = 3, stat = "Maximum", missing = "breaching" }
    ec2-cpu     = { ns = "AWS/EC2", metric = "CPUUtilization", dims = local.host, op = "GreaterThanThreshold", value = 80, period = 300, count = 3, stat = "Average", missing = "missing" }
    memory      = { ns = local.namespace, metric = "mem_used_percent", dims = local.host, op = "GreaterThanThreshold", value = 85, period = 300, count = 3, stat = "Average", missing = "missing" }
    disk        = { ns = local.namespace, metric = "disk_used_percent", dims = local.host, op = "GreaterThanThreshold", value = 80, period = 300, count = 1, stat = "Maximum", missing = "missing" }
    rds-storage = { ns = "AWS/RDS", metric = "FreeStorageSpace", dims = local.db, op = "LessThanThreshold", value = 2147483648, period = 300, count = 1, stat = "Minimum", missing = "missing" }
    rds-cpu     = { ns = "AWS/RDS", metric = "CPUUtilization", dims = local.db, op = "GreaterThanThreshold", value = 80, period = 300, count = 3, stat = "Average", missing = "missing" }
    http-5xx    = { ns = local.namespace, metric = "http_5xx", dims = {}, op = "GreaterThanThreshold", value = 5, period = 60, count = 1, stat = "Sum", missing = "notBreaching" }
    lockouts    = { ns = local.namespace, metric = "lockouts", dims = {}, op = "GreaterThanOrEqualToThreshold", value = 3, period = 900, count = 1, stat = "Sum", missing = "notBreaching" }
    super-admin = { ns = local.namespace, metric = "super", dims = {}, op = "GreaterThanThreshold", value = 0, period = 60, count = 1, stat = "Sum", missing = "notBreaching" }
    audit-jobs  = { ns = local.namespace, metric = "audit_jobs", dims = {}, op = "GreaterThanThreshold", value = 0, period = 300, count = 1, stat = "Sum", missing = "notBreaching" }
  }
}

resource "aws_cloudwatch_log_group" "this" {
  #checkov:skip=CKV_AWS_338:90 days is LOG-04
  #checkov:skip=CKV_AWS_158:a customer KMS key costs money; CloudWatch encrypts by default
  for_each          = toset(local.groups)
  name              = "/app/${var.env}/${each.key}"
  retention_in_days = 90
}

resource "aws_cloudwatch_log_metric_filter" "this" {
  for_each       = local.filters
  name           = "${var.name}-${each.key}"
  log_group_name = aws_cloudwatch_log_group.this[each.value.group].name
  pattern        = each.value.pattern
  metric_transformation {
    name      = contains(["audit", "jobs"], each.key) ? "audit_jobs" : each.key
    namespace = local.namespace
    value     = "1"
  }
}

resource "aws_sns_topic" "alerts" {
  name              = "${var.name}-alerts"
  kms_master_key_id = null
  #checkov:skip=CKV_AWS_26:CloudWatch cannot publish through the AWS managed key; a customer key costs money. No personal data in alarms.
}

resource "aws_sns_topic_subscription" "email" {
  topic_arn = aws_sns_topic.alerts.arn
  protocol  = "email"
  endpoint  = var.alert_email
}

resource "aws_cloudwatch_metric_alarm" "this" {
  for_each            = local.alarms
  alarm_name          = "${var.name}-${each.key}"
  namespace           = each.value.ns
  metric_name         = each.value.metric
  dimensions          = each.value.dims
  statistic           = each.value.stat
  comparison_operator = each.value.op
  threshold           = each.value.value
  period              = each.value.period
  evaluation_periods  = each.value.count
  treat_missing_data  = each.value.missing
  alarm_actions       = [aws_sns_topic.alerts.arn]
}

resource "aws_cloudtrail" "this" {
  #checkov:skip=CKV_AWS_35:SSE-S3 is the spec 13 choice
  #checkov:skip=CKV_AWS_252:alarms use CloudWatch; trail delivery needs no topic
  #checkov:skip=CKV2_AWS_10:sending the trail to CloudWatch Logs costs money
  name                          = var.name
  s3_bucket_name                = var.backups_bucket
  s3_key_prefix                 = "cloudtrail"
  is_multi_region_trail         = true
  include_global_service_events = true
  enable_log_file_validation    = true
  tags                          = { backups_policy = var.backups_policy_id }
}

# Monthly manual snapshot (INF-05), on top of automated backups.
data "aws_iam_policy_document" "scheduler_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["scheduler.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [var.account_id]
    }
  }
}

resource "aws_iam_role" "scheduler" {
  name               = "${var.name}-snapshot"
  assume_role_policy = data.aws_iam_policy_document.scheduler_trust.json
}

data "aws_iam_policy_document" "scheduler" {
  statement {
    actions   = ["rds:CreateDBSnapshot"]
    resources = [var.db_arn, "arn:aws:rds:${var.region}:${var.account_id}:snapshot:${var.name}-monthly-*"]
  }
}

resource "aws_iam_role_policy" "scheduler" {
  role   = aws_iam_role.scheduler.id
  policy = data.aws_iam_policy_document.scheduler.json
}

resource "aws_scheduler_schedule" "snapshot" {
  #checkov:skip=CKV_AWS_297:no data in the schedule; a customer key costs money
  name                         = "${var.name}-monthly-snapshot"
  schedule_expression          = "cron(0 19 1 * ? *)"
  schedule_expression_timezone = "UTC"
  flexible_time_window {
    mode = "OFF"
  }
  target {
    arn      = "arn:aws:scheduler:::aws-sdk:rds:createDBSnapshot"
    role_arn = aws_iam_role.scheduler.arn
    input = jsonencode({
      DbInstanceIdentifier = var.db_identifier
      DbSnapshotIdentifier = "${var.name}-monthly-<aws.scheduler.execution-id>"
    })
  }
}

output "alarm_names" {
  value = [for a in aws_cloudwatch_metric_alarm.this : a.alarm_name]
}

output "log_retention" {
  value = { for k, g in aws_cloudwatch_log_group.this : k => g.retention_in_days }
}

output "topic_arn" {
  value = aws_sns_topic.alerts.arn
}
