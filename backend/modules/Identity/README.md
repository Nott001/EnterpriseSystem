# Identity module

- **Owns:** Users, credentials, MFA, sessions, roles, permissions, terminal assignment.
- **Tables:** `iam_`
- **Built in spec:** 05
- **Published contracts:** CurrentUser, Authorizer, UserDirectory

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
