<?php
/** Run with php -n to verify missing-DOM diagnostics without exposing blocked HTML. */
define('DOKU_INC', __DIR__ . '/');
class DokuWiki_Plugin {
    public function getConf($key) { return ['enabled' => 0, 'blocked_domains' => 'example.com'][$key] ?? 0; }
}
class DokuWiki_Action_Plugin extends DokuWiki_Plugin {}
require __DIR__ . '/../helper.php';
require __DIR__ . '/../action.php';
function plugin_load($type, $name) { return new helper_plugin_disable_links_by_target_domain(); }
if (class_exists('DOMDocument')) { echo "SKIP: DOM is built into this PHP binary\n"; exit(0); }
$out = (new action_plugin_disable_links_by_target_domain())->output('<a href="https://example.com">link</a><!--disable_links_by_target_domain:notice:v1-->', PHP_OUTPUT_HANDLER_FINAL);
if (!str_contains($out, 'DOM extension is missing') || str_contains($out, 'href=')) {
    throw new RuntimeException('Missing-DOM diagnostic regression');
}
echo "PASS: missing-DOM diagnostic withholds unsafe content\n";
