---
name: architecture
description: >-
  Plugin architecture, layers, pipelines, hooks, and design patterns.
  Use when adding features, hooks, or changing processing flow.
---

# Architecture

## Layers

```text
Bootstrap (websila-image-compressor.php → WSIC_Plugin)
    ├── Core services (Settings, Logger, Statistics)
    ├── Processing (Validator, Image_Processor, Upload_Handler)
    ├── Jobs (Batch_Optimizer, Queue)
    ├── Delivery (Frontend_Delivery, Format_Cleaner, Media_Library)
    └── Admin (WSIC_Admin + views / css / js)
```

| Layer | Responsibility |
|-------|----------------|
| Bootstrap | Constants, singleton boot, activation/deactivation |
| Core | Options, logging, aggregate stats |
| Processing | Validate + mutate image files on disk |
| Jobs | Batch AJAX + DB queue + cron |
| Delivery | Serve alt formats, clean files, Media Library UX |
| Admin | Menus, settings UI, dashboard/queue/logs pages |

## Design patterns

- **Singleton** — most services via `::instance()`
- **Pipeline** — ordered steps in `WSIC_Image_Processor::process()`; per-step errors are logged, pipeline continues
- **Hook integration** — WordPress filters/actions, not a custom router
- **Option + meta state** — settings/stats/batch/queue state in options; per-attachment flags in post meta
- **Deferral** — when queue enabled, upload validates only; compression runs later under `with_immediate_processing()`

## Processing pipelines

**Immediate (default):**

```text
Upload → Validate → Resize → Strip EXIF → Compress → Alt format → Thumbnails → Media Library
```

**Queued:**

```text
Upload → Validate → Media Library → Queue
                              ↓
              Cron / manual → same compression pipeline
```

## Key WordPress hooks

| Hook | Owner | Role |
|------|-------|------|
| `wp_handle_upload_prefilter` | Upload_Handler | Validate before accept |
| `wp_handle_upload` | Upload_Handler | Process original (or enqueue) |
| `wp_generate_attachment_metadata` | Upload_Handler | Process thumbnails / enqueue |
| `wp_image_editors` | Image_Processor | Prefer GD/Imagick from settings |
| `wp_ajax_wsic_*` | Batch / Queue / Media / Cleaner / Admin | Admin AJAX (incl. settings save) |
| Cron `wsic_queue_cron` | Queue | Scheduled chunk processing |

## Data stores

| Store | Key / name | Purpose |
|-------|------------|---------|
| Option | `wsic_settings` | Plugin settings |
| Option | `wsic_statistics` | Cumulative compression stats |
| Option | `wsic_batch_state` | Batch progress |
| Option | `wsic_queue_state` | Pause + runtime queue flags |
| Table | `{prefix}wsic_queue` | pending / processing / completed / failed |
| Meta | `_wsic_processed`, `_wsic_paths`, `_wsic_queue_status`, `_wsic_skipped`, `_wsic_pending_thumb_regen` | Attachment state |
| Files | `uploads/wsic-logs/wsic-YYYY-MM-DD.php` | Daily logs (`<?php exit;` prefix) |

## Directory map

```text
websila-image-compressor/
├── websila-image-compressor.php
├── uninstall.php
├── includes/          # Core + processing + jobs + delivery
├── admin/             # Menu + PHP views
├── assets/            # CSS, JS, fonts
└── .ai/               # AI project knowledge (this folder)
```

## Invariants (do not break)

1. Alt format is **exclusive** — never generate WebP and AVIF together.
2. One step failing must not abort the whole upload/pipeline.
3. Queue processing must use `WSIC_Upload_Handler::with_immediate_processing()` to avoid re-enqueue loops.
4. Original file stays unless “delete original” is explicitly enabled. If it is enabled, retarget `_wp_attached_file` / mime / guid to the alt file before deleting the original.
5. PNG→JPEG conversion must update the upload array or attachment path/mime; never leave WordPress pointing at a deleted `.png`.
6. Image editor preference is applied inside `get_image_editor()`, not via a global `wp_image_editors` filter.
7. Uninstall removes options/table/cron/meta — **not** image files on disk.
8. Format cleaner must never delete the attached file or registered thumbnail files — only true sidecars.
9. Each queue schedule time is a distinct WP-Cron event (`args` = `array( $time )`).
10. Thumbnails skip watermark; the original is already watermarked when that step is enabled.
