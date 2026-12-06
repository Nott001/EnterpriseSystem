# 02 — API Standard

> Standard: every endpoint in every spec follows this. Each build spec lists its
> endpoints and adds them to `docs/openapi.yaml` (OpenAPI 3.1, the single source
> of truth). Contract tests check real responses against the spec.

## 1. Basics

- Base path **`/api/v1`**. JSON only (`application/json; charset=utf-8`).
  Reject other content types with 415. Multipart is accepted only on the upload
  routes listed in `config('api.upload_routes')`.
- **Same origin** as the SPA. Authentication uses the session cookie (Sanctum
  SPA). Unsafe methods (POST/PUT/PATCH/DELETE) need the CSRF token header
  `X-XSRF-TOKEN`.
- Resource-oriented, plural nouns, kebab-case paths:
  `/pos/profiles/{profileId}/pages`. State changes that aren't plain field edits
  are **action sub-resources**: `POST /payroll/runs/{id}/approve`.
- IDs in paths and bodies are ULIDs. The server **always** checks that the
  caller may access *that* object (BOLA protection). Hard-to-guess IDs are not a
  security control.

## 2. Requests

- Field names are `snake_case`. Money is `*_centavos` (integer), rates
  `*_ppm` (integer), hours `*_x100` (integer), dates `YYYY-MM-DD`, timestamps
  ISO 8601 with offset.
- **Unknown fields are rejected** with 422. This stops mass assignment and
  BOPLA. Every FormRequest whitelists fields.
- Limits: body ≤ 1 MB (uploads ≤ 5 MB, multipart only on upload endpoints);
  strings have max lengths; arrays have max sizes.
- Free-text fields pass the PAN detector (VAL-08) and answer 422
  `PAN_DETECTED` on a match; the request body is then never logged.
- **List query parameters:**
  - `page[number]`, `page[size]` (default 25, **max 100**)
  - `sort=field,-other` (whitelisted fields only)
  - `filter[field]=value`, `filter[from]`, `filter[to]`
  - `q` for free-text search (min 2 chars)

## 3. Responses

```json
// single
{ "data": { "id": "01J...", "type": "employee", ... }, "meta": { "etag": "\"a1b2\"" } }

// list
{ "data": [ ... ],
  "meta": { "page": { "number": 1, "size": 25, "total": 240, "total_pages": 10 } },
  "links": { "next": "/api/v1/employees?page[number]=2", "prev": null } }
```

- Sensitive fields are **omitted or masked** unless the caller has the specific
  permission (e.g. `employees.read_sensitive`). Masked formats: government IDs
  and bank accounts show the last 4 digits (`•••• 6789`); other identifiers
  `•••-•••-123`; fully hidden fields are omitted. SPI is masked in every `GET`,
  even for permitted callers, who reveal fields explicitly through a reveal
  action. Masking happens server-side in the API Resource, never in JS.
- Binary content (images, files) is streamed by the API with a fixed
  `Content-Type`, `X-Content-Type-Options: nosniff` and
  `Cache-Control: private`; downloads add `Content-Disposition: attachment`.
  There are no signed URLs to private objects.
- Never return password hashes, MFA secrets, tokens, internal IDs, stack traces
  or SQL.

## 4. Errors: RFC 9457 Problem Details

`Content-Type: application/problem+json`

```json
{
  "type": "https://{{APP_DOMAIN}}/problems/validation-failed",
  "title": "Your request has invalid fields.",
  "status": 422,
  "detail": "2 fields need attention.",
  "instance": "/api/v1/employees",
  "code": "VALIDATION_FAILED",
  "errors": { "tin": ["TIN must be 9 or 12 digits."], "date_hired": ["Required."] },
  "trace_id": "01J..."
}
```

| Status | Use |
|---|---|
| 200 / 201 / 204 | OK / created (with `Location`) / no content |
| 400 | Malformed JSON, bad query parameter |
| 401 | Not authenticated |
| 403 | Authenticated but not permitted (same body whether or not the object exists, when existence itself is sensitive) |
| 404 | Not found (also used instead of 403 to hide existence, where specified) |
| 409 | Business conflict (e.g. shift already open, pay run not in the right state) |
| 412 | `If-Match` ETag mismatch (someone else edited) |
| 415 / 422 | Wrong content type / validation or domain rule failed (`code` is stable, e.g. `PAYRUN_SOD_VIOLATION`) |
| 423 | Account locked |
| 428 | `If-Match` or `Idempotency-Key` header missing where required |
| 429 | Rate limited (`Retry-After` header) |
| 500 | Unexpected error: generic message plus `trace_id` only |

Optional members:
- `problems: [{path, message, code?}]` for multi-problem validations (catalog
  publish and validate);
- extension members named per code, e.g. `PRICE_CHANGED` carries `quote`.

Cross-cutting codes: `VALIDATION_FAILED` (also for unknown fields),
`MALFORMED_JSON`, `INVALID_QUERY_PARAMETER`, `UNSUPPORTED_MEDIA_TYPE`,
`PAYLOAD_TOO_LARGE`, `NOT_FOUND`, `METHOD_NOT_ALLOWED`, `FORBIDDEN`,
`UNAUTHENTICATED`, `SESSION_EXPIRED`, `CSRF_TOKEN_MISMATCH` (419),
`REAUTH_REQUIRED` (401; the client opens the step-up dialog and retries),
`AUTH_MFA_REQUIRED` and `PASSWORD_CHANGE_REQUIRED` (403 while a sign-in is
restricted), `PRIVACY_ACK_REQUIRED` (403 until the current privacy notice is
acknowledged), `VIEW_AS_READ_ONLY` and `VIEW_AS_HIDDEN` (403 while viewing as
another user), `IF_MATCH_REQUIRED` / `IDEMPOTENCY_KEY_REQUIRED` (428),
`ETAG_MISMATCH` (412), `IDEMPOTENCY_KEY_REUSED`, `IDEMPOTENCY_IN_PROGRESS`,
`CONCURRENT_UPDATE`, `RATE_LIMITED`, `PAN_DETECTED`, `EXPORT_TOO_LARGE`,
`INTERNAL_ERROR`.
The domain error codes for each module are listed in that module's spec.

## 5. Concurrency and idempotency

- `GET` on a single editable resource returns an `ETag` (derived from
  `ulid:version`). `PATCH`/`PUT`/`DELETE` on users, employees, products and
  their modifiers, profiles and pages, settings, rule sets, pay entries, access
  reviews, DSARs and incidents **require `If-Match`**, as does publishing a
  profile. Missing → 428, stale → 412. Full-set replacements that are rare and
  audited (terminal profile and user assignments) don't need it.
- **`Idempotency-Key` header (UUID/ULID) is required** on money-moving or
  irreversible POSTs: create sale, void, refund, close shift, approve and
  release a pay run, and DSAR anonymization.
  - Keys are stored per user for 24 h, with a hash of the request.
  - Same key + same body → replay the stored response.
  - Same key + different body → 422 `IDEMPOTENCY_KEY_REUSED`.

## 6. Rate limits (defaults; configurable)

| Scope | Limit |
|---|---|
| `POST /auth/login` | 5/min per username + IP, 20/min per IP; progressive lockout (spec 05) |
| MFA verify / password reset request | 5/min per user/IP |
| Authenticated API | 120/min per user |
| POS sale endpoints | 60/min per user |
| Supervisor authorization at the till | counts toward the supervisor's login lockout (AUTH-04) |
| Exports | 10/hour per user |
| Uploads | 20/hour per user |

## 7. Versioning and deprecation

- Additive changes stay in v1. Breaking changes go to `/api/v2`, and v1 is kept
  for at least one release with `Deprecation` and `Sunset` headers.
- `docs/openapi.yaml` is updated in the same change as the code. CI fails if
  routes and spec drift (route-list vs OpenAPI paths check).

## 8. Health and meta

- `GET /api/v1/health`: public. Returns `{ "status": "ok", "version": "x.y.z" }`
  only.
- `GET /api/v1/health/ready`: checks DB, storage and queue. Allowed only from
  localhost or the monitoring IP, otherwise 404.
- Routes and `docs/openapi.yaml` are compared by `php artisan api:drift` in CI;
  Spectral lints the OpenAPI file.

## 9. Endpoint documentation checklist (every endpoint in OpenAPI)

For each endpoint, document:
- summary and permission required,
- request schema (with `additionalProperties: false`),
- response schemas (success, and Problem Details for each error status),
- the headers it needs (`If-Match`, `Idempotency-Key`),
- its rate-limit class,
- whether it writes an audit event,
- one example.
