=== Stock History & Reports Manager for WooCommerce ===
Contributors: wpcodefactory, anbinder, karzin, omardabbas
Tags: woocommerce, stock, stock history, product stock, stock snapshot
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.0.2
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

See every stock change with its reason, know what you had on any date, and reorder before you run out.

== Description ==

**Stock History & Reports Manager for WooCommerce** records every stock change in your store with its reason: an order, a cancelled order, a refund, a product edit, an import, an app, or a change made outside WooCommerce. You always know why a number changed, what you had on any date, and what to reorder.

### What you get for free ###

* **History with reasons**: every change with the date, the amount, the stock after it, the reason, the order number and who made it. Search by product, SKU or order number, filter by reason, date and person, download as CSV.
* **Stock on dates**: how many you had of each product at the end of up to four dates, for month-end counts and tax reports. Download as CSV.
* **Low stock**: out of stock now (and since when), at or under the low stock amount, and how many days of stock are left at your sales pace.
* **Adjust stock with a reason**: deliveries, count corrections, damaged, lost or stolen, customer returns, own use. Undo a mistake in one click.
* **Product chart**: a 90-day stock chart and the latest changes on each product page.
* **Stock check**: compares every product with its last recorded stock on a schedule (or from a private link for a server cron job) and records changes made directly in the database or by tools that skip WooCommerce.
* **Restocked products shortcode**: show products that came back in stock on any page with `[alg_wc_stock_snapshot_restocked days="7"]`.
* **AI on WPFactory AI credits**: ask a question about your stock in your own words, or let AI explain one product's history and suggest how many to reorder. Every site gets free monthly credits.
* **Privacy and storage**: keep history forever or for a set time, personal data export and erase, and remove all data on delete when you choose.
* Shop managers can use every screen. Works with HPOS.

### Pro ###

[Stock History & Reports Manager for WooCommerce Pro](https://wpfactory.com/item/stock-snapshot-for-woocommerce/) adds:

* **Reorder planner**: what to order and when, from your delivery time and how long the order should last. Days out of stock do not lower the sales pace. Download as CSV.
* **Reports**: stock value at the end of each month, stock lost without a sale by reason (damaged, lost, corrections, outside changes) with its value, and changes worth a look.
* **Emails**: an email after each stock check with what changed and what needs attention, and daily or weekly report emails (summary, all changes, restocked).
* **Read-only REST API** for stock history, stock on a date and low stock.

### Feedback ###

* We are open to your suggestions and feedback.
* [Visit plugin site](https://wpfactory.com/item/stock-snapshot-for-woocommerce/).

== External services ==

This plugin can use WPFactory AI (https://ai.wpfactory.com), a service by WPFactory, for its AI features, paid with WPFactory credits. Nothing is sent until a site administrator connects the site on the AI Credits screen with an email address and a 6-digit code sent to it. When connecting, the site address and that email address are sent. After that, the text of each AI request the plugin makes is sent when a user starts it; WPFactory AI passes it to Anthropic, its AI provider, to produce the answer. WPFactory AI keeps only numbers about each request (tokens, credits, time), never its content. Terms: https://wpfactory.com/terms-conditions/#wpfactory-ai Privacy: https://wpfactory.com/privacy-policy/#wpfactory-ai

For this plugin, an AI request contains your question and stock numbers: product names, SKUs, units sold, added and removed, and dates. It never contains customer names, emails or addresses.

== Installation ==

1. Upload the entire plugin folder to the `/wp-content/plugins/` directory, or install it from "Plugins > Add New".
2. Activate the plugin through the "Plugins" menu in WordPress.
3. Open "WPFactory > Stock History". Recording starts at once; history from version 2 is copied in the background.

== Frequently Asked Questions ==

= Does it record sales and refunds? =

Yes. Each order, cancelled order, refund and edited order is recorded with its order number.

= I updated from version 2. Where is my history? =

It is copied into the new history the first time an admin opens WordPress after the update, in the background on large stores. Your old copy stays until you remove it on the Tools tab. The screens moved from WooCommerce settings to "WPFactory > Stock History"; old links still work.

= Will it slow down my store? =

No. Only real changes are stored, in a table of its own, and full checks run in small batches in the background.

= Can I see the stock I had on a past date? =

Yes, on the "Stock on dates" tab, for any date since the history started.

= Does AI cost money? =

Every connected site gets free monthly credits. You can buy more on the AI Credits screen. Nothing is sent until you connect.

== Screenshots ==

1. Overview: units sold and added, out of stock, a 30-day chart, latest changes, running out soon.
2. History: every change with its reason, filters and CSV.
3. Stock on dates: stock at the end of up to four dates.
4. Low stock: out of stock since when, and days of stock left.
5. Adjust stock with a reason, with Undo.
6. Settings.

== Changelog ==

= 3.0.2 - 27/12/2026 =
* Fix - "Total of variable products", when the main product also has its own stock: a sale or edit of that stock no longer adds a false "Changed outside WooCommerce" line, and false amounts saved before are not counted any more. Turning the setting on or off starts a new level instead of a change.
* Fix - Adjust stock: "Undo" shows on the variation only, not on the total of its main product.
* Fix - Restocked products in the Overview and the AI answers: a variation is listed once, without its main product.
* Fix - History: a search that finds no product shows no changes, instead of the changes of all main products. The CSV follows the same rule.
* Fix - "Total of variable products": a sale, refund or other change of a variation is counted once in the Overview, the chart and the AI numbers. History saved before this version is corrected in the background.
* Fix - Adjust stock: "Undo" is shown when the note has a "#", for example an invoice number.
* Fix - "By" shows "Not recorded" or "Automatic" instead of "Guest" when no guest made the change.
* Fix - Stores that started with version 3 no longer get the "new home" notice.
* Dev - The 2.x filters `alg_wc_stock_snapshot_request_uri_desc` (its text is now saved as the note of the change) and `alg_wc_stock_snapshot_report_product_name_add_category_list` (History and its CSV) work again; they were missing in 3.0.0 and 3.0.1.

= 3.0.1 - 20/12/2026 =
* Tweak - Admin - Free: Pro emails, the reorder planner and the extra reports show as disabled fields with a "You will need Pro" note.
* WC tested up to: 11.3.

= 3.0.0 - 16/12/2026 =
* New - One "Stock History" page under WPFactory: Overview, History, Stock on dates, Low stock, Adjust stock, Settings and Tools. Old WooCommerce settings links open the new tabs.
* New - Every change records its reason: order, cancelled order, refund, edited order, product edit, quick or bulk edit, import, app or API, stock check, change outside WooCommerce.
* New - Stock on dates, with CSV.
* New - Low stock: out of stock since when, low stock amount, days of stock left.
* New - Adjust stock with a reason and a note, with Undo.
* New - Product page: 90-day stock chart and the latest changes.
* New - AI on WPFactory AI credits: ask about your stock, explain one product.
* New - Keep history for a set time; personal data export and erase; optional removal of all data on delete.
* New - Shop managers can use every screen.
* New - Pro: reorder planner, stock value and losses reports, changes worth a look, read-only REST API.
* Improved - History is stored in its own table, only when stock changes, so large stores no longer run out of memory on reports.
* Improved - Two changes in the same second are both kept.
* Improved - Stock checks run in small background batches; the check link needs a key of 8 or more characters.
* Improved - Restocked shortcode caches are small and not loaded on every page.
* Improved - Pro: emails list changes since the last check and what needs attention instead of every product; report emails are set up in a table.
* Fix - Sales are recorded as orders, not as product updates by a guest.
* Fix - CSV values that start with =, +, - or @ are escaped.
* Fix - Report data is only available to staff.
* Dev - History from version 2 is copied into the new table in the background; the old copy stays until removed.
* Dev - All 2.x option keys, hooks and shortcode attributes are kept.
* Dev - WPFactory AI library 1.8.0 added.
* Dev - WPFactory Cross-Selling - Library updated (to v1.2.4).
* Tested up to: 7.2.

= 2.3.1 - 18/11/2026 =
* Fix - Export CSV - "Order ID" and "User" columns added.
* Fix - Export CSV - CSV values prepared.
* Dev - Allow snapshots via URL - "URL secret key" added.
* WC tested up to: 11.3.

= 2.3.0 - 27/10/2026 =
* Dev - Output escaped.
* Dev - Shortcode attributes sanitized.
* Dev - JavaScript and CSS code enqueuing improved.
* Dev - Code refactoring.
* Dev - Coding standards improved.
* Dev - WPFactory Admin Menu - Library updated (to v1.1.4).
* Dev - WPFactory Cross-Selling - Library updated (to v1.1.7).
* Dev - WPFactory Key Manager - Library updated (to v1.1.1).
* WC tested up to: 11.2.
* Tested up to: 7.1.
* Requires at least: 5.3.
* Requires PHP: 7.4.

= 2.2.4 - 24/05/2026 =
* WC tested up to: 10.7.
* Tested up to: 7.0.

= 2.2.3 - 10/10/2025 =
* Fix - Security - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - Cross-site scripting vulnerability fixed.

= 2.2.2 - 06/10/2025 =
* Dev - WPFactory Recommendations - Library updated (to v1.0.6).
* Dev - Developers - `alg_wc_stock_snapshot_request_uri_desc` filter added.
* WC tested up to: 10.2.

= 2.2.1 - 29/08/2025 =
* WC tested up to: 10.1.

= 2.2.0 - 25/06/2025 =
* Fix - Translation loading fixed.
* Fix - Report - Export - Double quotes replaced with single quotes.
* Dev - Report - "Restocked" options added.
* Dev - Report - "Product ID" and "Product type" columns added.
* Dev - Emails - "Daily report emails" option added.
* Dev - General - Extra data - Collect more data, e.g., request URI, order ID.
* Dev - WPFactory Admin Menu - Plugin icon added.
* Dev - WPFactory Admin Menu - Library updated.
* Dev - WPFactory Key Manager - Library updated.
* WC tested up to: 9.9.
* Tested up to: 6.8.

= 2.1.1 - 14/04/2025 =
* Dev - Report - "General > Advanced Options > Prepare reports in background" option added (defaults to `no`).
* Dev - Report - Code refactoring.
* WC tested up to: 9.8.

= 2.1.0 - 27/03/2025 =
* Dev - Security - Escape output.
* Dev - Security - Sanitize input.
* Dev - "Report" section added.
* Dev - History - Display dates in the timezone of the site.
* Dev - General - Product update snapshots - Default to `yes`.
* Dev - General - Extra data - Default to `yes`.
* Dev - General - "Enable plugin" option removed.
* Dev - Admin settings - Rearrange; update descriptions.
* Dev - Code refactoring.
* Dev - Coding standards improved.
* WC tested up to: 9.7.

= 2.0.1 - 20/02/2025 =
* Dev - Display dates in the timezone of the site (except the "History" section).

= 2.0.0 - 10/02/2025 =
* Dev - General - "Product update snapshots" option added (defaults to `no`).
* Dev - General - "Extra data" option added (defaults to `no`).
* Dev - Stock adjustment info added.
* Dev - Admin meta box - Rows reversed.
* Dev - Plugin settings moved to the "WPFactory" menu.
* Dev - "Recommendations" added.
* Dev - "Key Manager" added.
* Dev - Languages - POT file regenerated with WP-CLI.
* Dev - Code refactoring.
* WC tested up to: 9.6.
* Tested up to: 6.7.
* Plugin name updated.

= 1.6.1 - 31/07/2024 =
* WC tested up to: 9.1.
* Tested up to: 6.6.
* Requires Plugins: woocommerce.

= 1.6.0 - 16/04/2024 =
* Dev - History - "Product categories" option added.
* Dev - History - "Custom dates" fields added.
* Dev - History - "Export" link added.
* Dev - History - Code refactoring.
* Dev - Developers - `alg_wc_stock_snapshot_after_settings_saved` action added.
* Tested up to: 6.5.

= 1.5.0 - 20/03/2024 =
* Dev - "Export to CSV" links added (to the "Stock Snapshot" meta box on the product edit pages).
* Dev - PHP 8.2 compatibility - "Creation of dynamic property is deprecated" notice fixed.
* WC tested up to: 8.7.
* Readme.txt - Tags updated.

= 1.4.0 - 14/03/2024 =
* Dev - "High-Performance Order Storage (HPOS)" compatibility.
* WC tested up to: 8.6.
* Tested up to: 6.4.

= 1.3.4 - 27/09/2023 =
* WC tested up to: 8.1.
* Tested up to: 6.3.
* Plugin icon, banner updated.

= 1.3.3 - 19/06/2023 =
* WC tested up to: 7.8.
* Tested up to: 6.2.

= 1.3.2 - 06/12/2022 =
* Fix - Duplicated admin "Settings" link removed.

= 1.3.1 - 06/12/2022 =
* Tested up to: 6.1.
* WC tested up to: 7.1.
* Readme.txt updated.
* Deploy script added.

= 1.3.0 - 05/04/2022 =
* Dev - General - Variable Product Options - "Include variations" option added (defaults to `yes`).
* Dev - Emails - Product name is wrapped in product link now.
* Dev - Admin settings descriptions updated.

= 1.2.0 - 31/03/2022 =
* Dev - "History" section added.
* Dev - Tools - "Take snapshot" tool added.
* Dev - Tools - "Delete all snapshots" tool added.
* Dev - General - "Allow snapshots via URL" option added (defaults to `no`).
* Dev - General - "Periodic snapshots" (defaults to `yes`) and "Interval" (defaults to `86400` seconds, i.e., once daily) options added.
* Dev - General - Add child products stock - Counting zero (`0`) children stock as well now.
* Dev - Emails - "Email subject" option added.
* Dev - Emails - "Email heading" option added.
* Dev - Emails - "Email content" option added.
* Dev - Emails - Wrapping in WC email template now.
* Dev - Emails - Using `wc_mail()` function instead of `wp_mail()` function now.
* Dev - "WP Cron" replaced with "Action Scheduler".
* Dev - Properly escaping all output now.
* Dev - Admin settings split into sections: "Tools", "Emails".
* Dev - Code refactoring.
* Free plugin version released.
* WC tested up to: 6.3.
* Tested up to: 5.9.

= 1.1.3 - 10/09/2021 =
* Dev - Advanced - "Clear plugin transients" tool added.
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - Algorithm optimized.
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - Now `null` stock is processed the same as `0` stock.
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - `orderby` (defaults to `name`) and `order` (defaults to `ASC`) attributes added. In addition to the standard `orderby` options (`none`, `ID`, `name`, `type`, `rand`, `date`, `modified`), custom `last_restocked` option added.
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - `paginate` attribute added (defaults to `no`).
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - "Filter products by brand" widget compatibility added ("Perfect Brands for WooCommerce" plugin (https://wordpress.org/plugins/perfect-woocommerce-brands/)).
* WC tested up to: 5.6.

= 1.1.2 - 17/08/2021 =
* Dev - "Add child products stock" option added.

= 1.1.1 - 10/08/2021 =
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - `total_snapshots` attribute added (defaults to `1`).
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` - `new_stock` attribute added (defaults to `no`).

= 1.1.0 - 08/08/2021 =
* Dev - Shortcodes - `[alg_wc_stock_snapshot_restocked]` shortcode added.
* Dev - Plugin is initialized on the `plugins_loaded` action now.
* Dev - Localisation - `load_plugin_textdomain()` function moved to the `init` action.
* Dev - Admin settings descriptions updated.
* Dev - Code refactoring.
* WC tested up to: 5.5.
* Tested up to: 5.8.

= 1.0.2 - 03/03/2020 =
* Dev - Product meta box - Now showing stock changes only.

= 1.0.1 - 26/02/2020 =
* Dev - Underscore added to the meta name.

= 1.0.0 - 21/02/2020 =
* Initial Release.

== Upgrade Notice ==

= 1.0.0 =
This is the first release of the plugin.
