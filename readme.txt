=== Clever Coding ===
Contributors: robbiecalvin
Tags: code snippets, custom css, javascript, html, header footer
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Add HTML, CSS, and JavaScript snippets to selected pages or throughout your site.

== Description ==

Place your own snippets in the head, at body open, or in the footer. Set conditions for individual pages, URLs, devices, user roles, and date ranges. Use test mode to check a snippet, review change history, or move snippets between sites with JSON import and export.

Snippet management requires both the WordPress manage_options and unfiltered_html capabilities. Snippets run in visitors' browsers. PHP execution is outside the plugin's feature set. The plugin stores snippets locally. Add only code you trust.

== Installation ==

1. Upload the ZIP from Plugins > Add New Plugin and activate it.
2. Open Clever Coding in the WordPress dashboard.
3. If upgrading from Quick Code, deactivate Quick Code first. Saved snippets, page assignments, activation states, history, and settings are reused.

== Frequently Asked Questions ==

= How can I pause all snippets? =

Use the setting to disable snippet output. You can also define CLEVER_CODING_SAFE_MODE as true in wp-config.php. The existing QUICK_CODE_SAFE_MODE constant remains supported.

= Are imported snippets enabled automatically? =

Imports create disabled snippets. Review the code and page assignments before enabling them.

== Changelog ==

= 1.0.0 =
* First standalone release as Clever Coding.
