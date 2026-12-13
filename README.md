<div align="center">

[![WP OpenSnippets](banner.svg)](https://gaetaniarthur.github.io/WPOpenPlugins/plugins/snippets/)

# WP OpenSnippets

### Add code to WordPress without editing your theme.

[![Download ZIP](https://img.shields.io/badge/Download_ZIP-v2.2.0-3454f5?style=for-the-badge)](https://github.com/gaetaniarthur/WPOpenSnippets/releases/download/v2.2.0/wp-opensnippets-2.2.0.zip)
[![WordPress](https://img.shields.io/badge/WordPress-6.5%2B-21759b?style=for-the-badge)](https://wordpress.org/)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-62699e?style=for-the-badge)
[![GPL](https://img.shields.io/badge/GPL-2.0%2B-42526a?style=for-the-badge)](LICENSE)

[Português](README.pt-BR.md) · [Quick guide](https://gaetaniarthur.github.io/WPOpenPlugins/guides/test-a-snippet/) · [Tests](VALIDATION.md) · [Contribute](CONTRIBUTING.md) · [Security](SECURITY.md)

</div>

Your booking widget only belongs on the appointments page. Your checkout should never load it. Choose exactly where a snippet runs, preview it as an administrator and restore an earlier version if a change goes wrong.

| What you need | How OpenSnippets helps |
|---|---|
| Add a widget or a style | Use HTML, CSS or JavaScript in the head, body, footer or around post content. |
| Keep a script off checkout | Include or exclude paths and filter by page type. |
| Try a change privately | Test mode shows it to signed-in administrators. |
| Move between sites | Export and import JSON, or import supported WPCode snippets. Imports start inactive. |

## A first snippet

Choose HTML, place it before the content and select test mode. Restrict it to one page you control.

```html
<p class="hello">Bookings open on Monday.</p>
```

Check that the note appears for you and stays hidden in a private window. PHP snippets are not supported.



## Install

Use WordPress 6.5+ with PHP 8.1+, mbstring and database support for named locks. Upload the ZIP in Plugins → Add New → Upload Plugin. The admin interface follows the WordPress locale (Portuguese or English).

Only trusted administrators should manage snippets. Review imported code before activation. Keep a backup before changing editions or uninstalling. CSGS Trechos shares storage and signatures with this edition. Deactivate it first. Rotating signing keys can suspend snippets until reviewed and signed again.

## Display rules

Use up to 100 unique paths and 30 page types per snippet. Queries and fragments do not affect paths. Invalid rules and oversized lists are rejected. Imported snippets start inactive.

## Integrations

WP OpenSpeed and WP OpenSentinel are optional. With Sentinel enabled, complete two-factor enrollment before editing. Without a cache provider, purge page caches manually after changes.

Cache adapters can subscribe to the WordPress action `wp_open_snippets/cache_refresh` with two arguments. The first describes the change. The second indicates whether a refresh was requested from the provider. It does not confirm that cached pages have been regenerated.
