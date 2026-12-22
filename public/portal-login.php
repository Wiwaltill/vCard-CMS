<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/portal-sso.php';
require_installed(); start_admin_session();
header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); http_response_code(405); exit('Method not allowed.'); }
$c = portal_sso_config();
try {
    if (!portal_sso_enabled($c)) throw new DomainException('Die Portalanmeldung ist nicht aktiviert oder HTTPS/cURL ist nicht verfügbar.');
    if (!isset($_GET['state']) && !isset($_GET['code']) && !isset($_GET['error'])) {
        $pending = portal_sso_pending($c);
        $_SESSION['portal_pending'] = array_filter($_SESSION['portal_pending'] ?? [], static fn($p)=>($p['expires'] ?? 0)>time());
        if (count($_SESSION['portal_pending']) >= 5) array_shift($_SESSION['portal_pending']);
        $_SESSION['portal_pending'][$pending['state']] = $pending;
        header('Location: '.portal_sso_query(portal_sso_endpoint($c,$c['endpoints']['authorization']), ['client_id'=>$c['client_id'], 'state'=>$pending['state'], 'challenge'=>hash('sha256',$pending['verifier'])]),true,303); exit;
    }
    $grant = portal_sso_consume($c,$_GET['state'] ?? null,$_GET['code'] ?? null);
    $identity=null;
    $sub = portal_sso_exchange($c,$grant,null,$identity);
    $tokens = load_json('remember.json',[]); $old = $_COOKIE['vcard_remember'] ?? '';
    if (is_string($old)) unset($tokens[hash('sha256',$old)]);
    save_json('remember.json',$tokens); remember_cookie('',time()-3600);
    portal_sso_forget_avatar();
    session_regenerate_id(true);
    $_SESSION = ['csrf'=>bin2hex(random_bytes(32)), 'portal_auth'=>['sub'=>$sub,'connection'=>portal_sso_fingerprint($c),'expires'=>time()+8*3600,'checked'=>time()]];
    $name=$identity['name']??null;
    if(is_string($name))$_SESSION['portal_auth']['name']=mb_substr($name,0,150);
    $ticket=portal_sso_ticket($c,$identity);
    if($ticket)$_SESSION['portal_auth']['services']=$ticket;
    header('Location: /admin'); exit;
} catch (DomainException $e) { $_SESSION['portal_error']=$e->getMessage(); }
catch (Throwable $e) { $_SESSION['portal_error']='Die Portalanmeldung ist derzeit nicht verfügbar. Bitte den lokalen Login nutzen.'; }
header('Location: /admin/login'); exit;
