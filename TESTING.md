# Verification and compatibility

## PHP 8.3 compatibility correction

The original release candidate required PHP 8.4 and displayed only a generic error on the reported PHP 8.3.37 CGI/FastCGI installation. RC2 bundles Masterminds HTML5 2.9.0 under a private namespace for PHP 8.3; native HTML5 remains in use on PHP 8.4+. Both paths require DOM; the fallback also needs iconv or mbstring. No server Composer installation is needed.

Local regression checks: **79 unit assertions** on each parser path, plus **46/48 HTTP assertions** using the fallback without/with WRAP and Include. Numeric hostname entities, Unicode numeric entities and safe missing-dependency messages are covered. CI now includes PHP **8.3, 8.4 and 8.5**; consult the latest pull-request checks for actual completion. Exact PHP 8.3.37 CGI/FastCGI on the affected server has not been tested directly.

## Executed locally

Windows, PHP **8.5.11**, ext-dom, without ext-intl; Python **3.14**; DokuWiki **2026-07-14d “Mort”** (commit `d8f97ebcc93055567a9a9a4ecbb7c825a6230e64`).

- PHP syntax checks for every PHP source, bootstrap and test: passed.
- `php _test/unit.php`: **79 assertions passed**. Includes boundary matching, HTTP(S)/protocol-relative URLs, browser slash repairs, encoded hosts, user information, malformed URLs, IDN fallback/punycode, configuration normalization, HTML escaping, nested images/formatting, Unicode, full documents/fragments, all notice colors/weights, link styling switches, cache policy transitions, partial output flushes and fail-closed helper failure.
- Real HTTP tests without WRAP: **46 assertions passed**, including anonymous readers, authenticated readers, administrators, and Configuration Manager authorization.
- Real HTTP tests with WRAP and Include: **48 assertions passed**. WRAP commit `0fe74b4d407fca551e2bc1aefb19a5279d5cdd0d`; Include commit `0d9939dd70aa193f1c08b39218202d3c5104984e`.

The HTTP harness exercises explicit and automatic links, image links, unrelated/internal links, unchanged source hashes and raw exports, template sidebars outside `tpl_content()`, a separately cached fragment, real Include plugin content when supplied, previews including original URLs in edit fields, historical revisions, and both built-in HTML exports. It verifies four WRAP forms and notice counts, actual populated XHTML cache contents, same-cache-file reuse through block/unblock/reblock, changed escaped notice text/style, disabled notice/filter flags, extension disabling and physical removal.

The cache test deliberately makes cache mtimes strictly newer than dependencies and holds configuration mtimes old; unchanged nanosecond cache timestamps prove that transitions happen after cache retrieval. The local PHP server disables OPcache so it measures the page-cache behavior rather than opcode-cache revalidation. The expected fail-closed unit case writes one generic error-log line.

## Running tests

```sh
php _test/unit.php
git clone --depth 1 --branch release-2026-07-14d https://github.com/dokuwiki/dokuwiki.git /tmp/dw-test
python3 _test/integration.py /tmp/dw-test
```

Use a **fresh disposable checkout** for each matrix cell. The harness writes local configuration, test accounts, ACLs, pages, attic content, caches, a test template and plugin copies. It launches a PHP server on a random loopback port and terminates it afterward. Never point it at an existing wiki you care about.

For WRAP and Include, clone the linked upstream repositories, check out the exact commits above, and pass `--wrap /tmp/wrap --include /tmp/include` to the integration command. All hyperlink targets are synthetic domains; the harness makes HTTP requests only to localhost.

`.github/workflows/test.yml` runs syntax checks, unit tests and HTTP tests on PHP 8.3, 8.4 and 8.5 with ext-dom and ext-intl, with and without WRAP. The initial [four-cell CI run](https://github.com/lenehey/dw-plugin-disable_links_by_target_domain/actions/runs/49355307631) passed on both PHP versions, including Unicode IDN conversion through ext-intl. See the pull request checks for the latest run. Unicode IDN conversion was verified in CI; locally the no-intl fallback was verified. Other DokuWiki/PHP versions have not been tested.

## Upstream investigation

Reviewed official DokuWiki plugin API documentation embedded in the source and the stable implementation:

- [SyntaxPlugin API](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/inc/Extension/SyntaxPlugin.php): substitution and paragraph categories.
- [Main entry point](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/doku.php): DOKUWIKI_STARTED runs before dispatch, including preview and exports.
- [Parser utilities](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/inc/parserutils.php): renderer postprocessing precedes storage; cache hits do not run it.
- [Template functions](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/inc/template.php): TPL_CONTENT_DISPLAY wraps main content but not tpl_include_page sidebars.
- [Cache dependencies](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/inc/Cache/CacheParser.php): normal config/source tracking; no plugin-driven global purge is needed.
- [Plugin controller](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/inc/Extension/PluginController.php): supported vendor/autoload.php discovery, exact directory identity in splitName.
- [WRAP span](https://github.com/selfthinker/dokuwiki_plugin_wrap/blob/0fe74b4d407fca551e2bc1aefb19a5279d5cdd0d/syntax/span.php) and div components permit `substition`; syntax order 155 precedes media.
- [Extension installation](https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14d/lib/plugins/extension/Extension.php): plugin.info.txt base determines the target identity.

The documentation website's developer pages were requested but blocked by its bot check during development. The official source API documentation and behavior were reviewed directly; no assumption that a renderer hook runs on cache hits was made.

## Staging checks before production

Verify your actual template, WRAP styles, included pages, any page-cache/preview plugins, PHP memory limits and largest representative pages. Confirm keyboard, middle-click and context-menu behavior in your target browsers; the delivered replacement is a span with no anchor attributes. Check your reverse proxy/CDN/browser caches and PHP opcode-cache configuration. Exercise Extension Manager installation from the review archive and removal on staging. The automated tests verify the Configuration Manager renders settings and enforces admin access; a manual configuration save through your deployed version's UI remains useful.

Unsupported paths: RSS/Atom, third-party AJAX/remote renderers, custom endpoints, separately served fragments, and non-HTML exports. No claim is made for filtering URLs inside source, scripts, styles, images or other embedded resources. Empty surrounding WRAP containers are deliberately retained.
