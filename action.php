<?php
/** Post-cache response filter. GPL-2.0-or-later. */
if (!defined('DOKU_INC')) die();
require_once __DIR__ . '/inc/Identity.php';

class action_plugin_disable_links_by_target_domain extends DokuWiki_Action_Plugin
{
    use DlbtdIdentity;
    private string $pending = '';

    public function register(Doku_Event_Handler $controller)
    {
        $controller->register_hook('DOKUWIKI_STARTED', 'AFTER', $this, 'start');
    }

    public function start(Doku_Event $event, $param)
    {
        global $ACT;
        // doku.php HTML interface and its two built-in HTML exports only.
        if (is_string($ACT) && str_starts_with($ACT, 'export_') &&
            !in_array($ACT, ['export_xhtml', 'export_xhtmlbody'], true)) return;
        // Defer flushes until the whole document is available. This also covers sidebars outside tpl_content().
        ob_start([$this, 'output']);
    }

    public function output(string $chunk, int $phase): string
    {
        if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
            $this->pending = '';
            return '';
        }
        $this->pending .= $chunk;
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL)) return '';
        $html = $this->pending;
        $this->pending = '';
        try {
            $helper = plugin_load('helper', 'disable_links_by_target_domain');
            if (!$helper) throw new RuntimeException('Link policy helper could not be loaded');
            return $helper->filter($html);
        } catch (\Throwable $error) {
            // Never fall back to the original HTML, which may contain blocked links.
            $reasons = [
                1001 => 'The PHP DOM extension is missing. Enable it for the web server PHP runtime.',
                1002 => 'PHP 8.3 requires the iconv or mbstring extension. Enable one for the web server PHP runtime.',
                1003 => 'The HTML parser could not locate the response body.',
            ];
            $reason = $error instanceof \RuntimeException ? ($reasons[$error->getCode()] ?? '') : '';
            error_log(sprintf('disable_links_by_target_domain: HTML filtering failed: %s in %s:%d; PHP %s; %s',
                get_class($error), basename($error->getFile()), $error->getLine(), PHP_VERSION, $reason));
            if (!headers_sent()) http_response_code(500);
            return '<p>External-link filtering failed. This response has been withheld. ' .
                ($reason !== '' ? htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') :
                'Please contact the site administrator and check the PHP error log.') . '</p>';
        }
    }
}
