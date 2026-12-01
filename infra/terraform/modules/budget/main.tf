variable "name" {
  type = string
}

variable "alert_email" {
  type = string
}

variable "anomaly_monitor" {
  description = "New accounts may already have the one allowed service monitor; turn off if apply reports the limit."
  type        = bool
}

locals {
  # Net cost after credits (INF-06), and gross cost so credit burn is visible (ADR 031).
  budgets = {
    net   = { credits = true, limits = ["1", "5", "10"] }
    gross = { credits = false, limits = ["25", "50", "90"] }
  }
}

resource "aws_budgets_budget" "this" {
  for_each     = local.budgets
  name         = "${var.name}-${each.key}"
  budget_type  = "COST"
  time_unit    = "MONTHLY"
  limit_unit   = "USD"
  limit_amount = each.value.limits[2]

  cost_types {
    include_credit = each.value.credits
    include_refund = each.value.credits
  }

  dynamic "notification" {
    for_each = each.value.limits
    content {
      comparison_operator        = "GREATER_THAN"
      notification_type          = "ACTUAL"
      threshold                  = tonumber(notification.value)
      threshold_type             = "ABSOLUTE_VALUE"
      subscriber_email_addresses = [var.alert_email]
    }
  }
}

resource "aws_ce_anomaly_monitor" "this" {
  count             = var.anomaly_monitor ? 1 : 0
  name              = var.name
  monitor_type      = "DIMENSIONAL"
  monitor_dimension = "SERVICE"
}

resource "aws_ce_anomaly_subscription" "this" {
  count            = var.anomaly_monitor ? 1 : 0
  name             = var.name
  frequency        = "DAILY"
  monitor_arn_list = [aws_ce_anomaly_monitor.this[0].arn]
  subscriber {
    type    = "EMAIL"
    address = var.alert_email
  }
  threshold_expression {
    dimension {
      key           = "ANOMALY_TOTAL_IMPACT_ABSOLUTE"
      match_options = ["GREATER_THAN_OR_EQUAL"]
      values        = ["1"]
    }
  }
}

output "thresholds" {
  value = flatten([for b in local.budgets : b.limits])
}
