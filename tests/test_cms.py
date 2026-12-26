"""Isolated HTTP and browser acceptance suite. Never run against production."""
import contextlib, hashlib, http.cookiejar, json, os, pathlib, shutil, socket, subprocess, tempfile, time, urllib.request, urllib.error
ROOT=pathlib.Path(__file__).resolve().parents[1]
PASSWORD='QA-only-demo-password-4321'
PHP=os.getenv('PHP_BIN','php')
PHP_ARGS=json.loads(os.getenv('PHP_ARGS','[]'))
checks=[]
def check(name,condition):
    assert condition,name
    checks.append(name);print('PASS',name,flush=True)
class Client:
    def __init__(self,base):
        self.base=base;self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=self.call('status',None)[1]['csrf']
    def call(self,op,data={},token=True):
        url=self.base+'?api='+op
        headers={'Content-Type':'application/json'}
        if token and hasattr(self,'csrf'):headers['X-CSRF-Token']=self.csrf
        req=urllib.request.Request(url,data=None if data is None else json.dumps(data).encode(),headers=headers)
        try:r=self.opener.open(req,timeout=5)
        except urllib.error.HTTPError as e:r=e
        return r.code,json.load(r)
    def login(self):
        code,r=self.call('login',{'password':PASSWORD});check('login',code==200);self.csrf=r['csrf']
    def upload(self,name,content,folder='',mime='application/octet-stream'):
        bound='SWBoundary2026';data=(f'--{bound}\r\nContent-Disposition: form-data; name="directory"\r\n\r\n{folder}\r\n--{bound}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n').encode()+content+f'\r\n--{bound}--\r\n'.encode()
        req=urllib.request.Request(self.base+'?api=upload',data=data,headers={'Content-Type':'multipart/form-data; boundary='+bound,'X-CSRF-Token':self.csrf})
        try:r=self.opener.open(req,timeout=5)
        except urllib.error.HTTPError as e:r=e
        return r.code,json.load(r)
def main():
 with tempfile.TemporaryDirectory(prefix='sw-qa-') as temp:
    temp=pathlib.Path(temp);site=temp/'site';shutil.copytree(ROOT/'example',site);shutil.copytree(ROOT/'cms',site/'editor')
    private=temp/'private';private.mkdir()
    subprocess.run([PHP,*PHP_ARGS,str(ROOT/'bin/install.php'),str(site/'editor'),str(private/'data')],input=(PASSWORD+'\n').encode(),check=True)
    update_cache=private/'data'/'release-check.json'
    def seed_update(tag):update_cache.write_text(json.dumps({'attempted':int(time.time()),'checked':int(time.time()),'ok':True,'tag':tag}))
    seed_update('v2.1.0-beta.3')
    (temp/'outside.txt').write_text('private');(site/'escape.txt').symlink_to(temp/'outside.txt')
    (site/'hard.txt').hardlink_to(temp/'outside.txt');(site/'.env').write_text('SECRET=fixture');(site/'hidden.php.jpg').write_text('not allowed')
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    log=temp/'server.log';base=f'http://127.0.0.1:{port}/editor/index.php'
    with log.open('wb') as f:
      server=subprocess.Popen([PHP,*PHP_ARGS,'-d','upload_max_filesize=10M','-d','post_max_size=12M','-S',f'127.0.0.1:{port}','-t',str(site)],stdout=f,stderr=f)
      try:
        for _ in range(40):
          try: c=Client(base);break
          except OSError: time.sleep(.05)
        else:raise RuntimeError('Server unavailable')
        check('anonymous read rejected',c.call('read',{'path':'index.html'})[0]==401)
        check('anonymous update-check rejected',c.call('update-status')[0]==401)
        check('invalid CSRF rejected',c.call('login',{'password':PASSWORD},False)[0]==403)
        check('wrong password rejected',c.call('login',{'password':'incorrect'})[0]==401)
        c.login()
        check('update check requires CSRF',c.call('update-status',{},False)[0]==403)
        code,release=c.call('update-status');check('authenticated update status',code==200 and release['available'] and release['latest']=='v2.1.0-beta.3')
        check('files exclude private, editor, executable and linked objects', {x['path'] for x in c.call('files')[1]['files']}=={'index.html','site.css','site.js','sample-one.png','sample-two.png'})
        for path in ['../outside.txt','.env','escape.txt','hard.txt','editor/index.php','hidden.php.jpg','/etc/passwd']:
            check('protected path: '+path,c.call('read',{'path':path})[0]>=400)
        old=c.call('read',{'path':'index.html'})[1];text=old['content'].replace('Beautiful spaces','Clear spaces')
        check('read hash',old['sha']==hashlib.sha256(old['content'].encode()).hexdigest())
        check('stale save rejected',c.call('save',{'path':'index.html','content':text,'sha':'bad'})[0]==409)
        check('PHP injection rejected',c.call('save',{'path':'index.html','content':'<?php echo 1;','sha':old['sha']})[0]==403)
        code,saved=c.call('save',{'path':'index.html','content':text,'sha':old['sha']});check('atomic save',code==200 and (site/'index.html').read_text()==text)
        check('wrong upload extension',c.upload('bad.php',b'<?php echo 1;')[0]==415)
        check('wrong image signature',c.upload('bad.png',b'not an image')[0]==415)
        png=(site/'sample-one.png').read_bytes();code,r=c.upload('valid.png',png,mime='image/png')
        check('validated image upload',code==200 and (site/r['path']).read_bytes()==png)
        check('history includes save/upload',len(c.call('history')[1]['revisions'])==2)
        check('safe file delete',c.call('delete',{'path':r['path'],'sha':r['sha']})[0]==200 and not (site/r['path']).exists())
        revision=c.call('history')[1]['revisions'][0]
        check('removed asset can be restored',c.call('restore',{'id':revision['id'],'sha':None})[0]==200 and (site/r['path']).exists())
        check('individual previous revision restore',c.call('restore',{'id':saved['revision'],'sha':saved['sha']})[0]==200 and (site/'index.html').read_text()==old['content'])
        # Separate login: group restore must reject intervening later changes.
        c2=Client(base);c2.login();css=c2.call('read',{'path':'site.css'})[1]
        css2=c2.call('save',{'path':'site.css','sha':css['sha'],'content':css['content']+'\n/* QA */'})[1]
        point=c2.call('history')[1]['revisions'][0]['session']
        check('restore session start',c2.call('restore-session',{'session':point})[0]==200 and (site/'site.css').read_text()==css['content'])
        c3=Client(base);c3.login();orig=c3.call('read',{'path':'site.js'})[1]
        c3.call('save',{'path':'site.js','sha':orig['sha'],'content':orig['content']+'\n// first'})
        point=c3.call('history')[1]['revisions'][0]['session']
        c4=Client(base);c4.login();new=c4.call('read',{'path':'site.js'})[1];c4.call('save',{'path':'site.js','sha':new['sha'],'content':new['content']+'\n// later'})
        check('session restore refuses later session',c3.call('restore-session',{'session':point})[0]==409)
        check('logout',c.call('logout')[0]==200 and c.call('files')[0] in [401,403])
        # UI QA via real Chromium
        if os.getenv('BROWSER_TEST','1')=='1':
          from playwright.sync_api import sync_playwright, expect
          with sync_playwright() as p:
            b=p.chromium.launch(executable_path=os.getenv('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
            page=b.new_page(viewport={'width':1420,'height':900});page.set_default_timeout(8000);errors=[];page.on('pageerror',lambda e:errors.append(str(e)));page.route('https://**/*',lambda r:r.abort())
            page.goto(base);page.locator('#password').fill(PASSWORD);page.get_by_role('button',name='Sign in',exact=True).click();page.locator('#files button').filter(has_text='index.html').click();check('canonical upstream attribution present',page.locator('#project-credit a').get_attribute('href')=='https://github.com/isihussain/Textolime')
            expect(page.locator('#update-badge')).to_be_visible();check('update notification visible',page.locator('#update-badge').get_attribute('href')=='https://github.com/isihussain/Textolime/releases/tag/v2.1.0-beta.3')
            seed_update('v2.1.0-beta.2');page.locator('#check-update').click();expect(page.locator('#update-note')).to_have_text('You’re up to date.');check('no bogus upgrade when current',page.locator('#update-badge').is_hidden())
            frame=page.frame_locator('#preview');frame.locator('h1').wait_for()
            check('local Textolime logo loads',page.locator('.identity img.mark').evaluate('(e)=>e.complete && e.naturalWidth>0'))
            check('local Font Awesome icon masks render',page.locator('#visual .fa-eye').evaluate('(e)=>getComputedStyle(e).maskImage.startsWith("url(") && e.getBoundingClientRect().width>0'))
            check('file-specific icons',page.locator('#files .fa-html5').count()==1 and page.locator('#files .fa-css3-alt').count()==1 and page.locator('#files .fa-js').count()==1)
            check('preview loaded HTML',frame.locator('h1').inner_text().startswith('Beautiful spaces'))
            check('preview scripts blocked',frame.locator('html').get_attribute('data-demo-script') is None)
            check('relative image loads',frame.locator('img').first.evaluate('(e)=>e.complete && e.naturalWidth>0'))
            frame.locator('h1').click();page.locator('#element-text').fill('New heading from visual editor')
            frame.locator('h1',has_text='New heading').wait_for();check('visual text edited',frame.locator('h1').inner_text()=='New heading from visual editor')
            expect(page.locator('#status')).to_have_text('Text autosaved');check('side inspector autosaves to disk without Apply','New heading from visual editor' in (site/'index.html').read_text())
            check('Apply Text removed',page.locator('#apply-text').count()==0)
            frame.locator('h1').fill('Inline live edit');expect(page.locator('#element-text')).to_have_value('Inline live edit');expect(page.locator('#status')).to_have_text('Text autosaved');check('direct preview editing autosaves','Inline live edit' in (site/'index.html').read_text())
            page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('New heading from visual editor');expect(page.locator('#status')).to_have_text('Text autosaved');check('undo restores disk content','New heading from visual editor' in (site/'index.html').read_text())
            page.locator('#redo-text').click();expect(frame.locator('h1')).to_have_text('Inline live edit');expect(page.locator('#status')).to_have_text('Text autosaved');check('redo restores disk content','Inline live edit' in (site/'index.html').read_text())
            page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('New heading from visual editor');expect(page.locator('#status')).to_have_text('Text autosaved')
            # A pasted markup fragment is literal text, not an injected element.
            frame.locator('h1').fill('<b>literal</b>');expect(page.locator('#status')).to_have_text('Text autosaved');check('text markup escaped', '&lt;b&gt;literal&lt;/b&gt;' in (site/'index.html').read_text() and frame.locator('h1 b').count()==0)
            page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('New heading from visual editor');expect(page.locator('#status')).to_have_text('Text autosaved')
            frame.locator('article img').first.click();page.locator('#parent-element').click();page.locator('#clone').click();expect(frame.locator("article")).to_have_count(3);check('duplicate block',frame.locator('article').count()==3)
            before_manual=(site/'index.html').read_text();frame.locator('h1').fill('Mixed edit stays draft');page.wait_for_timeout(1200);check('text does not accidentally publish structural draft', (site/'index.html').read_text()==before_manual);page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('New heading from visual editor');frame.locator('article img').nth(1).click();page.locator('#parent-element').click();
            page.locator('#down').click();expect(frame.locator('article').nth(1)).to_contain_text('Build');check('move block',frame.locator('article').nth(1).inner_text().startswith('Build'))
            page.once('dialog',lambda d:d.accept());page.locator('#delete-block').click();expect(frame.locator("article")).to_have_count(2);check('delete draft block',frame.locator('article').count()==2)
            frame.locator('img').first.click();page.locator('input[data-attribute="alt"]').fill('Updated alt text');page.locator('#apply-attrs').click();expect(frame.locator("img").first).to_have_attribute("alt","Updated alt text");check('attribute edit',frame.locator('img').first.get_attribute('alt')=='Updated alt text')
            # In-page drag/drop swap on the local preview.
            imgs=frame.locator('img');before_swap=[imgs.nth(i).get_attribute('src') for i in range(2)]
            # Exercise native drag/drop event handlers via a browser-created DataTransfer.
            imgs.first.evaluate("(source)=>{const dt=new DataTransfer();source.dispatchEvent(new DragEvent('dragstart',{bubbles:true,dataTransfer:dt}));source.ownerDocument.querySelectorAll('img')[1].dispatchEvent(new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:dt}))}")
            expect(frame.locator("img").first).to_have_attribute("src",before_swap[1]);check('image drag/drop event swap',frame.locator('img').nth(1).get_attribute('src')==before_swap[0])
            frame.locator('img').first.click();page.locator('#swap-image').click();frame.locator('img').nth(1).click()
            expect(frame.locator("img").first).to_have_attribute("src",before_swap[0]);check('accessible click swap fallback',frame.locator('img').nth(1).get_attribute('src')==before_swap[1])
            frame.locator('img').first.click()
            # synthetic file chooser on local fixture
            page.locator('#image-input').set_input_files(str(ROOT/'example/sample-two.png'))
            expect(frame.locator("img").first).to_have_attribute("src",__import__("re").compile("sample-two-"));check('visual image replacement', 'sample-two-' in frame.locator('img').first.get_attribute('src'))
            frame.locator('img').first.evaluate("(target)=>{const dt=new DataTransfer();dt.setData('text/uri-list','https://example.invalid/image.png');target.dispatchEvent(new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:dt}))}");expect(frame.locator("img").first).to_have_attribute("src","https://example.invalid/image.png");check('external image URL',frame.locator('img').first.get_attribute('src')=='https://example.invalid/image.png')
            frame.locator('[data-sw-media-embed]').evaluate("(target)=>{const dt=new DataTransfer();dt.setData('text/plain','https://vimeo.com/123456789');target.dispatchEvent(new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:dt}))}");expect(page.locator('#status')).to_contain_text('Draft updated')
            # Source view sees the new embed (scripts/iframe are intentionally off in the preview).
            page.locator('#source').click();check('video embed URL changed','https://player.vimeo.com/video/123456789' in page.locator('#code').input_value())
            page.locator('#visual').click();frame.locator('img').first.click();page.locator('#image-input').set_input_files(str(ROOT/'example/sample-one.png'));expect(frame.locator('img').first).to_have_attribute('src',__import__('re').compile('sample-one-'));page.locator('#save').click();page.get_by_text('Saved successfully',exact=True).wait_for();check('visual source saved on disk','New heading from visual editor' in (site/'index.html').read_text())
            page.locator('#visual').click();frame.locator('h1').click();page.locator('#jump').click();check('selected source highlighted',page.locator('#code').evaluate('e=>e.value.slice(e.selectionStart,e.selectionEnd)').startswith('<h1>'))
            page.set_viewport_size({'width':390,'height':844});check('mobile editor no horizontal overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
            page.screenshot(path=str(ROOT.parent/'textolime-mobile-qa.png'),full_page=True)
            page.set_viewport_size({'width':1420,'height':900});page.locator('#visual').click();frame.locator('h1').click();page.screenshot(path=str(ROOT.parent/'textolime-desktop-qa.png'),full_page=True)
            # Simulate a concurrent edit after the currently loaded hash, never overwrite it.
            external=(site/'index.html').read_text()+'<!-- external writer -->';(site/'index.html').write_text(external)
            frame.locator('h1').fill('Conflicting draft');expect(page.locator('#status')).to_contain_text('Not saved: File changed.');check('autosave conflict preserves external file and draft', (site/'index.html').read_text()==external and frame.locator('h1').inner_text()=='Conflicting draft')
            check('no UI runtime errors',not errors);b.close()
      finally:
        server.terminate();server.wait(timeout=5)
 print(f'{len(checks)} checks passed')
if __name__=='__main__':main()
