---
name: changes
description: >-
  Project change history for Websila Image Compressor.
  Append an entry after every meaningful create/edit/delete of files or features.
---

# Changes

Format for every entry:

```markdown
## YYYY-MM-DD HH:mm — Short title

- **Author:** Name
- **Type:** created | edited | deleted | feature | fix | docs
- **Summary:** One or two sentences on why / impact.
- **Files:** `path`, `path` (optional)
```

---

## 2026-10-03 12:00 — Queue panel stats + native tablenav fixes

- **Author:** Saeed Noori
- **Type:** fix | edited
- **Summary:** Replaced KPI-style queue stats with a compact status line; restored native WP bulk-actions dropdown and tablenav pagination (CSS overrides were breaking them).
- **Files:** `admin/views/queue-page.php`, `admin/class-queue-list-table.php`, `assets/css/admin.css`

## 2026-10-03 11:55 — Redesign queue page with WP_List_Table

- **Author:** Saeed Noori
- **Type:** edited | feature
- **Summary:** Compact single-panel status+controls layout; queue items use default-styled WP_List_Table with row/bulk remove, retry, and high-priority actions.
- **Files:** `admin/views/queue-page.php`, `admin/class-queue-list-table.php`, `admin/class-admin.php`, `includes/class-queue.php`, `assets/css/admin.css`, `assets/js/admin.js`

## 2026-10-03 11:40 — Fix duplicates rescan re-listing same pairs

- **Author:** Saeed Noori
- **Type:** fix
- **Summary:** Rescan now resets prior flags/list, builds one row per unique file hash (instead of A↔B double rows), and ignores trash/missing attachments when matching hashes.
- **Files:** `includes/class-duplicate-detector.php`

## 2026-10-03 11:25 — Duplicates table default style + delete actions

- **Author:** Saeed Noori
- **Type:** edited | feature
- **Summary:** Restored WordPress default styling for the duplicates WP_List_Table; added per-row and bulk delete (removes media attachments and updates stored scan results).
- **Files:** `admin/class-duplicates-list-table.php`, `admin/views/duplicates-page.php`, `admin/class-admin.php`, `includes/class-duplicate-detector.php`, `assets/css/admin.css`, `assets/js/admin.js`

## 2026-10-03 10:50 — Queue fixes, duplicates page, rename (2.0.2)

- **Author:** Saeed Noori
- **Type:** fix | feature
- **Summary:** Manual enqueue respects `queue_max_items_per_run` (was hardcoded 500); scheduled cron auto-enqueues unprocessed library images and forces synchronous processing; schedule times normalized to HH:MM for stable WP-Cron args; dashboard panels no longer stick together; new «تصاویر تکراری» submenu with `WP_List_Table` and persisted scan results; plugin display name set to فشرده ساز وبسیلا.
- **Files:** `includes/class-queue.php`, `includes/class-settings.php`, `includes/class-duplicate-detector.php`, `admin/class-admin.php`, `admin/class-duplicates-list-table.php`, `admin/views/duplicates-page.php`, `admin/views/dashboard-page.php`, `assets/css/admin.css`, `assets/js/admin.js`, `websila-image-compressor.php`, `uninstall.php`

## 2026-09-05 17:10 — Fix remaining cleanup, cron, watermark, and batch bugs (2.0.1)

- **Author:** Saeed Noori
- **Type:** fix
- **Summary:** Format cleaner no longer deletes the attached file or registered thumbnails; each queue schedule time is a distinct WP-Cron event; thumbnails skip a second watermark; WP-Cron background fallback preserves `regen_thumbs`; batch/queue can resize oversized library images. Plugin version set to 2.0.1.
- **Files:** `includes/class-format-cleaner.php`, `includes/class-queue.php`, `includes/class-image-processor.php`, `includes/class-background-processor.php`, `includes/class-validator.php`, `includes/class-upload-handler.php`, `websila-image-compressor.php`

## 2026-09-05 16:20 — Post-fix audit and TODO-only future items

- **Author:** Saeed Noori
- **Type:** docs
- **Summary:** Re-audited the plugin after the pipeline fixes. Default JPEG/PNG upload, compression, WebP sidecar, batch, queue, and Media Library paths are usable. Future development ideas were recorded only in TODO.md, not as review findings.
- **Files:** `.ai/TODO.md`, `AGENTS.md`, `.ai/CHANGES.md`

## 2026-09-05 14:10 — Fix hidden pipeline, queue, and media bugs

- **Author:** Saeed Noori
- **Type:** fix
- **Summary:** Retarget WordPress attachments after PNG→JPEG and delete-original; repair Action Scheduler args, watermark compositing, duplicate hashing, auto thumbnail regen, sideload processing, EXIF double-encode, stale queue rows, stats, srcset, logs, uninstall, and related media/batch edge cases.
- **Files:** `includes/class-image-processor.php`, `includes/class-upload-handler.php`, `includes/class-batch-optimizer.php`, `includes/class-queue.php`, `includes/class-background-processor.php`, `includes/class-thumbnail-regenerator.php`, `includes/class-duplicate-detector.php`, `includes/class-logger.php`, `includes/class-frontend-delivery.php`, `includes/class-format-cleaner.php`, `includes/class-media-library.php`, `includes/class-plugin.php`, `uninstall.php`

## 2026-07-25 12:31 — AI knowledge base (`.ai/`) and root agent guide

- **Author:** Saeed Noori
- **Type:** docs
- **Summary:** Added English AI skill docs under `.ai/`, root `AGENTS.md` workflow rules, migrated former `docs/` content into `.ai/`, and linked everything from `README.md`. Removed obsolete `docs/` directory.
- **Files:** `AGENTS.md`, `.ai/*`, `README.md`, `docs/` (deleted)

## 2026-07-25 — Expanded dashboard reports

- **Author:** Websila
- **Type:** feature
- **Summary:** Dashboard cards for media library, queue, active config, server/WP-Cron, and logs; clarified attachment vs file-level stats.
- **Files:** `admin/views/dashboard-page.php`, `admin/class-admin.php`, `includes/class-batch-optimizer.php`, `includes/class-format-cleaner.php`

## 2026-07-16 — Processing queue and scheduling

- **Author:** Websila
- **Type:** feature
- **Summary:** Custom queue table, WP-Cron schedule by time/weekday, deferred upload mode, and full queue admin UI.
- **Files:** `includes/class-queue.php`, `admin/views/queue-page.php`, settings + upload handler

## 2026-07-05 — Feature docs and FAQ alignment

- **Author:** Websila
- **Type:** docs
- **Summary:** Full feature list and competitor comparison; FAQ updated for frontend delivery, exclusive alt format, Media Library, logs, editor choice.
- **Files:** (formerly `docs/FEATURES.md`, `docs/FAQ.md`)

## 2026-07-05 — Initial plugin scaffold

- **Author:** Websila
- **Type:** created
- **Summary:** Bootstrap, core pipeline, settings, dashboard batch AJAX, README, and `.gitignore` from `REQUIREMENTS.md`.
- **Files:** plugin root, `includes/*`, `admin/*`

## 2026-07-05 — Fix batch validator fatal error

- **Author:** Websila
- **Type:** fix
- **Summary:** Replaced non-existent `wp_filetype_and_ext()` with `wp_check_filetype_and_ext()`.
- **Files:** `includes/class-validator.php`

---

## 2026-08-31 16:37 — Dashboard simplification and dedicated layout

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Removed queue, active config, server status, and logs cards from dashboard; added hero + KPI layout with dashboard-only CSS.
- **Files:** `admin/views/dashboard-page.php`, `assets/css/admin.css`, `admin/class-admin.php`

## 2026-08-31 16:26 — Settings UX: heading fonts, inputs, file size in MB

- **Author:** Saeed Noori
- **Type:** fix
- **Summary:** Applied Vazirmatn to all heading tags, set 200px min-width on form inputs, and changed max upload size setting to megabytes in the UI while persisting bytes internally.
- **Files:** `assets/css/admin.css`, `includes/class-settings.php`, `admin/views/settings-page.php`

## 2026-08-31 16:00 — Admin UI redesign and assets restructure

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Moved admin CSS/JS to `assets/`, integrated Vazirmatn font, and refreshed plugin admin styling (cards, typography, colors, forms, tables).
- **Files:** `assets/css/admin.css`, `assets/js/admin.js`, `assets/fonts/vazirmatn/*`, `admin/class-admin.php`, `includes/class-media-library.php`, `.ai/CONVENTIONS.md`, `.ai/PAGES.md`, `.ai/ARCHITECTURE.md`

## 2026-08-31 15:47 — Queue session limits and multi-schedule

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Queue cron/manual runs now loop batches in one PHP request until the queue is empty or `queue_max_runtime` / `queue_max_items_per_run` is hit. Added multiple daily schedule times, raised queue batch cap to 200, and updated admin settings/queue UI.
- **Files:** `includes/class-queue.php`, `includes/class-settings.php`, `admin/views/settings-page.php`, `admin/views/queue-page.php`, `admin/views/dashboard-page.php`

## 2026-08-31 15:14 — Original image backup before compression

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Added settings to keep an uncompressed copy of the main upload before the compression pipeline runs. Backup filename uses a configurable prefix or suffix marker (default `-original`); existing backups are not overwritten on re-process.
- **Files:** `includes/class-settings.php`, `includes/class-image-processor.php`, `includes/class-upload-handler.php`, `includes/class-batch-optimizer.php`, `admin/views/settings-page.php`

## 2026-08-31 18:15 — Tabbed settings page with AJAX save

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Split the long settings screen into five tabs and save via AJAX so the page no longer full-reloads. Active tab is remembered in the URL hash and localStorage; POST submit remains as a no-JS fallback.
- **Files:** `admin/views/settings-page.php`, `admin/class-admin.php`, `assets/js/admin.js`, `assets/css/admin.css`

## 2026-08-31 17:30 — Seven planned features (thumbnails, failures UI, i18n, background, PNG→JPEG, watermark, duplicates)

- **Author:** Saeed Noori
- **Type:** feature
- **Summary:** Implemented the first seven Planned TODO items: thumbnail regeneration on new image sizes, per-attachment batch/queue failure details in admin, POT/PO under `languages/`, Action Scheduler / WP-Cron background processing, optional opaque PNG→JPEG conversion, watermark overlay settings, and SHA-256 duplicate image detection.
- **Files:** `includes/class-thumbnail-regenerator.php`, `includes/class-background-processor.php`, `includes/class-duplicate-detector.php`, `includes/class-image-processor.php`, `includes/class-settings.php`, `includes/class-batch-optimizer.php`, `includes/class-queue.php`, `includes/class-plugin.php`, `includes/class-upload-handler.php`, `admin/class-admin.php`, `admin/views/dashboard-page.php`, `admin/views/settings-page.php`, `admin/views/queue-page.php`, `assets/js/admin.js`, `assets/css/admin.css`, `languages/*`

## Historical note

Earlier narrative development notes lived in `docs/DEVELOPMENT-LOG.md` (Persian). That content is summarized above; keep **this file** as the canonical changelog going forward.
