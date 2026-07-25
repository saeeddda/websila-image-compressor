---
name: project-overview
description: >-
  Project goals, scope, stack, and boundaries for Websila Image Compressor.
  Read before starting any feature work or architectural change.
---

# Project Overview

## Purpose

WordPress plugin that optimizes images **before** they enter the Media Library: validate, resize, strip EXIF, compress, and optionally generate **one** alternate format (WebP **or** AVIF). Supports deferred processing via queue + WP-Cron, frontend delivery with `<picture>` fallback, batch optimization, and daily file logs.

**Developer:** [Websila](https://websila.ir)  
**License:** GPL-2.0-or-later  
**Version:** 1.0.0  
**Text domain:** `websila-image-compressor`  
**Class/const prefix:** `WSIC_` / `wsic_`

## Stack

| Layer | Technology |
|-------|------------|
| CMS | WordPress 6.0+ |
| Runtime | PHP 7.4+ |
| Image engines | GD and/or Imagick (at least one) |
| Admin UI | PHP views + jQuery AJAX |
| Scheduling | WP-Cron |
| Storage | Options API, custom DB table `{prefix}wsic_queue`, attachment meta, daily log files |

## In scope

- Upload validation (MIME, format, size, dimensions)
- Resize (aspect ratio preserved), EXIF strip, lossy compression
- Exclusive alt format: WebP **or** AVIF **or** none
- Thumbnail optimization for all registered sizes (theme/WooCommerce)
- Queue + schedule + manual controls
- Frontend modern-format delivery + picture fallback
- Batch optimize existing media; Media Library column/metabox/bulk
- Separate WebP/AVIF cleanup; dashboard stats; daily logs; uninstall cleanup

## Out of scope

- Cloud/API compression, CDN, S3/object storage
- Watermark, duplicate detection
- PNG→JPEG conversion
- True background workers outside PHP request (Action Scheduler)
- Lazy load / CDN product features
- Per-role settings / public REST API for other plugins

## Related docs

- [ARCHITECTURE.md](ARCHITECTURE.md) — layers and patterns
- [CLASSES.md](CLASSES.md) — class responsibilities
- [PAGES.md](PAGES.md) — admin pages
- [FEATURES.md](FEATURES.md) — full feature list + competitor comparison
- [REQUIREMENTS.md](REQUIREMENTS.md) — original pipeline requirements
- [FAQ.md](FAQ.md) — common questions
