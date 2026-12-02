variable "name" {
  type = string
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

# INF-03: the only way in. No port 22; administration goes through Session Manager.
resource "aws_vpc_security_group_ingress_rule" "app" {
  security_group_id = aws_security_group.app.id
  description       = "HTTPS from CloudFront"
  from_port         = 443
  to_port           = 443
  ip_protocol       = "tcp"
  prefix_list_id    = data.aws_ec2_managed_prefix_list.cloudfront.id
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
  value = {
    from_port      = aws_vpc_security_group_ingress_rule.app.from_port
    to_port        = aws_vpc_security_group_ingress_rule.app.to_port
    protocol       = aws_vpc_security_group_ingress_rule.app.ip_protocol
    prefix_list_id = aws_vpc_security_group_ingress_rule.app.prefix_list_id
    cidr           = aws_vpc_security_group_ingress_rule.app.cidr_ipv4
  }
}

output "db_ingress_source" {
  value = aws_vpc_security_group_ingress_rule.db.referenced_security_group_id
}

output "rule_descriptions" {
  value = [
    aws_security_group.app.description,
    aws_security_group.db.description,
    aws_vpc_security_group_ingress_rule.app.description,
    aws_vpc_security_group_egress_rule.https.description,
    aws_vpc_security_group_egress_rule.mysql.description,
    aws_vpc_security_group_ingress_rule.db.description,
  ]
}
