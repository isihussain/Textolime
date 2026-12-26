<?php
declare(strict_types=1);

/** Browser installation requires proof of control of private hosting files. */
final class Setup {
    private static function inside(string $path,string $root): bool {
        return $path===$root || str_starts_with($path,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR);
    }
    private static function secure(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off') return true;
        return in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)
            && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D',$_SERVER['HTTP_HOST']??'')===1;
    }
    /** Derive storage from actual document root; never accept paths supplied over HTTP. */
    public static function location(string $editor): array {
        $editor=realpath($editor);$doc=realpath($_SERVER['DOCUMENT_ROOT']??'');
        if($editor===false||$doc===false||$doc===DIRECTORY_SEPARATOR||!self::inside($editor,$doc)||$editor===$doc)
            throw new CmsError(503,'Install Textolime in a subfolder of the website document root.');
        $root=dirname($editor);
        $name='.textolime-'.substr(hash('sha256',$editor),0,16);
        $storage=dirname($doc).DIRECTORY_SEPARATOR.$name;
        if(self::inside($storage,$doc)||self::inside($storage,$root))throw new CmsError(503,'Private storage is not available.');
        return [$editor,$root,$storage,$name];
    }
    private static function privateDirectory(string $storage): bool {
        if(is_link($storage))return false;
        if(!is_dir($storage)){
            if(file_exists($storage)||!@mkdir($storage,0700))return false;
        }
        clearstatcache(true,$storage);
        return realpath($storage)===$storage && is_writable($storage) && (fileperms($storage)&0077)===0;
    }
    private static function render(string $name,string $message,bool $ready,int $status=200): never {
        http_response_code($status);header('Content-Type: text/html; charset=utf-8');
        $e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Textolime setup</title><link rel="icon" href="assets/brand.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/ui.css?v=2.1.0-beta.3"></head><body><header class="top"><div class="identity"><img class="mark" src="assets/brand.svg" alt="" width="42" height="42"><div><strong class="wordmark">texto<span>lime</span></strong><small>First-time setup</small></div></div></header>
        <main class="signin setup"><div class="setup-box"><h1>Set up Textolime</h1><p>Database-free installation. Protect the editor before anyone else can use it.</p><ol><li>In your hosting file manager, go <strong>one level above the website document root</strong> (outside public_html, www or the equivalent).</li><li>Find the dedicated private directory <code id="setup-directory"><?=$e($name)?></code>. If it could not be created, create it there with permissions 0700 and allow your PHP account to write to it. Never use a public directory or 777 permissions.</li><li>Open <code>setup-key.txt</code> inside that private directory and copy the one-time setup key. You might need to show hidden files.</li></ol>
        <?php if($message!==''):?><p role="alert" class="setup-error"><?=$e($message)?></p><?php endif;?>
        <?php if($ready):?><form method="post" action="index.php" id="setup-form" autocomplete="off"><input type="hidden" name="setup" value="1"><label for="setup-key">Private setup key</label><input id="setup-key" name="key" type="password" required maxlength="64" minlength="64" autocomplete="off" spellcheck="false"><label for="new-password">Administrator password (14–72 bytes)</label><input id="new-password" name="password" type="password" minlength="14" maxlength="72" autocomplete="new-password" required><label for="confirm-password">Confirm password</label><input id="confirm-password" name="confirm" type="password" minlength="14" maxlength="72" autocomplete="new-password" required><button type="submit" class="primary">Install Textolime</button></form><?php else:?><p><a href="index.php">Retry setup</a> after correcting the private directory. The CLI installer is an alternative on hosts with restricted PHP configuration.</p><?php endif;?>
        <p class="hint">The key is never displayed by this webpage. If you cannot access the private hosting files, do not proceed. After installation, the key is invalidated and normal sign-in replaces this page.</p><a href="https://github.com/isihussain/Textolime" rel="noopener noreferrer" target="_blank">Official repository &amp; installation guide</a></div></main></body></html><?php exit;
    }
    public static function handle(string $editor): never {
        if (!self::secure()) throw new CmsError(403,'HTTPS is required for setup.');
        if (isset($_GET['api'])) throw new CmsError(503,'Not installed.');
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if(!in_array($method,['GET','POST'],true))throw new CmsError(405,'GET or POST required.');
        [$editor,$root,$storage,$name]=self::location($editor);
        $old=umask(0077);
        if(!self::privateDirectory($storage)){umask($old);self::render($name,'Private directory could not be created or is not private (0700) and writable. Ask your hosting provider if needed.',false,503);}
        $lockPath=$storage.'/setup.lock';
        if(is_link($lockPath)|| (file_exists($lockPath)&&!is_file($lockPath))){umask($old);self::render($name,'Setup storage is invalid.',false,503);}
        $lock=@fopen($lockPath,'c');
        if(!$lock||!flock($lock,LOCK_EX)){umask($old);self::render($name,'Setup is busy. Try again.',false,503);}
        $error='';$status=200;$ready=true;$installed=false;
        try {
            $config=$editor.'/local.php';$auth=$storage.'/auth.json';$keyPath=$storage.'/setup-key.txt';
            // Existing state is never reset by the wizard, even if local.php was lost.
            if(file_exists($config)||is_link($config)||file_exists($auth)||is_link($auth)){
                $ready=false;$status=409;$error='Existing installation detected. Restore its local configuration from backup; setup cannot replace it.';
            }else{
                if(is_link($keyPath)|| (file_exists($keyPath)&&!is_file($keyPath)))throw new RuntimeException('Invalid key path.');
                if(!is_file($keyPath))Store::atomic($keyPath,bin2hex(random_bytes(32))."\n",0600);
                if((fileperms($keyPath)&0077)!==0||filesize($keyPath)>128)throw new RuntimeException('Invalid key permissions.');
                if($method==='POST'){
                    $key=$_POST['key']??null;$password=$_POST['password']??null;$confirm=$_POST['confirm']??null;
                    $expected=trim((string)file_get_contents($keyPath));
                    if(($_POST['setup']??null)!=='1'||!is_string($key)||strlen($key)!==64||strlen($expected)!==64||!hash_equals($expected,$key)){
                        $status=403;$error='Incorrect private setup key. Read the key in your hosting file manager.';
                    }elseif(!is_string($password)||!is_string($confirm)||strlen($password)<14||strlen($password)>72||$password!==$confirm){
                        $status=400;$error='Choose a unique password of 14–72 bytes and enter the same password twice.';
                    }else{
                        foreach (['history','sessions'] as $sub){
                            $path=$storage.'/'.$sub;
                            if(is_link($path)||(!is_dir($path)&&!@mkdir($path,0700))||realpath($path)!==$path||(fileperms($path)&0077)!==0||!is_writable($path))throw new RuntimeException('Invalid private storage.');
                        }
                        $hash=password_hash($password,PASSWORD_DEFAULT);
                        $local="<?php\nreturn ".var_export(['root'=>$root,'storage'=>$storage],true).";\n";
                        // The private authorization key remains invalid once auth exists. On ordinary write failure,
                        // remove only our new auth record if no configuration was installed, allowing a safe retry.
                        Store::atomic($auth,json_encode(['password_hash'=>$hash,'created'=>gmdate('c')],JSON_THROW_ON_ERROR),0600);
                        try{Store::atomic($config,$local,0600);}catch(Throwable $e){if(!file_exists($config)&&!is_link($config))@unlink($auth);throw $e;}
                        @unlink($keyPath);$installed=true;
                    }
                }
            }
        }catch(Throwable){$ready=false;$status=503;$error='Setup could not write private storage or the editor configuration. Check hosting permissions; never make the directory public.';}
        finally{flock($lock,LOCK_UN);fclose($lock);umask($old);}
        if($installed){header('Location: index.php',true,303);exit;}
        self::render($name,$error,$ready,$status);
    }
}
