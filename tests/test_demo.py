"""Local static Pages demo QA. All data is disposable and browser-local."""
from pathlib import Path
import os, threading, http.server, functools, hashlib
from playwright.sync_api import sync_playwright,expect
ROOT=Path(__file__).resolve().parents[1]
class QuietHandler(http.server.SimpleHTTPRequestHandler):
    def log_message(self,*args):pass
server=http.server.ThreadingHTTPServer(('127.0.0.1',0),functools.partial(QuietHandler,directory=str(ROOT.parent)))
threading.Thread(target=server.serve_forever,daemon=True).start()
url=f'http://127.0.0.1:{server.server_port}/{ROOT.name}/docs/'
original=(ROOT/'docs/demo-site/index.html').read_bytes()
passed=[]
def check(name,test):
    assert test,name
    passed.append(name);print('PASS',name,flush=True)
try:
 with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
    page=browser.new_page(viewport={'width':1440,'height':900});page.set_default_timeout(8000)
    requests=[];errors=[]
    page.on('request',lambda r: requests.append((r.method,r.url)))
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.route('https://**/*',lambda r:r.abort())
    page.goto(url)
    frame=page.frame_locator('#preview')
    expect(frame.locator('h1')).to_have_text('Space to live well.')
    check('demo opens directly without login',page.locator('#login').is_hidden())
    check('original local Textolime logo loads',page.locator('.identity img.mark').evaluate('(e)=>e.complete && e.naturalWidth>0'))
    check('local Font Awesome icon masks render',page.locator('#visual .fa-eye').evaluate('(e)=>getComputedStyle(e).maskImage.startsWith("url(") && e.getBoundingClientRect().width>0'))
    check('file-specific HTML and CSS icons',page.locator('#files .fa-html5').count()==1 and page.locator('#files .fa-css3-alt').count()==1)
    check('original image loaded',frame.locator('img').first.evaluate('(e)=>e.complete&&e.naturalWidth>0'))
    check('temporary demo notice visible',page.get_by_text('LIVE DEMO',exact=True).is_visible())
    frame.locator('h1').click();page.locator('#element-text').fill('Live demo edited heading')
    expect(frame.locator('h1')).to_have_text('Live demo edited heading');check('visual text modification',True)
    expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('automatic demo save is explicitly simulated',True)
    frame.locator('h1').fill('Inline demo edit');expect(page.locator('#element-text')).to_have_value('Inline demo edit');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('direct inline editing syncs and saves only in memory',True)
    page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('Live demo edited heading');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('undo text',True)
    page.locator('#redo-text').click();expect(frame.locator('h1')).to_have_text('Inline demo edit');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('redo text',True)
    page.locator('#undo-text').click();expect(frame.locator('h1')).to_have_text('Live demo edited heading');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved')
    page.locator('#files button').filter(has_text='site.css').click();page.locator('#files button').filter(has_text='index.html').click();expect(frame.locator('h1')).to_have_text('Live demo edited heading');check('temporary preview inside current tab',True)
    other=browser.new_page();other.goto(url);expect(other.frame_locator('#preview').locator('h1')).to_have_text('Space to live well.');check('other user/tab unaffected',True);other.close()
    page.reload();expect(frame.locator('h1')).to_have_text('Space to live well.');check('refresh restores original landing page',True)
    frame.locator('article img').first.click();page.locator('#parent-element').click();page.locator('#clone').click();expect(frame.locator('article')).to_have_count(3);check('duplicate block',True)
    page.locator('#down').click();expect(frame.locator('article').nth(1)).to_contain_text('A private retreat.');check('move block',True)
    page.once('dialog',lambda d:d.accept());page.locator('#delete-block').click();expect(frame.locator('article')).to_have_count(2);check('remove block',True)
    frame.locator('h1').click();page.locator('#jump').click();
    expect(page.locator('#code')).to_be_visible();check('source editor available',True)
    page.locator('#code').fill(page.locator('#code').input_value().replace('Space to live well.','Source code edit'))
    page.locator('#visual').click();expect(frame.locator('h1')).to_have_text('Source code edit');check('source to visual edit',True)
    frame.locator('img').first.click();page.locator('#image-input').set_input_files(str(ROOT/'docs/demo-site/terrace.png'));expect(frame.locator('img').first).to_have_attribute('src',__import__('re').compile('^data:image/png;base64,'));check('local image replacement never uploaded',True)
    page.locator('#save').click();expect(page.locator('#status')).to_contain_text('DEMO: changes not saved')
    page.locator('#history').click();expect(page.locator('#history-dialog')).to_be_visible();check('temporary history shown',page.locator('#revisions .revision').count()>0);page.locator('#close-history').click()
    page.locator('#signout').click();expect(frame.locator('h1')).to_have_text('Space to live well.');check('Reset demo restores original',True)
    check('no POST/PUT/DELETE or external HTTP requests',all(m in ('GET','HEAD') and u.startswith(url) for m,u in requests if u.startswith('http')))
    check('no browser persistent storage',page.evaluate('localStorage.length===0&&sessionStorage.length===0&&document.cookie===""'))
    check('fixture file unchanged', (ROOT/'docs/demo-site/index.html').read_bytes()==original)
    frame.locator('h1').click();page.screenshot(path=str(ROOT.parent/'textolime-demo-desktop.png'),full_page=True)
    page.set_viewport_size({'width':390,'height':844});check('mobile no horizontal overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'));page.screenshot(path=str(ROOT.parent/'textolime-demo-mobile.png'),full_page=True);frame.locator('h1').fill('Mobile inline change');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('mobile direct editing',True);page.get_by_role('button',name='Edit',exact=True).click();expect(page.locator('#inspector')).to_be_visible();check('mobile inspector available',True);page.locator('#element-text').fill('Mobile demo change');expect(page.locator('#status')).to_contain_text('DEMO: changes not saved');check('mobile automatic save is simulated',True);page.get_by_role('button',name='Preview',exact=True).click();expect(frame.locator('h1')).to_have_text('Mobile demo change');check('mobile temporary edit visible',True)
    page.set_viewport_size({'width':320,'height':700});check('320px mobile no horizontal overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
    check('no uncaught runtime errors',not errors)
    browser.close()
finally:
 server.shutdown();server.server_close()
print(len(passed),'checks passed')
