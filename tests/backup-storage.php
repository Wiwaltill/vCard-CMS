<?php
declare(strict_types=1);
$root=sys_get_temp_dir().'/vcard-backup-read-'.bin2hex(random_bytes(6));mkdir($root.'/public/includes',0700,true);mkdir($root.'/data');
copy(__DIR__.'/../public/includes/functions.php',$root.'/public/includes/functions.php');require $root.'/public/includes/functions.php';
try{
 if(list_backup_zips()!==[]||backup_file_path('backup-20260101-120000.zip')!==''||is_dir($root.'/data/backups'))throw new RuntimeException('Read-only backup access created a directory.');
 echo "PASS backup listing and missing download do not create backup storage\n";
}finally{
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $p)$p->isDir()?rmdir($p->getPathname()):unlink($p->getPathname());rmdir($root);
}
