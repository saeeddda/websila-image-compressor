---
name: todo
description: >-
  Remaining and planned work for Websila Image Compressor.
  Mark items [x] when implemented; add new items when planning work.
---

# TODO

## Done

- [x] Core upload pipeline (validate → resize → EXIF → compress → alt format → thumbnails)
- [x] Admin settings + dashboard batch optimizer
- [x] Frontend WebP/AVIF delivery with `<picture>` fallback
- [x] Daily file logging with level + retention
- [x] Media Library column, metabox, and bulk compress
- [x] Feature comparison doc (`FEATURES.md`)
- [x] Processing queue + WP-Cron scheduling
- [x] Expanded dashboard (library, queue, config, server, logs)
- [x] Format cleaner (delete WebP / AVIF separately)
- [x] Project AI knowledge base (`.ai/` + root `AGENTS.md`)
- [x] Optional uncompressed backup of main image before compression (prefix/suffix marker)
- [x] Queue session limits (max runtime, max items per run, multiple schedule times)
- [x] Regenerate thumbnails when theme registers new image sizes
- [x] Show failed batch/queue item details in admin UI (per-attachment errors)
- [x] Generate POT/PO translation files under `languages/`
- [x] True background processing outside the PHP request (e.g. Action Scheduler)
- [x] Optional PNG-without-transparency → JPEG conversion
- [x] Watermark support
- [x] Duplicate image detection
- [x] Align docs (`PROJECT.md`, `FEATURES.md`) with plugin version
- [x] Tabbed settings page with AJAX save (no full reload)
- [x] Queue enqueue limit honors settings; cron processes pre-existing library images
- [x] Duplicates admin page with WP_List_Table and persisted scan results
- [x] Plugin rename to فشرده ساز وبسیلا

## Planned

- [ ] Object storage / CDN integrations
- [ ] Per-role settings
- [ ] Public API for other plugins
- [ ] Frontend modern-format delivery for CDN / offloaded media URLs
- [ ] Rewrite images in WooCommerce galleries and page builders that skip core `wp_get_attachment_image` / `the_content` filters

## How to update

When a planned item ships:

1. Move or flip it to `- [x] ...` under **Done** (or keep under Planned with `[x]`).
2. Add a [CHANGES.md](CHANGES.md) entry.
3. Refresh the **Last sync** section in root `AGENTS.md`.
