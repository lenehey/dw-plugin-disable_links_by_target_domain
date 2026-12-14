# Changelog

## 1.0.0-rc2 — PHP 8.3 compatibility (2026-12-14)

- Fix the blank withheld-response page on PHP 8.3 by bundling a private HTML5 parser.
- Keep the native parser on PHP 8.4+; require DOM and iconv/mbstring on PHP 8.3.
- Explain missing extensions in the error page and log exception class, source location and PHP version.
- Add PHP 8.3 CI and regression tests for parser fallback and safe dependency diagnostics.

## 1.0.0 — initial release candidate (2026-12-14)

- Server-side, post-cache domain filtering with non-navigable spans.
- Standard Configuration Manager settings and cache-stable optional notices.
- Inline and block WRAP compatibility, HTML5 parsing, and fail-closed response handling.
- Automated domain, rendering, cache-transition and HTTP integration coverage.
