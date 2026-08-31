---
name: conventions
description: >-
  Coding, naming, WordPress, and AI workflow conventions for this plugin.
  Follow on every code change.
---

# Conventions

## Naming

| Kind | Rule | Example |
|------|------|---------|
| Classes | `WSIC_` + Studly_Snake file match | `WSIC_Image_Processor` → `class-image-processor.php` |
| Functions | `wsic_` snake_case | `wsic()` |
| Constants | `WSIC_` UPPER | `WSIC_VERSION` |
| Options / meta / cron | `wsic_` prefix | `wsic_settings`, `_wsic_processed` |
| Text domain | Fixed | `websila-image-compressor` |
| AJAX actions | `wsic_` + verb | `wsic_process_batch` |
| Nonces | `wsic_*_nonce` | `wsic_admin_nonce` |

## PHP / WordPress

- `defined( 'ABSPATH' ) || exit;` at top of every PHP file.
- Prefer WordPress APIs (`wp_handle_upload`, Image Editor, Options, `$wpdb`) over raw PHP where equivalent exists.
- Escape output (`esc_html`, `esc_attr`, `esc_url`); sanitize input; check capabilities and nonces on every write/AJAX.
- Admin UI strings may be Persian; code comments and new `.ai` docs stay **English**.
- No Composer/npm dependency unless explicitly requested.
- Match existing indentation and docblock style in the touched file.

## Image pipeline rules

- Exclusive alt format only (WebP **or** AVIF **or** none).
- Log step failures; do not abort the whole pipeline/upload.
- Process **all** sizes in `$metadata['sizes']`.
- Queue/batch runs must call `WSIC_Upload_Handler::with_immediate_processing()`.
- Do not invent `wp_filetype_and_ext()` — use `wp_check_filetype_and_ext()`.

## File placement

| Change | Location |
|--------|----------|
| Business logic | `includes/class-*.php` |
| Admin menu / page glue | `admin/class-admin.php` |
| Admin page markup | `admin/views/*.php` |
| Static assets (CSS/JS/fonts) | `assets/css`, `assets/js`, `assets/fonts` |
| AI knowledge | `.ai/*.md` |

## AI workflow (mandatory)

1. Read `.ai/` (start with root `AGENTS.md` + relevant skill files) **before** coding.
2. After implementing a feature/requirement, mark it `[x]` in [TODO.md](TODO.md).
3. Append an entry to [CHANGES.md](CHANGES.md) with **date, time, and author**.
4. Update root `AGENTS.md` status/summary when the project state changes.
5. Keep docs concise; link rather than duplicate long prose.

## Git

- Commit only when the user asks.
- Do not commit secrets or local env files.
