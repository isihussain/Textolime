<?php
declare(strict_types=1);
require __DIR__.'/lib/Store.php';
require __DIR__.'/lib/Updates.php';
require __DIR__.'/lib/Setup.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; frame-src 'self' about:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
function result(array $v,int $code=200): never {http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function val(array $data,string $key): string {if(!isset($data[$key])||!is_string($data[$key]))throw new CmsError(400,'Missing field: '.$key);return $data[$key];}
function guardLogin(string $data,string $password): bool {
    $f=fopen($data.'/login.lock','c');if(!$f||!flock($f,LOCK_EX))throw new CmsError(503,'Login is busy.');
    try {
        $path=$data.'/login-attempts.json';$now=time();
        $attempts=is_file($path)?json_decode((string)file_get_contents($path),true):[];
        $attempts=array_values(array_filter(is_array($attempts)?$attempts:[],fn($t)=>is_int($t)&&$t>$now-300));
        if(count($attempts)>=10)throw new CmsError(429,'Too many attempts. Try again in five minutes.');
        $config=json_decode((string)file_get_contents($data.'/auth.json'),true,512,JSON_THROW_ON_ERROR);
        $good=strlen($password)<=72 && password_verify($password,$config['password_hash']);
        $attempts[]=$now; Store::atomic($path,json_encode($good?[]:$attempts,JSON_THROW_ON_ERROR));
        return $good;
    }finally{flock($f,LOCK_UN);fclose($f);}
}
try {
    if(!is_file(__DIR__.'/local.php')&&!is_link(__DIR__.'/local.php'))Setup::handle(__DIR__);
    $cfg=require __DIR__.'/local.php';
    $store=new Store($cfg['root'],$cfg['storage'],__DIR__);
    $secure=isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    if(!$secure && !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true))throw new CmsError(403,'HTTPS is required.');
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    session_save_path($cfg['storage'].'/sessions');session_name('textolime_'.substr(hash('sha256',__DIR__),0,12));
    session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
    if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
    if(isset($_SESSION['auth']) && (time()-($_SESSION['last']??0)>3600 || time()-($_SESSION['start']??0)>43200)){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}
    $method=$_SERVER['REQUEST_METHOD']??'GET'; $op=$_GET['api']??null;
    if($op!==null){
        if(!is_string($op))throw new CmsError(400,'Invalid operation.');
        if($op==='status'&&$method==='GET')result(['authenticated'=>!empty($_SESSION['auth']),'csrf'=>$_SESSION['csrf']]);
        if($method!=='POST')throw new CmsError(405,'POST required.');
        if(!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))throw new CmsError(403,'Invalid request token.');
        $raw=$op==='upload'?null:file_get_contents('php://input',false,null,0,22000001);
        $input=$op==='upload'?$_POST:json_decode($raw?:'{}',true,512,JSON_THROW_ON_ERROR);
        if(!is_array($input))throw new CmsError(400,'Invalid request.');
        if($op==='login'){
            if(!guardLogin($cfg['storage'],val($input,'password')))throw new CmsError(401,'Invalid password.');
            session_regenerate_id(true);$_SESSION=['csrf'=>bin2hex(random_bytes(32)),'auth'=>true,'last'=>time(),'start'=>time(),'point'=>gmdate('YmdHis').'-'.bin2hex(random_bytes(8))];
            result(['authenticated'=>true,'csrf'=>$_SESSION['csrf']]);
        }
        if(empty($_SESSION['auth']))throw new CmsError(401,'Sign in required.');
        $_SESSION['last']=time();$point=$_SESSION['point'];
        if($op==='logout'){$_SESSION=[];session_destroy();result(['ok'=>true]);}
        // Release metadata must never block other requests behind the session lock.
        if($op==='update-status'){session_write_close();result(Updates::check($cfg['storage'],($cfg['update_checks']??true)===true));}
        $response=match($op){
            'files'=>['files'=>$store->list()],
            'read'=>$store->read(val($input,'path')),
            'save'=>$store->save(val($input,'path'),val($input,'content'),val($input,'sha'),$point),
            'info'=>$store->info(val($input,'path')),
            'delete'=>$store->remove(val($input,'path'),val($input,'sha'),$point),
            'upload'=>$store->upload($_FILES['file']??[],val($input,'directory'),$point),
            'history'=>['revisions'=>$store->history()],
            'restore-session'=>$store->restoreSession(val($input,'session'),$point),
            'restore'=>$store->restore(val($input,'id'),isset($input['sha'])?val($input,'sha'):null,$point),
            default=>throw new CmsError(404,'Unknown operation.')
        };result($response);
    }
    if($method!=='GET')throw new CmsError(405,'GET required.');
} catch(CmsError $e){result(['error'=>$e->getMessage()],$e->status);}
catch(JsonException $e){result(['error'=>'Malformed JSON.'],400);}
catch(Throwable $e){error_log('Textolime: '.$e::class);result(['error'=>'Server error. Check administrator logs.'],500);}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Textolime</title><link rel="icon" type="image/svg+xml" href="assets/brand.svg"><link rel="stylesheet" href="assets/fontawesome.css?v=2.1.0-beta.3"><link rel="stylesheet" href="assets/ui.css?v=2.1.0-beta.3"><script defer src="assets/app.js?v=2.1.0-beta.3"></script></head>
<body><header class="top"><div class="identity"><img class="mark" src="assets/brand.svg" width="42" height="42" alt=""><div><strong class="wordmark">texto<span>lime</span></strong><small>Static files. Visual control. <span class="beta-label">2.1 BETA</span></small></div></div><div class="topactions"><span id="status" role="status" aria-live="polite">Connecting…</span><a id="update-badge" class="update-badge" href="https://github.com/isihussain/Textolime/releases" target="_blank" rel="noopener noreferrer" hidden><span class="fa-icon fa-arrows-rotate" aria-hidden="true"></span> Update available</a><button id="signout" hidden><span class="fa-icon fa-right-from-bracket" aria-hidden="true"></span> Sign out</button></div></header>
<main id="login" class="signin" hidden><form id="login-form"><h1>Welcome back</h1><p>Sign in to edit your website.</p><label for="password">Administrator password</label><input id="password" type="password" autocomplete="current-password" required><button class="primary" type="submit"><span class="fa-icon fa-right-to-bracket" aria-hidden="true"></span> Sign in</button><p id="login-error" role="alert"></p></form></main>
<main id="workspace" hidden>
<aside class="sidebar"><div class="section-head"><h2><span class="fa-icon fa-folder-open" aria-hidden="true"></span> Site files</h2><button id="refresh" title="Refresh files" aria-label="Refresh files"><span class="fa-icon fa-arrows-rotate" aria-hidden="true"></span></button></div><input id="search" placeholder="Find a file…" aria-label="Find a file"><div id="files" class="files" role="group" aria-label="Website files"></div><div class="fileactions"><button id="upload-file"><span class="fa-icon fa-file-arrow-up" aria-hidden="true"></span> Upload file</button><button id="history"><span class="fa-icon fa-clock-rotate-left" aria-hidden="true"></span> History</button><input type="file" id="upload-input" hidden></div><section class="release-card" aria-label="Version and updates"><div class="release-heading"><strong>Version &amp; updates</strong><span id="installed-version">2.1.0-beta.3</span></div><p id="update-note" role="status" aria-live="polite">Checking for releases…</p><a id="update-link" class="release-link" href="https://github.com/isihussain/Textolime/releases" rel="noopener noreferrer" target="_blank" hidden>View official release ↗</a><button id="check-update"><span class="fa-icon fa-arrows-rotate" aria-hidden="true"></span> Check for updates</button></section><p class="credit">Open source · Apache-2.0<br><span id="project-credit"><a href="https://github.com/isihussain/Textolime" target="_blank" rel="noopener noreferrer">Original source repository</a></span></p></aside>
<section class="editor"><div class="toolbar"><div class="page-title"><strong id="filename">Choose a page</strong><small id="filemeta"></small></div><div class="toolbar-actions"><button id="visual" class="active"><span class="fa-icon fa-eye" aria-hidden="true"></span> Visual</button><button id="undo-text" title="Undo text edit" aria-label="Undo text" disabled><span class="fa-icon fa-arrow-rotate-left" aria-hidden="true"></span> Undo</button><button id="redo-text" title="Redo text edit" aria-label="Redo text" disabled><span class="fa-icon fa-arrow-rotate-left fa-flip" aria-hidden="true"></span> Redo</button><button id="source"><span class="fa-icon fa-code" aria-hidden="true"></span> Source</button><button id="remove-file" class="danger"><span class="fa-icon fa-trash" aria-hidden="true"></span> Delete file</button><button id="save" class="primary" disabled><span class="fa-icon fa-floppy-disk" aria-hidden="true"></span> Save changes</button></div></div><div id="empty" class="empty"><h2>Make the page yours.</h2><p>Pick an HTML file, click an element and edit it. Text changes autosave; other edits require Save.</p></div><div id="visual-area" hidden><div class="preview-label">PREVIEW · click text to edit · scripts and navigation disabled</div><iframe title="Page preview" id="preview" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div><div id="source-area" hidden><div class="source-header"><span>UTF-8 source</span><span id="line-indicator">Line 1</span></div><div class="codewrap"><pre id="gutter" aria-hidden="true"></pre><pre id="highlight" aria-hidden="true"></pre><textarea id="code" spellcheck="false" aria-label="Source code"></textarea></div></div></section>
<aside id="inspector" class="inspector"><h2><span class="fa-icon fa-sliders" aria-hidden="true"></span> Element inspector</h2><p id="selection-label">Choose an element in the preview.</p><div id="controls" hidden><button id="parent-element"><span class="fa-icon fa-arrow-up" aria-hidden="true"></span> Select parent element</button><label for="element-text">Text</label><textarea id="element-text" rows="3"></textarea><p class="hint">Edit here or click and type directly in the preview. Text changes autosave after a short pause. Other draft edits still require Save. Undo and Redo work for recent text edits. Nested markup is protected.</p><h3>Attributes</h3><div id="attributes"></div><button id="apply-attrs"><span class="fa-icon fa-check" aria-hidden="true"></span> Apply attributes</button><h3>Block actions</h3><div class="grid-buttons"><button id="up"><span class="fa-icon fa-arrow-up" aria-hidden="true"></span> Move</button><button id="down"><span class="fa-icon fa-arrow-down" aria-hidden="true"></span> Move</button><button id="clone"><span class="fa-icon fa-copy" aria-hidden="true"></span> Duplicate</button><button id="delete-block" class="danger"><span class="fa-icon fa-trash" aria-hidden="true"></span> Remove</button></div><button id="jump"><span class="fa-icon fa-code" aria-hidden="true"></span> View selected source</button><h3>Media</h3><p class="hint">Drop a file, image URL, or video link on the selected image or embed. Drag one image onto another to swap their media.</p><label for="media-url">Image or video URL</label><input id="media-url" type="url" placeholder="https://…"><button id="apply-url"><span class="fa-icon fa-link" aria-hidden="true"></span> Apply URL</button><button id="choose-image"><span class="fa-icon fa-image" aria-hidden="true"></span> Replace image</button><button id="swap-image"><span class="fa-icon fa-right-left" aria-hidden="true"></span> Swap with another image</button><input id="image-input" type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden></div></aside>
</main><dialog id="history-dialog"><div class="section-head"><h2>Revision history</h2><button id="close-history"><span class="fa-icon fa-xmark" aria-hidden="true"></span> Close</button></div><p>Changes are grouped by sign-in session. Restore one revision or an entire session. Later sessions are protected from bulk rollback.</p><div id="revisions"></div></dialog></body></html>
