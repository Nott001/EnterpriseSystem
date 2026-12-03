# Shared module

- **Owns:** Kernel: value objects (Money, Rate, Hours, Ulid), math, Clock, event bus, transactions, exceptions, pagination, schema macros.
- **Tables:** `— (platform table sys_idempotency_keys)`
- **Built in spec:** 04
- **Published contracts:** Everything in Domain/Application is usable by every module
- **Privacy contracts (Spec 12, ADR 037):** `Application/Privacy/` holds the cross-module contracts every module
  implements and Privacy collects by container tag: `PersonalDataProvider`, `RetentionHandler`, `Anonymizer`,
  `ConsentRegistry`, `ConsentWithdrawalHandler`, with DTOs (`SubjectRef`, `PersonalDataSet`, `InventoryEntry`,
  `RetentionCategory`, `DisposalResult`, `AnonymizationPlan`, `AnonymizationResult`, `HeldSubjects`,
  `AnonymizedName`). `AnonymizedName` is HMAC-SHA256(subject ULID, `BLIND_INDEX_KEY`) truncated to 8 hex, so the
  same person anonymises identically in every module. Shared also owns the `shared.idempotency_keys` retention
  handler (1 day).

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
