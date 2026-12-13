---
name: features
description: >-
  Full feature inventory and comparison vs Imagify, Smush, ShortPixel, EWWW.
  Use when answering capability questions or positioning the plugin.
---

# Features

Version **2.0.1** — local (on-server) optimization, no cloud API quota.

## Capability list

| Area | Behavior |
|------|----------|
| Validation | Real MIME, allowed formats, max size/dimensions |
| Resize | Max width (default 1920), optional max height, keep aspect, no crop |
| EXIF | Strip GPS/camera/metadata (toggle) |
| Compression | JPEG/WebP/AVIF qualities configurable |
| Alt format | **Exclusive** WebP **or** AVIF **or** none |
| Frontend | Optional modern serve + `<picture>` fallback |
| Editor | Auto / Imagick / GD via settings |
| Thumbnails | All registered WP/theme/Woo sizes |
| Batch | Dashboard progress; batch size 1–50 |
| Queue | Defer upload work; WP-Cron by time/weekday; pause/retry/priority |
| Media Library | Status column, metabox, bulk “Compress (WSIC)” |
| Cleanup | Delete all WebP or all AVIF separately |
| Resilience | Per-step errors logged; pipeline continues |
| Logs | Daily files, levels, retention, stack traces |
| Dashboard | Compression, library, queue, config, server, logs |
| Uninstall | Options, queue table, cron, meta — not image files |

## Pipelines

**Immediate:** Upload → Validate → Resize → EXIF → Compress → Alt format → Thumbnails → Library  

**Queued:** Upload → Validate → Library → Queue → (cron/manual) → same compression pipeline

## Defaults (summary)

Editor auto · upload 15 MB · 5000×5000 · resize width 1920 · JPEG/WebP 82 · AVIF 65 · alt WebP · serve modern off · picture on · EXIF on · delete original off · batch 10 · queue off · schedule 02:00 all days · queue chunk 5 · retries 3 · auto-continue on · logs on (error, 14 days)

## Modern format requirements

| Format | Needs |
|--------|-------|
| WebP | `imagewebp` (GD) or Imagick |
| AVIF | Imagick AVIF or `imageavif` (PHP 8.1+) |

## vs popular plugins

| | Websila | Imagify | Smush | ShortPixel | EWWW |
|--|:-------:|:-------:|:-----:|:----------:|:----:|
| Local processing | ✅ | ❌ cloud | ✅ | ❌ cloud | ✅ |
| No monthly image quota | ✅ | ❌ | ✅* | ❌ | ✅ local |
| Queue + WP-Cron schedule | ✅ | limited | limited | limited | ✅ |
| Explicit GD/Imagick choice | ✅ | n/a | — | n/a | ✅ |
| Exclusive WebP **or** AVIF | ✅ | both possible | varies | both | varies |
| Daily leveled file logs | ✅ | limited | limited | limited | medium |
| Privacy (files stay on site) | ✅ | weak | good | weak | ✅ local |

\*Smush free has feature limits.

**Choose Websila when:** full local control, no API key, exclusive alt format, explicit editor, separate format cleanup, queue scheduling, and privacy matter.

**Naming note:** *Imagick* is the PHP/WP image engine. *Imagify* is a third-party cloud plugin.

## Product differentiators

1. Clear pre-library pipeline  
2. Exclusive alt format (disk-friendly)  
3. Explicit Auto/Imagick/GD  
4. Picture fallback without external CDN  
5. Daily file logs  
6. Separate WebP/AVIF deletion  
7. No quota / no API key  
8. Step-level error resilience  
9. Queue + schedule for off-peak CPU  

See also [PROJECT.md](PROJECT.md), [FAQ.md](FAQ.md), [REQUIREMENTS.md](REQUIREMENTS.md).
