# Privacy module

- **Owns:** DSARs, consent records, retention jobs, incident register.
- **Tables:** `prv_`
- **Built in spec:** 06, 12
- **Published contracts:** `NoticeAcknowledgments` (who acknowledged which notice version).
- **Spec 06:** `prv_acknowledgments`; `GET`/`POST /me/privacy-acknowledgment` (`self.profile`); the `EnforcePrivacyAcknowledgment` middleware in the `api.v1` group, after `EnforceAuthStage`. A fully signed-in user who has not acknowledged the current notice (read through Settings' `PrivacyNotices`) gets 403 `PRIVACY_ACK_REQUIRED` everywhere except its allow-list and the public routes. The acknowledged version is cached in the session (ADR 026 items 9, 13 and 14).

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
