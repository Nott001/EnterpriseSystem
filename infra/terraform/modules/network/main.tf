variable "name" {
  type = string
}

variable "edge" {
  description = "cloudfront or cloudflare (ADR 036)."
  type        = string
}

locals {
  # https://www.cloudflare.com/ips-v4, read 2026-12-03. Check again when Cloudflare announces a change (ADR 036).
  cloudflare_ipv4 = [
    "173.245.48.0/20", "103.21.244.0/22", "103.22.200.0/22", "103.31.4.0/22", "141.101.64.0/18", "108.162.192.0/18", "190.93.240.0/20", "188.114.96.0/20",
    "197.234.240.0/22", "198.41.128.0/17", "162.158.0.0/15", "104.16.0.0/13", "104.24.0.0/14", "172.64.0.0/13", "131.0.72.0/22",
  ]
}

data "aws_availability_zones" "this" {
  state = "available"
  filter {
    name   = "zone-id"
    values = ["apse1-az1", "apse1-az2"]
  }
}

data "aws_ec2_managed_prefix_list" "cloudfront" {
  name = "com.amazonaws.global.cloudfront.origin-facing"
}

resource "aws_vpc" "this" {
  #checkov:skip=CKV2_AWS_11:VPC flow logs cost money; CloudTrail, nginx and CloudFront cover the preview
  cidr_block           = "10.20.0.0/16"
  enable_dns_support   = true
  enable_dns_hostnames = true
  tags                 = { Name = var.name }
}

resource "aws_default_security_group" "this" {
  vpc_id = aws_vpc.this.id
}

resource "aws_internet_gateway" "this" {
  vpc_id = aws_vpc.this.id
}

resource "aws_subnet" "public" {
  count             = 2
  vpc_id            = aws_vpc.this.id
  cidr_block        = cidrsubnet(aws_vpc.this.cidr_block, 8, count.index)
  availability_zone = data.aws_availability_zones.this.names[count.index]
  tags              = { Name = "${var.name}-public-${count.index}" }
}

resource "aws_subnet" "private" {
  count             = 2
  vpc_id            = aws_vpc.this.id
  cidr_block        = cidrsubnet(aws_vpc.this.cidr_block, 8, 10 + count.index)
  availability_zone = data.aws_availability_zones.this.names[count.index]
  tags              = { Name = "${var.name}-private-${count.index}" }
}

resource "aws_route_table" "public" {
  vpc_id = aws_vpc.this.id
  route {
    cidr_block = "0.0.0.0/0"
    gateway_id = aws_internet_gateway.this.id
  }
}

resource "aws_route_table_association" "public" {
  count          = 2
  subnet_id      = aws_subnet.public[count.index].id
  route_table_id = aws_route_table.public.id
}

# S3 traffic from the host stays inside AWS. With Cloudflare in front, nginx reads the SPA and product images through
# this endpoint, and the bucket policies admit those reads only from it (ADR 036). Gateway endpoints are free.
resource "aws_vpc_endpoint" "s3" {
  vpc_id            = aws_vpc.this.id
  service_name      = "com.amazonaws.ap-southeast-1.s3"
  vpc_endpoint_type = "Gateway"
  route_table_ids   = [aws_route_table.public.id]
  tags              = { Name = "${var.name}-s3" }
}

# Private subnets have no internet route and there is no NAT gateway.
resource "aws_route_table" "private" {
  vpc_id = aws_vpc.this.id
}

resource "aws_route_table_association" "private" {
  count          = 2
  subnet_id      = aws_subnet.private[count.index].id
  route_table_id = aws_route_table.private.id
}

resource "aws_security_group" "app" {
  #checkov:skip=CKV2_AWS_5:attached in the compute module
  name        = "${var.name}-app"
  description = "Application host"
  vpc_id      = aws_vpc.this.id
}

# INF-03: the only way in is from the edge. No port 22; administration goes through Session Manager.
resource "aws_vpc_security_group_ingress_rule" "app" {
  count             = var.edge == "cloudfront" ? 1 : 0
  security_group_id = aws_security_group.app.id
  description       = "HTTPS from CloudFront"
  from_port         = 443
  to_port           = 443
  ip_protocol       = "tcp"
  prefix_list_id    = data.aws_ec2_managed_prefix_list.cloudfront.id
}

moved {
  from = aws_vpc_security_group_ingress_rule.app
  to   = aws_vpc_security_group_ingress_rule.app[0]
}

resource "aws_vpc_security_group_ingress_rule" "cloudflare" {
  for_each          = toset(var.edge == "cloudflare" ? local.cloudflare_ipv4 : [])
  security_group_id = aws_security_group.app.id
  description       = "HTTPS from Cloudflare"
  from_port         = 443
  to_port           = 443
  ip_protocol       = "tcp"
  cidr_ipv4         = each.value
}

resource "aws_vpc_security_group_egress_rule" "https" {
  security_group_id = aws_security_group.app.id
  description       = "HTTPS to AWS APIs, OS updates, Cloudflare and Lets Encrypt"
  from_port         = 443
  to_port           = 443
  ip_protocol       = "tcp"
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_vpc_security_group_egress_rule" "mysql" {
  security_group_id            = aws_security_group.app.id
  description                  = "MySQL to RDS"
  from_port                    = 3306
  to_port                      = 3306
  ip_protocol                  = "tcp"
  referenced_security_group_id = aws_security_group.db.id
}

resource "aws_security_group" "db" {
  #checkov:skip=CKV2_AWS_5:attached in the database module
  name        = "${var.name}-db"
  description = "RDS"
  vpc_id      = aws_vpc.this.id
}

resource "aws_vpc_security_group_ingress_rule" "db" {
  security_group_id            = aws_security_group.db.id
  description                  = "MySQL from the application host"
  from_port                    = 3306
  to_port                      = 3306
  ip_protocol                  = "tcp"
  referenced_security_group_id = aws_security_group.app.id
}

output "public_subnet_id" {
  value = aws_subnet.public[0].id
}

output "private_subnet_ids" {
  value = aws_subnet.private[*].id
}

output "app_security_group_id" {
  value = aws_security_group.app.id
}

output "db_security_group_id" {
  value = aws_security_group.db.id
}

output "app_ingress" {
  value = [for r in concat(aws_vpc_security_group_ingress_rule.app, values(aws_vpc_security_group_ingress_rule.cloudflare)) : {
    from_port      = r.from_port
    to_port        = r.to_port
    protocol       = r.ip_protocol
    prefix_list_id = r.prefix_list_id
    cidr           = r.cidr_ipv4
  }]
}

output "s3_endpoint_id" {
  value = aws_vpc_endpoint.s3.id
}

output "db_ingress_source" {
  value = aws_vpc_security_group_ingress_rule.db.referenced_security_group_id
}

output "rule_descriptions" {
  value = concat(
    [
      aws_security_group.app.description,
      aws_security_group.db.description,
      aws_vpc_security_group_egress_rule.https.description,
      aws_vpc_security_group_egress_rule.mysql.description,
      aws_vpc_security_group_ingress_rule.db.description,
    ],
    aws_vpc_security_group_ingress_rule.app[*].description,
    [for r in aws_vpc_security_group_ingress_rule.cloudflare : r.description],
  )
}
