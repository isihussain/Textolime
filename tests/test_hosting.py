"""Build and install the actual ready ZIP in an isolated fresh hosting fixture."""
import hashlib, json, os, pathlib, socket, subprocess, tempfile, time, urllib.request, urllib.error, zipfile
from playwright.sync_api import sync_playwright,expect
ROOT=pathlib.Path(__file__).resolve().parents[1]
PHP=os.getenv('PHP_BIN','php');ARGS=json.loads(os.getenv('PHP_ARGS','[]'))
version=json.loads((ROOT/'cms/assets/project.json').read_text())['version']
package=ROOT/('Textolime-v'+version+'-Hosting.zip')
checks=[]
def check(name,ok):
    assert ok,name
    checks.append(name);print('PASS',name,flush=True)
with tempfile.TemporaryDirectory(prefix='textolime-hosting-') as tmp:
    home=pathlib.Path(tmp);doc=home/'public_html';doc.mkdir()
    source='<html><head><title>Existing site</title></head><body><h1>My existing website</h1></body></html>'
    (doc/'index.html').write_text(source)
    subprocess.run(['python3',str(ROOT/'bin/package-hosting.py'),'v'+version],check=True)
    with zipfile.ZipFile(package) as z:
        check('ZIP CRC valid',z.testzip() is None)
        check('ZIP includes exactly one editor directory',all(n.startswith('textolime/') and '..' not in n.split('/') for n in z.namelist()))
        check('ZIP contains no private config, tests or default credentials',not any('local.php' in n or 'setup-key' in n or 'auth.json' in n or 'tests/' in n for n in z.namelist()))
        check('license and bilingual guide included',all('textolime/'+x in z.namelist() for x in ('LICENSE','NOTICE','INSTALL-EN.txt','INSTALL-RU.txt')))
        z.extractall(doc)
    editor=doc/'textolime';storage=home/('.textolime-'+hashlib.sha256(str(editor.resolve()).encode()).hexdigest()[:16])
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    url=f'http://127.0.0.1:{port}/textolime/index.php'
    log=home/'test.log'
    with log.open('wb') as f:
        server=subprocess.Popen([PHP,*ARGS,'-S',f'127.0.0.1:{port}','-t',str(doc)],stdout=f,stderr=f)
        try:
            for i in range(50):
                try:
                    with urllib.request.urlopen(url+'?api=status',timeout=1) as req: pass
                except urllib.error.HTTPError as e:
                    if e.code==503:break
                except OSError:time.sleep(.05)
            else:raise RuntimeError('server not available')
            check('uninstalled API does not create setup key',not storage.exists())
            with sync_playwright() as p:
                browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
                page=browser.new_page(viewport={'width':1280,'height':900});page.goto(url)
                expect(page.locator('h1')).to_have_text('Set up Textolime')
                check('ZIP launches browser wizard',page.locator('#setup-form').is_visible())
                key=(storage/'setup-key.txt').read_text().strip()
                check('generated key is random 256-bit hex and hidden from website',len(key)==64 and key not in page.content())
                check('storage outside document root and private',storage.parent==doc.parent and (storage.stat().st_mode&0o777)==0o700 and (storage/'setup-key.txt').stat().st_mode&0o777==0o600)
                check('directory name matches private hosting guide',page.locator('#setup-directory').inner_text()==storage.name)
                page.locator('#setup-key').fill('0'*64);page.locator('#new-password').fill('QA-only-password-12345');page.locator('#confirm-password').fill('QA-only-password-12345');page.get_by_role('button',name='Install Textolime').click()
                expect(page.get_by_role('alert')).to_contain_text('Incorrect private setup key');check('wrong key cannot install',not (editor/'local.php').exists() and not (storage/'auth.json').exists())
                page.locator('#setup-key').fill(key);page.locator('#new-password').fill('QA-only-password-12345');page.locator('#confirm-password').fill('QA-only-password-12346');page.get_by_role('button',name='Install Textolime').click()
                expect(page.get_by_role('alert')).to_contain_text('same password twice');check('password confirmation required',not (editor/'local.php').exists())
                page.locator('#setup-key').fill(key);page.locator('#new-password').fill('QA-only-password-12345');page.locator('#confirm-password').fill('QA-only-password-12345');page.get_by_role('button',name='Install Textolime').click()
                expect(page.locator('#login-form')).to_be_visible()
                check('correct private key installs from ZIP', (editor/'local.php').exists() and (storage/'auth.json').exists())
                check('configuration private and setup key invalidated', (editor/'local.php').stat().st_mode&0o777==0o600 and not (storage/'setup-key.txt').exists())
                auth=(storage/'auth.json').read_text();check('password hash only','QA-only-password-12345' not in auth and 'password_hash' in auth)
                # Cache the update response to avoid live network calls in browser QA.
                (storage/'release-check.json').write_text(json.dumps({'attempted':int(time.time()),'checked':int(time.time()),'ok':True,'tag':'v'+version}))
                page.locator('#password').fill('QA-only-password-12345');page.get_by_role('button',name='Sign in',exact=True).click();page.get_by_role('button',name='index.html',exact=True).click()
                expect(page.frame_locator('#preview').locator('h1')).to_have_text('My existing website')
                check('existing website remains untouched on setup',(doc/'index.html').read_text()==source)
                page.frame_locator('#preview').locator('h1').fill('Edited after ZIP install');expect(page.locator('#status')).to_have_text('Text autosaved')
                check('installed package edits existing website','Edited after ZIP install' in (doc/'index.html').read_text())
                page.reload();expect(page.locator('#workspace')).to_be_visible();check('wizard never reappears after install',page.locator('#setup-form').count()==0)
                # Lost local config must NOT permit the wizard to reset existing authentication.
                (editor/'local.php').rename(storage/'local-config-backup.php')
                page.goto(url);expect(page.get_by_role('alert')).to_contain_text('Existing installation detected')
                check('lost config cannot silently reset admin password',(storage/'auth.json').read_text()==auth and page.locator('#setup-form').count()==0)
                browser.close()
        finally:server.terminate();server.wait(timeout=5)
print(f'{len(checks)} checks passed')
