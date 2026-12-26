'use strict';
function makeIcon(name){const icon=document.createElement('span');icon.className='fa-icon fa-'+name;icon.setAttribute('aria-hidden','true');return icon}
const $=id=>document.getElementById(id);
const DEMO_MODE=true;
const state={csrf:'',files:[],path:null,sha:null,saved:'',draft:'',doc:null,selected:null,mode:'visual',dirty:false,swapFrom:null};
const sourceRoot=new URL('./demo-site/',location.href);
const demoFiles=new Map(), demoRevisions=[];let demoVersion=0,demoReady=null;
const htmlFile=p=>/\.html?$/i.test(p||'');
const assetURL=p=>demoFiles.get(p)?.url||new URL(p.split('/').map(encodeURIComponent).join('/'),sourceRoot).href;
const relativeAsset=p=>{
  if(demoFiles.get(p)?.url?.startsWith('data:'))return demoFiles.get(p).url;
  if(!state.path)return p;
  const folder=state.path.split('/').slice(0,-1);
  return '../'.repeat(folder.length)+p.split('/').map(encodeURIComponent).join('/');
};
function notice(message,error=false){$('status').textContent=message;$('status').classList.toggle('error',error)}
// This static demo is intentionally not a backend. No POST requests, file writes,
 // analytics, cookie storage, localStorage, sessionStorage, IndexedDB, or service workers.
function revision(path,before,after,action){
 const id='demo-'+(++demoVersion);demoRevisions.unshift({id,path,time:new Date().toISOString(),session:'demo-session',action,before:before?{...before}:null,after:after?{...after}:null});return id;
}
async function seed(){
 if(demoReady)return demoReady;
 demoReady=(async()=>{
  for(const path of ['index.html','site.css']){
   const res=await fetch(new URL(path,sourceRoot),{cache:'no-store',credentials:'omit'});
   if(!res.ok)throw new Error('Demo fixture could not be loaded.');
   const content=await res.text();demoFiles.set(path,{path,kind:'text',content,size:new TextEncoder().encode(content).length,sha:'demo-original-'+path});
  }
  for(const path of ['house.png','terrace.png','courtyard.png'])demoFiles.set(path,{path,kind:'image',size:0,sha:'demo-original-'+path,url:new URL(path,sourceRoot).href});
 })();return demoReady;
}
async function api(op,data={},form=false){
 await seed();
 if(op==='status')return {authenticated:true,csrf:'local-demo'};
 if(op==='files')return {files:[...demoFiles.values()].map(({path,kind,size})=>({path,kind,size})).sort((a,b)=>a.path.localeCompare(b.path))};
 if(op==='read'){const f=demoFiles.get(data.path);if(!f||f.kind!=='text')throw new Error('Demo file not found.');return {...f}}
 if(op==='info')return {sha:demoFiles.get(data.path)?.sha??null};
 if(op==='save'){
  const before=demoFiles.get(data.path);if(!before||before.kind!=='text')throw new Error('Demo file not found.');
  if(before.sha!==data.sha)throw new Error('Demo file changed. Open it again.');
  const after={...before,content:data.content,size:new TextEncoder().encode(data.content).length,sha:'demo-'+(++demoVersion)};
  demoFiles.set(data.path,after);revision(data.path,before,after,'demo-save');return {sha:after.sha,temporary:true};
 }
 if(op==='upload'){
  const file=data.get('file');if(!file||file.size>2097152)throw new Error('Demo uploads are limited to 2 MiB.');
  const ext=file.name.split('.').pop().toLowerCase(),kind=['png','jpg','jpeg','webp','gif'].includes(ext)?'image':['html','htm','css','js','txt','json','xml','md'].includes(ext)?'text':null;
  if(!kind||(kind==='image'&&!/^image\/(?:png|jpeg|webp|gif)$/.test(file.type)))throw new Error('Unsupported demo file type.');
  const stem=file.name.replace(/\.[^.]+$/,'').replace(/[^a-zA-Z0-9_-]/g,'-').slice(0,45)||'asset';
  const path=stem+'-demo-'+(++demoVersion)+'.'+ext;
  const f={path,kind,size:file.size,sha:'demo-'+demoVersion};
  if(kind==='image')f.url=await new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsDataURL(file)});
  else f.content=await file.text();
  demoFiles.set(path,f);revision(path,null,f,'demo-upload');return {path,sha:f.sha};
 }
 if(op==='delete'){const before=demoFiles.get(data.path);if(!before||before.sha!==data.sha)throw new Error('Demo file changed.');demoFiles.delete(data.path);revision(data.path,before,null,'demo-delete');return {sha:null}}
 if(op==='history')return {revisions:demoRevisions.map(({id,path,time,session,action})=>({id,path,time,session,action}))};
 if(op==='restore'){
  const rev=demoRevisions.find(x=>x.id===data.id);if(!rev)throw new Error('Demo revision unavailable.');
  const current=demoFiles.get(rev.path);if((current?.sha??null)!==data.sha)throw new Error('Demo file changed.');
  if(rev.before)demoFiles.set(rev.path,{...rev.before});else demoFiles.delete(rev.path);
  revision(rev.path,current,rev.before,'demo-restore');return {sha:rev.before?.sha??null}
 }
 if(op==='restore-session'){
  const first=new Map();for(const r of [...demoRevisions].reverse())if(!first.has(r.path))first.set(r.path,r.before);
  for(const [path,before] of first)if(before)demoFiles.set(path,{...before});else demoFiles.delete(path);
  demoRevisions.length=0;return {restored:first.size};
 }
 if(op==='logout')return {ok:true};
 throw new Error('Unavailable in this demo.');
}
async function run(fn){try{await fn()}catch(e){notice(e.message,true)}}
function showAuthenticated(yes){$('login').hidden=yes;$('workspace').hidden=!yes;$('signout').hidden=!yes;$('demo-mobile-tabs').hidden=!yes}
function mobilePanel(name){$('workspace').dataset.mobilePanel=name;for(const b of $('demo-mobile-tabs').querySelectorAll('[data-panel]'))b.setAttribute('aria-pressed',String(b.dataset.panel===name));if(matchMedia('(max-width:780px)').matches)$('demo-mobile-tabs').scrollIntoView({block:'start'})}
for(const b of $('demo-mobile-tabs').querySelectorAll('[data-panel]'))b.onclick=()=>mobilePanel(b.dataset.panel);$('mobile-save').onclick=()=>$('save').click();
async function init(){const r=await api('status');state.csrf=r.csrf;showAuthenticated(r.authenticated);notice('Live demo · changes temporary');if(r.authenticated){await refresh();const first=state.files.find(f=>f.path==='index.html');if(first)await openFile(first)}}
$('login-form').addEventListener('submit',e=>{e.preventDefault();run(async()=>{
 try{const r=await api('login',{password:$('password').value});state.csrf=r.csrf;$('password').value='';$('login-error').textContent='';showAuthenticated(true);await refresh();notice('Ready')}
 catch(e){$('login-error').textContent=e.message;$('password').value=''}
})});
$('signout').onclick=()=>{state.dirty=false;location.reload()};
// One bounded in-memory text undo history for the open page. Structural/source edits are manual.
let undoText=[],redoText=[],textGroup=null,saveTimer=null,saveFlight=null,manualDirty=false,autoBlocked=false,opening=false;
const AUTO_DELAY=850;
function cancelAuto(){if(saveTimer!==null){clearTimeout(saveTimer);saveTimer=null}}
function textButtons(){$('undo-text').disabled=!undoText.length;$('redo-text').disabled=!redoText.length}
function clearTextHistory(){undoText=[];redoText=[];textGroup=null;textButtons()}
function resetTextEditing(){cancelAuto();manualDirty=false;autoBlocked=false;clearTextHistory()}
function pushSnapshot(stack,snapshot){stack.push(snapshot);while(stack.length>25||stack.reduce((n,x)=>n+x.draft.length,0)>8*1024*1024)stack.shift()}
function snapshot(){return {draft:state.draft,index:state.selected&&state.doc?elements().indexOf(state.selected):-1}}
function scheduleAuto(){
 cancelAuto();dirty();if(!state.dirty||manualDirty||autoBlocked)return;
 saveTimer=setTimeout(()=>{saveTimer=null;void saveDraft(false)},AUTO_DELAY);
 notice(DEMO_MODE?'Editing · temporary demo only':'Text changed · autosaving…');
}
async function saveDraft(manual=false){
 cancelAuto();
 while(saveFlight){await saveFlight;if(!state.dirty)return true}
 if(!state.path||!state.dirty)return true;
 if(!manual&&(manualDirty||autoBlocked))return false;
 const path=state.path,content=state.draft,sha=state.sha;
 const task=(async()=>{
  try {
   const r=await api('save',{path,content,sha});
   if(state.path!==path)return false;
   state.saved=content;state.sha=r.sha;autoBlocked=false;
   if(state.draft===content)manualDirty=false;
   const f=state.files.find(f=>f.path===path);if(f)f.size=new TextEncoder().encode(content).length;
   dirty();
   if(!state.dirty){
    notice(DEMO_MODE?'DEMO: changes not saved. Refresh to reset.':manual?'Saved successfully':'Text autosaved');
    if(DEMO_MODE)$('filemeta').textContent='Demo only — no permanent save';
   }else if(!manualDirty)scheduleAuto();
   return true;
  }catch(e){autoBlocked=true;cancelAuto();dirty();notice('Not saved: '+e.message,true);return false}
 })();
 saveFlight=task;dirty();
 try{return await task}finally{if(saveFlight===task)saveFlight=null;dirty()}
}
async function leaveDraft(){
 cancelAuto();if(saveFlight)await saveFlight;
 if(state.dirty&&!manualDirty&&!autoBlocked)await saveDraft(false);
 cancelAuto();
 if(!state.dirty)return true;
 const discard=confirm('Discard unsaved changes?');
 if(!discard&&!manualDirty&&!autoBlocked)scheduleAuto();
 return discard;
}
function markManual(){cancelAuto();manualDirty=true;clearTextHistory()}
function canEditText(el){
 return !!el && el.namespaceURI==='http://www.w3.org/1999/xhtml' && !el.children.length &&
  ['H1','H2','H3','H4','H5','H6','P','SPAN','A','STRONG','B','EM','I','SMALL','LI','LABEL','DIV','BLOCKQUOTE','FIGCAPTION','TD','TH','DT','DD','BUTTON','PRE','CODE','TIME','S','U','MARK','CITE','Q','SUB','SUP'].includes(el.tagName) &&
  !el.closest('script,style,template,textarea,select,svg,math,[contenteditable="false"]');
}
function textEdit(el,value,source){
 if(opening||!canEditText(el)||!state.doc||!state.doc.body.contains(el)||el.textContent===value)return;
 if(new TextEncoder().encode(value).length>2097152){notice('Text exceeds the file size limit.',true);return}
 const idx=elements().indexOf(el),now=Date.now();
 if(!textGroup||textGroup.index!==idx||now-textGroup.time>AUTO_DELAY){pushSnapshot(undoText,{draft:state.draft,index:idx});redoText=[]}
 textGroup={index:idx,time:now};
 el.textContent=value;state.draft=serial();
 if(state.selected===el&&source!=='panel')$('element-text').value=value;
 if(source==='panel'){
  const target=$('preview').contentDocument?.querySelector('[data-sw-index="'+idx+'"]');
  if(target)target.textContent=value;
 }
 textButtons();
 if(manualDirty){dirty();notice('Other draft changes pending — Save to publish all changes.')}else scheduleAuto();
}
function historyStep(from,to){
 if(opening||!from.length||!state.path)return;
 const next=from.pop();pushSnapshot(to,snapshot());textGroup=null;state.draft=next.draft;
 parse();state.mode='visual';$('visual').classList.add('active');$('source').classList.remove('active');$('visual-area').hidden=false;$('source-area').hidden=true;
 select(elements()[next.index]||null);renderPreview();textButtons();
 if(manualDirty){dirty();notice('Text restored in the draft — Save to publish.')}else scheduleAuto();
}
$('undo-text').onclick=()=>historyStep(undoText,redoText);
$('redo-text').onclick=()=>historyStep(redoText,undoText);
$('element-text').addEventListener('input',()=>textEdit(state.selected,$('element-text').value,'panel'));
$('element-text').addEventListener('blur',()=>{textGroup=null});
$('element-text').addEventListener('keydown',e=>{if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='z'){e.preventDefault();historyStep(e.shiftKey?redoText:undoText,e.shiftKey?undoText:redoText)}else if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='y'){e.preventDefault();historyStep(redoText,undoText)}});

// Demo reload never persists changes.
function dirty(){state.dirty=state.draft!==state.saved;$('save').disabled=!state.dirty||!state.path||!!saveFlight;$('mobile-save').disabled=$('save').disabled;$('filemeta').textContent=state.dirty?(autoBlocked?'Not saved — check status':manualDirty?'Manual draft changes':saveFlight?'Saving…':'Text autosave pending'):state.path?(DEMO_MODE?'Temporary demo preview':'Saved on disk'):''}
async function refresh(){state.files=(await api('files')).files;renderFiles()}
function renderFiles(){
 const q=$('search').value.toLowerCase();$('files').replaceChildren();
 for(const f of state.files.filter(f=>f.path.toLowerCase().includes(q))){
  const btn=document.createElement('button');btn.className='file'+(f.path===state.path?' selected':'');btn.title=f.path;
  const icon=makeIcon(f.kind==='image'?'file-image':htmlFile(f.path)?'html5':/\.css$/i.test(f.path)?'css3-alt':/\.js$/i.test(f.path)?'js':/\.(json|xml)$/i.test(f.path)?'file-code':'file-lines');icon.classList.add('file-icon');
  const name=document.createElement('span');name.textContent=f.path;btn.append(icon,name);
  btn.onclick=()=>run(()=>openFile(f));$('files').append(btn);
 }
}
$('search').oninput=renderFiles;$('refresh').onclick=()=>run(refresh);
async function openFile(f){
 if(opening)return;opening=true;$('workspace').inert=true;
 try{if(!await leaveDraft())return;mobilePanel('editor');
 if(f.kind==='image'){const info=await api('info',{path:f.path});resetTextEditing();state.path=f.path;state.sha=info.sha;state.saved=state.draft='';state.doc=null;state.dirty=false;state.selected=null;
  $('filename').textContent=f.path;$('empty').hidden=false;$('empty').replaceChildren();
  const img=document.createElement('img');img.src=assetURL(f.path);img.alt=f.path;img.className='asset-preview';$('empty').append(img);$('visual-area').hidden=true;$('source-area').hidden=true;select(null);$('save').disabled=true;$('filemeta').textContent='Image asset';$('visual').disabled=true;$('source').disabled=true;renderFiles();return}
 const r=await api('read',{path:f.path});resetTextEditing();
 Object.assign(state,{path:f.path,sha:r.sha,saved:r.content,draft:r.content,selected:null,doc:null,dirty:false});
 $('filename').textContent=f.path;$('empty').hidden=true;$('visual').disabled=!htmlFile(f.path);$('source').disabled=false;renderFiles();dirty();
 switchMode(htmlFile(f.path)?'visual':'source');
 }finally{opening=false;$('workspace').inert=false}
}
function parse(){state.swapFrom=null;state.doc=new DOMParser().parseFromString(state.draft,'text/html');state.selected=null}
function serial(){
 const nodes=Array.from(state.doc.childNodes);return nodes.map(n=>{
  if(n.nodeType===Node.DOCUMENT_TYPE_NODE){let d='<!DOCTYPE '+n.name;if(n.publicId)d+=' PUBLIC "'+n.publicId+'"';if(n.systemId)d+=(n.publicId?' ':' SYSTEM ')+'"'+n.systemId+'"';return d+'>'}
  if(n.nodeType===Node.COMMENT_NODE)return '<!--'+n.data+'-->';
  return n.outerHTML||n.textContent||'';
 }).join('\n');
}
function switchMode(mode,keepSelection=false){
 if(!state.path||!state.files.find(f=>f.path===state.path&&f.kind==='text'))return;
 if(mode==='visual'&&!htmlFile(state.path))mode='source';
 state.mode=mode;$('visual').classList.toggle('active',mode==='visual');$('source').classList.toggle('active',mode==='source');
 $('visual-area').hidden=mode!=='visual';$('source-area').hidden=mode!=='source';$('empty').hidden=true;
 if(mode==='visual'){parse();renderPreview()}else{$('code').value=state.draft;paintCode();if(!keepSelection)select(null)}
}
$('visual').onclick=()=>switchMode('visual');$('source').onclick=()=>switchMode('source');
$('code').addEventListener('input',()=>{markManual();state.draft=$('code').value;state.doc=null;state.selected=null;dirty();paintCode()});
$('code').addEventListener('scroll',()=>{$('highlight').scrollTop=$('code').scrollTop;$('highlight').scrollLeft=$('code').scrollLeft;$('gutter').scrollTop=$('code').scrollTop});
for(const event of ['click','keyup','select'])$('code').addEventListener(event,()=>{$('line-indicator').textContent='Line '+($('code').value.slice(0,$('code').selectionStart).split('\n').length)});
function paintCode(){
 const t=$('code').value;const out=$('highlight');out.replaceChildren();$('gutter').textContent=Array.from({length:Math.min(t.split('\n').length+1,100000)},(_,i)=>String(i+1)).join('\n');$('gutter').scrollTop=$('code').scrollTop;
 if(t.length>200000){out.textContent=t+'\n';return}
 const pattern=/(<!--[\s\S]*?-->|<\/?[\w:-]+|\/?>|"[^"\n]*"|'[^'\n]*'|\b(?:const|let|var|function|return|class|if|else|true|false|null)\b)/g;
 let last=0,m;while((m=pattern.exec(t))){out.append(document.createTextNode(t.slice(last,m.index)));const sp=document.createElement('span');sp.className=m[0].startsWith('<!--')?'comment':/^["']/.test(m[0])?'literal':'syntax';sp.textContent=m[0];out.append(sp);last=pattern.lastIndex}
 out.append(document.createTextNode(t.slice(last)+'\n'));out.scrollTop=$('code').scrollTop;out.scrollLeft=$('code').scrollLeft;
}
function elements(){return [...state.doc.body.querySelectorAll('*')]}
function renderPreview(){
 if(!state.doc)return;
 const copy=state.doc.cloneNode(true);
 const original=elements(), clones=[...copy.body.querySelectorAll('*')];clones.forEach((e,i)=>{e.dataset.swIndex=String(i);if(e.tagName==='IMG')e.draggable=true;if(canEditText(original[i])){e.setAttribute('contenteditable','plaintext-only');e.setAttribute('data-tl-inline','1');e.setAttribute('spellcheck','true');e.style.cursor='text'}});
 // Never run the edited site's scripts or navigate inside the editor.
 copy.querySelectorAll('script,object,embed,base,meta[http-equiv],link[rel="preload"][as="script"]').forEach(e=>e.remove());
 copy.querySelectorAll('iframe').forEach(e=>{const placeholder=copy.createElement('div');placeholder.dataset.swIndex=e.dataset.swIndex;placeholder.dataset.swMediaEmbed='1';placeholder.textContent='Video embed · select to edit';placeholder.style.cssText='display:grid;place-items:center;min-height:100px;max-width:100%;border:1px dashed #888;background:#f4f4f4;color:#333;font:14px system-ui;cursor:pointer';placeholder.style.width=(Number(e.getAttribute('width'))||320)+'px';placeholder.style.height=(Number(e.getAttribute('height'))||180)+'px';e.replaceWith(placeholder)});
 copy.querySelectorAll('*').forEach(e=>{for(const a of [...e.attributes])if(/^on/i.test(a.name))e.removeAttribute(a.name)});
 const csp=copy.createElement('meta');csp.httpEquiv='Content-Security-Policy';csp.content="default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self'; frame-src 'none'; form-action 'none'; connect-src 'none'; script-src 'none'; base-uri 'self';";copy.head.prepend(csp);
 const base=copy.createElement('base');base.href=assetURL(state.path);copy.head.prepend(base);
 // Use temporary CSS content from this demo tab; the live static fixture is unchanged.
 for(const link of copy.querySelectorAll('link[rel=stylesheet][href]')){try{const url=new URL(link.getAttribute('href'),assetURL(state.path));if(url.href.startsWith(sourceRoot.href)){const path=decodeURIComponent(url.href.slice(sourceRoot.href.length));const f=demoFiles.get(path);if(f?.kind==='text'){const style=copy.createElement('style');style.textContent=f.content;link.replaceWith(style)}}}catch{}}
 $('preview').onload=()=>{const frame=$('preview').contentDocument;if(!frame)return;const active=()=>state.doc&&original[0]===elements()[0]&&!opening;
  frame.addEventListener('click',e=>{e.stopPropagation();const el=e.target.closest('[data-sw-index]');if(!el||!active()){e.preventDefault();return}const target=original[Number(el.dataset.swIndex)];const inline=el.hasAttribute('data-tl-inline')&&canEditText(target);if(!inline||target.tagName==='A'||target.tagName==='BUTTON')e.preventDefault();if(state.swapFrom&&target?.tagName==='IMG'&&target!==state.swapFrom){const from=state.swapFrom;state.swapFrom=null;swapMedia(from,target)}else if(state.selected!==target){textGroup=null;select(target)}if(inline&&frame.activeElement!==el)el.focus();if(!inline&&matchMedia('(max-width:780px)').matches)mobilePanel('inspector');},true);
  const inlineTarget=e=>e.target.closest?.('[data-tl-inline="1"]');
  frame.addEventListener('input',e=>{const el=inlineTarget(e);if(!el||!active())return;const target=original[Number(el.dataset.swIndex)];if(state.selected!==target)select(target);textEdit(target,el.textContent,'inline')},true);
  frame.addEventListener('focusout',e=>{if(inlineTarget(e))textGroup=null},true);
  frame.addEventListener('beforeinput',e=>{if(inlineTarget(e)&&['insertParagraph','insertLineBreak','insertFromDrop','insertFromPaste','formatBold','formatItalic'].includes(e.inputType))e.preventDefault()},true);
  frame.addEventListener('paste',e=>{const el=inlineTarget(e);if(!el||!active())return;e.preventDefault();const selection=frame.getSelection();if(!selection||!selection.rangeCount)return;const range=selection.getRangeAt(0);if(!el.contains(range.commonAncestorContainer))return;const plain=e.clipboardData?.getData('text/plain')||'';range.deleteContents();const node=frame.createTextNode(plain.replace(/\r?\n/g,' '));range.insertNode(node);range.setStartAfter(node);range.collapse(true);selection.removeAllRanges();selection.addRange(range);const target=original[Number(el.dataset.swIndex)];if(state.selected!==target)select(target);textEdit(target,el.textContent,'inline')},true);
  frame.addEventListener('keydown',e=>{if(!inlineTarget(e))return;if(e.key==='Enter'){e.preventDefault();return}if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='z'){e.preventDefault();historyStep(e.shiftKey?redoText:undoText,e.shiftKey?undoText:redoText)}else if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='y'){e.preventDefault();historyStep(redoText,undoText)}},true);
  frame.addEventListener('submit',e=>e.preventDefault(),true);
  frame.addEventListener('dragover',e=>{e.preventDefault();if(e.dataTransfer)e.dataTransfer.dropEffect='copy'},true);
  frame.addEventListener('dragstart',e=>{const el=e.target.closest('img[data-sw-index]');if(el){e.dataTransfer.effectAllowed='copyMove';e.dataTransfer.setData('application/x-static-workshop-index',el.dataset.swIndex)}},true);
  frame.addEventListener('drop',e=>{e.preventDefault();if(inlineTarget(e))return;const el=e.target.closest('[data-sw-index]');if(!el)return;const target=original[Number(el.dataset.swIndex)];run(async()=>{select(target);const dt=e.dataTransfer;const idx=dt.getData('application/x-static-workshop-index');if(idx!==''&&target.tagName==='IMG'){const from=original[Number(idx)];if(from?.tagName==='IMG'&&from!==target)swapMedia(from,target);return}
   if(dt.files.length){if(!dt.files[0].type.startsWith('image/'))throw new Error('Choose an image file.');await replaceImage(dt.files[0]);return}
   const url=dt.getData('text/uri-list').split(/\r?\n/).find(l=>l&&!l.startsWith('#'))||dt.getData('text/plain');if(url)applyURL(url.trim());
  })},true);
  highlightSelection();
 };
 $('preview').srcdoc='<!doctype html>'+copy.documentElement.outerHTML;
}
function highlightSelection(){const frame=$('preview').contentDocument;if(!frame)return;frame.querySelectorAll('[data-sw-index]').forEach(el=>{if(el.dataset.swMarked){el.style.outline=el.dataset.swOutline;delete el.dataset.swMarked;delete el.dataset.swOutline}});
 const idx=state.selected?elements().indexOf(state.selected):-1;if(idx>=0){let el=frame.querySelector('[data-sw-index="'+idx+'"]');if(el){el.dataset.swMarked='1';el.dataset.swOutline=el.style.outline;el.style.outline='3px solid #5b52ff';el.scrollIntoView({block:'nearest'})}}
}
const ATTR=['id','class','title','aria-label','alt','href','src','width','height','target','rel'];
function select(el){
 state.selected=el||null;$('controls').hidden=!el;$('selection-label').textContent=el?'<'+el.tagName.toLowerCase()+'>'+ (el.id?' #'+el.id:''):'Choose an element in the preview.';
 if(!el){return}$('parent-element').disabled=!el.parentElement||el.parentElement===state.doc.body;const canText=canEditText(el);
 $('element-text').value=canText?el.textContent:'';$('element-text').disabled=!canText;
 const fields=$('attributes');fields.replaceChildren();
 for(const name of ATTR){const applicable=el.hasAttribute(name)||['id','class','title','aria-label'].includes(name)||(el.tagName==='IMG'&&['src','alt','width','height'].includes(name))||(el.tagName==='A'&&['href','target','rel'].includes(name));
  if(!applicable)continue;const label=document.createElement('label');label.textContent=name;const input=document.createElement('input');input.dataset.attribute=name;input.value=el.getAttribute(name)||'';label.append(input);fields.append(label)
 }
 ['up','down','clone','delete-block'].forEach(id=>$(id).disabled=!canBlock(el));$('choose-image').disabled=el.tagName!=='IMG';$('swap-image').disabled=el.tagName!=='IMG';$('apply-url').disabled=!['IMG','IFRAME'].includes(el.tagName);$('media-url').value='';if(state.mode==='visual')highlightSelection();
}
$('parent-element').onclick=()=>{const el=state.selected;if(el?.parentElement&&el.parentElement!==state.doc.body)select(el.parentElement)};
function canBlock(el){return !!el&&['SECTION','ARTICLE','DIV','LI','FIGURE','HEADER','FOOTER','NAV','ASIDE','P','H1','H2','H3','H4','H5','H6','BLOCKQUOTE','MAIN'].includes(el.tagName)&&el.parentElement!==null}
function commitVisual(){markManual();state.draft=serial();dirty();renderPreview();notice('Draft updated — Save to preview only')}
function validURL(value,attribute,tag){
 if(!value)return;
 if(/[\x00-\x20]/.test(value))throw new Error('URL contains invalid whitespace.');
 const u=new URL(value,assetURL(state.path));if(attribute==='href'&&['https:','http:','mailto:','tel:'].includes(u.protocol))return;
 if(attribute==='src'&&['https:','http:'].includes(u.protocol)&&tag!=='IFRAME')return;
 if(tag==='IFRAME'&&attribute==='src'&&videoURL(value)===value)return;
 throw new Error('Unsupported URL scheme or video source.');
}
$('apply-attrs').onclick=()=>run(async()=>{
 const el=state.selected;if(!el)return;const changes=[...$('attributes').querySelectorAll('input[data-attribute]')].map(i=>[i.dataset.attribute,i.value.trim()]);
 for(const [name,value] of changes){if((name==='href'||name==='src')&&value!==(el.getAttribute(name)||''))validURL(value,name,el.tagName)}
 for(const [name,value] of changes){if(value)el.setAttribute(name,value);else el.removeAttribute(name)}if(el.tagName==='A'&&el.target==='_blank'){const rel=new Set((el.getAttribute('rel')||'').split(/\s+/).filter(Boolean));rel.add('noopener');rel.add('noreferrer');el.setAttribute('rel',[...rel].join(' '))}
 commitVisual()
});
$('up').onclick=()=>run(async()=>{let e=state.selected;if(canBlock(e)&&e.previousElementSibling){e.parentElement.insertBefore(e,e.previousElementSibling);commitVisual()}});
$('down').onclick=()=>run(async()=>{let e=state.selected;if(canBlock(e)&&e.nextElementSibling){e.parentElement.insertBefore(e.nextElementSibling,e);commitVisual()}});
$('clone').onclick=()=>run(async()=>{let e=state.selected;if(!canBlock(e))return;const copy=e.cloneNode(true);[copy,...copy.querySelectorAll('[id]')].forEach(n=>n.removeAttribute('id'));e.after(copy);state.selected=copy;commitVisual();select(copy)});
$('delete-block').onclick=()=>run(async()=>{let e=state.selected;if(canBlock(e)&&confirm('Remove this block from the draft?')){e.remove();select(null);commitVisual()}});
$('jump').onclick=()=>run(async()=>{
 const el=state.selected;if(!el)return;const s=el.outerHTML;let index=state.draft.indexOf(s), length=s.length;
 if(index<0){const opening=s.slice(0,s.indexOf('>')+1);const pos=state.draft.indexOf(opening);if(pos>=0&&state.draft.indexOf(opening,pos+1)<0){index=pos;length=opening.length}}
 if(index<0||state.draft.indexOf(s,index+1)>=0){const normalized=serial();index=normalized.indexOf(s);if(index<0)throw new Error('Could not locate element in source.');if(normalized.indexOf(s,index+1)>=0){const same=elements().filter(e=>e.outerHTML===s);let n=same.indexOf(el),start=0;for(let i=0;i<=n;i++){index=normalized.indexOf(s,start);start=index+s.length}}
  if(!confirm('The HTML parser will normalize formatting in this draft to map the exact element. Continue?'))return;markManual();state.draft=normalized;length=s.length;dirty()}
 switchMode('source',true);$('code').focus();$('code').setSelectionRange(index,index+length);$('line-indicator').textContent='Line '+(state.draft.slice(0,index).split('\n').length);select(null)
});
$('swap-image').onclick=()=>{if(state.selected?.tagName==='IMG'){state.swapFrom=state.selected;notice('Click another image to swap media.')}};
function swapMedia(a,b){for(const attr of ['src','srcset','sizes','alt','title']){const av=a.getAttribute(attr),bv=b.getAttribute(attr);av===null?b.removeAttribute(attr):b.setAttribute(attr,av);bv===null?a.removeAttribute(attr):a.setAttribute(attr,bv)}commitVisual();select(b)}
function videoURL(input){
 let u;try{u=new URL(input)}catch{throw new Error('Use a full video URL.')}
 if(u.protocol!=='https:')throw new Error('Use an HTTPS video URL.');
 const h=u.hostname.toLowerCase();let id;
 if(['youtube.com','www.youtube.com','m.youtube.com','www.youtube-nocookie.com'].includes(h)){id=u.searchParams.get('v')||u.pathname.match(/^\/(?:embed|shorts)\/([\w-]+)$/)?.[1]}
 else if(h==='youtu.be')id=u.pathname.slice(1);
 if(id&&/^[\w-]{11}$/.test(id))return 'https://www.youtube-nocookie.com/embed/'+id;
 if(['vimeo.com','www.vimeo.com','player.vimeo.com'].includes(h)){id=u.pathname.match(/^\/(?:video\/)?(\d+)$/)?.[1];if(id)return 'https://player.vimeo.com/video/'+id}
 throw new Error('Only YouTube and Vimeo links are supported.');
}
function applyURL(url){const e=state.selected;if(!e)return;
 if(e.tagName==='IMG'){const u=new URL(url);if(u.protocol!=='https:'||u.username||u.password)throw new Error('Use a public HTTPS image URL.');e.setAttribute('src',u.href);e.removeAttribute('srcset');e.removeAttribute('sizes')}
 else if(e.tagName==='IFRAME'){e.setAttribute('src',videoURL(url));e.removeAttribute('srcdoc');e.setAttribute('loading','lazy')}
 else throw new Error('Select an image or video embed first.');commitVisual();select(e);
}
$('apply-url').onclick=()=>run(async()=>applyURL($('media-url').value.trim()));
async function upload(file,directory){const form=new FormData();form.append('file',file);form.append('directory',directory);const r=await api('upload',form,true);await refresh();return r}
async function replaceImage(file){const e=state.selected;if(e?.tagName!=='IMG')throw new Error('Select an image first.');
 const path=state.path,dir=path.split('/').slice(0,-1).join('/');const r=await upload(file,dir);if(state.path!==path||!state.doc?.body.contains(e)){notice('Asset uploaded; reopen the original page to use it.');return}e.setAttribute('src',relativeAsset(r.path));e.removeAttribute('srcset');e.removeAttribute('sizes');commitVisual();select(e);notice('Image added in this tab only. Save to preview replacement.')}
$('choose-image').onclick=()=>$('image-input').click();$('image-input').onchange=e=>run(async()=>{if(e.target.files.length)await replaceImage(e.target.files[0]);e.target.value=''});
$('upload-file').onclick=()=>$('upload-input').click();$('upload-input').onchange=e=>run(async()=>{if(e.target.files.length){const dir=state.path?state.path.split('/').slice(0,-1).join('/') : '';const r=await upload(e.target.files[0],dir);notice('Added to this demo only: '+r.path)}e.target.value=''});
$('save').onclick=()=>run(()=>saveDraft(true));
$('remove-file').onclick=()=>run(async()=>{if(!state.path||!await leaveDraft()||!confirm('Remove '+state.path+'? A revision will be retained.'))return;
 await api('delete',{path:state.path,sha:state.sha});resetTextEditing();Object.assign(state,{path:null,sha:null,saved:'',draft:'',dirty:false,doc:null,selected:null});$('filename').textContent='Choose a page';$('visual-area').hidden=true;$('source-area').hidden=true;$('empty').hidden=false;$('empty').textContent='Choose a file to edit.';select(null);dirty();await refresh();notice('Removed in this demo tab only')});
$('history').onclick=()=>run(async()=>{await showHistory();$('history-dialog').showModal()});
$('close-history').onclick=()=>$('history-dialog').close();
async function showHistory(){
 const list=(await api('history')).revisions;$('revisions').replaceChildren();if(!list.length)$('revisions').textContent='No recorded changes yet.';
 let session=null;for(const rev of list){if(session!==rev.session){session=rev.session;const h=document.createElement('h3');h.textContent='Session '+session.slice(0,14);const point=session;const rb=document.createElement('button');rb.append(makeIcon('arrow-rotate-left'),document.createTextNode(' Restore session start'));rb.onclick=()=>run(async()=>{if(!await leaveDraft()||!confirm('Restore all files changed during this session? Later changes will block the operation.'))return;const r=await api('restore-session',{session:point});resetAfterRestore();await refresh();await showHistory();notice('Restored '+r.restored+' files')});$('revisions').append(h,rb)}
  const row=document.createElement('div');row.className='revision';const summary=document.createElement('span');summary.textContent=rev.time+' · '+rev.action+' · '+rev.path;const b=document.createElement('button');b.append(makeIcon('clock-rotate-left'),document.createTextNode(' Restore previous'));b.onclick=()=>run(async()=>{if(!await leaveDraft()||!confirm('Restore the version before this change?'))return;const current=await api('info',{path:rev.path});await api('restore',{id:rev.id,sha:current.sha});resetAfterRestore();await refresh();await showHistory();notice('Restored revision')});row.append(summary,b);$('revisions').append(row)}
}
function resetAfterRestore(){resetTextEditing();state.dirty=false;state.path=null;state.doc=null;state.saved=state.draft='';select(null);$('filename').textContent='Choose a page';$('visual-area').hidden=true;$('source-area').hidden=true;$('empty').hidden=false;$('empty').textContent='Revision restored. Open a file again.';dirty()}
run(init);
fetch('assets/project.json',{credentials:'same-origin'}).then(r=>r.ok?r.json():null).then(meta=>{if(!meta?.upstream)return;const u=new URL(meta.upstream);if(u.protocol!=='https:'||u.hostname!=='github.com')return;const a=document.createElement('a');a.href=u.href;a.target='_blank';a.rel='noopener noreferrer';a.textContent='Original source repository';$('project-credit').replaceChildren(a)}).catch(()=>{});
