# Identity module

- **Owns:** Users, credentials, MFA, sessions, roles, permissions, terminal assignment.
- **Tables:** `iam_`
- **Built in spec:** 05, 12 (privacy participants). Decisions: ADR 036.
- **Published contracts:** CurrentUser, Authorizer, UserDirectory
- **Privacy (Spec 12):** `Privacy/` holds the `PersonalDataProvider` (account data for DSARs), the `Anonymizer`
  (disable the account, revoke sessions, replace username/display name, null email ciphertext and blind index,
  delete MFA and recovery codes) and the retention handlers `identity.accounts` (anonymise after the disabled
  account of a separated employee), `identity.login_attempts` (90 days) and `identity.password_resets` (1 day).
  The seeder gives `privacy.manage` to DPO and Super Admin, `privacy.incidents.read` to Auditor, and adds DPO to
  the MFA-required roles.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
