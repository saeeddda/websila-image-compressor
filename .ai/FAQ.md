---
name: faq
description: >-
  Frequently asked questions about Websila Image Compressor behavior.
  Use when answering user or developer questions about how the plugin works.
---

# FAQ

Full feature list: [FEATURES.md](FEATURES.md).

## Are blog content image sizes optimized?

**Yes** — if WordPress generated that size. On upload, every registered size (`thumbnail`, `medium`, `large`, theme, WooCommerce) is processed (compress, EXIF, alt format). Full Size uses the original file only. Images uploaded before install need batch, queue, or Media Library compress. Late-registered theme sizes may need metadata regenerate.

## Are WebP/AVIF shown on the site?

Only if **Serve modern format** is enabled (after generating the alt file). With it off, the site uses the compressed original URL; `.webp`/`.avif` remain on disk.

## Are WebP and AVIF both generated?

**No.** Choose WebP, AVIF, or none — exclusive by design.

## Why did batch fail with `wp_filetype_and_ext`?

That function does not exist. Use `wp_check_filetype_and_ext()`. Fixed in early development — see [CHANGES.md](CHANGES.md).

## Which formats are supported?

JPG/JPEG, PNG, WebP. GIF/SVG and others are not processed (skipped/marked in batch).

## Upload limits?

Default **15 MB** and **5000×5000** — configurable under Settings → Upload validation.

## Is the original deleted?

**Default no.** “Delete original” removes JPG/PNG only after alt format is created — enable only if you accept the risk.

## AVIF does not work on my server

Needs Imagick with AVIF or PHP 8.1+ `imageavif`. Laragon often has GD WebP but not AVIF. Dashboard → Server status; unsupported AVIF option is disabled and the step is skipped.

## Imagick vs Imagify?

- **Imagick:** PHP/WP image engine (choose in Settings → Image Editor).  
- **Imagify:** third-party cloud optimizer. Comparison in [FEATURES.md](FEATURES.md).

## How to optimize existing media?

Dashboard batch · Queue “enqueue unprocessed” · Media metabox · List bulk “Compress (WSIC)”.

## What is the processing queue?

Defers compression after upload. Enable under Settings → Queue; manage under **Processing Queue**. Media column shows “queued”. Uses WP-Cron and site timezone. If `DISABLE_WP_CRON` is set, real system cron must hit `wp-cron.php`.

Each scheduled run first **enqueues unprocessed library images** (including those uploaded before the plugin was installed), then processes the queue in a **loop** until empty or session limits (`queue_max_runtime`, `queue_max_items_per_run`). Manual “enqueue unprocessed” uses the same per-run item limit. Multiple daily start times are supported (normalized `HH:MM`). Optional **auto-continue** schedules another cron tick if limits were hit but items remain.

## WooCommerce / Woodmart thumbnails?

**Yes** — any size in `$metadata['sizes']` is processed on `wp_generate_attachment_metadata`.

## How to delete generated WebP/AVIF?

Settings → Delete generated files — WebP or AVIF separately; originals stay.

## Where are logs?

`wp-content/uploads/wsic-logs/wsic-YYYY-MM-DD.log` — also **فشرده ساز وبسیلا → لاگ‌ها**.

## Are dashboard stats accurate?

| Metric | Meaning |
|--------|---------|
| Optimized images | Attachments with `_wsic_processed` |
| Processed files | Each `record_success` (original + each thumbnail) |
| Failures / bytes | Cumulative `wsic_statistics` |
| Has WebP/AVIF | Metadata keys `wsic_webp` / `wsic_avif` |
| Queue counts | Live `{prefix}wsic_queue` |

Processed files ≥ optimized images is expected.

## What happens on uninstall?

Removes settings, stats, batch/queue state, cron, queue table, and WSIC post meta. **Image files (including WebP/AVIF) stay on disk.** Clean formats from Settings before uninstall if needed.
