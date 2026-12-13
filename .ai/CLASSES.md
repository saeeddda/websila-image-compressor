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
- Deactivation: unschedules queue, thumbnail-regen, and background cron hooks.

## Core

### `WSIC_Settings`

- Option key `wsic_settings`; defaults, get/update, sanitize.
- Helpers: `is_webp_selected()`, `is_avif_selected()`.

### `WSIC_Logger`

- Daily logs under `uploads/wsic-logs/` as `wsic-YYYY-MM-DD.php` (PHP `exit` prefix + Apache/IIS deny rules).
- Levels: debug / info / warning / error; retention cleanup; list/read/delete.

### `WSIC_Statistics`

- Option `wsic_statistics`: successes, failures, bytes in/out.
- `record_success()`, `record_failure()`, `format_bytes()`.
- Success `final_size` is the main file only (not WebP/AVIF sidecars).

## Processing

### `WSIC_Validator`

- Upload + path validation: MIME, allowed formats, size, dimensions.
- `is_processable()` for batch/queue: MIME + valid image only (not upload size/dimension caps).
- Use `wp_check_filetype_and_ext()` — never `wp_filetype_and_ext()`.

### `WSIC_Image_Processor`

- Main pipeline: `process()` / `process_thumbnail()` (thumbnails skip watermark).
- Resize, strip EXIF on the in-memory editor, compress, watermark (GD/Imagick composite), `generate_webp()` / `generate_avif()` (skipped when source is already that format).
- Editor preference via `get_image_editor()` only (not a global `wp_image_editors` filter).
- Capability probes: `supports_webp()`, `supports_avif()`.

### `WSIC_Upload_Handler`

- Hooks upload prefilter, upload **and sideload**, metadata generation.
- Tracks `$pending_paths` to avoid double-processing the original.
- Queue mode: validate + enqueue; flag `with_immediate_processing()` for batch/queue runs.
- Syncs attachment path/mime after PNG→JPEG or delete-original (`sync_attachment_path()`, `replace_attachment_with_alt_format()`).
- Writes alt-format paths into attachment metadata.

## Jobs

### `WSIC_Batch_Optimizer`

- Dashboard batch: start / process chunk / stop / status (AJAX).
- Counts: unprocessed, processed attachments, total images.
- Unprocessable files get `_wsic_skipped` (not `_wsic_processed`).
- `process_attachment()` runs full optimize for one ID; compresses existing thumbs unless the main file path changed.

### `WSIC_Queue`

- Custom table; enqueue, claim, process, retry, priority, pause/resume.
- Reclaims `processing` rows older than 15 minutes.
- WP-Cron schedule by time + weekdays; each time is a unique cron event; times normalized to `HH:MM`; optional auto-continue until empty.
- Cron auto-enqueues unprocessed library images before processing; `process_session()` runs synchronously.
- Manual enqueue uses `queue_max_items_per_run` (skips already pending/processing).
- Admin AJAX for process/pause/resume/enqueue/clear; list UI via `WSIC_Queue_List_Table`.
- `get_summary()` for dashboard/queue panel.

### `WSIC_Queue_List_Table`

- Extends `WP_List_Table` for queue items (status views, row + bulk actions).

## Delivery & media UX

### `WSIC_Frontend_Delivery`

- When “serve modern format” is on: rewrite image HTML / content tags.
- Picture fallback to compressed original when enabled.
- Srcset keeps original URLs when a sidecar is missing.

### `WSIC_Format_Cleaner`

- Delete all generated WebP or AVIF **sidecars** (AJAX); never the attached original or registered sizes.
- Walks attachments in pages of 100.
- `count_attachments_with_format()` for dashboard cards.

### `WSIC_Thumbnail_Regenerator`

- Detects registered image size changes via hash; dashboard notice + AJAX batch regen.
- Auto regen flags `_wsic_pending_thumb_regen` and runs via background processor or `wsic_regen_thumbs_cron` (does not re-enqueue already processed queue items).

### `WSIC_Background_Processor`

- Schedules queue items via Action Scheduler (or WP-Cron fallback) when `background_processing_enabled`.
- AS and WP-Cron callbacks receive attachment ID, context, and queue row ID.
- Context `regen_thumbs` regenerates thumbnails only.

### `WSIC_Duplicate_Detector`

- SHA-256 of the **uncompressed** file (captured on `wp_handle_upload` priority 5).
- Upload block / warn (admin notice) / log.
- Persists scan results in `wsic_duplicate_scan_results`; admin page uses `WSIC_Duplicates_List_Table`.

### `WSIC_Duplicates_List_Table`

- Extends `WP_List_Table` for the duplicates submenu (`wsic-duplicates`).

### `WSIC_Media_Library`

- List column (processed / skipped / queue / format), metabox single compress, bulk action.
- Sort includes attachments without `_wsic_processed`.
- AJAX compress for attachment edit screen.

## Admin

### `WSIC_Admin`

- Top-level menu **فشرده ساز وبسیلا** + subpages (dashboard, settings, queue, duplicates, logs).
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
