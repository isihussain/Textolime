<?php
declare(strict_types=1);
require __DIR__.'/../cms/lib/Store.php';
require __DIR__.'/../cms/lib/Updates.php';
$n=0;
function check(string $name,bool $ok):void{global $n;if(!$ok)throw new RuntimeException($name);++$n;echo "PASS $name\n";}
function release(string $tag,bool $pre=false,bool $draft=false):array{return ['tag_name'=>$tag,'prerelease'=>$pre,'draft'=>$draft,'html_url'=>'https://untrusted.invalid/path'];}
$metadata=json_encode([release('v1.0.0'),release('v2.0.0-beta.2',true),release('v9.0.0',false,true),release('v3.0.0-rc.1',true),release('v2.1.0'),release('v10.0.0/evil'),release('v10.0.0-beta.1',false)]);
check('stable skips drafts, invalid tags and prereleases',Updates::select($metadata,'1.0.0')==='v2.1.0');
check('beta finds newest compatible release',Updates::select($metadata)==='v3.0.0-rc.1');
check('beta accepts stable successor',Updates::select(json_encode([release('v2.0.0-beta.1',true),release('v2.0.0')]))==='v2.0.0');
check('numeric beta ordering',Updates::select(json_encode([release('v2.0.0-beta.9',true),release('v2.0.0-beta.10',true)]))==='v2.0.0-beta.10');
check('empty list has no release',Updates::select('[]')===null);
try{Updates::select('{"message":"rate limited"}');check('invalid metadata rejected',false);}catch(RuntimeException){check('invalid metadata rejected',true);}
$dir=sys_get_temp_dir().'/textolime-update-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
 $nCalls=0;$up=function() use(&$nCalls){$nCalls++;return json_encode([release('v2.1.0-beta.3',true)]);};
 $error=function()use(&$nCalls){$nCalls++;throw new RuntimeException('offline');};
 $r=Updates::check($dir,false,$up,10000);check('disabled flag prevents all outbound checks',$r['state']==='disabled'&&$nCalls===0&&!is_file($dir.'/release-check.json'));
 $r=Updates::check($dir,true,$up,10000);check('new version notification',$r['available']&&$r['url']==='https://github.com/isihussain/Textolime/releases/tag/v2.1.0-beta.3'&&$nCalls===1);
 check('cache held privately', (fileperms($dir.'/release-check.json')&0777)===0600);
 $r=Updates::check($dir,true,$error,10001);check('successful check cached',$r['state']==='available'&&$nCalls===1);
 $r=Updates::check($dir,true,$error,53201);check('offline error retains last verified result clearly',$r['state']==='unavailable'&&$r['available']&&$nCalls===2&&$r['checked']===10000);
 $r=Updates::check($dir,true,$up,53202);check('failed requests back off',$r['state']==='unavailable'&&$nCalls===2);
 $r=Updates::check($dir,true,fn()=>json_encode([release('v2.1.0-beta.2',true)]),54102);check('same release no update',$r['state']==='current'&&!$r['available']&&$r['url']===null);
 $r=Updates::check($dir,true,fn()=>json_encode([release('v1.0.0')]),97303);check('older release no downgrade',$r['state']==='current'&&!$r['available']);
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
echo "$n checks passed\n";
