# Changelog

## 0.2.0 - 2026-12-29

First release on GitHub; it includes everything below.

- New: a "Keep data when the plugin is deleted" setting. Tick it to keep the settings and data when the plugin is deleted; unticked, deleting it removes them as before.
- Requires PHP 8.2.
- Plugin header completed: requirements, licence and links.

## 0.1.0 – 0.1.7 (not released)
- Modern admin skin with dark mode (default) and per-user accent colour.
- Dashboard overview card: sales vs yesterday, 7-day chart, latest orders, status links, low stock, quick actions.
- Ctrl/Cmd+K palette: jump to admin pages, search orders and products.
- New-order pop-up with sound (WP Heartbeat).
- Bulk action "Print order slips".
- Mobile layout, sticky list headers, coloured order statuses.
- Settings page with an on/off switch for every extra.
- Saved order filters, quick order note, restock button, CSV export (bulk), customer history box.
- Profit tile with per-product cost price (off by default).
- New-order email / Telegram message (off by default).
- Order status change log with Undo.
- Kill switch: `define('ADMINOVA_DISABLE', true);`
