<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==3){fwrite(STDERR,"Usage: php bin/install.php /absolute/site/editor /absolute/private/storage\nPassword is read from stdin.\n");exit(1);}
$editor=realpath($argv[1]);$parent=realpath(dirname($argv[2]));$data=$parent===false?'':$parent.'/'.basename($argv[2]);
if(!$editor || !is_file($editor.'/index.php') || !$data || file_exists($data) || is_link($data) || file_exists($editor.'/local.php')){fwrite(STDERR,"Invalid or already configured paths.\n");exit(1);}
$root=dirname($editor);
if($data===$root || str_starts_with($data,$root.'/')){fwrite(STDERR,"Storage must be outside website root.\n");exit(1);}
$password=rtrim((string)fgets(STDIN),"\r\n");
if(strlen($password)<14 || strlen($password)>72){fwrite(STDERR,"Use a password of 14 to 72 bytes.\n");exit(1);}
umask(0077);
if(!mkdir($data,0700)||!mkdir($data.'/history',0700)||!mkdir($data.'/sessions',0700)){fwrite(STDERR,"Cannot initialize private storage.\n");exit(1);}
$hash=password_hash($password,PASSWORD_DEFAULT);unset($password);
$config=['password_hash'=>$hash,'created'=>gmdate('c')];
if(file_put_contents($data.'/auth.json',json_encode($config,JSON_THROW_ON_ERROR),LOCK_EX)===false){exit(1);}
$local="<?php\nreturn ".var_export(['root'=>$root,'storage'=>$data],true).";\n";
if(file_put_contents($editor.'/local.php',$local,LOCK_EX)===false){exit(1);}
chmod($editor.'/local.php',0600);
echo "Installed. Keep private storage outside document root, set ownership for your web server and enable HTTPS.\n";
