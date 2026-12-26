<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/includes/saml/SamlSp.php';
PortalSuiteSaml\SamlSp::bridge();
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/portal-sso.php';
require_installed(); start_admin_session();
header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) { header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed.'); }
if($_SERVER['REQUEST_METHOD']==='GET')unset($_SESSION['portal_signed_out']);
$c = portal_sso_config();
try {
    if (!portal_sso_enabled($c)) throw new DomainException('Die Portalanmeldung ist nicht aktiviert oder HTTPS/cURL ist nicht verfügbar.');
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $reply=portal_sso_http($c,$c['endpoints']['connection'],[]);
        if(($reply['issuer']??null)!==$c['portal_url'] || ($reply['client_id']??null)!==$c['client_id'])throw new DomainException('Die Kopplung wurde nicht bestätigt.');
        $return=$_SESSION['portal_return_to']??'/admin';unset($_SESSION['portal_return_to']);
        header('Location: '.PortalSuiteSaml\SamlSp::begin($c['portal_url'],portal_sso_callback_url(),$reply['saml']??[],portal_sso_fingerprint($c),$return),true,303);exit;
    }
    $claim=PortalSuiteSaml\SamlSp::consume(portal_sso_fingerprint($c));
    $endpoint=portal_sso_query($c['portal_url'],['api'=>'v1/saml-session']);
    $identity=PortalSuiteSaml\SamlSp::identity($claim,portal_sso_http($c,$endpoint,['code'=>$claim['code'],'sub'=>$claim['sub']]),$c['portal_url']);
    $accounts=portal_sso_accounts($c,portal_sso_http($c,$c['endpoints']['accounts'],[]));
    $c=portal_sso_sync_accounts($c,$accounts);
    $sub=portal_sso_identity($c,$identity);
    if(!in_array($sub,array_column($accounts,'sub'),true))throw new DomainException('Dieses Konto ist nicht freigegeben.');
    $tokens = load_json('remember.json',[]); $old = $_COOKIE['vcard_remember'] ?? '';
    if (is_string($old)) unset($tokens[hash('sha256',$old)]);
    save_json('remember.json',$tokens); remember_cookie('',time()-3600);
    portal_sso_forget_avatar();
    session_regenerate_id(true);
    $_SESSION = ['portal_saml'=>$_SESSION['portal_saml']??[], 'csrf'=>bin2hex(random_bytes(32)), 'portal_auth'=>['sub'=>$sub,'connection'=>portal_sso_fingerprint($c),'expires'=>time()+8*3600,'checked'=>time()]];
    $name=$identity['name']??null;
    if(is_string($name))$_SESSION['portal_auth']['name']=mb_substr($name,0,150);
    foreach(['username'=>128,'email'=>254] as $field=>$limit)if(is_string($identity[$field]??null))$_SESSION['portal_auth'][$field]=mb_substr($identity[$field],0,$limit);
    $ticket=portal_sso_ticket($c,$identity);
    if($ticket)$_SESSION['portal_auth']['services']=$ticket;
    header('Location: '.PortalSuiteSaml\SamlSp::returnTarget($claim['return_to'],'/admin')); exit;
} catch (DomainException $e) { $_SESSION['portal_error']=$e->getMessage(); }
catch (Throwable $e) { $_SESSION['portal_error']='Die Portalanmeldung ist derzeit nicht verfügbar. Bitte die Verbindung prüfen und erneut versuchen.'; }
header('Location: /admin/login'); exit;
