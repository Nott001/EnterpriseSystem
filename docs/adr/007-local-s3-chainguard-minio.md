# ADR 007 — Local S3 stand-in: Chainguard MinIO image

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Refines:** `00` §3 and `04` §2.1 ("minio (S3 stand-in)")

## Context

MinIO stopped publishing free community Docker images on 23 October 2025; `minio/minio` no longer pulls, and the remaining mirrors are frozen on a September 2025 build with unpatched CVEs. Chainguard publishes a free, patched MinIO image at `cgr.dev/chainguard/minio`.

## Decision

Use `cgr.dev/chainguard/minio`, **pinned by digest** in `docker-compose.yml`, for local development and CI only. Production uses Amazon S3 (Spec 13). Application code talks to S3 only through Laravel's `s3` disk, so the stand-in can be swapped without code changes.

## Consequences

- Same S3 API as before; security patches continue.
- Chainguard's free tier offers the `latest` tag only, so the digest pin must be bumped deliberately (Dependabot cannot track it); recorded in the dependency runbook.
