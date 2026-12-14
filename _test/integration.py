# Real HTTP tests. Supply only a disposable DokuWiki checkout.
# Usage: python _test/integration.py /path/to/dokuwiki [--wrap /path/to/wrap]
# Modifies local config, pages, template and plugin copies.
import os, argparse, hashlib, html.parser, pathlib, shutil, socket, subprocess, time, urllib.parse, urllib.request, urllib.error

PLUGIN = 'disable_links_by_target_domain'
ROOT = pathlib.Path(__file__).resolve().parents[1]
parser=argparse.ArgumentParser(description="Test a disposable DokuWiki checkout")
parser.add_argument('dokuwiki', type=pathlib.Path)
parser.add_argument('--wrap', type=pathlib.Path)
parser.add_argument('--include', type=pathlib.Path)
args=parser.parse_args()
dw=args.dokuwiki.resolve()
assert (dw/'doku.php').is_file(), 'Expected disposable DokuWiki checkout'
if os.getenv('DLBTD_TEST_FALLBACK'):
    (dw/'inc/preload.php').write_text("<?php define('DLBTD_TEST_FALLBACK', true);\n",encoding='utf-8')
assert dw != ROOT and dw not in ROOT.parents and ROOT not in dw.parents, 'Use a separate disposable checkout'
destination=dw/'lib/plugins'/PLUGIN
destination.mkdir(parents=True,exist_ok=True)
shutil.copytree(ROOT,destination,dirs_exist_ok=True,ignore=shutil.ignore_patterns('.git','__pycache__'))
if args.wrap:
    shutil.copytree(args.wrap,dw/'lib/plugins/wrap',dirs_exist_ok=True,ignore=shutil.ignore_patterns('.git'))
if args.include:
    shutil.copytree(args.include,dw/'lib/plugins/include',dirs_exist_ok=True,ignore=shutil.ignore_patterns('.git'))
for dirname in ['pages','cache','meta','attic','locks','index','media','media_meta','media_attic','tmp']:
    (dw/'data'/dirname).mkdir(parents=True,exist_ok=True)
# Deterministic template verifies sidebar outside tpl_content and a separately cached fragment.
tpl=dw/'lib/tpl/linktest'; tpl.mkdir(parents=True,exist_ok=True)
(tpl/'main.php').write_text("""<!doctype html><html><head><meta charset="utf-8"><title>Test</title></head><body>
<aside id="sidebar"><?php tpl_include_page('sidebar'); ?></aside>
<section id="fragment"><?php tpl_include_page('fragment'); ?></section>
<main><?php tpl_content(false); ?></main></body></html>""",encoding='utf-8')
base={ 'updatecheck':0,'useacl':0,'template':'linktest','cachetime':86400,'allowdebug':0,
       'rss_update':0, 'locktime':0, 'license':'cc-by-sa', 'title':'Link test', 'compression':'' }

def literal(value):
    return str(value) if isinstance(value,int) else "'"+str(value).replace('\\','\\\\').replace("'","\\'")+"'"
def configure(**changes):
    text='<?php\n'+''.join(f"$conf['{key}'] = {literal(value)};\n" for key,value in base.items())
    settings={'blocked_domains':'example.com',**changes}
    text+=''.join(f"$conf['plugin']['{PLUGIN}']['{key}'] = {literal(value)};\n" for key,value in settings.items())
    (dw/'conf/local.php').write_text(text,encoding='utf-8')

page="""====== Link policy test ======
[[https://example.com/article|Explicit article]]
https://example.com/automatic
[[https://other.test/article|Other article]]
[[start|Internal]]
[[https://example.com/image|{{:wiki:dokuwiki.svg|Image label}}]]
日本語 café
{{links-disabled}}
"""
if args.wrap:
    page+="""<WRAP important>
{{links-disabled}}
</WRAP>
<WRAP round alert>
{{links-disabled}}
</WRAP>
<wrap em>{{links-disabled}}</wrap>
<wrap hi>{{links-disabled}}</wrap>
"""
if args.include: page+='\n{{page>fragment}}\n'
for name,text in {'plain':'[[https://example.com/no-notice|No notice page link]]','start':page,'sidebar':'[[https://example.com/sidebar|Sidebar link]]\n{{links-disabled}}',
                  'fragment':'[[https://example.com/included|Included fragment]]\n{{links-disabled}}'}.items():
    (dw/'data/pages'/f'{name}.txt').write_text(text,encoding='utf-8')
source_digest=hashlib.sha256((dw/'data/pages/start.txt').read_bytes()).hexdigest()
configure()
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
log=(dw/'data/tmp/linktest-server.log').open('w',encoding='utf-8')
server=subprocess.Popen(['php','-d','opcache.enable=0','-d','opcache.enable_cli=0','-S',f'127.0.0.1:{port}','-t',str(dw)],stdout=log,stderr=log)
url=f'http://127.0.0.1:{port}/doku.php'
count=0

def request(query='', data=None):
    response=urllib.request.urlopen(url+'?id=start&'+query,data=urllib.parse.urlencode(data).encode() if data else None)
    return response.read().decode('utf-8')
class Tree(html.parser.HTMLParser):
    def __init__(self,text):
        super().__init__(); self.links=[]; self.notices=0; self.wrap_notices=0; self.stack=[]; self.feed(text)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='a': self.links.append(a.get('href',''))
        classes=a.get('class','').split()
        if 'dlbtd-notice' in classes:
            self.notices+=1
            if any(any(c.startswith('wrap_') for c in cl) for _,cl in self.stack): self.wrap_notices+=1
        if tag not in ('img','input','br','hr','meta','link','source','wbr','area','base','embed','param','track','col'):
            self.stack.append((tag,classes))
    def handle_endtag(self,tag):
        for i in range(len(self.stack)-1,-1,-1):
            if self.stack[i][0]==tag:
                del self.stack[i:]; break

def check(condition,label):
    global count
    count+=1
    if not condition: raise AssertionError(label)
def blocked_output(text,label):
    tree=Tree(text)
    if any('example.com' in link for link in tree.links): (dw/'data/tmp/failed-response.html').write_text(text,encoding='utf-8')
    check(not any('example.com' in link for link in tree.links),label+' no blocked anchors')
    check('dlbtd-link' in text,label+' disabled span')
    return tree

try:
    for attempt in range(50):
        try: first=request('purge=true'); break
        except (OSError,urllib.error.URLError):
            if server.poll() is not None: raise RuntimeError('PHP server exited')
            time.sleep(.1)
    else: raise RuntimeError('PHP server did not start')
    tree=blocked_output(first,'ordinary page')
    check('https://other.test/article' in tree.links,'unrelated link')
    check('日本語 café' in first,'Unicode HTTP')
    check('Sidebar link' in first and 'Included fragment' in first,'sidebar and fragment rendered')
    check(tree.notices == ((7 if args.wrap else 3)+(1 if args.include else 0)),'notice count')
    if args.wrap: check(tree.wrap_notices==4,'four WRAP notices nested')
    if args.include: check(first.count('Included fragment')>=2,'real Include plugin rendered fragment')
    no_notice=request('id=plain')
    blocked_output(no_notice,'page without placeholder')
    check('No notice page link' in no_notice,'page without placeholder rendered')
    # Verify the actual XHTML cache is populated and never stores policy-dependent HTML.
    caches=list((dw/'data/cache').rglob('*.xhtml'))
    check(bool(caches),'XHTML caches populated')
    cached=[f.read_text(encoding='utf-8') for f in caches]
    check(any('href="https://example.com/article"' in t for t in cached),'cache stores original links')
    check(not any('dlbtd-link' in t or 'dlbtd-notice' in t for t in cached),'cache has no filtered content')
    # Freeze source/config dependency mtimes below cache mtimes to prove post-cache correctness.
    import os
    def old_config(**changes):
        configure(**changes); os.utime(dw/'conf/local.php',(1000000000,1000000000))
    # DokuWiki uses second-resolution <= freshness checks; make cache strictly newer.
    for cachefile in (dw/'data/cache').rglob('*'):
        if cachefile.is_file() and cachefile.suffix in ('.xhtml','.i','.metadata'):
            os.utime(cachefile,(time.time()+60,time.time()+60))
    before={str(f):f.stat().st_mtime_ns for f in caches}
    old_config(blocked_domains='')
    restored=request(); tr=Tree(restored)
    check('https://example.com/article' in tr.links,'cached unblock restores')
    check(tr.notices==0,'empty-domain notices disappear')
    old_config(blocked_domains='example.com',notice_text='Changed <b>unsafe</b> & 日本語',notice_red=1,notice_bold=0)
    changed=request(); blocked_output(changed,'cached reblock')
    check('Changed &lt;b&gt;unsafe&lt;/b&gt; &amp; 日本語' in changed,'cached escaped notice change')
    check('dlbtd-red' in changed and 'dlbtd-bold' not in changed,'cached formatting change')
    old_config(enabled=0)
    disabled=request(); check('https://example.com/article' in Tree(disabled).links,'global disable restores')
    check(Tree(disabled).notices==0,'global disable notice')
    old_config(notice_enabled=0)
    check(Tree(request()).notices==0,'notice flag')
    check(all(pathlib.Path(f).stat().st_mtime_ns==mtime for f,mtime in before.items()),'same populated XHTML caches reused')
    old_config()
    preview=request('do=preview',{'wikitext':'[[https://example.com/preview|Preview link]]\n{{links-disabled}}'})
    blocked_output(preview,'preview')
    check('Preview link' in preview,'preview body present')
    check('https://example.com/preview' in preview,'original URL retained in edit textarea')
    for mode in ['xhtml','xhtmlbody']:
        blocked_output(request('do=export_'+mode),'export '+mode)
    check(request('do=export_raw')==page,'raw export preserves source')
    # A synthetic historical revision is viewed using the normal revision route.
    revision=1600000000
    (dw/'data/attic'/f'start.{revision}.txt').write_text('[[https://example.com/old|Historical link]]',encoding='utf-8')
    changelog=dw/'data/meta/start.changes'
    existing=changelog.read_text(encoding='utf-8') if changelog.exists() else ''
    changelog.write_text(f'{revision}\t127.0.0.1\tE\tstart\t\tSynthetic revision\t\t0\n'+existing,encoding='utf-8')
    historical=request('rev='+str(revision))
    blocked_output(historical,'historical revision')
    check('Historical link' in historical,'historical source selected')
    # Authenticated user and administrator, plus real Configuration Manager rendering.
    import http.cookiejar
    hashed=subprocess.check_output(['php','-r',"echo password_hash('local-fixture-password', PASSWORD_DEFAULT);"]).decode()
    (dw/'conf/users.auth.php').write_text('# local test accounts\n'+f'admin:{hashed}:Test Admin:admin@example.test:admin,user\nreader:{hashed}:Test Reader:reader@example.test:user\n',encoding='utf-8')
    (dw/'conf/acl.auth.php').write_text('*\t@ALL\t1\n',encoding='utf-8')
    base.update(useacl=1,superuser='@admin',authtype='authplain')
    old_config()
    for account in ['reader','admin']:
        urllib.request.install_opener(urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())))
        request('do=login',{'u':account,'p':'local-fixture-password'})
        blocked_output(request(),account+' authenticated page')
        settings=request('do=admin&page=config')
        present='config___plugin____'+PLUGIN+'____blocked_domains' in settings
        check(present == (account=='admin'),account+' config authorization')
        if account=='admin':
            check('<textarea' in settings and 'Blocked DNS domains' in settings,'configuration labels and multiline field')
    # Disable action+syntax using Extension Manager's own configuration file format.
    (dw/'conf/plugins.local.php').write_text("<?php\n$plugins['"+PLUGIN+"'] = 0;\n",encoding='utf-8')
    uninstalled=request()
    check('https://example.com/article' in Tree(uninstalled).links,'extension disable restores')
    check(Tree(uninstalled).notices==0,'extension disable no stale notice')
    removed=dw/'data/tmp'/('removed-plugin-'+str(time.time_ns()))
    destination.rename(removed)
    (dw/'conf/plugins.local.php').unlink(missing_ok=True)
    removed_response=request()
    check('https://example.com/article' in Tree(removed_response).links,'physical uninstall restores cached links')
    check(Tree(removed_response).notices==0,'physical uninstall no stale notice')
    check(hashlib.sha256((dw/'data/pages/start.txt').read_bytes()).hexdigest()==source_digest,'source unchanged')
    print(f'PASS: {count} HTTP integration assertions; WRAP '+('installed' if args.wrap else 'absent'))
finally:
    server.terminate(); server.wait(timeout=10); log.close()
    (dw/'conf/plugins.local.php').unlink(missing_ok=True)
