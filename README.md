# Adminova

[![Tests](https://github.com/Open-WP-Club/adminova/actions/workflows/tests.yml/badge.svg)](https://github.com/Open-WP-Club/adminova/actions/workflows/tests.yml)


Modern look and a one-screen overview (sales, orders by status, low stock) for the WordPress / WooCommerce admin. Skin only: no core changes, no database changes (just one per-user setting for dark mode).

## Features
Every extra can be switched on/off in Settings > Adminova; a switched-off extra registers no hooks at all.

- Modern look with dark mode (default) and per-user accent colour; mobile-friendly layout
- Dashboard card: sales vs yesterday, 7-day chart, latest orders, status links, low stock, quick actions
- Ctrl/Cmd+K palette: jump to admin pages, search orders and products
- New-order pop-up with a beep (checks every 30s while an admin page is open)
- Orders list: bulk "Print order slips" and "Export to CSV", saved filters
- Dashboard: quick order note, "Restock" button on low-stock products
- Profit (off by default): cost price field on products, Profit tile on the dashboard
- Customer history box on the order screen
- New-order notifications by email, Telegram and Slack (off by default; channels can be selected independently)
- Log of recent order status changes with Undo (Settings > Adminova)

## Install
Back up the site, then Plugins > Add New > Upload `adminova.zip` (build it with `bin/build-zip.sh`) and activate.

## New-order notifications
In Settings > Adminova, enable **New-order notifications** and choose one or more delivery channels. Email uses the site administrator address when the destination is blank. Telegram needs a bot token and numeric chat ID; Slack needs an incoming webhook URL for the desired channel. Saved tokens and webhook URLs are not displayed again: leave the field blank to keep it, or enter `-` to clear it. Existing email and Telegram settings keep their previous behavior until channel choices are saved.

Notifications are triggered when an order first enters processing or on-hold status. Telegram and Slack requests are sent without waiting for a delivery response, so a saved configuration does not confirm delivery. Verify the destination with a real test order after setup.

## If something looks wrong
- Deactivate the plugin: the stock admin comes back.
- Can't reach the admin? Add `define('ADMINOVA_DISABLE', true);` to `wp-config.php`.

## Dev
Four layers of tests, from fastest to most realistic:

| Command | What it runs | Needs |
|---|---|---|
| `composer test:unit` | pure logic (parsing, sanitising, maths) with a few hand-written stubs | PHP 8.3+ |
| `composer test:monkey` | handlers, permissions and rendering with WordPress/WooCommerce mocked (Brain Monkey + Mockery) | PHP 8.3+ |
| `composer test:integration` | the same flows against real WordPress + WooCommerce in `wp-env` | Docker, Node |
| `npm run test:e2e` | browser login, dashboard, quick search, theme and feature settings | running `wp-env`, Playwright Chromium |

`composer test` runs the first two. Also `composer lint` (PHPCS, WordPress standards) and `composer analyse` (PHPStan).
First time: `composer install && composer install -d tools/phpunit9 && npm install`, then `npm run env:start` before `composer test:integration`.
Install the browser once with `npx playwright install chromium`. The local site is at http://localhost:8899/wp-admin/ (wp-env defaults: `admin` / `password`). E2E uses this disposable development site and restores settings it changes; use `WP_BASE_URL`, `WP_USER`, and `WP_PASSWORD` to target another dedicated test site.

The integration suite runs on PHPUnit 9.6 (`tools/phpunit9`) because the WordPress test library does not support newer PHPUnit yet.
The WordPress test library and a `wp-tests-config.php` are normally provided by `wp-env`; if `wp-env start` stops after the database on your machine, see `tests/integration/README.md`.

The plugin itself needs PHP 8.2+; the dev tools need PHP 8.3+. WooCommerce 8+ is optional.

Layout: `adminova.php` (bootstrap), `includes/` (one class per file), `assets/`, `tests/{unit,monkey,integration}`, `languages/`, `uninstall.php`.

## Links
- Repository: <https://github.com/Open-WP-Club/adminova>
- Issues and feature requests: <https://github.com/Open-WP-Club/adminova/issues>
- Changelog: [CHANGELOG.md](CHANGELOG.md)

## Authors
Made by [Open WP Club](https://github.com/Open-WP-Club). Developer: Gabriel Kanev.

## License
GPL-2.0-or-later. See [LICENSE](LICENSE) (GNU General Public License, version 2).
