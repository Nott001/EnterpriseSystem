# Settings module

- **Owns:** Typed, validated, versioned configuration; the company logo; the privacy notice versions.
- **Tables:** `sys_settings`, `sys_privacy_notices`
- **Built in spec:** 04 (core), 06 (HTTP API and pages)
- **Published contracts:** `SettingsReader`, `SettingsSchema`, `SettingDefinition`, `SettingType`, `PrivacyNotices`, `PrivacyNotice`, `SettingsAuditTrail` (a port the app layer binds to the Audit logger), `Events\SettingsChanged` (all in `Contracts\`).
- **Endpoints (spec 06):** `GET /settings/schema`, `GET|PATCH /settings/{group}` (ETag, If-Match, re-auth), `POST /settings/company/logo` (VAL-05), `GET /company/logo` (public), `GET /privacy/notice` (public), `POST /privacy/notices`.
- **Writes:** every settings change goes through `Application\SettingsWriter` (group lock, ETag check, versioned UPDATE/INSERT, one audit row, `SettingsChanged` after commit).

Settings may depend on Shared and its own contracts only (01 §2). Auditing goes through `SettingsAuditTrail`, bound in `app/Providers/AppServiceProvider` (which also classifies `settings.privacy` DPO fields as PI). Other modules may use only this module's `Contracts\` namespace. Domain, Application and Infrastructure are private.
