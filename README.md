# Disable Links by Target Domain

Temporarily or indefinitely disable rendered outbound hyperlinks to selected DNS domains without changing wiki source. Useful when a publisher has a security incident, changes ownership, or becomes an unwanted destination. No JavaScript, telemetry, DNS queries or external services are involved at runtime.

## Requirements and installation

Requires **PHP 8.3+ with ext-dom**. PHP 8.4+ uses the native HTML5 `Dom\HTMLDocument` parser. PHP 8.3 uses the bundled MIT-licensed Masterminds HTML5 2.9.0 parser and needs **iconv or mbstring**. The library is included in the installation archive; Composer is not required. `ext-intl` is optional for Unicode domain input; without it use ASCII punycode in configuration and URLs. The tested compatibility matrix is recorded in `TESTING.md`; other versions are not claimed as verified.

In **Admin → Extension Manager → Manual Install**, enter:

`https://github.com/lenehey/dw-plugin-disable_links_by_target_domain/archive/refs/heads/feat/initial-plugin.zip`

The `base` field in `plugin.info.txt` identifies the installation directory despite the repository prefix. Verify it is `lib/plugins/disable_links_by_target_domain/`. For a versioned installation, use a published release archive rather than the review branch. No production installation is performed by this project.

For manual installation, extract the archive, rename its top folder to `disable_links_by_target_domain`, and copy it into `lib/plugins/`. Ensure PHP has ext-dom before enabling the plugin. After a manual installation, save Configuration Settings once to invalidate existing syntax instruction caches. Extension Manager does this automatically during installation. No core, template, or other plugin modifications are needed.

## Configuration

Use **Admin → Configuration Settings → Disable Links by Target Domain**. All configurable text is plain text, escaped during output. Defaults:

| Setting | Default | Meaning |
| --- | --- | --- |
| enabled | on | Filter rendered links for everyone |
| blocked_domains | empty | Comma/newline-separated DNS names |
| include_subdomains | on | Include all subdomains, at label boundaries |
| link_notice_enabled | on | Append a per-link explanation |
| link_notice_text | [Link temporarily disabled] | Explanation text |
| link_strikethrough | on | Strike through disabled content |
| link_muted | on | Mute disabled content |
| notice_enabled | on | Resolve embedded notice placeholders |
| notice_text | See below | Embedded notice text |
| notice_show_domains | on | Append normalized domains as plain text |
| notice_red | off | Red notice text |
| notice_bold | on | Bold notice text |

Default notice: “Certain external links have been temporarily disabled as a precaution due to potential security or other concerns.”

Example `blocked_domains`: `example.com, anotherexample.org` (or one per line). Entries are lowercased, deduplicated, and trailing dots removed. URLs, ports, wildcard entries, IP literals, single-label hosts and malformed domains are ignored. The optional notice displays the effective list; verify it after changing configuration. With ext-intl, Unicode names are converted using UTS #46; otherwise Unicode entries are ignored. Punycode works without ext-intl. No DNS existence checks are made.

Matching uses PHP `parse_url()` and validated hostnames, including mixed case, explicit ports, percent-encoded host characters, user information, protocol-relative URLs and trailing hostname dots. Only HTTP, HTTPS, FTP and FTPS links are considered. Missing or excessive authority slashes in these schemes are conservatively normalized to avoid browser-repair bypasses; a same-scheme relative URL such as `https:example.com` may therefore be blocked even where a browser would resolve it as a local path. `notexample.com`, `example.com.otherdomain.org`, and a name appearing only in another site's path or query do not match `example.com`.

`[[https://example.com/article|An interesting article]]` becomes a non-navigable span displaying **An interesting article [Link temporarily disabled]**, with muted/struck-through content by default. Original anchor attributes are discarded; a generic administrator-disabled tooltip replaces the URL tooltip. Nested formatting and image content are preserved.

## Optional embedded notice and WRAP

Place the exact markup `{{links-disabled}}` anywhere in a rendered page, including a homepage, sidebar or included fragment. It renders an inline span only when filtering is enabled, a valid domain exists, and `notice_enabled` is on. Domain names are plain text. Leave the placeholder permanently in the page: inactive filtering produces no notice element or placeholder text.

Set `notice_red` and `notice_bold` independently: off/off = ordinary; on/off = red; off/on = bold; on/on = bold red. The notice adds no background, border, icon or layout container. Without the bold/red options it inherits surrounding styles.

With the optional WRAP plugin:

```text
<WRAP important>
{{links-disabled}}
</WRAP>

<WRAP round alert>
{{links-disabled}}
</WRAP>

<wrap em>{{links-disabled}}</wrap>
<wrap hi>{{links-disabled}}</wrap>
```

The syntax type is DokuWiki's `substition`, accepted by both WRAP div and span components; sort order 155 precedes generic media syntax. WRAP is not required. When inactive, the placeholder disappears, but an otherwise empty WRAP/paragraph may retain spacing or a background. We intentionally leave surrounding containers intact: removing them could destroy author intent or unrelated plugin content.

For a complete example: configure `example.com`, leave `include_subdomains` on, put `{{links-disabled}}` on the homepage, and save configuration. Existing links to `example.com` and `news.example.com` become non-clickable throughout the wiki. Later remove `example.com` from the list; hyperlinks restore on the next response and the homepage notice disappears. Page sources never change.

## Architecture, caching and coverage

The requested identifier contains underscores, which the core class loader normally treats as component separators. A tiny `vendor/autoload.php` bootstrap uses DokuWiki’s supported plugin autoloader discovery to load the three classes; `inc/Identity.php` supplies their exact identity for configuration, locale and metadata lookup. This is committed source; the private HTML5 fallback is bundled under `vendor/html5/`.

The action plugin uses **DOKUWIKI_STARTED / AFTER** to install a whole-response output filter around the normal `doku.php` interface. It buffers flushes until the complete response is available, then parses HTML using the native or bundled HTML5 parser and replaces matching anchors. This includes sidebars emitted outside `tpl_content()`. No regular-expression HTML replacement or client script is used. Pages with no matching anchors or placeholders are returned byte-for-byte; transformed pages are serialized as HTML5 (equivalent attribute/entity/void-element spelling may change).

The syntax plugin stores only an invisible HTML comment in cached XHTML. The current notice policy is applied to that comment at response time, including when filtering is disabled. **Rendered page caches always retain original links and a policy-independent placeholder.** Consequently adding/removing domains, changing notice text/style, and disabling filtering take effect after cache retrieval without a global purge. Normal DokuWiki source/config dependency tracking handles instruction changes. Disabling or uninstalling this plugin leaves original hyperlinks and at most an invisible cached comment, not stale blocked links or notices.

Implemented entry points are normal pages, included HTML in the same response, template sidebars, historical revisions through the normal interface, normal editor previews, and built-in `export_xhtml`/`export_xhtmlbody`. See `TESTING.md` for actual verification. Raw exports are deliberately untouched. RSS/Atom, remote APIs, AJAX previews supplied by other plugins, standalone `p_render()` consumers, non-HTML exports, separately served fragments and custom endpoints do **not** pass through this response hook and are not supported. Do not use those pathways as a security boundary.

Reverse proxies, CDNs, static-site snapshots, full-page cache plugins and browser caches can serve earlier responses without running PHP. Invalidate or bypass those caches when changing policy. The plugin does not purge external caches or alter their headers. PHP opcode caches must also notice configuration file changes; if timestamp validation is disabled, reload PHP or invalidate its opcode cache through your normal administrative process.

## Security and limits

This disables rendered hyperlinks; it does not remove all domain references. Original source, edit fields, raw downloads, visible URL text, image `src` URLs and other embedded resources can retain URLs. It does not stop redirects from unrelated domains, network connections, user copy/paste, scripts supplied by other extensions, or browser modifications. It is not a firewall, malware scanner or comprehensive gateway. Existing ACL/authentication and Configuration Manager permissions remain in force.

The HTML5 parsers avoid legacy HTML4 parsing and encoding problems and preserves Unicode and nested content. Trusted page/template scripts and styles remain present. Third-party code adding click handlers to nested content, flushing/removing our output buffer, modifying output after this filter, or serving its own endpoint is outside the guarantee. Entire responses are buffered in memory; test your largest pages and template on staging. No visitor activity is stored.

On an unexpected parser/helper exception the response is withheld, a generic error is returned (HTTP 500 if headers are still available), and the exception class is logged without the URL or page content. Missing ext-dom (or iconv/mbstring on PHP 8.3) produces a specific dependency error when filtering or placeholder resolution is required. Invalid domain entries are ignored as described above; they are not a successful block rule.

## Development, release and removal

Run `php _test/unit.php` and follow `TESTING.md` for the real-DokuWiki integration harness. CI runs PHP syntax checks and both suites. `CHANGELOG.md` records the initial 1.0.0 candidate. Review and tag the tested commit `v1.0.0`; publish an archive with a root directory named `disable_links_by_target_domain` (see `_test/package.py`). The generic GitHub archive also includes valid base metadata for Extension Manager detection.

Remove the plugin in Extension Manager or delete `lib/plugins/disable_links_by_target_domain/`. Links restore because blocked output is never stored in DokuWiki's page caches. Remove notice markup from source if desired; after instruction caches are rebuilt without the syntax plugin, the now-unknown markup may be interpreted as ordinary media syntax. Purge external full-page caches when uninstalling.

Plugin code is licensed under GNU GPL version 2 or later. See `LICENSE`. The bundled Masterminds HTML5 library retains its MIT license at `vendor/html5/LICENSE.txt`.
