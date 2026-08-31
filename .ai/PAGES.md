---
name: pages
description: >-
  Admin pages, slugs, views, and how to add a new page.
  Use when working on admin UI or registering menus.
---

# Admin Pages

Menu root: **Image Compressor** (`dashicons-images-alt2`, position `80`). Capability: `manage_options`.

## Existing pages

| Title | Menu slug | View | Render method |
|-------|-----------|------|---------------|
| Dashboard | `websila-image-compressor` | `admin/views/dashboard-page.php` | `WSIC_Admin::render_dashboard_page()` |
| Settings | `wsic-settings` | `admin/views/settings-page.php` | `WSIC_Admin::render_settings_page()` |
| Processing Queue | `wsic-queue` | `admin/views/queue-page.php` | `WSIC_Admin::render_queue_page()` |
| Logs | `wsic-logs` | `admin/views/logs-page.php` | `WSIC_Admin::render_logs_page()` |

### Dashboard

- Compression reports (optimized attachments vs processed files, savings).
- Media library summary, queue summary, active config, server/WP-Cron status, log health.
- Start/stop batch optimization (AJAX via `WSIC_Batch_Optimizer`).

### Settings

- Image editor, validation limits, resize, qualities, exclusive alt format.
- Frontend serve + picture fallback, EXIF, delete original, batch size.
- Queue/schedule options; delete generated WebP/AVIF actions.
- Saved via POST + `wsic_settings_nonce` → `WSIC_Settings::update()`.

### Processing Queue

- Live status, process now, pause/resume, enqueue unprocessed, retry failed.
- Clear pending, priority/remove item list (AJAX via `WSIC_Queue`).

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
