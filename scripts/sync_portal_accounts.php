<?php
// Optional hosting cron: php scripts/sync_portal_accounts.php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../public/includes/functions.php';
require_once __DIR__.'/../public/includes/portal-sso.php';
$lock=fopen(data_path('.storage.lock'),'c');
if(!$lock||!flock($lock,LOCK_EX)){fwrite(STDERR,"Storage unavailable.\n");exit(1);}
try{
    $c=portal_sso_config();
    if(!$c||empty($c['enabled'])||!portal_sso_supported()){fwrite(STDERR,"Portal synchronization is not configured or cURL is unavailable.\n");exit(1);}
    $count=portal_sso_refresh_accounts(true);
    $state=load_json_file_path(data_path('portal-sync.json'),[]);
    if(($state['status']??'')!=='ok'){fwrite(STDERR,"Portal synchronization failed; existing cards remain unchanged.\n");exit(1);}
    echo $count." new portal assignments synchronized.\n";
}finally{flock($lock,LOCK_UN);fclose($lock);}
