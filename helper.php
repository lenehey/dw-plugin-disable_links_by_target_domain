<?php
/** Shared domain policy and HTML5 response transformation. GPL-2.0-or-later. */
if (!defined('DOKU_INC')) die();
require_once __DIR__ . '/inc/Identity.php';
require_once __DIR__ . '/vendor/html5-autoload.php';

class helper_plugin_disable_links_by_target_domain extends DokuWiki_Plugin
{
    use DlbtdIdentity;
    public const MARKER = 'disable_links_by_target_domain:notice:v1';
    private ?array $domains = null;

    /** Return ASCII DNS names, never URLs, wildcards, IP literals, or host:port. */
    public function normalizeDomain(string $host): ?string
    {
        $host = rtrim(trim($host), '.');
        if ($host === '' || preg_match('/[\x00-\x20\x7f\/\\\\:@?#%]/', $host)) return null;
        if (preg_match('/[^\x00-\x7f]/', $host)) {
            if (!function_exists('idn_to_ascii')) return null;
            $info = [];
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46, $info);
            if ($host === false || !empty($info['errors'])) return null;
        }
        $host = strtolower($host);
        if (strlen($host) > 253 || strpos($host, '.') === false ||
            filter_var($host, FILTER_VALIDATE_IP) ||
            !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return null;
        // Numeric final labels are not Internet DNS domains (also reject unusual IPv4 forms).
        $labels = explode('.', $host);
        if (ctype_digit(end($labels))) return null;
        return $host;
    }

    public function domains(): array
    {
        if ($this->domains !== null) return $this->domains;
        $valid = [];
        foreach (preg_split('/[,\r\n]+/', (string)$this->getConf('blocked_domains')) as $entry) {
            $domain = $this->normalizeDomain($entry);
            if ($domain !== null) $valid[$domain] = true;
        }
        return $this->domains = $valid;
    }

    public function active(): bool
    {
        return (bool)$this->getConf('enabled') && (bool)$this->domains();
    }

    public function blocked(string $url): bool
    {
        if (!$this->active()) return false;
        // Match browser handling of leading/trailing URL whitespace and backslashes in special URLs.
        $url = trim(str_replace(["\t", "\r", "\n"], '', $url), "\x00..\x20");
        $url = str_replace('\\', '/', $url);
        if (str_starts_with($url, '//')) $url = 'https:' . $url;
        // Browsers repair missing/excess authority slashes for special schemes.
        // Conservatively block their possible destination, including https:example.com.
        if (preg_match('/^(https?|ftps?):/i', $url, $scheme)) {
            $url = strtolower($scheme[1]) . '://' . ltrim(substr($url, strlen($scheme[0])), '/');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'], $parts['scheme']) ||
            !in_array(strtolower($parts['scheme']), ['http', 'https', 'ftp', 'ftps'], true)) return false;
        // Decode host only; an encoded slash/@ must fail validation, never change authority boundaries.
        $host = $this->normalizeDomain(rawurldecode($parts['host']));
        if ($host === null) return false;
        $domains = $this->domains();
        do {
            if (isset($domains[$host])) return true;
            if (!$this->getConf('include_subdomains')) break;
            $dot = strpos($host, '.');
            if ($dot === false) break;
            $host = substr($host, $dot + 1);
        } while ($host !== '');
        return false;
    }

    private function notice($doc)
    {
        if (!$this->active() || !$this->getConf('notice_enabled')) return null;
        $span = $doc->createElement('span');
        $classes = ['dlbtd-notice'];
        if ($this->getConf('notice_red')) $classes[] = 'dlbtd-red';
        if ($this->getConf('notice_bold')) $classes[] = 'dlbtd-bold';
        $span->setAttribute('class', implode(' ', $classes));
        $text = (string)$this->getConf('notice_text');
        if ($this->getConf('notice_show_domains')) {
            $text .= ' ' . $this->getLang('affected_domains') . ' ' . implode(', ', array_keys($this->domains())) . '.';
        }
        $span->appendChild($doc->createTextNode($text));
        return $span;
    }

    /** Filtering happens only on outgoing HTML; no transformed output is written into wiki caches. */
    public function filter(string $html): string
    {
        if ($html === '' || (!$this->active() && !str_contains($html, self::MARKER))) return $html;
        if (!class_exists('DOMDocument')) throw new RuntimeException('The PHP DOM extension is required', 1001);
        $full = (bool)preg_match('/<!doctype\s|<html[\s>]/i', $html);
        $input = $full ? $html : '<!DOCTYPE html><html><head></head><body>' . $html . '</body></html>';
        $native = class_exists('Dom\\HTMLDocument') && !defined('DLBTD_TEST_FALLBACK');
        $parser = null;
        if ($native) {
            $doc = \Dom\HTMLDocument::createFromString($input, LIBXML_NOERROR, 'UTF-8');
        } else {
            if (!function_exists('iconv') && !function_exists('mb_convert_encoding')) {
                throw new RuntimeException('The PHP iconv or mbstring extension is required on PHP 8.3', 1002);
            }
            $parser = new \DlbtdVendor\Masterminds\HTML5(['disable_html_ns' => true]);
            $doc = $parser->loadHTML($input, ['encoding' => 'UTF-8']);
        }
        $changed = false;
        // Snapshot live collections before replacing nodes.
        foreach (iterator_to_array($doc->getElementsByTagName('a')) as $anchor) {
            if (!$this->blocked($anchor->getAttribute('href'))) continue;
            $span = $doc->createElement('span');
            $classes = ['dlbtd-link'];
            if ($this->getConf('link_muted')) $classes[] = 'dlbtd-muted';
            if ($this->getConf('link_strikethrough')) $classes[] = 'dlbtd-strike';
            $span->setAttribute('class', implode(' ', $classes));
            $span->setAttribute('title', $this->getLang('disabled_tooltip'));
            // No anchor attributes survive: href, ping, event handlers, title, data, tabindex, etc.
            while ($anchor->firstChild) $span->appendChild($anchor->firstChild);
            $anchor->replaceWith($span);
            if ($this->getConf('link_notice_enabled')) {
                $notice = $doc->createElement('span');
                $notice->setAttribute('class', 'dlbtd-link-notice');
                $notice->appendChild($doc->createTextNode(' ' . (string)$this->getConf('link_notice_text')));
                $span->after($notice);
            }
            $changed = true;
        }
        $xpath = $native ? new \Dom\XPath($doc) : new \DOMXPath($doc);
        foreach ($xpath->query('//comment()') as $comment) {
            if ($comment->data !== self::MARKER) continue;
            $notice = $this->notice($doc);
            if ($notice) $comment->replaceWith($notice);
            else $comment->remove();
            $changed = true;
        }
        if (!$changed) return $html;
        if ($full) return $native ? $doc->saveHtml() : $parser->saveHTML($doc);
        $result = '';
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) throw new RuntimeException('The HTML response has no body', 1003);
        foreach ($body->childNodes as $child) $result .= $native ? $doc->saveHtml($child) : $parser->saveHTML($child);
        return $result;
    }
}
