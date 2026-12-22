<?php
declare(strict_types=1);
$root=sys_get_temp_dir().'/vcard-login-limit-'.bin2hex(random_bytes(6));
mkdir($root.'/public/includes',0700,true);mkdir($root.'/data',0700,true);
copy(__DIR__.'/../public/includes/functions.php',$root.'/public/includes/functions.php');
register_shutdown_function(static function() use($root):void {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $p) $p->isDir()?rmdir($p->getPathname()):unlink($p->getPathname());
    rmdir($root);
});
require $root.'/public/includes/functions.php';
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
for($i=0;$i<20;$i++)check(reserve_admin_login_attempt('192.0.2.1',1000)===0,'Normal attempts allowed');
check(reserve_admin_login_attempt('192.0.2.1',1000)===900,'Excess attempts blocked with bounded retry');
check(reserve_admin_login_attempt('192.0.2.2',1000)===0,'Independent address not blocked');
check(reserve_admin_login_attempt('192.0.2.1',1900)===0,'Expired bucket resets');
$rows=load_json('login-attempts.json',[]);
check(count($rows)===1,'Expired entries pruned');
$rows=[];for($i=0;$i<5000;$i++)$rows[hash('sha256','entry'.$i)]=['attempts'=>1,'expires'=>3000];
save_json('login-attempts.json',$rows);
check(reserve_admin_login_attempt('192.0.2.3',2000)===60,'Storage growth remains bounded');
echo "Local login rate limiting, expiry and storage bounds passed.\n";
