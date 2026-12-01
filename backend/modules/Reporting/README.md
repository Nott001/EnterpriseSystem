# Reporting module

- **Owns:** Read models (projections), report queries, exports, dashboard aggregation.
- **Tables:** `rpt_`
- **Built in spec:** 06 (dashboard), 11
- **Published contracts:** `DashboardWidgetRegistry`, `DashboardWidget`
- **Spec 06:** `GET /dashboard` (`dashboard.view`) returns the widgets the caller's permissions allow, in registration order. Built-in widgets: `security` (`self.profile`, from Identity's `AccountSecurity`) and `system` (`settings.read`: app version, the last audit chain verification, the failed-jobs count). Each widget's data is cached for 60 s under `dashboard:{user_ulid}:{key}`.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
