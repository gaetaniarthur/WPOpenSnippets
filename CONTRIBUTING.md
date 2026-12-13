# Contributing

English and Portuguese are welcome. Start with a small reproducible WordPress example. Include the expected page, an excluded page, and what changes when signed out. Use fictional snippets and local URLs.

1. Work in `plugin/`. Keep existing storage keys compatible.
2. Run PHP lint, `node --check plugin/assets/admin.js` and the [local WordPress checks](VALIDATION.md).
3. Update both languages for visible changes. Include a regression test for bug fixes.
4. Open a focused pull request. Leave ZIPs, site exports and credentials out of Git.

[Report security issues privately](SECURITY.md).
