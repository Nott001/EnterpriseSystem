# ADR 027 — Spec 06 dependency additions: PHP GD and league/commonmark

- **Status:** Accepted (2026-11-30, Spec 06 grilling, owner approved)

## Context

Spec 06 needs two capabilities the stack lacks:

- **Image re-encoding** for the company logo (VAL-05). Re-encoding strips EXIF and GPS data and any payload hidden in the file. The PHP image has no image extension.
- **Safe Markdown rendering** for the privacy notice. Spec 06 §2 asks for Markdown "rendered safely".

## Decision

- **PHP GD extension**, built with JPEG, PNG and WebP support, is added to `infra/php-fpm/Dockerfile`. CI uses the same image. Spec 13 must install it on the AWS host. GD is part of PHP, not a Composer package.
- **`league/commonmark`** becomes a direct Composer dependency at the version Laravel already installs. It is configured with `html_input: escape` and `allow_unsafe_links: false`.

## Consequences

- The PHP image build adds the `libpng`, `libjpeg-turbo` and `libwebp` runtime libraries.
- Upgrading Laravel no longer silently decides which CommonMark version the app uses.
- No new frontend dependency is added; the sanitiser uses the browser's `DOMParser`.
