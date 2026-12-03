variable "name" {
  type = string
}

variable "param_prefix" {
  type = string
}

variable "subnet_ids" {
  type = list(string)
}

variable "security_group_id" {
  type = string
}

variable "disposable" {
  type = bool
}

variable "backup_retention_days" {
  type = number
}

variable "secrets_version" {
  description = "Increase to regenerate every generated secret (docs/runbooks/key-rotation.md)."
  type        = number
}

# Ephemeral values never reach the plan or the state (ADR 032 item 12).
ephemeral "random_password" "this" {
  for_each = toset(["db-master", "db-migrator", "db-app", "db-readonly", "db-retention", "app-key", "blind-index"])
  length   = each.key == "app-key" ? 32 : 40
  special  = false
}

locals {
  # /deploy/* is read by root on the host only while deploying. The application never sees it.
  # Generated value => parameter it is stored in.
  secret_parameters = {
    db-master    = "deploy/DB_ADMIN_PASSWORD"
    db-migrator  = "deploy/DB_MIGRATOR_PASSWORD"
    db-readonly  = "deploy/DB_READONLY_PASSWORD"
    db-app       = "app/DB_PASSWORD"
    db-retention = "app/DB_RETENTION_PASSWORD" # Spec 12 (ADR 037): the retention job's app_retention user
  }
  db_parameters = {
    require_secure_transport        = "1"
    tls_version                     = "TLSv1.2,TLSv1.3"
    time_zone                       = "UTC"
    character_set_server            = "utf8mb4"
    collation_server                = "utf8mb4_0900_ai_ci"
    log_bin_trust_function_creators = "0"
    slow_query_log                  = "1"
    long_query_time                 = "0.5"
    log_output                      = "FILE"
    sql_mode                        = "STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION"
  }
}

resource "aws_ssm_parameter" "secret" {
  #checkov:skip=CKV_AWS_337:the aws/ssm key is free; a customer key costs money
  for_each         = local.secret_parameters
  name             = "${var.param_prefix}/${each.value}"
  type             = "SecureString"
  value_wo         = ephemeral.random_password.this[each.key].result
  value_wo_version = var.secrets_version
}

# The application and blind index keys must outlive password rotations, so they are never regenerated in place.
resource "aws_ssm_parameter" "app_key" {
  #checkov:skip=CKV_AWS_337:the aws/ssm key is free; a customer key costs money
  name             = "${var.param_prefix}/app/APP_KEY"
  type             = "SecureString"
  value_wo         = "base64:${base64encode(ephemeral.random_password.this["app-key"].result)}"
  value_wo_version = 1
}

resource "aws_ssm_parameter" "blind_index_key" {
  #checkov:skip=CKV_AWS_337:the aws/ssm key is free; a customer key costs money
  name             = "${var.param_prefix}/app/BLIND_INDEX_KEY"
  type             = "SecureString"
  value_wo         = ephemeral.random_password.this["blind-index"].result
  value_wo_version = 1
}

resource "aws_db_subnet_group" "this" {
  name       = var.name
  subnet_ids = var.subnet_ids
}

resource "aws_db_parameter_group" "this" {
  name   = "${var.name}-mysql84"
  family = "mysql8.4"
  dynamic "parameter" {
    for_each = local.db_parameters
    content {
      name         = parameter.key
      value        = parameter.value
      apply_method = "pending-reboot"
    }
  }
}

resource "aws_db_instance" "this" {
  #checkov:skip=CKV_AWS_157:Single-AZ is the accepted risk OPS-02
  #checkov:skip=CKV_AWS_118:enhanced monitoring is not free
  #checkov:skip=CKV_AWS_353:Performance Insights does not support this class with MySQL
  #checkov:skip=CKV_AWS_354:Performance Insights is off
  #checkov:skip=CKV_AWS_161:the application connects with database users (01b section 7)
  #checkov:skip=CKV_AWS_293:off only for the disposable preview (ADR 032 item 9)
  #checkov:skip=CKV_AWS_133:retention is an input, 1 day on the Free plan (ADR 032 item 6)
  #checkov:skip=CKV2_AWS_69:require_secure_transport is set through a dynamic block and covered by a test
  identifier                      = var.name
  engine                          = "mysql"
  engine_version                  = "8.4"
  instance_class                  = "db.t4g.micro"
  allocated_storage               = 20
  storage_type                    = "gp3"
  storage_encrypted               = true
  multi_az                        = false
  publicly_accessible             = false
  username                        = "erp_admin"
  password_wo                     = ephemeral.random_password.this["db-master"].result
  password_wo_version             = var.secrets_version
  db_subnet_group_name            = aws_db_subnet_group.this.name
  vpc_security_group_ids          = [var.security_group_id]
  parameter_group_name            = aws_db_parameter_group.this.name
  ca_cert_identifier              = "rds-ca-rsa2048-g1"
  backup_retention_period         = var.backup_retention_days
  backup_window                   = "19:00-19:30"
  maintenance_window              = "sun:20:00-sun:20:30"
  auto_minor_version_upgrade      = true
  copy_tags_to_snapshot           = true
  deletion_protection             = !var.disposable
  skip_final_snapshot             = var.disposable
  final_snapshot_identifier       = var.disposable ? null : "${var.name}-final"
  enabled_cloudwatch_logs_exports = ["error", "slowquery"]
  database_insights_mode          = "standard"
}

output "instance" {
  value     = aws_db_instance.this
  sensitive = true
}

output "parameters" {
  value = { for p in aws_db_parameter_group.this.parameter : p.name => p.value }
}
