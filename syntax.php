<?php
/** Cache-stable, inline notice placeholder. GPL-2.0-or-later. */
if (!defined('DOKU_INC')) die();
require_once __DIR__ . '/inc/Identity.php';

class syntax_plugin_disable_links_by_target_domain extends DokuWiki_Syntax_Plugin
{
    use DlbtdIdentity;
    // DokuWiki's API intentionally spells this type "substition". Both WRAP modes permit it.
    public function getType() { return 'substition'; }
    public function getPType() { return 'normal'; }
    public function getSort() { return 155; } // Before DokuWiki's generic media syntax (320).

    public function connectTo($mode)
    {
        $this->Lexer->addSpecialPattern('\{\{links-disabled\}\}', $mode, 'plugin_disable_links_by_target_domain');
    }

    public function handle($match, $state, $pos, Doku_Handler $handler) { return []; }

    public function render($format, Doku_Renderer $renderer, $data)
    {
        if ($format !== 'xhtml') return false;
        // Never cache policy, configured text, or a visible banner. Resolve at response time.
        $renderer->doc .= '<!--disable_links_by_target_domain:notice:v1-->';
        return true;
    }
}
