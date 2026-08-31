---
name: classes
description: >-
  Business logic and responsibilities of each WSIC_* class.
  Use when editing or extending plugin classes.
---

# Classes

All classes live under `includes/` except `WSIC_Admin` (`admin/class-admin.php`). Prefix: `WSIC_`. Prefer singleton `::instance()` unless constructing a short-lived processor/validator.

## Bootstrap

### `WSIC_Plugin`

- Loads dependencies, boots services, registers activation/deactivation.
- Activation: default options, queue table, cron reschedule, log dir.
- Deactivation: unschedules cron only.

## Core

### `WSIC_Settings`

- Option key `wsic_settings`; defaults, get/update, sanitize.
- Helpers: `is_webp_selected()`, `is_avif_selected()`.

### `WSIC_Logger`

- Daily file logs under `uploads/wsic-logs/`.
- Levels: debug / info / warning / error; retention cleanup; list/read/delete.

### `WSIC_Statistics`

- Option `wsic_statistics`: successes, failures, bytes in/out.
- `record_success()`, `record_failure()`, `format_bytes()`.

## Processing

### `WSIC_Validator`

- Upload + path validation: MIME, allowed formats, size, dimensions.
- `is_processable()` for batch/queue skip of GIF/SVG/etc.
- Use `wp_check_filetype_and_ext()` — never `wp_filetype_and_ext()`.

### `WSIC_Image_Processor`

- Main pipeline: `process()` / `process_thumbnail()`.
- Resize, strip EXIF, compress, `generate_webp()` / `generate_avif()`.
- Editor selection via settings + `filter_image_editors()`.
- Capability probes: `supports_webp()`, `supports_avif()`.

### `WSIC_Upload_Handler`

- Hooks upload prefilter, upload, metadata generation.
- Tracks `$pending_paths` to avoid double-processing the original.
- Queue mode: validate + enqueue; flag `with_immediate_processing()` for batch/queue runs.
- Writes alt-format paths into attachment metadata.

## Jobs

### `WSIC_Batch_Optimizer`

- Dashboard batch: start / process chunk / stop / status (AJAX).
- Counts: unprocessed, processed attachments, total images.
- `process_attachment()` runs full optimize for one ID.

### `WSIC_Queue`

- Custom table; enqueue, claim, process, retry, priority, pause/resume.
- WP-Cron schedule by time + weekdays; optional auto-continue until empty.
- Admin AJAX for all queue UI actions; `get_summary()` for dashboard.

## Delivery & media UX

### `WSIC_Frontend_Delivery`

- When “serve modern format” is on: rewrite image HTML / content tags.
- Picture fallback to compressed original when enabled.

### `WSIC_Format_Cleaner`

- Delete all generated WebP or AVIF files (AJAX); leave originals.
- `count_attachments_with_format()` for dashboard cards.

### `WSIC_Thumbnail_Regenerator`

- Detects registered image size changes via hash; dashboard notice + AJAX batch regen.
- Optional auto-enqueue when `thumbnail_regen_auto` is enabled.

### `WSIC_Background_Processor`

- Schedules queue items via Action Scheduler (or WP-Cron fallback) when `background_processing_enabled`.
- `complete_background_row()` callback for queue completion.

### `WSIC_Duplicate_Detector`

- SHA-256 file hash indexing; upload block/warn/log; dashboard duplicate scan/list.

### `WSIC_Media_Library`

- List column (processed / queue / format), metabox single compress, bulk action.
- AJAX compress for attachment edit screen.

## Admin

### `WSIC_Admin`

- Top-level menu **Image Compressor** + subpages.
- Registers settings group; enqueues `admin.css` / `admin.js` + localized strings.
- Render methods include views and assemble data for templates.
- AJAX `wsic_save_settings` persists the settings form without a page reload.

## Extension guidance

| Goal | Touch |
|------|-------|
| New setting | `WSIC_Settings` defaults + sanitize + settings view |
| New pipeline step | `WSIC_Image_Processor::process()` (log errors, continue) |
| New admin AJAX | Register in owning class; nonce `wsic_*_nonce` |
| New Media Library UI | `WSIC_Media_Library` |
| New cron job | Prefer extending `WSIC_Queue` patterns |
