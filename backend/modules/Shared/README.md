# Shared module

- **Owns:** Kernel: value objects (Money, Rate, Hours, Ulid), math, Clock, event bus, transactions, exceptions, pagination, schema macros.
- **Tables:** `— (platform table sys_idempotency_keys)`
- **Built in spec:** 04
- **Published contracts:** Everything in Domain/Application is usable by every module

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
