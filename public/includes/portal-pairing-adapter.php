<?php
declare(strict_types=1);
require_once __DIR__.'/portal-pairing/Wizard.php';

$_SESSION['csrf']??=bin2hex(random_bytes(32));
$pairOld=portal_sso_config();$pairBase=substr(portal_sso_callback_url(),0,-strlen('/portal-login'));
PortalSuitePairing\Wizard::handle([
 'admin'=>account_is_admin(),'actor'=>(string)($_SESSION['portal_auth']['sub']??$_SESSION['admin_fingerprint']??''),'csrf'=>$_SESSION['csrf'],'csrf_name'=>'csrf_token',
 'application'=>'vcard-cms','name'=>'vCard CMS','start'=>$pairBase.'/','callback'=>portal_sso_callback_url(),
 'return'=>'settings.php#settings-portal','return_absolute'=>$pairBase.'/admin/settings.php','team'=>'portal.php','script'=>'../assets/js/portal-pairing.js',
 'current'=>$pairOld?['issuer'=>$pairOld['portal_url'],'client_id'=>$pairOld['client_id'],'key'=>$pairOld['key']]:null,
 'save'=>static function(array $c):void{portal_sso_save(['portal_url'=>$c['issuer'],'portal_client'=>$c['client_id'],'portal_key'=>$c['key'],'portal_branding'=>'1'],null,true);}
]);
