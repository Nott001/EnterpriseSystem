output "cloudflare_records" {
  description = "Add these in Cloudflare as DNS only, except a record typed \"(proxied)\"."
  value = concat(
    [for r in module.cdn.certificate_records : { type = r.resource_record_type, name = r.resource_record_name, value = r.resource_record_value }],
    # ADR 036: with Cloudflare in front, the app record points at the host and is proxied (orange cloud).
    var.edge == "cloudfront" ? [
      { type = "CNAME", name = var.app_domain, value = module.cdn.distribution.domain },
      { type = "A", name = local.origin_domain, value = module.compute.public_ip },
      ] : [
      { type = "A (proxied)", name = var.app_domain, value = module.compute.public_ip },
    ],
    [
      { type = "MX 10", name = "mail.${var.mail_domain}", value = "feedback-smtp.${local.region}.amazonses.com" },
      { type = "TXT", name = "mail.${var.mail_domain}", value = "v=spf1 include:amazonses.com -all" },
      { type = "TXT", name = "_dmarc.${var.mail_domain}", value = "v=DMARC1; p=quarantine; adkim=s; aspf=r" },
      { type = "CAA", name = local.origin_domain, value = "0 issue \"letsencrypt.org\"" },
    ],
    [for t in aws_sesv2_email_identity.this.dkim_signing_attributes[0].tokens : { type = "CNAME", name = "${t}._domainkey.${var.mail_domain}", value = "${t}.dkim.amazonses.com" }],
  )
}

output "github_variables" {
  description = "Set as variables of the GitHub repository (not secrets). The plan job runs outside the environment."
  value = {
    AWS_DEPLOY_ROLE  = module.iam.role_arns.deploy
    AWS_PLAN_ROLE    = module.iam.role_arns.plan
    WEB_BUCKET       = module.storage.buckets["web"].name
    ARTIFACTS_BUCKET = module.storage.buckets["artifacts"].name
    CLOUDFRONT_ID    = try(module.cdn.distribution.id, "")
    INSTANCE_ID      = module.compute.instance.id
    RELEASE_DOCUMENT = module.compute.document
    APP_DOMAIN       = var.app_domain
    MAIL_DOMAIN      = var.mail_domain
    TF_STATE_BUCKET  = "erp-lite-tfstate-${local.account_id}"
  }
}
