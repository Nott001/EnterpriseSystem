variable "name" {
  type = string
}

variable "subnet_id" {
  type = string
}

variable "security_group_id" {
  type = string
}

variable "instance_role_name" {
  type = string
}

variable "artifacts_bucket" {
  type = string
}

variable "param_prefix" {
  type = string
}

data "aws_ssm_parameter" "ami" {
  name = "/aws/service/ami-amazon-linux-latest/al2023-ami-kernel-default-x86_64"
}

resource "aws_ebs_encryption_by_default" "this" {
  enabled = true
}

resource "aws_iam_instance_profile" "this" {
  name = "${var.name}-host"
  role = var.instance_role_name
}

# No user data and no secrets: the deploy document provisions the host from the verified release.
resource "aws_instance" "this" {
  #checkov:skip=CKV_AWS_126:detailed monitoring is not free
  #checkov:skip=CKV2_AWS_41:profile attached below
  #checkov:skip=CKV_AWS_88:no NAT gateway; inbound is limited to CloudFront
  ami                         = data.aws_ssm_parameter.ami.insecure_value
  instance_type               = "t3.micro"
  subnet_id                   = var.subnet_id
  vpc_security_group_ids      = [var.security_group_id]
  iam_instance_profile        = aws_iam_instance_profile.this.name
  associate_public_ip_address = false # the Elastic IP below is its only public address
  ebs_optimized               = true

  credit_specification {
    cpu_credits = "standard"
  }

  metadata_options {
    http_tokens                 = "required"
    http_put_response_hop_limit = 1
    http_endpoint               = "enabled"
  }

  root_block_device {
    encrypted   = true
    volume_type = "gp3"
    volume_size = 20
  }

  tags = { Name = var.name }

  lifecycle {
    # Once the Elastic IP is attached, AWS reports a public address; without this every plan would replace the host.
    ignore_changes = [ami, associate_public_ip_address]
  }
}

resource "aws_eip" "this" {
  instance = aws_instance.this.id
  domain   = "vpc"
}

locals {
  patterns = {
    ReleaseId = "^[A-Za-z0-9._-]{1,64}$"
    Sha256    = "^[a-f0-9]{64}$"
    Action    = "^(deploy|rollback)$"
  }
}

# The only command the pipeline may run. Parameters are validated by SSM and again in the script.
resource "aws_ssm_document" "release" {
  name            = "${var.name}-release"
  document_type   = "Command"
  document_format = "JSON"
  content = jsonencode({
    schemaVersion = "2.2"
    description   = "Deploy a verified release or roll back (spec 13)."
    parameters = {
      ReleaseId = { type = "String", allowedPattern = local.patterns.ReleaseId }
      Sha256    = { type = "String", allowedPattern = local.patterns.Sha256 }
      Action    = { type = "String", allowedPattern = local.patterns.Action }
    }
    mainSteps = [{
      action = "aws:runShellScript"
      name   = "release"
      inputs = {
        timeoutSeconds = "1500"
        runCommand = [
          "#!/bin/bash",
          "set -euo pipefail",
          "umask 077",
          "export ERP_PARAM_PREFIX='${var.param_prefix}' ERP_ARTIFACTS='${var.artifacts_bucket}'",
          "if [ '{{Action}}' = rollback ]; then exec /srv/app/current/infra/deploy/rollback.sh; fi",
          "t=$(mktemp -d); trap 'rm -rf \"$t\"' EXIT",
          "aws s3 cp --only-show-errors 's3://${var.artifacts_bucket}/releases/{{ReleaseId}}.tar.gz' \"$t/r.tgz\"",
          "echo '{{Sha256}}  '\"$t/r.tgz\" | sha256sum -c --quiet",
          "mkdir \"$t/x\" && tar -xzf \"$t/r.tgz\" -C \"$t/x\" --no-same-owner",
          "\"$t/x/infra/deploy/deploy.sh\" \"$t/x\" '{{ReleaseId}}'",
        ]
      }
    }]
  })
}

output "instance" {
  value = aws_instance.this
}

output "public_ip" {
  value = aws_eip.this.public_ip
}

output "document" {
  value = aws_ssm_document.release.name
}

output "document_parameters" {
  value = { for k, v in jsondecode(aws_ssm_document.release.content).parameters : k => v.allowedPattern }
}
