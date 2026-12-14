<?php
/** DokuWiki otherwise treats underscores as component separators. GPL-2.0-or-later. */
if (!defined('DOKU_INC')) die();
trait DlbtdIdentity
{
    public function getPluginName() { return 'disable_links_by_target_domain'; }
    public function getPluginComponent() { return ''; }
    public function getInfo() { return confToHash(__DIR__ . '/../plugin.info.txt'); }
}
