<?php
// Isolated portal contract tests; no live portal requests or real credentials.
$fixture=sys_get_temp_dir().'/vcard-sso-'.bin2hex(random_bytes(6));
mkdir($fixture.'/public/includes',0700,true); mkdir($fixture.'/data',0700,true); mkdir($fixture.'/public/uploads',0700,true);
foreach(['functions.php','portal-sso.php'] as $name) copy(__DIR__.'/../public/includes/'.$name,$fixture.'/public/includes/'.$name);
foreach(['config.sample.json','contacts.sample.json'] as $name) copy(__DIR__.'/../data/'.$name,$fixture.'/data/'.$name);
require $fixture.'/public/includes/functions.php'; require $fixture.'/public/includes/portal-sso.php';
if (!function_exists('curl_init')) { function curl_init() { throw new RuntimeException('Unexpected network request in offline test.'); } }
$checks=0;
function sso_check(bool $ok,string $why): void { global $checks; $checks++; if(!$ok)throw new RuntimeException($why); }
function sso_reject(callable $fn,string $why): void { try{$fn();}catch(Throwable $e){sso_check(true,$why);return;}sso_check(false,$why); }
function sso_clean(string $path): void { if(is_dir($path)){foreach(new FilesystemIterator($path) as $p)sso_clean($p->getPathname());rmdir($path);}else unlink($path); }
try {
$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='cards.example.test'; $_SESSION=[];
$url='https://portal.example.test/sub/index.php?tenant=example';
$client=str_repeat('a',64); $key=str_repeat('b',64);
$input=['portal_url'=>$url,'portal_client'=>$client,'portal_key'=>$key];
$transport=static function($c,$endpoint,$data) {
    parse_str(parse_url($endpoint,PHP_URL_QUERY),$query);
    if(($query['api']??'')==='v1') {
        $reply=['version'=>1,'issuer'=>$c['portal_url'],'authorization_endpoint'=>$c['portal_url']];
        foreach(['connection','exchange','accounts','services','avatar'] as $action)$reply[$action.'_endpoint']=portal_sso_query($c['portal_url'],['api'=>'v1/'.$action]);
        return $reply;
    }
    if(($query['api']??'')==='v1/connection')return ['version'=>1,'issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'redirect_uri'=>portal_sso_callback_url(),'launch_uri'=>$data['launch_uri']??null];
    if(($query['api']??'')==='v1/services')return ['issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'services'=>[]];
    if(($query['api']??'')==='v1/exchange')return ['iss'=>$c['portal_url'],'sub'=>'person-1','name'=>'Changed display name'];
    return ['issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'accounts'=>[['sub'=>'person-1','name'=>'Test user'],['sub'=>'person-2','name'=>'Other user']]];
};
portal_sso_save($input,$transport); $c=portal_sso_config();
sso_check(!$c['enabled'] && !$c['admins'],'Initial connection granted admin rights');
sso_check(str_contains($c['endpoints']['exchange'],'tenant=example') && str_contains($c['endpoints']['exchange'],'api=v1%2Fexchange'),'Discovery discarded existing parameters');
sso_reject(fn()=>portal_sso_endpoint($c,'https://evil.example.test/sub/index.php?tenant=example'),'Endpoint allowed external host');
sso_reject(fn()=>portal_sso_endpoint($c,'https://portal.example.test/other.php?tenant=example'),'Endpoint allowed other portal instance');
sso_reject(fn()=>portal_sso_endpoint($c,'https://portal.example.test/sub/index.php?tenant=other'),'Endpoint allowed other tenant');
foreach(['http://portal.example.test/','https://127.0.0.1/','https://user:pass@portal.example.test/','https://portal.example.test:8443/','https://portal.example.test/#bad'] as $bad)sso_reject(fn()=>portal_sso_url($bad),'Unsafe portal URL accepted');
sso_reject(fn()=>portal_sso_discovery($c,['version'=>1,'issuer'=>'https://evil.example.test/']),'Wrong issuer accepted');
portal_sso_save($input+['portal_admins'=>['person-1'],'portal_enabled'=>'1'],$transport); $c=portal_sso_config();
sso_check($c['enabled'] && $c['admins']===['person-1'],'Explicit mapping failed');
sso_check(portal_sso_identity($c,['iss'=>$url,'sub'=>'person-1','name'=>'Renamed'])==='person-1','Identity depends on display name');
sso_reject(fn()=>portal_sso_identity($c,['iss'=>$url,'sub'=>'person-2']),'Unmapped portal account gained admin');
sso_reject(fn()=>portal_sso_identity($c,['iss'=>'https://evil.example.test','sub'=>'person-1']),'Issuer substitution accepted');
$before=get_config()['portal_sso'];
sso_reject(fn()=>portal_sso_save($input+['portal_admins'=>['not-released'],'portal_enabled'=>'1'],$transport),'Unreleased account could be mapped');
sso_check(get_config()['portal_sso']===$before,'Failed save altered connection');
$blank=$input; $blank['portal_key']=''; portal_sso_save($blank+['portal_admins'=>['person-1'],'portal_enabled'=>'1'],$transport);
sso_check(portal_sso_config()['key']===$key,'Empty secret field lost stored key');
$p1=portal_sso_pending($c); $p2=portal_sso_pending($c); $_SESSION['portal_pending']=[$p1['state']=>$p1,$p2['state']=>$p2];
$grant=portal_sso_consume($c,$p1['state'],str_repeat('c',64));
sso_check($grant['verifier']===$p1['verifier'] && isset($_SESSION['portal_pending'][$p2['state']]),'Parallel login states not isolated');
sso_reject(fn()=>portal_sso_consume($c,$p1['state'],str_repeat('c',64)),'State replay accepted');
sso_reject(fn()=>portal_sso_consume($c,str_repeat('f',64),str_repeat('c',64)),'Unknown state accepted');
$p2['expires']=time()-1; $_SESSION['portal_pending'][$p2['state']]=$p2;
sso_reject(fn()=>portal_sso_consume($c,$p2['state'],str_repeat('c',64)),'Expired state accepted');
$p=portal_sso_pending($c); $_SESSION['portal_pending'][$p['state']]=$p; $rotated=$c; $rotated['key']=str_repeat('d',64);
sso_reject(fn()=>portal_sso_consume($rotated,$p['state'],str_repeat('c',64)),'Key rotation did not invalidate login state');
sso_check(portal_sso_exchange($c,$grant,$transport)==='person-1','Code exchange failed');
$noAccounts=static fn($cfg,$endpoint,$data)=>str_contains($endpoint,'accounts')?['issuer'=>$cfg['portal_url'],'client_id'=>$cfg['client_id'],'accounts'=>[]]:['iss'=>$cfg['portal_url'],'sub'=>'person-1'];
sso_reject(fn()=>portal_sso_exchange($c,$grant,$noAccounts),'Revoked account could log in');
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($c),'expires'=>time()+100,'checked'=>0,'services'=>['ticket'=>(time()+600).'.'.str_repeat('e',64),'expires'=>time()+600]];
sso_check(portal_sso_session($c,$transport),'Valid portal session rejected');
sso_check(!portal_sso_session($rotated,$transport),'Key rotation retained session');
$_SESSION['portal_auth']['checked']=0;
sso_check(!portal_sso_session($c,$noAccounts),'Revoked account retained session');
$offline=static function(){throw new RuntimeException('Offline');};
sso_check(!portal_sso_session($c,$offline),'Portal outage granted access');
$c['enabled']=false; sso_check(!portal_sso_session($c,$transport),'Disabled SSO retained session');
$_SERVER['HTTP_HOST']='127.0.0.1:8080'; sso_check(portal_sso_callback_url()==='https://127.0.0.1:8080/portal-login','Local setup page cannot display callback');
$_SERVER['HTTP_HOST']='cards.example.test';
$reconnected=$c; $reconnected['enabled']=true; $reconnected['generation']=bin2hex(random_bytes(32));
sso_check(!portal_sso_session($reconnected,$transport),'Reconnection retained old SSO session');
sso_check(valid_backup_config(get_config()),'SSO config broke existing data backup format');

sso_check(portal_header_text('#ffffff')==='#000000'&&portal_header_text('#000000')==='#ffffff','Header text has insufficient contrast');
// Portal presentation must not overwrite local fallback settings or leak service grants.
$c=portal_sso_config(); $c['enabled']=true; $c['use_branding']=true;
$c['endpoints']['services']=portal_sso_query($url,['api'=>'v1/services']);
$raw=get_config(); $raw['company_name']='Local company'; $raw['company_color']='#112233'; $raw['company_logo']='';
$raw['portal_sso']=json_encode($c);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jeb8AAAAASUVORK5CYII=');
$brandRequest=static fn($cfg,$endpoint,$data)=>['version'=>1,'issuer'=>$cfg['portal_url'],'client_id'=>$cfg['client_id'],'redirect_uri'=>portal_sso_callback_url(),'branding'=>['company_name'=>'Portal company','primary_color'=>'#123ABC','header_color'=>'#334455','theme'=>'dark','logo_url'=>'https://portal.example.test/sub/brand-logo.php']];
$display=portal_display_config($raw,$brandRequest,static fn($cfg,$url)=>$png);
sso_check($display['company_color']==='#123abc'&&$display['header_color']==='#334455'&&$display['theme_mode']==='dark','Portal colors or theme missing');
sso_check($display['company_name']==='Portal company'&&$raw['company_name']==='Local company','Branding overwrote local fallback');
sso_check(str_starts_with($display['company_logo'],'/uploads/portal-logo-')&&is_file($fixture.'/public'.$display['company_logo']),'Portal logo not cached locally');
sso_reject(fn()=>portal_sso_store_logo('<svg onload="alert(1)"></svg>'),'Executable logo accepted');
sso_reject(fn()=>portal_sso_logo_url($c,'https://evil.example.test/logo.png'),'Logo from different issuer accepted');
$invalid=portal_sso_branding($c,['primary_color'=>'red;display:none','logo_url'=>'javascript:alert(1)']);
sso_check(!isset($invalid['primary_color'])&&empty($invalid['logo_url']),'Unsafe portal branding accepted');
$cache=load_json_file_path(data_path('portal-branding.json')); $cache['checked']=0; save_json('portal-branding.json',$cache);
$fallback=portal_display_config($raw,$offline);
sso_check($fallback['company_logo']===$display['company_logo']&&$fallback['company_color']===$display['company_color'],'Portal outage lost cached design');
$off=$c; $off['use_branding']=false; $local=$raw; $local['portal_sso']=json_encode($off);
sso_check(portal_display_config($local)['company_color']==='#112233','Disabling branding did not restore local color');
$ticketText=(time()+300).'.'.str_repeat('e',64);
$identity=['iss'=>$url,'sub'=>'person-1','services_ticket'=>$ticketText,'services_expires'=>time()+300];
$ticket=portal_sso_ticket($c,$identity);
sso_check($ticket!==null&&$ticket['ticket']===$ticketText,'Valid service ticket rejected');
sso_check(portal_sso_ticket($c,array_replace($identity,['services_ticket'=>'invalid']))===null,'Invalid service ticket accepted');
sso_check(portal_sso_ticket($c,array_replace($identity,['services_expires'=>time()-1]))===null,'Expired service ticket accepted');
$links=portal_sso_service_reply($c,['issuer'=>$url,'client_id'=>$client,'services'=>[['name'=>'Cloud','url'=>'https://cloud.example.test/','icon'=>'cloud'],['name'=>'Bad','url'=>'javascript:alert(1)'],['name'=>'Credentials','url'=>'https://user:pass@cloud.example.test/']]]);
sso_check(count($links)===1&&$links[0]['icon']==='cloud','Unsafe service URLs not filtered');
$launchPrefix=$url.(str_contains($url,'?')?'&':'?').'launch=';
$launchReply=['issuer'=>$url,'client_id'=>$client,'services'=>[['name'=>'Tool','url'=>'https://tool.example.org/admin','launch_url'=>$launchPrefix.'client%3Aexample']]];
sso_check((portal_sso_service_reply($c,$launchReply))[0]['url']===$launchPrefix.'client%3Aexample','Service menu uses portal transition');
foreach (['https://other.example.org/?launch=client%3Aexample',$launchPrefix.'client%3Aexample&url=https://other.example.org/',$launchPrefix.'client%3Aexample#fragment',$launchPrefix.'client%3Aexample/extra',[],null] as $unsafeLaunch){
    $launchReply['services'][0]['launch_url']=$unsafeLaunch;
    sso_check(portal_sso_service_reply($c,$launchReply)===[],'Untrusted launch endpoint rejected');
}
unset($launchReply['services'][0]['launch_url']);
sso_check((portal_sso_service_reply($c,$launchReply))[0]['url']==='https://tool.example.org/admin','Older portal response remains compatible');
sso_reject(fn()=>portal_sso_service_reply($c,['issuer'=>'https://evil.example.test/','client_id'=>$client,'services'=>[]]),'Unconfirmed service list accepted');
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($c),'expires'=>time()+300,'services'=>$ticket];
$menuRequest=static fn($cfg,$endpoint,$data)=>['issuer'=>$cfg['portal_url'],'client_id'=>$cfg['client_id'],'services'=>[['name'=>'Cloud','url'=>'https://cloud.example.test/']]];
$menu=portal_sso_menu($c,$menuRequest); sso_check(count($menu['links'])===1&&$menu['status']==='ok','Service menu not loaded');
sso_check(portal_sso_menu($c,$offline)['links']===$menu['links'],'Service list cache not used');
$_SESSION['portal_auth']['services_menu']['checked']=0;
sso_check(portal_sso_menu($c,$offline)['links']===[],'Outage exposed stale services');
$_SESSION['portal_auth']['services']['expires']=time()-1;
sso_check(portal_sso_menu($c,$menuRequest)['status']==='login','Expired service ticket exposed menu');

// Avatar API replies are private and bound to the exact portal account.
$c['endpoints']['avatar']=portal_sso_query($url,['api'=>'v1/avatar']);
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($c),'expires'=>time()+600,'services'=>['ticket'=>$ticketText,'expires'=>time()+600]];
$avatarReply=['issuer'=>$url,'client_id'=>$client,'sub'=>'person-1','avatar'=>['type'=>'image/png','data'=>base64_encode($png)]];
$avatarRequest=static fn($cfg,$endpoint,$data)=>$avatarReply;
$avatar=portal_sso_avatar($c,$avatarRequest);
sso_check($avatar!==null&&is_file($avatar['path'])&&str_contains($avatar['path'],'/data/portal-avatars/'),'Avatar not stored privately');
sso_check(file_get_contents($avatar['path'])===$png&&$avatar['type']==='image/png','Avatar contents changed');
sso_check(portal_sso_avatar($c,$offline)['path']===$avatar['path'],'Avatar cache not used');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['sub'=>'person-2'])),'Another account avatar accepted');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['issuer'=>'https://evil.example.test/'])),'Foreign issuer avatar accepted');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['client_id'=>str_repeat('f',64)])),'Other client avatar accepted');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['avatar'=>['type'=>'image/jpeg','data'=>base64_encode($png)]])),'Avatar MIME mismatch accepted');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['avatar'=>['type'=>'image/png','data'=>'not-base64!']])),'Invalid avatar base64 accepted');
sso_reject(fn()=>portal_sso_avatar_reply($c,'person-1',array_replace($avatarReply,['avatar'=>['type'=>'image/svg+xml','data'=>base64_encode('<svg onload="alert(1)"></svg>')]])),'Executable avatar accepted');
sso_reject(fn()=>portal_sso_avatar_file('../config.json'),'Avatar path traversal accepted');
$_SESSION['portal_auth']['services']['expires']=time()-1;
sso_check(portal_sso_avatar($c,$avatarRequest)===null,'Expired ticket returned cached avatar');
$_SESSION['portal_auth']['services']['expires']=time()+600;
$_SESSION['portal_auth']['avatar']['checked']=0;
sso_check(portal_sso_avatar($c,$offline)===null,'Avatar fetch failure granted stale image');
$_SESSION['portal_auth']['avatar']['checked']=0;
$removed=static fn()=>array_replace($avatarReply,['avatar'=>null]);
sso_check(portal_sso_avatar($c,$removed)===null&&!is_file($avatar['path']),'Removed portal avatar retained');
$_SESSION['portal_auth']['avatar']['checked']=0;portal_sso_avatar($c,$avatarRequest);
portal_sso_forget_avatar();sso_check(!is_file($avatar['path'])&&!isset($_SESSION['portal_auth']['avatar']),'Logout retained cached avatar');

// App roles are explicit, independent of portal service grants.
save_contacts([['id'=>'aa','vorname'=>'Admin card'],['id'=>'bb','vorname'=>'User card']]);
$roleInput=$input+['portal_roles'=>['person-1'=>'admin','person-2'=>'user'],'portal_cards'=>['person-2'=>'bb'],'portal_enabled'=>'1'];
portal_sso_save($roleInput,$transport); $roles=portal_sso_config();
sso_check(portal_sso_assignment($roles,'person-1')['role']==='admin','Admin role missing');
sso_check(portal_sso_assignment($roles,'person-2')===['role'=>'user','card_id'=>'bb'],'User card assignment missing');
sso_check(portal_sso_assignment($roles,'other')===null,'Unknown portal identity assigned a role');
sso_check(portal_sso_identity($roles,['iss'=>$url,'sub'=>'person-2'])==='person-2','Mapped user cannot authenticate');
$_SESSION['portal_auth']=['sub'=>'person-2','connection'=>portal_sso_fingerprint($roles),'expires'=>time()+600];
sso_check(portal_sso_ticket($roles,['iss'=>$url,'sub'=>'person-2','services_ticket'=>$ticketText,'services_expires'=>time()+300])!==null,'User role lost its own portal service ticket');
sso_check(!account_is_admin()&&can_edit_contact('bb')&&!can_edit_contact('aa')&&!can_edit_contact(''),'User authorization is not limited to assigned card');
$changed=$roles; $changed['members'][1]['card_id']='aa'; $cfg=get_config();$cfg['portal_sso']=json_encode($changed);save_json('config.json',$cfg);
sso_check(current_access()===null,'Old session retained permissions after card reassignment');
$cfg['portal_sso']=json_encode($roles);save_json('config.json',$cfg);
$_SESSION['portal_auth']['sub']='person-1';
sso_check(account_is_admin()&&can_edit_contact('aa')&&can_edit_contact('bb'),'Admin lost full card access');
$bad=$roleInput;$bad['portal_cards']['person-2']='missing';sso_reject(fn()=>portal_sso_save($bad,$transport),'Nonexistent card could be assigned');
trash_contact('bb');sso_reject(fn()=>portal_sso_save($roleInput,$transport),'Trashed card could be assigned');restore_trashed_contact('bb');
$bad=$roleInput;$bad['portal_cards']['person-2']='';portal_sso_save($bad,$transport);sso_check(portal_sso_assignment(portal_sso_config(),'person-2')['card_id']!=='','Automatic draft not assigned for user without card');
$bad=$roleInput;$bad['portal_roles']['person-2']='superadmin';sso_reject(fn()=>portal_sso_save($bad,$transport),'Unknown role accepted');
$legacy=$roles;unset($legacy['members']);sso_check(portal_sso_assignment($legacy,'person-1')['role']==='admin','Existing SSO administrator lost privileges');
unset($_SESSION['portal_auth']);
$onlyUser=$roleInput;$onlyUser['portal_roles']['person-1']='';
sso_reject(fn()=>portal_sso_save($onlyUser,$transport),'Last available SSO administrator could be removed');
sso_check(portal_sso_assignment(portal_sso_config(),'person-1')['role']==='admin','Rejected last-admin removal changed roles');

// Newly released portal accounts receive one private draft and least-privilege role.
$auto=portal_sso_config();
$accounts=$auto['accounts'];$accounts[]=['sub'=>'new-member','name'=>'Érika von Müller','username'=>'erika.m'];
$auto=portal_sso_sync_accounts($auto,$accounts);
$assignment=portal_sso_assignment($auto,'new-member');
$draftId=$assignment['card_id'];$drafts=load_contacts();
$draft=array_values(array_filter($drafts,static fn($r)=>$r['id']===$draftId))[0];
sso_check($assignment['role']==='user'&&!empty($draft['_draft']),'New SSO account received privileged role or public card');
sso_check($draft['vorname']==='Érika'&&$draft['nachname']==='von Müller'&&$draft['_portal_username']==='erika.m','SSO draft data not transferred');
sso_check($draft['email']===''&&contact_email($draft,get_config())==='','Missing SSO email was invented');
sso_check(!in_array($draftId,array_column(public_contacts(),'id'),true),'Draft exposed by public contact lookup');
$count=count(load_contacts());$auto=portal_sso_sync_accounts($auto,$accounts);
sso_check(count(load_contacts())===$count&&portal_sso_assignment($auto,'new-member')['card_id']===$draftId,'Repeated sync duplicated draft');
foreach($drafts as &$record)if($record['id']===$draftId)$record['vorname']='Manually edited';unset($record);save_contacts($drafts);
$accounts[count($accounts)-1]['name']='Changed at SSO';$auto=portal_sso_sync_accounts($auto,$accounts);
sso_check(array_values(array_filter(load_contacts(),static fn($r)=>$r['id']===$draftId))[0]['vorname']==='Manually edited','SSO sync overwrote manual edits');
$sameName=$accounts;$sameName[]=['sub'=>'different-person','name'=>'Érika von Müller'];$auto=portal_sso_sync_accounts($auto,$sameName);
sso_check(portal_sso_assignment($auto,'different-person')['card_id']!==$draftId,'Equal names linked different identities');
$blocked=$auto;$blocked['blocked'][]='blocked-person';$beforeBlocked=count(load_contacts());$blockedAccounts=$sameName;$blockedAccounts[]=['sub'=>'blocked-person','name'=>'Blocked'];
$blocked=portal_sso_sync_accounts($blocked,$blockedAccounts);
sso_check(portal_sso_assignment($blocked,'blocked-person')===null&&count(load_contacts())===$beforeBlocked,'Explicitly blocked account was provisioned');
$loginAccounts=$blockedAccounts;$loginAccounts[]=['sub'=>'first-login','name'=>'First Login'];
$loginTransport=static fn($cfg,$endpoint,$data)=>str_contains($endpoint,'accounts')?['issuer'=>$cfg['portal_url'],'client_id'=>$cfg['client_id'],'accounts'=>$loginAccounts]:['iss'=>$cfg['portal_url'],'sub'=>'first-login','name'=>'First Login'];
sso_check(portal_sso_exchange($blocked,$grant,$loginTransport)==='first-login'&&portal_sso_assignment($blocked,'first-login')['role']==='user','First login did not provision released account');
$beforeConfig=get_config()['portal_sso'];$beforeContacts=load_contacts();
portal_sso_refresh_accounts(true,static fn()=>['issuer'=>'https://evil.example.test','client_id'=>$client,'accounts'=>[['sub'=>'evil','name'=>'Evil']]]);
sso_check(get_config()['portal_sso']===$beforeConfig&&load_contacts()===$beforeContacts,'Unconfirmed account list created drafts');
// Provisioning copies the service-granted photo once, with exact identity binding.
$profileAccounts=portal_sso_accounts($c,['issuer'=>$url,'client_id'=>$client,'accounts'=>[
    ['sub'=>'photo-person','name'=>'Display Name','first_name'=>'Exact','last_name'=>'Surname','email'=>'person@example.org','avatar_available'=>1]]]);
$photoCalls=0;
$photoTransport=static function($cfg,$endpoint,$data)use(&$photoCalls,$png,$url,$client){
    $photoCalls++;
    sso_check(str_contains($endpoint,'v1%2Fprofile')&&$data['sub']==='photo-person','Wrong provisioning endpoint or subject');
    return ['issuer'=>$url,'client_id'=>$client,'sub'=>'photo-person','avatar'=>['type'=>'image/png','data'=>base64_encode($png)]];
};
$photoContacts=[];
$photoId=portal_sso_draft($c,$profileAccounts[0],$photoContacts,$photoTransport);
$photoDraft=$photoContacts[0];
sso_check($photoDraft['email']==='person@example.org'&&$photoDraft['vorname']==='Exact'&&$photoDraft['nachname']==='Surname','Structured profile data missing');
sso_check(!empty($photoDraft['_draft'])&&str_starts_with($photoDraft['bild'],'/uploads/sso-'),'Photo draft published or photo missing');
sso_check(file_get_contents($fixture.'/public'.$photoDraft['bild'])===$png,'Copied employee photo differs from validated SSO avatar');
$photoContacts[0]['email']='edited@example.org';$photoContacts[0]['bild']='';
sso_check(portal_sso_draft($c,$profileAccounts[0],$photoContacts,$offline)===$photoId&&$photoCalls===1&&$photoContacts[0]['email']==='edited@example.org'&&$photoContacts[0]['bild']==='','Repeated provisioning replaced manual edits');
$emptyContacts=[];
sso_reject(function()use($c,$profileAccounts,&$emptyContacts,$avatarReply){portal_sso_draft($c,$profileAccounts[0],$emptyContacts,static fn()=>$avatarReply);},'Another subject photo used for draft');
sso_check($emptyContacts===[],'Failed photo fetch left an incomplete draft');
$absentPhoto=static fn()=>['issuer'=>$url,'client_id'=>$client,'sub'=>'photo-person','avatar'=>null];
portal_sso_draft($c,$profileAccounts[0],$emptyContacts,$absentPhoto);
sso_check($emptyContacts[0]['bild']==='','Missing portal photo should leave draft photo empty');
// Legacy administrators survive partially migrated member lists and synchronization.
$legacy=$c;$legacy['admins']=['legacy-admin'];$legacy['members']=[['sub'=>'existing-user','role'=>'user','card_id'=>'bb']];$legacy['accounts']=[];
sso_check(portal_sso_assignment($legacy,'legacy-admin')['role']==='admin','Partial migration lost legacy admin');
$legacyContacts=[];portal_sso_provision($legacy,[['sub'=>'legacy-admin','name'=>'Admin']],$legacyContacts);
sso_check(portal_sso_assignment($legacy,'legacy-admin')['role']==='admin'&&$legacyContacts===[],'Automatic provisioning downgraded legacy admin');
foreach($legacy['members'] as &$legacyMember)if($legacyMember['sub']==='legacy-admin')$legacyMember=['sub'=>'legacy-admin','role'=>'user','card_id'=>'bb'];unset($legacyMember);
sso_check(portal_sso_assignment($legacy,'legacy-admin')['role']==='user','Legacy fallback overrode explicit role change');
$cfg=get_config();$cfg['portal_sso']=json_encode($roles);save_json('config.json',$cfg);
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($roles),'expires'=>time()+600];
$selfDemotion=$roleInput;$selfDemotion['portal_roles']['person-1']='user';$selfDemotion['portal_cards']['person-1']='aa';
sso_reject(fn()=>portal_sso_save($selfDemotion,$transport),'Admin could demote own SSO account');
sso_check(portal_sso_assignment(portal_sso_config(),'person-1')['role']==='admin','Rejected self demotion changed stored admin role');
// Only a service-authenticated, strictly typed portal admin claim grants inherited access.
$claims=portal_sso_accounts($roles,['issuer'=>$url,'client_id'=>$client,'accounts'=>[['sub'=>'person-2','name'=>'User','is_admin'=>1]]]);
$inherited=$roles;$inherited['accounts']=$claims;
sso_check(portal_sso_assignment($inherited,'person-2')['role']==='admin','SSO admin did not receive full access');
sso_check(portal_sso_fingerprint($inherited)!==portal_sso_fingerprint($roles),'SSO role change did not invalidate session');
$inherited['accounts'][0]['is_admin']=false;
sso_check(portal_sso_assignment($inherited,'person-2')===['role'=>'user','card_id'=>'bb'],'Revoked SSO admin retained inherited permissions');
sso_reject(fn()=>portal_sso_accounts($roles,['issuer'=>$url,'client_id'=>$client,'accounts'=>[['sub'=>'person-2','is_admin'=>'false']]]),'Truthy string accepted as SSO admin claim');
sso_reject(fn()=>portal_sso_accounts($roles,['issuer'=>'https://evil.example.test','client_id'=>$client,'accounts'=>[['sub'=>'person-2','is_admin'=>true]]]),'Untrusted issuer granted admin');
sso_check(portal_sso_assignment($roles,'person-2')['role']==='user','Missing admin claim elevated regular user');
// Admins may retain a personal card without restricting their full access.
unset($_SESSION['portal_auth']);
$adminCardInput=$roleInput;$adminCardInput['portal_cards']['person-1']='aa';
portal_sso_save($adminCardInput,$transport);
sso_check(portal_sso_assignment(portal_sso_config(),'person-1')===['role'=>'admin','card_id'=>'aa'],'Admin personal card was discarded');
unset($adminCardInput['portal_cards']['person-1']);portal_sso_save($adminCardInput,$transport);
sso_check(portal_sso_assignment(portal_sso_config(),'person-1')['card_id']==='aa','Missing form field cleared admin card assignment');
$launchSent=false;
$launchTransport=static function($cfg,$endpoint,$data)use($transport,&$launchSent){
    $reply=$transport($cfg,$endpoint,$data);
    if(str_contains($endpoint,'v1%2Fconnection')){
        $launchSent=($data['launch_uri']??null)===str_replace('/portal-login','/admin',portal_sso_callback_url())&&($data['application_id']??null)==='vcard-cms';
        $reply['launch_uri']=str_replace('/portal-login','/admin',portal_sso_callback_url());
    }
    return $reply;
};
portal_sso_save($roleInput,$launchTransport);
sso_check($launchSent,'CMS did not register SSO tile launch entry');
// Save as the logged-in SSO admin, including the header/avatar state immediately afterwards.
$adminTransport=static function($cfg,$endpoint,$data)use($transport){
    $reply=$transport($cfg,$endpoint,$data);
    parse_str(parse_url($endpoint,PHP_URL_QUERY),$query);
    if(($query['api']??'')==='v1')foreach(['avatar','services'] as $action)$reply[$action.'_endpoint']=portal_sso_query($cfg['portal_url'],['api'=>'v1/'.$action]);
    if(($query['api']??'')==='v1/accounts')foreach($reply['accounts'] as &$a)$a['is_admin']=$a['sub']==='person-1';
    return $reply;
};
portal_sso_save($roleInput,$adminTransport);$beforeSave=portal_sso_config();
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($beforeSave),'expires'=>time()+600,'checked'=>time(),'name'=>'Admin Name','services'=>['ticket'=>$ticketText,'expires'=>time()+600],'services_menu'=>['checked'=>time(),'status'=>'ok','links'=>[]]];
$cachedPhoto=portal_sso_avatar($beforeSave,$avatarRequest);
sso_check($cachedPhoto!==null,'Fixture admin avatar missing');
$originalAuth=$_SESSION['portal_auth'];
$cardSave=$roleInput;$cardSave['portal_cards']['person-1']='aa';
portal_sso_save($cardSave,$adminTransport);$afterSave=portal_sso_config();
sso_check(account_is_admin()&&can_edit_contact('bb'),'Saving own card lost administrator navigation/access');
sso_check($_SESSION['portal_auth']['connection']===portal_sso_fingerprint($afterSave),'Saving left stale connection in active session');
sso_check(portal_sso_session($afterSave,$offline),'Next request invalidated successfully saved admin session');
sso_check($_SESSION['portal_auth']['name']==='Admin Name'&&$_SESSION['portal_auth']['services']===$originalAuth['services']&&$_SESSION['portal_auth']['expires']===$originalAuth['expires'],'Saving lost profile/ticket or extended session');
sso_check(portal_sso_avatar($afterSave,$offline)!==null,'Saving own card discarded valid cached profile photo');
sso_check(portal_sso_menu($afterSave,$offline)['status']==='ok','Saving discarded cached services menu');
$_SESSION['portal_auth']=$originalAuth;
sso_check(current_access()===null,'Other old sessions retained access after settings change');
$rotated=$afterSave;$rotated['key']=str_repeat('c',64);
$_SESSION['portal_auth']['connection']=portal_sso_fingerprint($afterSave);
portal_sso_rebind_admin_session($afterSave,$rotated);
sso_check($_SESSION['portal_auth']['connection']!==portal_sso_fingerprint($rotated),'Credential replacement reused existing SSO authentication');
// A confirmed grant removal must invalidate the current actor even without role metadata.
$legacyGrant=$afterSave;foreach($legacyGrant['accounts'] as &$a)unset($a['is_admin']);unset($a);
$cfg=get_config();$cfg['portal_sso']=json_encode($legacyGrant);save_json('config.json',$cfg);
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($legacyGrant),'expires'=>time()+600,'checked'=>time()];
portal_sso_sync_accounts($legacyGrant,[]);
sso_check(current_access()===null,'Background grant revocation kept current administrator active');
// Harmless changes to other accounts preserve this session AND its avatar cache.
$cfg['portal_sso']=json_encode($afterSave);save_json('config.json',$cfg);
$_SESSION['portal_auth']=$originalAuth;$_SESSION['portal_auth']['connection']=portal_sso_fingerprint($afterSave);unset($_SESSION['portal_auth']['avatar']);
$photo=portal_sso_avatar($afterSave,$avatarRequest);
unlink($photo['path']);
sso_check(portal_sso_avatar($afterSave,$avatarRequest)!==null,'Other-session logout left a fresh avatar permanently missing');
$extraAccounts=$afterSave['accounts'];$extraAccounts[]=['sub'=>'another-admin','name'=>'Other Admin','is_admin'=>true];
$unchangedActor=portal_sso_sync_accounts($afterSave,$extraAccounts,$adminTransport);
sso_check(account_is_admin()&&portal_sso_avatar($unchangedActor,$offline)!==null,'Unrelated account sync lost own role or cached photo');
// Downgrading an inherited admin invalidates its old session; it does not persist the inherited role.
$userBase=$unchangedActor;$userBase['members']=[['sub'=>'person-1','role'=>'user','card_id'=>'aa']];$userBase['admins']=[];
$cfg['portal_sso']=json_encode($userBase);save_json('config.json',$cfg);
$_SESSION['portal_auth']['connection']=portal_sso_fingerprint($userBase);$_SESSION['portal_auth']['expires']=time()+600;
$revokedClaims=$userBase['accounts'];foreach($revokedClaims as &$a)if($a['sub']==='person-1')$a['is_admin']=false;unset($a);
$revokedRole=portal_sso_sync_accounts($userBase,$revokedClaims);
sso_check(current_access()===null&&portal_sso_assignment($revokedRole,'person-1')['role']==='user','Removed SSO admin claim left elevated session');
// Signed-in users cannot fake portal changes; valid server notices expire caches durably.
$notifyConfig=$afterSave;$notifyBody=json_encode(['issuer'=>$notifyConfig['portal_url'],'client_id'=>$notifyConfig['client_id'],'event'=>str_repeat('f',64)]);
sso_reject(fn()=>portal_sso_notification($notifyConfig,str_repeat('0',64),$notifyBody),'Invalid notification credential accepted');
sso_reject(fn()=>portal_sso_notification($notifyConfig,$notifyConfig['notify_token'],json_encode(['issuer'=>'https://evil.example/','client_id'=>$client,'event'=>str_repeat('f',64)])),'Foreign issuer notification accepted');
portal_sso_notification($notifyConfig,$notifyConfig['notify_token'],$notifyBody);
$notice=load_json_file_path(data_path('portal-notification.json'),[]);
sso_check(!empty($notice['pending'])&&load_json_file_path(data_path('portal-sync.json'),[])['checked']===0,'Notification did not expire pending grant cache');
$notice['pending']=false;save_json('portal-notification.json',$notice);portal_sso_notification($notifyConfig,$notifyConfig['notify_token'],$notifyBody);
sso_check(empty(load_json_file_path(data_path('portal-notification.json'),[])['pending']),'Duplicate notice reapplied processed event');
$cfg=get_config();$cfg['portal_sso']=json_encode($notifyConfig);save_json('config.json',$cfg);
$_SESSION['portal_auth']=['sub'=>'person-1','connection'=>portal_sso_fingerprint($notifyConfig),'expires'=>time()+600,'checked'=>time()];
sso_check(!portal_sso_session($notifyConfig,$noAccounts),'Notification allowed cached authorization after grant removal');
$noLaunchAck=static function($cfg,$endpoint,$data)use($adminTransport){$r=$adminTransport($cfg,$endpoint,$data);unset($r['launch_uri']);return $r;};
unset($_SESSION['portal_auth']);
sso_reject(fn()=>portal_sso_save($roleInput,$noLaunchAck),'Missing admin launch acknowledgement silently accepted');
// Public aliases are reserved permanently; internal IDs and SSO bindings do not move.
$linkFixture=[['id'=>'zz','vorname'=>'Till','nachname'=>'Esser'],['id'=>'te','vorname'=>'Other','nachname'=>'Person']];
$linked=refresh_contact_slug($linkFixture[0],$linkFixture);
sso_check($linked['_slug']==='te2'&&in_array('zz',contact_link_keys($linked),true),'Collision did not use suffix or lost original link');
$renamed=refresh_contact_slug(array_replace($linked,['nachname'=>'Muster']),[$linked,$linkFixture[1]]);
sso_check($renamed['_slug']==='tm'&&in_array('te2',contact_link_keys($renamed),true)&&$renamed['id']==='zz','Rename lost old aliases or changed internal identity');
sso_check(!valid_backup_contacts([$renamed,['id'=>'te2']]),'Old alias could be reassigned to another person');
sso_check(valid_backup_contacts([$renamed,$linkFixture[1]]),'Backup rejected valid aliases');
// Each portal color can be selected as accent without replacing the header or local fallback.
$colorConfig=$afterSave;$colorConfig['use_branding']=true;$colorConfig['color_source']='header';
$colorConfig['branding']=['primary_color'=>'#ff9900','header_color'=>'#113344'];
$rawColors=get_config();$rawColors['portal_sso']=json_encode($colorConfig);
save_json('portal-branding.json',['connection'=>portal_sso_fingerprint($colorConfig),'checked'=>time()+1,'branding'=>$colorConfig['branding']]);
$colorDisplay=portal_display_config($rawColors,$offline);
sso_check($colorDisplay['company_color']==='#113344'&&$colorDisplay['header_color']==='#113344','Secondary accent selection not applied');
$colorConfig['color_source']='primary';$rawColors['portal_sso']=json_encode($colorConfig);
sso_check(portal_display_config($rawColors,$offline)['company_color']==='#ff9900','Primary accent selection not applied');
unset($_SESSION['portal_auth']);$colorInput=$roleInput;$colorInput['portal_color_source']='header';
portal_sso_save($colorInput,$transport);
sso_check(portal_sso_config()['color_source']==='header','Color selection not persisted');
$colorInput['portal_color_source']='invalid';sso_reject(fn()=>portal_sso_save($colorInput,$transport),'Invalid color source accepted');
sso_check(portal_sso_service_icon('cloud')==='cloud-fill','Production Cloud icon differs from portal');
sso_check(portal_sso_service_icon('plug')==='plug-fill'&&portal_sso_service_icon('bolt')==='lightning-charge-fill','Plug and lightning portal choices conflated');
sso_check(portal_sso_service_icon('folder')==='folder-fill','Folder icon differs from portal');
sso_check(portal_sso_service_icon('microphone')==='mic-fill'&&portal_sso_service_icon('school')==='building-fill','Semantic portal names not mapped to Bootstrap glyphs');
sso_check(portal_sso_service_icon('unknown')==='globe','Unknown service icon has no safe fallback');
$beforeConnection=portal_sso_config();
$connectionInput=$input+['portal_enabled'=>'1','portal_branding'=>'1'];
// Connection settings must ignore forged role/card fields and preserve every assignment.
$connectionInput['portal_roles']=['person-1'=>'user'];
$connectionInput['portal_cards']=['person-1'=>'missing'];
portal_sso_save($connectionInput,$transport,true);
$afterConnection=portal_sso_config();
sso_check($afterConnection['members']===$beforeConnection['members'],'Connection settings changed card or role assignments');
sso_check($afterConnection['blocked']===$beforeConnection['blocked'],'Connection settings changed explicit account blocks');
$teamInput=['portal_roles'=>array_column($afterConnection['members'],'role','sub'),'portal_cards'=>array_column($afterConnection['members'],'card_id','sub'),'portal_url'=>'https://forged.example.test','portal_color_source'=>'header'];
portal_sso_save_assignments($teamInput,$transport);
$afterTeam=portal_sso_config();
sso_check($afterTeam['portal_url']===$afterConnection['portal_url'] && $afterTeam['color_source']===$afterConnection['color_source'] && $afterTeam['enabled']===$afterConnection['enabled'],'Team settings replaced connection preferences');
echo "OK: $checks portal SSO checks passed.\n";
} finally { sso_clean($fixture); }
