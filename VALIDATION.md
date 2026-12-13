# Local validation · WP OpenSnippets 2.2.0

Test environment: WordPress 7.1.3, PHP 8.3, Hello Elementor 3.5.2, WPCode Lite 2.4.3. No production data or external deployments.

## Reproduce the rule checks

On a local WordPress installation with the plugin active, run the following from this directory. Use a local administrator login in place of ADMIN.

    WP_ENVIRONMENT_TYPE=local wp --user=ADMIN eval-file tests/rules.php

The eight checks cover path and content type limits, invalid page rules, query normalization, import targeting and trash. The test builds records in memory. The full browser and database suite is separate and uses a disposable installation.

## Integration checks

- WP OpenSEO (SEO Maxxing Open Source 0.19.4) — parsed the index and post, page and category sitemaps before and after activating snippets. Locations and last modification dates matched.
- WP OpenSpeed 1.4.0-rc.2 — a public change reached the full refresh queue. CDN and reverse proxy invalidation were outside this test.
- WP OpenSentinel — tested the WordPress MU component with an authenticated administrator. Writes were blocked before enrollment and accepted after second-factor confirmation. No external login gateway was tested.
- Elementor 4.4.2 — saved a document, checked widget output and all five snippet locations exactly once, and confirmed editor preview exclusion. REST and feed responses were clean.
- Database — held a named lock on a second connection past the timeout. The save was rejected and storage stayed unchanged.

These checks apply to the local versions listed above. They are not a guarantee for other stacks.

## Final run

Both editions passed 153 regression checks each plus the eight standalone rule checks. A separate listener observed the public cache action with and without a provider. The English interface displayed manual purge guidance without a provider. All ten ZIP entries matched the source and SHA-256 manifest.

## FastCGI refresh follow-up

The OpenSpeed worker tested with Redis and nginx includes the cache generation change from December 13, 2026. Seven snippet changes were checked on six paths, including an Elementor page, annual and monthly archives, pagination and a noindex page. Anonymous HTML after processing matched the uncached response. Older workers that warm only sitemap URLs may leave stale pages. Purge page caches manually when in doubt.
