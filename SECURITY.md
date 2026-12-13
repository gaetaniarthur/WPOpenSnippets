# Reporting a security issue

[Open a private security report](https://github.com/gaetaniarthur/WPOpenSnippets/security/advisories/new). Include the plugin, WordPress and PHP versions, the role involved, and steps on a disposable site. Remove credentials, customer data, cookies and real snippet exports.

Only give snippet editing access to people you trust to run JavaScript on your site. A signature cannot tell whether a script is safe. Review imported code and its third-party dependencies.

For emergency recovery set `CSGS_TRECHOS_DESLIGADO` to `true` in wp-config.php before WordPress loads and clear page and CDN caches. Review the affected entries before resuming output.
