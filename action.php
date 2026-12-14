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
            error_log('disable_links_by_target_domain: HTML filtering failed: ' . get_class($error));
            if (!headers_sent()) http_response_code(500);
            return '<p>External-link filtering failed. This response has been withheld. Please contact the site administrator.</p>';
        }
    }
}
