variable "env" {
  type    = string
  default = "preview"
}

variable "app_domain" {
  description = "Public name of the application, for example erp.example.com."
  type        = string
}

variable "mail_domain" {
  description = "Domain verified in SES."
  type        = string
}

variable "alert_email" {
  type = string
}

variable "github_repo" {
  description = "owner/name"
  type        = string
  validation {
    condition     = can(regex("^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$", var.github_repo))
    error_message = "Use owner/name."
  }
}

variable "github_ids" {
  description = "Owner and repository IDs: gh api repos/OWNER/NAME --jq '{owner: .owner.id, repo: .id}'."
  type        = object({ owner = number, repo = number })
}

variable "disposable" {
  description = "No deletion protection, final snapshot or Object Lock (ADR 032 item 9)."
  type        = bool
  default     = true
  validation {
    condition     = var.env != "prod" || !var.disposable
    error_message = "Production must not be disposable."
  }
}

variable "backup_retention_days" {
  type    = number
  default = 1
  validation {
    condition     = var.env != "prod" || var.backup_retention_days >= 7
    error_message = "Production keeps at least 7 days (INF-05)."
  }
}

variable "secrets_version" {
  type    = number
  default = 1
}

variable "anomaly_monitor" {
  type    = bool
  default = true
}

variable "edge" {
  description = "What sits in front of the host: cloudfront (Spec 13) or cloudflare (ADR 036, while AWS has not verified the account)."
  type        = string
  default     = "cloudflare"
  validation {
    condition     = contains(["cloudfront", "cloudflare"], var.edge) && (var.env != "prod" || var.edge == "cloudfront")
    error_message = "Use cloudfront or cloudflare; production uses cloudfront (ADR 036)."
  }
}
