# Privacy module

- **Owns:** DSARs, consent records, retention jobs, legal holds, incident register.
- **Tables:** `prv_`
- **Built in spec:** 06, 12. Decisions: ADR 036; documentation pack in `docs/privacy/` and `docs/security/`.
- **Published contracts:** `NoticeAcknowledgments` (who acknowledged which notice version) and
  `Contracts/PrivacyPendingActions` (open breach deadlines, DSARs due/overdue, retention failures).
- **Spec 06:** `prv_acknowledgments`; `GET`/`POST /me/privacy-acknowledgment` (`self.profile`); the `EnforcePrivacyAcknowledgment` middleware in the `api.v1` group, after `EnforceAuthStage`. A fully signed-in user who has not acknowledged the current notice (read through Settings' `PrivacyNotices`) gets 403 `PRIVACY_ACK_REQUIRED` everywhere except its allow-list and the public routes. The acknowledged version is cached in the session (ADR 026 items 9, 13 and 14).
- **Spec 12 (Privacy Center):** `/privacy` with Requests (DSARs), Retention, Legal holds, Consents,
  Acknowledgments and Incidents. `privacy.manage` for DPO and Super Admin; `privacy.incidents.read` for Auditor
  (read-only incidents). DSAR access bundles go through Reporting's `BundleExports` as an AES-256 ZIP, with the
  passphrase shown once. Erasure runs each module's `Anonymizer`; retained data is blocked, held data untouched.
- **Retention:** `privacy:retention {--dry-run}` runs nightly (02:30 Asia/Manila) per category through each
  module's `RetentionHandler`, writes `prv_disposal_log` (counts, no PI) and alerts `RETENTION_FAILED`.
- **Incidents:** marking a personal data breach sets `npc_deadline_at = discovered_at + 72 h`;
  `privacy:breach-reminders` fires once at 24/48/66 hours and an overdue alert at 72 hours.
- **Contracts it consumes:** the Shared privacy contracts (`PersonalDataProvider`, `RetentionHandler`,
  `Anonymizer`, `ConsentRegistry`, `ConsentWithdrawalHandler`) collected by container tag, plus `EmployeeDirectory`
  and `UserDirectory` to resolve a subject.
- **Docs:** ROPA, PIA template, cross-border assessment and NPC assessment in `docs/privacy/`; breach and DSAR
  templates in `docs/privacy/templates/`; runbooks in `docs/runbooks/`.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
