<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/portal-sso.php';
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);exit;}
$c=portal_sso_config();
$body=file_get_contents('php://input',false,null,0,16385);
try{
    portal_sso_notification($c,$_SERVER['HTTP_X_PORTAL_NOTIFY']??null,$body);
}catch(DomainException $e){http_response_code(403);exit;}
http_response_code(202);header('Content-Length: 0');
// Acknowledge before pulling from SSO: the notifying PHP worker must be free.
if(function_exists('fastcgi_finish_request')){
    fastcgi_finish_request();
    portal_sso_refresh_accounts(true);
}
// Other server APIs process the durable pending notice on the next visit/cron.
