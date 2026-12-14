<?php
/** Standalone tests: no PHPUnit or DokuWiki installation needed. */
define('DOKU_INC', __DIR__ . '/');
if (getenv('DLBTD_TEST_FALLBACK')) define('DLBTD_TEST_FALLBACK', true);
class DokuWiki_Plugin {
    public array $config;
    public function __construct(array $changes = []) {
        $conf = []; require __DIR__ . '/../conf/default.php';
        $this->config = array_replace($conf, $changes);
    }
    public function getConf($key) { return $this->config[$key]; }
    public function getLang($key) { $lang = []; require __DIR__ . '/../lang/en/lang.php'; return $lang[$key]; }
}
class DokuWiki_Action_Plugin extends DokuWiki_Plugin {}
require __DIR__ . '/../helper.php';
require __DIR__ . '/../action.php';
function plugin_load($type, $name) { return $GLOBALS['policy']; }
function policy(array $conf = []) {
    return new helper_plugin_disable_links_by_target_domain(array_replace(['blocked_domains' => 'example.com'], $conf));
}
$count = 0;
function check($condition, $label) {
    global $count; $count++;
    if (!$condition) throw new RuntimeException("FAILED: $label");
}
$h = policy();
foreach (['https://example.com/a','http://EXAMPLE.COM/a','https://news.example.com',
    'https://example.com.:8443/a','//example.com/a','https://user:password@example.com/a',
    'https://%65xample%2ecom/a','https:////example.com/a','https:example.com/a','////example.com/a','https://other.test@example.com/a',
    "\nhttps://exam\tple.com/a", 'https:\\\\example.com/a'] as $url) check($h->blocked($url), $url);
foreach (['https://notexample.com/a','https://example.com.otherdomain.org/a',
    'https://otherdomain.org/example.com','https://otherdomain.org/?q=example.com',
    'https://example.com@otherdomain.org/a','/example.com','mailto:x@example.com',
    'javascript:alert(1)','https://','https://example.com:bad/','https://%2fexample.com',
    'https://example.com%40other.test','https://127.0.0.1/','#example.com',''] as $url) check(!$h->blocked($url), $url);
$h = policy(['include_subdomains' => 0]);
check($h->blocked('https://example.com'), 'exact with subdomains off');
check(!$h->blocked('https://www.example.com'), 'subdomains off');
$h = policy(['blocked_domains' => " EXAMPLE.com.,example.com\nnews.example.org\r\nhttps://bad.test,x:80,*.test,localhost,127.0.0.1,-bad.test,foo..test,<bad>.test"]);
check(array_keys($h->domains()) === ['example.com','news.example.org'], 'normalization and invalid entries');
check($h->blocked('https://news.example.org'), 'second domain');
check(!policy(['blocked_domains' => ''])->blocked('https://example.com'), 'empty list');
check(!policy(['enabled' => 0])->blocked('https://example.com'), 'disabled');
$h = policy(['blocked_domains' => 'xn--bcher-kva.example']);
check($h->blocked('https://xn--bcher-kva.example/a'), 'punycode');
check($h->blocked('https://bücher.example/a') === function_exists('idn_to_ascii'), 'IDN conditional');
$unicode = policy(['blocked_domains' => 'bücher.example,xn--bcher-kva.example']);
check(array_keys($unicode->domains()) === ['xn--bcher-kva.example'], 'Unicode configuration deduplicated with punycode or ignored without intl');

$source = '<p>日本語 café <a href="https://example.com/a" title="original" data-url="secret" onclick="evil()" tabindex="0"><strong>Visible</strong><img src="/safe.png" alt="图"></a> <a href="https://other.test">other</a><a href="/wiki">internal</a></p>';
$out = policy()->filter($source);
check(!str_contains($out, 'href="https://example.com'), 'href removed');
check(!str_contains($out, 'original') && !str_contains($out, 'secret') && !str_contains($out, 'evil()'), 'attributes discarded');
check(str_contains($out,'<strong>Visible</strong>') && str_contains($out,'alt="图"'), 'nested content');
check(str_contains($out,'日本語 café'), 'Unicode');
check(str_contains($out,'href="https://other.test"') && str_contains($out,'href="/wiki"'), 'unrelated links');
check(!str_contains($out,'<html'), 'no fragment wrappers');
check(policy(['enabled'=>0])->filter($source) === $source, 'restoration');
check(policy(['blocked_domains'=>''])->filter($source) === $source, 'empty policy unchanged');
check(policy()->filter('<p>unrelated &amp; content</p>') === '<p>unrelated &amp; content</p>', 'unchanged fragment bytes');
$marker = '<!--' . helper_plugin_disable_links_by_target_domain::MARKER . '-->';
foreach ([['enabled'=>0], ['notice_enabled'=>0], ['blocked_domains'=>'']] as $settings) {
    check(policy($settings)->filter($marker) === '', 'notice suppressed');
}
foreach ([0,1] as $red) foreach ([0,1] as $bold) {
    $out=policy(['notice_red'=>$red,'notice_bold'=>$bold])->filter('<span class="wrap_hi">'.$marker.'</span>');
    check(str_contains($out,'dlbtd-red') === (bool)$red, "red $red bold $bold");
    check(str_contains($out,'dlbtd-bold') === (bool)$bold, "bold $bold red $red");
    check(str_contains($out,'<span class="wrap_hi"><span class="dlbtd-notice'), 'notice nested');
}
$out=policy(['notice_text'=>'<img src=x onerror=evil()> & "text"','link_notice_text'=>'<script>evil()</script>'])->filter($marker.$source);
check(!str_contains($out,'<script>') && str_contains($out,'&lt;script&gt;'), 'per-link escaping');
check(!str_contains($out,'<img src="x"') && str_contains($out,'&lt;img'), 'notice escaping');
$out=policy(['link_notice_enabled'=>0,'link_muted'=>0,'link_strikethrough'=>0])->filter($source);
check(!str_contains($out,'dlbtd-link-notice') && !str_contains($out,'dlbtd-muted') && !str_contains($out,'dlbtd-strike'), 'link formatting independent');
$out=policy(['notice_show_domains'=>0])->filter($marker);
check(!str_contains($out,'example.com'), 'hide domain list');
$full='<!doctype html><html lang="en"><head><title>日本語</title><style>p{color:red}</style></head><body>'.$source.'<script>const x="<a>";</script></body></html>';
$out=policy()->filter($full);
check(substr_count($out,'<html')===1 && str_contains($out,'<title>日本語</title>'), 'whole document structure');
check(str_contains($out,'const x="<a>";') && str_contains($out,'p{color:red}'), 'script and style unchanged');
// Simulated populated XHTML cache: same immutable cached bytes under successive policies.
$cached=$source.$marker;
foreach (['example.com','', 'example.com'] as $blocked) {
    $out=policy(['blocked_domains'=>$blocked])->filter($cached);
    check(str_contains($out,'href="https://example.com/a"') === ($blocked===''), 'cached transition '.$blocked);
}
check($cached === $source.$marker, 'cache bytes unmodified');
check(str_contains(policy()->filter('<a href="https://&#x65;xample.com">&#x1F600; &amp; &#26085;</a>'), '😀 &amp; 日'), 'numeric host and Unicode entities preserved');
$large = policy()->filter(str_repeat('<p><a href="https://example.com/a">Large page link</a></p>', 1000));
check(substr_count($large, 'class="dlbtd-link ') === 1000, 'all thousand anchors replaced');
check(!str_contains($large, 'href='), 'large page no blocked destinations');
$GLOBALS['policy']=policy();
$a=new action_plugin_disable_links_by_target_domain();
check($a->output('<a href="https://exam', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH)==='', 'partial flush withheld');
check(!str_contains($a->output('ple.com">text</a>',PHP_OUTPUT_HANDLER_FINAL),'href='), 'split anchor suppressed');
$GLOBALS['policy']=false;
check(str_contains($a->output($source,PHP_OUTPUT_HANDLER_FINAL),'response has been withheld'), 'helper failure fails closed');
foreach ([1001 => 'DOM extension is missing', 1002 => 'iconv or mbstring'] as $code => $message) {
    $GLOBALS['policy'] = new class($code) extends helper_plugin_disable_links_by_target_domain {
        private int $failureCode;
        public function __construct(int $code) { $this->failureCode = $code; }
        public function filter(string $html): string { throw new RuntimeException('Internal details', $this->failureCode); }
    };
    $failure = $a->output($source, PHP_OUTPUT_HANDLER_FINAL);
    check(str_contains($failure, $message) && !str_contains($failure, 'href=') && !str_contains($failure, 'Internal details'), 'safe dependency diagnostic ' . $code);
}
echo "PASS: $count unit assertions (IDN Unicode ".(function_exists('idn_to_ascii')?'enabled':'unavailable; fallback verified').")\n";
