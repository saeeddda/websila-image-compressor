---
name: pages
description: >-
  Admin pages, slugs, views, and how to add a new page.
  Use when working on admin UI or registering menus.
---

# Admin Pages

Menu root: **فشرده ساز وبسیلا** (`dashicons-images-alt2`, position `80`). Capability: `manage_options`.

## Existing pages

| Title | Menu slug | View | Render method |
|-------|-----------|------|---------------|
| Dashboard | `websila-image-compressor` | `admin/views/dashboard-page.php` | `WSIC_Admin::render_dashboard_page()` |
| Settings | `wsic-settings` | `admin/views/settings-page.php` | `WSIC_Admin::render_settings_page()` |
| Processing Queue | `wsic-queue` | `admin/views/queue-page.php` | `WSIC_Admin::render_queue_page()` |
| Duplicates | `wsic-duplicates` | `admin/views/duplicates-page.php` | `WSIC_Admin::render_duplicates_page()` |
| Logs | `wsic-logs` | `admin/views/logs-page.php` | `WSIC_Admin::render_logs_page()` |

### Dashboard

- Compression reports (optimized attachments vs processed files, savings).
- Media library summary, queue summary, active config, server/WP-Cron status, log health.
- Start/stop batch optimization (AJAX via `WSIC_Batch_Optimizer`).

### Settings

- Tabbed UI (عمومی، فرمت و نمایش، فایل‌ها، صف و پردازش، پیشرفته). Active tab is kept in the URL hash and `localStorage`.
  - **عمومی:** resize, compression, EXIF, image editor, PNG→JPEG
  - **فرمت و نمایش:** alt format, frontend serve, format cleanup
  - **فایل‌ها:** original backup/delete, upload validation, watermark
  - **صف و پردازش:** queue/schedule, batch size, thumbnail regen, background processing
  - **پیشرفته:** logging, duplicate detection
- Image editor, validation limits, resize, qualities, exclusive alt format.
- Frontend serve + picture fallback, EXIF, delete original, batch size.
- Queue/schedule options; delete generated WebP/AVIF actions.
- Saved via AJAX `wsic_save_settings` (nonce `wsic_settings_nonce`) without a full reload; POST fallback if JS is off.

### Processing Queue

- Compact status + controls in one panel (`admin/views/queue-page.php`).
- Items listed with `WSIC_Queue_List_Table` (`WP_List_Table`), default WP styles.
- Row actions: edit, retry, priority high, remove. Bulk: remove, retry, priority high.
- Top controls still use AJAX (`WSIC_Queue`) for process/pause/resume/enqueue/clear.

### Duplicates

- Scan media library for identical file content (SHA-256).
- Results persisted in option `wsic_duplicate_scan_results`.
- List rendered with `WSIC_Duplicates_List_Table` (`WP_List_Table`).
- AJAX: `wsic_duplicate_scan`, `wsic_duplicate_list`, `wsic_duplicate_clear`.

### Logs

- List daily log files; view entries; delete day / clear all / retention cleanup.
- Actions via POST + `wsic_logs_nonce`.

## Assets

- CSS: `assets/css/admin.css` handle `wsic-admin` (depends on `wsic-vazirmatn`)
- Font: `assets/fonts/vazirmatn/vazirmatn-font.css` handle `wsic-vazirmatn`
- JS: `assets/js/admin.js` handle `wsic-admin`
- Loaded only when `$hook` contains `websila-image-compressor` or `wsic-`
- Localized object: `wsicAdmin` (ajaxUrl, nonces, i18n)

## How to add a new admin page

1. **Register submenu** in `WSIC_Admin::register_menu()`:

```php
add_submenu_page(
	'websila-image-compressor',
	__( 'Page Title', 'websila-image-compressor' ),
	__( 'Menu Label', 'websila-image-compressor' ),
	'manage_options',
	'wsic-your-slug', // must start with wsic- for asset loading
	array( $this, 'render_your_page' )
);
```

2. **Add render method** — capability check, gather data, `include` a view.
3. **Create view** at `admin/views/your-page.php` — escape output; use existing CSS classes.
4. **AJAX (if needed)** — register `wp_ajax_wsic_*` on the owning service class; verify nonce + capability; return `wp_send_json_*`.
5. **i18n** — add user-facing strings to `wp_localize_script` i18n array if JS needs them.
6. **Docs** — update [PAGES.md](PAGES.md), [CHANGES.md](CHANGES.md), [TODO.md](TODO.md), and root `AGENTS.md`.

## Non-menu UI surfaces

| Surface | Class | Notes |
|---------|-------|-------|
| Media list column | `WSIC_Media_Library` | Optimization status |
| Attachment metabox | `WSIC_Media_Library` | Single compress |
| Media bulk action | `WSIC_Media_Library` | “Compress (WSIC)” |
