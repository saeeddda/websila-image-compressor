---
name: requirements
description: >-
  Original executive requirements for the image optimization pipeline.
  Use as the source-of-truth product spec for in-scope behavior.
---

# Requirements

Custom WordPress plugin: process every image **before** Media Library registration per the rules below.

## Pipeline

```text
User selects file
  → WordPress upload
  → Validation
  → Resize
  → Strip EXIF
  → Compression
  → Alternate format (WebP or AVIF — exclusive in current product)
  → Thumbnails
  → Media Library
```

> **Product note:** Original draft allowed WebP then AVIF sequentially. **Shipped behavior** generates only one alt format (or none). See [ARCHITECTURE.md](ARCHITECTURE.md).

## 1 — Validation

- Valid image, MIME, allowed formats: jpg, jpeg, png, webp  
- Max size **15 MB**; max dimensions **5000×5000**  
- On failure: block upload and show an error  

## 2 — Resize

- If width > 1920 → set width 1920, scale height proportionally  
- Else leave dimensions unchanged  
- No crop; keep aspect ratio  

## 3 — Strip EXIF

Remove GPS, camera, lens, ISO, exposure, date taken, and other EXIF metadata.

## 4 — Compression

| Format | Quality |
|--------|---------|
| JPEG | 82 |
| WebP | 82 |
| AVIF | 60–70 (library-dependent; default 65) |

## 5–6 — Alternate formats

- Write sibling files (`photo.webp` or `photo.avif`) keeping upload folder structure  
- Skip unsupported formats without failing the upload  

## 7 — Thumbnails

Optimize every registered size (core, theme, WooCommerce): resize/compress/EXIF/alt format per policy.

## 8 — Media Library

Register processed original, alt format (if any), and thumbnails.

## Original file

Keep by default; optional delete after alt format exists.

## Settings UI

Resize toggles/limits · JPEG/WebP/AVIF quality · alt format · EXIF · delete original · (plus shipped: editor, validation, queue, frontend, logs).

## Batch / reports

Batch optimize existing library with chunk size and progress. Dashboard reports optimized counts, failures, sizes, savings — expanded in the shipped dashboard (library, queue, config, server, logs).

## Explicitly future / out of scope here

PNG→JPEG without transparency · watermark · duplicates · real async workers · S3/CDN · per-role settings · public plugin API  

Queue + WP-Cron **are implemented** (`WSIC_Queue`) even though early drafts listed them as future.
