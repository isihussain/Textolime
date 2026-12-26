<?php
declare(strict_types=1);

final class CmsError extends RuntimeException {
    public function __construct(public readonly int $status, string $message) { parent::__construct($message); }
}
final class Store {
    private const TEXT = ['html','htm','css','js','xml','txt','json','md'];
    private const IMAGES = ['png','jpg','jpeg','gif','webp'];
    private const MAX_TEXT = 2097152;
    private const MAX_IMAGE = 8388608;
    private string $root;
    private string $data;
    private string $editor;
    public function __construct(string $root, string $data, string $editor) {
        $this->root = $this->directory($root);
        $this->data = $this->directory($data);
        $this->editor = $this->directory($editor);
        $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $this->root;
        if (!$this->inside($this->editor, $this->root) || $this->inside($this->data, $this->root) || $this->inside($this->data, $doc)) {
            throw new CmsError(503,'Private storage must be outside the web root.');
        }
        if (!is_dir($this->data.'/history')) throw new CmsError(503,'Storage is not initialized.');
    }
    private function directory(string $p): string {
        $real = realpath($p);
        if ($real === false || !is_dir($real)) throw new CmsError(503,'CMS is not configured.');
        return rtrim($real, DIRECTORY_SEPARATOR);
    }
    private function inside(string $p,string $base): bool { return $p === $base || str_starts_with($p,$base.DIRECTORY_SEPARATOR); }
    public function extension(string $p): string { return strtolower(pathinfo($p,PATHINFO_EXTENSION)); }
    public function isText(string $p): bool { return in_array($this->extension($p),self::TEXT,true); }
    public function isImage(string $p): bool { return in_array($this->extension($p),self::IMAGES,true); }
    /** Canonical relative paths only, no symlink, hidden or executable segment. */
    public function path(string $rel, bool $missing=false): string {
        if ($rel === '' || strlen($rel)>500 || str_contains($rel,"\0") || str_contains($rel,'\\') || str_contains($rel,':') || str_starts_with($rel,'/')) throw new CmsError(400,'Invalid path.');
        $parts=explode('/',$rel); $p=$this->root;
        foreach ($parts as $i=>$part) {
            if ($part==='' || $part==='..' || $part[0]==='.' || preg_match('/[[:cntrl:]]/u',$part) || preg_match('/(?:^|\.)(?:php\d*|phtml|phar|cgi|pl|asp|aspx|jsp|shtml|sh|exe|dll)(?:\.|$)/i',$part) || in_array(strtolower($part),['node_modules','vendor','web.config'],true)) throw new CmsError(403,'Protected path.');
            $p .= '/'.$part;
            if ($this->inside($p,$this->editor) || is_link($p)) throw new CmsError(403,'Protected path.');
            if (!file_exists($p)) {
                if ($missing && $i===count($parts)-1 && is_dir(dirname($p))) continue;
                throw new CmsError(404,'File not found.');
            }
            $rp=realpath($p);
            if ($rp===false || !$this->inside($rp,$this->root) || $this->inside($rp,$this->editor)) throw new CmsError(403,'Protected path.');
            if ($i<count($parts)-1 && !is_dir($p)) throw new CmsError(400,'Invalid directory.');
        }
        return $p;
    }
    private function file(string $rel,bool $missing=false): string {
        if (!$this->isText($rel) && !$this->isImage($rel)) throw new CmsError(403,'Unsupported file type.');
        $p=$this->path($rel,$missing);
        if (file_exists($p) && !is_file($p)) throw new CmsError(400,'Not a regular file.');
        if (is_file($p) && (fileinode($p)!==false) && ((stat($p)['nlink']??2)!==1)) throw new CmsError(403,'Linked files are protected.');
        return $p;
    }
    public function list(): array {
        $out=[]; $stack=[['',0]]; $seen=0;
        while ($stack && count($out)<5000 && $seen<15000) {
            [$prefix,$depth]=array_pop($stack); if($depth>16) continue;
            $dir=$prefix===''?$this->root:$this->path($prefix);
            foreach (new DirectoryIterator($dir) as $entry) {
                if ($entry->isDot() || ++$seen>15000) continue;
                $rel=ltrim($prefix.'/'.$entry->getFilename(),'/');
                try { $this->path($rel); } catch(CmsError) { continue; }
                if($entry->isDir()) {$stack[]=[$rel,$depth+1]; continue;}
                try {$this->file($rel);} catch(CmsError) {continue;}
                $out[]=['path'=>$rel,'size'=>$entry->getSize(),'kind'=>$this->isText($rel)?'text':'image'];
                if(count($out)>=5000) break;
            }
        }
        usort($out,fn($a,$b)=>strnatcasecmp($a['path'],$b['path'])); return $out;
    }
    private function bytes(string $p): ?string {
        if (!file_exists($p)) return null;
        if (!is_file($p) || filesize($p)>self::MAX_IMAGE) throw new CmsError(413,'File is too large.');
        $b=file_get_contents($p);
        if($b===false) throw new CmsError(500,'Cannot read file.');
        return $b;
    }
    private function digest(?string $bytes): ?string { return $bytes===null?null:hash('sha256',$bytes); }
    public function read(string $rel): array {
        if(!$this->isText($rel)) throw new CmsError(400,'Only text files can be edited.');
        $p=$this->file($rel); $b=$this->bytes($p);
        if(strlen($b)>self::MAX_TEXT || !preg_match('//u',$b)) throw new CmsError(415,'Only UTF-8 text up to 2 MiB is supported.');
        return ['path'=>$rel,'content'=>$b,'sha'=>$this->digest($b)];
    }
    private function verifyText(string $content): void {
        if(strlen($content)>self::MAX_TEXT || !preg_match('//u',$content) || str_contains($content,"\0")) throw new CmsError(415,'Invalid or oversized UTF-8 content.');
        if(preg_match('/<\?(?:php\b|=)/i',$content)) throw new CmsError(403,'Server-side code is not allowed in editable static files.');
    }
    private function lock(callable $f): mixed {
        $h=fopen($this->data.'/write.lock','c');
        if(!$h || !flock($h,LOCK_EX)) throw new CmsError(503,'Storage is busy.');
        try{return $f();}finally{flock($h,LOCK_UN);fclose($h);}
    }
    public static function atomic(string $p,string $bytes, int $mode=0600): void {
        $tmp=tempnam(dirname($p),'.cms-');
        if($tmp===false) throw new CmsError(500,'Cannot create temporary file.');
        try {
            if(file_put_contents($tmp,$bytes)!==strlen($bytes) || !chmod($tmp,$mode) || !rename($tmp,$p)) throw new CmsError(500,'Cannot write file.');
        } finally { if(is_file($tmp)) unlink($tmp); }
    }
    private function apply(string $rel,?string $next,?string $expected,string $session,string $action,?int $restoreMode=null): array {
        $p=$this->file($rel,true); $old=$this->bytes($p);
        if($this->digest($old)!==$expected) throw new CmsError(409,'File changed. Reload before saving.');
        if($old===$next) return ['sha'=>$expected,'unchanged'=>true];
        $now=microtime(true);$id=gmdate('YmdHis',(int)$now).sprintf('%06d',(int)(($now-floor($now))*1000000)).'-'.bin2hex(random_bytes(12));
        $entry=['id'=>$id,'path'=>$rel,'time'=>gmdate('c'),'session'=>$session,'action'=>$action,'before_sha'=>$this->digest($old),'after_sha'=>$this->digest($next),'before'=>$old===null?null:base64_encode($old),'mode'=>file_exists($p)?fileperms($p)&0777:0644];
        $journal=$this->data.'/history/'.$id.'.json';
        self::atomic($journal,json_encode($entry,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        try {
            if($next===null) {if(!unlink($p)) throw new CmsError(500,'Cannot remove file.');}
            else self::atomic($p,$next,($restoreMode??$entry['mode']) & 0777);
        } catch(Throwable $e){@unlink($journal);throw $e;}
        return ['sha'=>$entry['after_sha'],'revision'=>$id];
    }
    public function save(string $rel,string $content,string $expected,string $session): array {
        if(!$this->isText($rel))throw new CmsError(403,'Only static text files may be edited.');
        $this->verifyText($content);
        return $this->lock(fn()=>$this->apply($rel,$content,$expected,$session,'save'));
    }
    public function remove(string $rel,string $expected,string $session): array {
        return $this->lock(fn()=>$this->apply($rel,null,$expected,$session,'delete'));
    }
    public function upload(array $file,string $directory,string $session): array {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) throw new CmsError(400,'Upload failed.');
        $ext=$this->extension((string)($file['name']??'')); $b=$this->bytes($file['tmp_name']);
        if(in_array($ext,self::IMAGES,true)) {
            $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($b);
            $types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp'];
            $size=@getimagesizefromstring($b);
            if($mime!==$types[$ext] || !$size || $size[0]*$size[1]>40000000) throw new CmsError(415,'Image signature or dimensions are invalid.');
        } elseif(in_array($ext,self::TEXT,true)){ $this->verifyText($b); }
        else throw new CmsError(415,'Unsupported upload type.');
        if($directory!=='' && !is_dir($this->path($directory))) throw new CmsError(400,'Invalid upload folder.');
        $stem=preg_replace('/[^a-zA-Z0-9_-]+/','-',pathinfo((string)$file['name'],PATHINFO_FILENAME));
        $stem=substr(trim($stem,'-'),0,48)?:'asset';
        $rel=ltrim($directory.'/'.$stem.'-'.bin2hex(random_bytes(8)).'.'.$ext,'/');
        return $this->lock(fn()=>$this->apply($rel,$b,null,$session,'upload')+['path'=>$rel]);
    }
    public function info(string $rel): array { $b=$this->bytes($this->file($rel,true)); return ['sha'=>$this->digest($b)]; }
    public function history(): array {
        $files=glob($this->data.'/history/*.json')?:[]; rsort($files,SORT_STRING);
        $out=[];
        foreach(array_slice($files,0,500) as $f){
            $e=json_decode((string)file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
            unset($e['before'],$e['mode']);$out[]=$e;
        }return $out;
    }
    private function revision(string $id): array {
        if(!preg_match('/^\d{20}-[a-f0-9]{24}$/D',$id))throw new CmsError(400,'Invalid revision.');
        $p=$this->data.'/history/'.$id.'.json';
        if(!is_file($p))throw new CmsError(404,'Revision not found.');
        return json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    }
    public function restore(string $id,?string $expected,string $session): array {
        return $this->lock(function()use($id,$expected,$session){
            $e=$this->revision($id);$b=$e['before']===null?null:base64_decode($e['before'],true);
            if($b===false)throw new CmsError(500,'Corrupt revision.');
            return $this->apply($e['path'],$b,$expected,$session,'restore',$e['mode']);
        });
    }
    public function restoreSession(string $point,string $session): array {
        if(!preg_match('/^\d{14}-[a-f0-9]{16}$/D',$point))throw new CmsError(400,'Invalid restore point.');
        return $this->lock(function()use($point,$session){
            $files=glob($this->data.'/history/*.json')?:[];sort($files,SORT_STRING);
            if(count($files)>5000)throw new CmsError(413,'Too many revisions for a session restore. Restore files individually.');
            $groups=[];$latest=[];
            foreach($files as $f){
                $e=json_decode((string)file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
                $latest[$e['path']]=$e['id'];
                if($e['session']!==$point)continue;
                if(!isset($groups[$e['path']]))$groups[$e['path']]=['first'=>$e,'last'=>$e];
                else $groups[$e['path']]['last']=$e;
            }
            if(!$groups)throw new CmsError(404,'Restore point not found.');
            if(count($groups)>100)throw new CmsError(413,'Restore at most 100 files at once.');
            $plan=[];$total=0;
            foreach($groups as $path=>$g){
                $current=$this->bytes($this->file($path,true));
                if($latest[$path]!==$g['last']['id']||$this->digest($current)!==$g['last']['after_sha'])throw new CmsError(409,'A later change exists: '.$path.'. Restore files individually.');
                $before=$g['first']['before']===null?null:base64_decode($g['first']['before'],true);
                if($before===false)throw new CmsError(500,'Corrupt restore point.');
                $total+=strlen($current??'')+strlen($before??'');
                if($total>33554432)throw new CmsError(413,'Restore is too large. Restore files individually.');
                $plan[]=['path'=>$path,'before'=>$before,'current'=>$current,'mode'=>$g['first']['mode'],'current_mode'=>file_exists($this->file($path,true))?(fileperms($this->file($path,true))&0777):0644];
            }
            $done=[];
            try{
                foreach($plan as $x){
                    $this->apply($x['path'],$x['before'],$this->digest($x['current']),$session,'restore-session',$x['mode']);
                    $done[]=$x;
                }
            }catch(Throwable $e){
                foreach(array_reverse($done) as $x){
                    try{$this->apply($x['path'],$x['current'],$this->digest($x['before']),$session,'restore-recovery',$x['current_mode']);}
                    catch(Throwable){throw new CmsError(500,'Restore interrupted. Revision history retained; inspect files before retrying.');}
                }
                throw $e;
            }
            return ['restored'=>count($done)];
        });
    }
}
