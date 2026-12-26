<?php
// Production portal API v1. Secrets and code exchange remain server-side.
function portal_sso_token(mixed $value): bool { return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1; }
function portal_sso_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443; }
function portal_sso_supported(): bool { return function_exists('curl_init') && defined('FILTER_FLAG_GLOBAL_RANGE'); }
function portal_sso_config(): ?array { return portal_sso_parse(get_config()['portal_sso'] ?? ''); }
function portal_sso_parse(mixed $raw): ?array {
    $c = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($c) && portal_sso_token($c['client_id'] ?? null) && portal_sso_token($c['key'] ?? null)
        && is_string($c['portal_url'] ?? null) && is_array($c['admins'] ?? null) && is_array($c['endpoints'] ?? null) ? $c : null;
}
function portal_sso_enabled(?array $c): bool { return !empty($c['enabled']) && portal_sso_https() && portal_sso_supported(); }
function portal_sso_assignment(array $c, mixed $sub): ?array {
    if (!is_string($sub)) return null;
    foreach($c['accounts']??[] as $account)if(($account['sub']??null)===$sub && ($account['is_admin']??null)===true)return ['role'=>'admin','card_id'=>''];
    if (array_key_exists('members',$c)) {
        if (!is_array($c['members'])) return null;
        foreach ($c['members'] as $member) {
            if (!is_array($member) || ($member['sub']??null)!==$sub) continue;
            if (($member['role']??'')==='admin') return ['role'=>'admin','card_id'=>is_string($member['card_id']??null)?$member['card_id']:''];
            if (($member['role']??'')==='user' && is_string($member['card_id']??null) && preg_match('/^[a-z0-9]{2,20}$/D',$member['card_id'])) return ['role'=>'user','card_id'=>$member['card_id']];
            return null;
        }
        // Older configurations may contain members for new users while admins remain in the legacy list.
        return in_array($sub,array_map('strval',$c['admins']),true)?['role'=>'admin','card_id'=>'']:null;
    }
    return in_array($sub,array_map('strval',$c['admins']),true)?['role'=>'admin','card_id'=>'']:null;
}
function portal_sso_fingerprint(array $c): string { return hash('sha256', json_encode([$c['portal_url'],$c['client_id'],$c['key'],$c['admins'],$c['generation'] ?? '',$c['members'] ?? null,$c['blocked'] ?? [],array_values(array_map(static fn($a)=>[$a['sub'],$a['is_admin']??null],array_filter($c['accounts']??[],static fn($a)=>array_key_exists('is_admin',$a))))], JSON_THROW_ON_ERROR)); }
function portal_sso_callback_url(): string {
    $url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/portal-login';
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['path'] ?? '') !== '/portal-login'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) throw new DomainException('Ungültige Rücksprungadresse.');
    return $url;
}
function portal_sso_url(string $url): array {
    $p = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($p['scheme'] ?? '') !== 'https'
        || !preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z][a-z0-9-]*$/Di', $p['host'] ?? '')
        || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || ($p['port'] ?? 443) !== 443
        || preg_match('/[\\\\\x00-\x20]/', $url)) throw new DomainException('Bitte eine öffentliche HTTPS-Portal-Adresse ohne Zugangsdaten oder Fragment eingeben.');
    return $p;
}
function portal_sso_endpoint(array $c, string $url): string {
    $base = portal_sso_url($c['portal_url']); $p = portal_sso_url($url);
    if (strtolower($base['host']) !== strtolower($p['host']) || ($base['path'] ?? '/') !== ($p['path'] ?? '/')) throw new DomainException('Der SSO-Endpunkt gehört nicht zur gekoppelten Portalinstanz.');
    parse_str($base['query'] ?? '', $required); parse_str($p['query'] ?? '', $actual);
    foreach ($required as $key => $value) if (!array_key_exists($key, $actual) || $actual[$key] !== $value) throw new DomainException('Portal-URL-Parameter fehlen am SSO-Endpunkt.');
    return $url;
}
function portal_sso_query(string $url, array $values): string {
    $p = portal_sso_url($url); parse_str($p['query'] ?? '', $query);
    return explode('?', $url, 2)[0] . '?' . http_build_query(array_replace($query, $values), '', '&', PHP_QUERY_RFC3986);
}
function portal_sso_fetch(array $c, string $url, ?array $data = null, bool $binary = false): array|string {
    if (!portal_sso_supported()) throw new DomainException('Die Portalanmeldung benötigt PHP 8.2+, cURL und HTTPS.');
    $p = portal_sso_url($binary ? portal_sso_logo_url($c, $url) : portal_sso_endpoint($c, $url)); $host = $p['host'];
    $records = @dns_get_record($host, DNS_A | DNS_AAAA);
    $ips = array_values(array_filter(array_map(static fn($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records ?: [])));
    if (!$ips) throw new DomainException('Die Portal-Adresse konnte nicht aufgelöst werden.');
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || str_starts_with(strtolower($ip), '::ffff:')) throw new DomainException('Die Portal-Adresse muss ausschließlich öffentliche IP-Adressen verwenden.');
    $resolve = array_map(static fn($ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $ips);
    $body = ''; $limit = $binary ? 5*1024*1024 : (($data !== null && in_array($url, [$c['endpoints']['avatar']??null, $c['endpoints']['profile']??portal_sso_query($c['portal_url'],['api'=>'v1/profile'])], true)) ? 7*1024*1024 : 1024*1024); $headers = ['Accept: application/json'];
    if ($data !== null) $headers = array_merge($headers, ['Content-Type: application/x-www-form-urlencoded', 'X-Portal-Key: '.$c['key']]);
    $handle = curl_init($url);
    try {
        $options = [CURLOPT_HTTPHEADER=>$headers, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_PROXY=>'',
            CURLOPT_RESOLVE=>[$host.':443:'.implode(',', $resolve)], CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>5,
            CURLOPT_WRITEFUNCTION=>static function ($h, string $chunk) use (&$body, $limit): int { if (strlen($body)+strlen($chunk)>$limit) return 0; $body.=$chunk; return strlen($chunk); }];
        if ($data !== null) { $options[CURLOPT_POST] = true; $options[CURLOPT_POSTFIELDS] = http_build_query(['client_id'=>$c['client_id']]+$data, '', '&', PHP_QUERY_RFC3986); }
        if (!$handle || !curl_setopt_array($handle, $options)) throw new DomainException('Die sichere Portal-Verbindung konnte nicht initialisiert werden.');
        $ok = curl_exec($handle); $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if (!$ok || $status !== 200) throw new DomainException('Das Portal hat die Anfrage nicht bestätigt (HTTP '.$status.'). Bitte Kopplung oder Kontofreigabe prüfen und die Anmeldung erneut starten.', $status);
        if ($binary) return $body;
        $reply = json_decode($body, true);
        if (!is_array($reply)) throw new DomainException('Ungültige Portal-Antwort.');
        return $reply;
    } finally { if ($handle) curl_close($handle); }
}
function portal_sso_http(array $c, string $url, ?array $data = null): array { return portal_sso_fetch($c,$url,$data); }
function portal_sso_discovery(array $c, array $reply): array {
    if (($reply['version'] ?? null) !== 1 || ($reply['issuer'] ?? null) !== $c['portal_url']) throw new DomainException('Discovery-Version oder Portal-Issuer stimmt nicht überein.');
    $endpoints = [];
    foreach (['authorization','connection','exchange','accounts'] as $action) {
        $url = $reply[$action.'_endpoint'] ?? null;
        if (!is_string($url)) throw new DomainException('Ein erforderlicher SSO-Endpunkt fehlt.');
        $endpoints[$action] = portal_sso_endpoint($c, $url);
    }
    if (isset($reply['profile_endpoint'])) $endpoints['profile'] = portal_sso_endpoint($c, (string)$reply['profile_endpoint']);
    if (isset($reply['avatar_endpoint'])) $endpoints['avatar'] = portal_sso_endpoint($c, (string)$reply['avatar_endpoint']);
    if (isset($reply['services_endpoint'])) $endpoints['services'] = portal_sso_endpoint($c, (string)$reply['services_endpoint']);
    return $endpoints;
}
function portal_sso_accounts(array $c, array $reply): array {
    if (($reply['issuer'] ?? null) !== $c['portal_url'] || ($reply['client_id'] ?? null) !== $c['client_id'] || !is_array($reply['accounts'] ?? null)) throw new DomainException('Die Kontofreigaben konnten nicht bestätigt werden.');
    $accounts = [];
    foreach ($reply['accounts'] as $a) {
        if (!is_array($a) || !is_string($a['sub'] ?? null) || !preg_match('/^[a-z0-9._:-]{1,128}$/Di', $a['sub'])) continue;
        $accounts[$a['sub']] = ['sub'=>$a['sub'], 'name'=>is_string($a['name'] ?? null) ? mb_substr($a['name'],0,150) : $a['sub']];
        if(array_key_exists('is_admin',$a)){
            if(!in_array($a['is_admin'],[true,false,0,1],true))throw new DomainException('Ungültige SSO-Adminrolle.');
            $accounts[$a['sub']]['is_admin']=in_array($a['is_admin'],[true,1],true);
        }
        $accounts[$a['sub']]['avatar_available']=in_array($a['avatar_available']??null,[true,1],true);
        foreach (['username','first_name','last_name','email','phone','job_title'] as $field) if (is_string($a[$field]??null) && !preg_match('/[\x00-\x1f\x7f]/',$a[$field])) $accounts[$a['sub']][$field]=mb_substr($a[$field],0,254);
    }
    return array_values($accounts);
}
function portal_sso_save(array $input, ?callable $request = null, bool $connectionOnly = false): void {
    $request ??= 'portal_sso_http'; $old = portal_sso_config();
    if (!portal_sso_https()) throw new DomainException('Die SSO-Kopplung muss über HTTPS eingerichtet werden.');
    $url = trim(is_string($input['portal_url'] ?? null) ? $input['portal_url'] : ''); portal_sso_url($url);
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
    if (array_intersect(['api','client_id','code','state','challenge'], array_keys($query))) throw new DomainException('Bitte die Portal-Basisadresse ohne Anmelde- oder API-Parameter verwenden.');
    $client = trim(is_string($input['portal_client'] ?? null) ? $input['portal_client'] : '');
    $same = $old && $old['portal_url'] === $url && $old['client_id'] === $client;
    $key = trim(is_string($input['portal_key'] ?? null) ? $input['portal_key'] : '');
    if ($same && $key === '') $key = $old['key'];
    if (!portal_sso_token($client) || !portal_sso_token($key)) throw new DomainException('Dienst-ID und Kopplungsschlüssel müssen aus dem Portal übernommen werden.');
    $c = ['portal_url'=>$url, 'client_id'=>$client, 'key'=>$key, 'admins'=>[], 'enabled'=>false, 'generation'=>bin2hex(random_bytes(32))];
    $c['notify_token']=$same&&portal_sso_token($old['notify_token']??null)?$old['notify_token']:bin2hex(random_bytes(32));
    $c['endpoints'] = portal_sso_discovery($c, $request($c, portal_sso_query($url, ['api'=>'v1']), null));
    $reply = $request($c, $c['endpoints']['connection'], ['application_id'=>'vcard-cms','launch_uri'=>str_replace('/portal-login','/admin',portal_sso_callback_url()),'require_admin'=>'1','notify_uri'=>str_replace('/portal-login','/portal-sync',portal_sso_callback_url()),'notify_token'=>$c['notify_token']]);
    if (($reply['version'] ?? null) !== 1 || ($reply['issuer'] ?? null) !== $url || ($reply['client_id'] ?? null) !== $client || ($reply['redirect_uri'] ?? null) !== portal_sso_callback_url()) throw new DomainException('Portal, Dienst-ID oder Rücksprungadresse stimmt nicht überein. Im Portal muss exakt '.portal_sso_callback_url().' eingetragen sein.');
    if(($reply['launch_uri']??null)!==str_replace('/portal-login','/admin',portal_sso_callback_url()))throw new DomainException('Das SSO hat den Admin-Einstieg nicht bestätigt. Bitte das SSO aktualisieren und die Verbindung erneut speichern.');
    $c['notifications_registered']=($reply['notify_uri']??null)===str_replace('/portal-login','/portal-sync',portal_sso_callback_url());
    $c['branding'] = portal_sso_branding($c,$reply['branding'] ?? []);
    $c['use_branding'] = isset($input['portal_branding']);
    $source=$input['portal_color_source']??($same?($old['color_source']??'primary'):'primary');
    if(!in_array($source,['primary','header'],true))throw new DomainException('Bitte eine gültige SSO-Farbquelle wählen.');
    $c['color_source']=$source;
    $c['accounts'] = portal_sso_accounts($c, $request($c, $c['endpoints']['accounts'], []));
    $allowed = array_column($c['accounts'], 'sub');
    if ($connectionOnly && $same) {
        $c['members']=$old['members']??[]; $c['admins']=$old['admins']??[]; $c['blocked']=$old['blocked']??[];
        $draftContacts=load_json('contacts.json',[]);
    } else {
        $roles = $same ? ($input['portal_roles'] ?? null) : [];
        $cards = $input['portal_cards'] ?? [];
        if ($roles === null) {
            // Migrate the former Admin-only form without changing existing privileges.
            $selected = $input['portal_admins'] ?? [];
            if (!is_array($selected)) throw new DomainException('Ungültige Kontozuordnung.');
            $roles=[];
            foreach ($selected as $sub) { if (!is_string($sub)) throw new DomainException('Ungültige Kontozuordnung.'); $roles[$sub]='admin'; }
        }
        if (!is_array($roles) || !is_array($cards)) throw new DomainException('Ungültige Rollen- oder Kartenzuordnung.');
        $draftContacts=load_json('contacts.json',[]);
        $activeIds=array_column($draftContacts,'id'); $c['members']=[];
        $c['blocked']=$same?($old['blocked']??[]):[];
        foreach ($roles as $subject=>$role) {
            $sub=(string)$subject;
            if ($role==='') { $c['blocked'][]=$sub; continue; }
            if (!in_array($sub,$allowed,true) || !in_array($role,['admin','user'],true)) throw new DomainException('Ungültige Rolle oder fehlende Portalfreigabe.');
            $previousCard='';
            foreach($same?($old['members']??[]):[] as $previousMember)if(($previousMember['sub']??null)===$sub)$previousCard=$previousMember['card_id']??'';
            $card=$cards[$sub]??$previousCard;
            if ($role==='user') {
                if ($card==='') {
                    $account=array_values(array_filter($c['accounts'],static fn($a)=>$a['sub']===$sub))[0];
                    $card=portal_sso_draft($c,$account,$draftContacts,$request);
                    $activeIds=array_column($draftContacts,'id');
                }
                if (!is_string($card) || !preg_match('/^[a-z0-9]{2,20}$/D',$card) || !in_array($card,$activeIds,true)) throw new DomainException('Für jeden Nutzer muss eine aktive vCard ausgewählt werden.');
            } else {
                if(array_key_exists($sub,$cards)&&(!is_string($card)||($card!==''&&(!preg_match('/^[a-z0-9]{2,20}$/D',$card)||!in_array($card,$activeIds,true)))))throw new DomainException('Bitte eine aktive vCard auswählen.');
                $c['admins'][]=$sub;
            }
            $c['members'][]=['sub'=>$sub,'role'=>$role,'card_id'=>$card];
        }
        usort($c['members'],static fn($a,$b)=>strcmp($a['sub'],$b['sub']));
        $c['admins']=array_values(array_unique($c['admins'])); sort($c['admins']);
        foreach ($same?($old['accounts']??[]):[] as $previous) if (portal_sso_assignment($c,$previous['sub'])===null) $c['blocked'][]=$previous['sub'];
        $c['blocked']=array_values(array_diff(array_unique($c['blocked']),array_column($c['members'],'sub')));
    }
    $freshAccounts=$c['accounts']; $c['accounts']=$same?($old['accounts']??[]):[];
    portal_sso_provision($c,$freshAccounts,$draftContacts,$request);
    $c['enabled']=isset($input['portal_enabled']) && $same;
    if ($c['enabled'] && !$c['members'] && !array_filter($c['accounts'],static fn($a)=>($a['is_admin']??false)===true)) throw new DomainException('Bitte mindestens einem freigegebenen Portalkonto eine Rolle zuordnen.');
    if($c['enabled']&&!array_filter($c['accounts'],static fn($a)=>(portal_sso_assignment($c,$a['sub'])['role']??'')==='admin'))throw new DomainException('Mindestens ein aktives, für das CMS freigegebenes Administratorkonto muss erhalten bleiben.');
    $actor=$_SESSION['portal_auth']??null;
    if($same && is_array($actor) && ($actor['connection']??'')===portal_sso_fingerprint($old)
        && (portal_sso_assignment($old,$actor['sub']??null)['role']??'')==='admin'
        && (portal_sso_assignment($c,$actor['sub'])['role']??'')!=='admin')throw new DomainException('Du kannst dir die eigenen Adminrechte nicht entziehen. Bitte ein anderes Administratorkonto verwenden.');
    $config = get_config(); $config['portal_sso'] = json_encode($c, JSON_THROW_ON_ERROR);
    save_contacts($draftContacts); save_json('config.json', $config);
    portal_sso_rebind_admin_session($old,$c);
}
// Team changes cannot replace credentials, branding preferences or connection state.
function portal_sso_save_assignments(array $input, ?callable $request = null): void {
    $c=portal_sso_config();
    if (!$c) throw new DomainException('Bitte die SSO-Kopplung zuerst in den Einstellungen einrichten.');
    $values=['portal_url'=>$c['portal_url'],'portal_client'=>$c['client_id'],'portal_roles'=>$input['portal_roles']??[], 'portal_cards'=>$input['portal_cards']??[], 'portal_color_source'=>$c['color_source']??'primary'];
    if (!empty($c['enabled'])) $values['portal_enabled']='1';
    if (!empty($c['use_branding'])) $values['portal_branding']='1';
    portal_sso_save($values,$request);
}
// Keep the verified actor signed in after editing their own team settings.
// A different connection, revoked grant or changed privilege must authenticate again.
function portal_sso_rebind_admin_session(?array $old, array $new): void { portal_sso_rebind_session($old,$new,true); }
function portal_sso_rebind_session(?array $old, array $new, bool $adminSave=false): void {
    $auth=$_SESSION['portal_auth']??null;
    if(!$old||!is_array($auth)||($auth['connection']??'')!==portal_sso_fingerprint($old))return;
    $before=portal_sso_assignment($old,$auth['sub']??null);
    $after=portal_sso_assignment($new,$auth['sub']??null);
    $sameAccess=$adminSave?($before['role']??'')==='admin'&&($after['role']??'')==='admin':$before!==null&&$before===$after;
    if(($auth['expires']??0)<=time()||empty($new['enabled'])
        ||$old['portal_url']!==$new['portal_url']||$old['client_id']!==$new['client_id']||$old['key']!==$new['key']
        ||!in_array($auth['sub']??null,array_column($new['accounts'],'sub'),true)||!$sameAccess){
        $_SESSION['portal_auth']['expires']=0;return;
    }
    // Move the private avatar cache to its new connection fingerprint.
    $cached=$auth['avatar']??[];
    if(is_string($cached['file']??null)){
        try{
            $from=portal_sso_avatar_file($cached['file']);
            $name=hash('sha256',portal_sso_fingerprint($new)."\0".$auth['sub']).'.img';
            $to=portal_sso_avatar_file($name);
            if(is_file($from)&&($from===$to||rename($from,$to)))$_SESSION['portal_auth']['avatar']['file']=$name;
            else unset($_SESSION['portal_auth']['avatar']);
        }catch(Throwable $e){unset($_SESSION['portal_auth']['avatar']);}
    }
    $_SESSION['portal_auth']['connection']=portal_sso_fingerprint($new);
    $_SESSION['portal_auth']['checked']=time();
}
function portal_sso_pending(array $c): array { return ['state'=>bin2hex(random_bytes(32)), 'verifier'=>bin2hex(random_bytes(32)), 'expires'=>time()+600, 'connection'=>portal_sso_fingerprint($c)]; }
function portal_sso_consume(array $c, mixed $state, mixed $code): array {
    $pending = is_string($state) ? ($_SESSION['portal_pending'][$state] ?? null) : null;
    if (is_string($state)) unset($_SESSION['portal_pending'][$state]);
    if (!is_array($pending) || !portal_sso_token($state) || !portal_sso_token($code) || !portal_sso_token($pending['verifier'] ?? null)
        || ($pending['expires'] ?? 0) <= time() || !is_string($pending['connection'] ?? null) || !hash_equals(portal_sso_fingerprint($c), $pending['connection'])
        || !is_string($pending['state'] ?? null) || !hash_equals($pending['state'], $state)) throw new DomainException('Die Portalanmeldung ist abgelaufen oder ungültig. Bitte neu starten.');
    return ['code'=>$code, 'verifier'=>$pending['verifier']];
}
function portal_sso_identity(array $c, array $identity): string {
    $sub = $identity['sub'] ?? null;
    if (($identity['iss'] ?? null) !== $c['portal_url'] || !is_string($sub) || portal_sso_assignment($c,$sub) === null) throw new DomainException('Für dieses Portalkonto ist kein vCard-Zugang zugeordnet.');
    return $sub;
}
function portal_sso_exchange(array &$c, array $grant, ?callable $request = null, ?array &$identity = null): string {
    $request ??= 'portal_sso_http';
    $identity = $request($c,$c['endpoints']['exchange'],$grant);
    if (($identity['iss']??null)!==$c['portal_url']) throw new DomainException('Die Anmeldung stammt nicht vom gekoppelten Portal.');
    $accounts = portal_sso_accounts($c,$request($c,$c['endpoints']['accounts'],[]));
    $c=portal_sso_sync_accounts($c,$accounts,$request);
    $sub=portal_sso_identity($c,$identity);
    if (!in_array($sub,array_column($accounts,'sub'),true)) throw new DomainException('Dieses Konto ist im Portal nicht mehr für den Dienst freigegeben.');
    return $sub;
}
function portal_sso_session(array $c, ?callable $request = null): bool {
    $s = $_SESSION['portal_auth'] ?? null;
    if (!is_array($s) || !portal_sso_enabled($c) || ($s['expires'] ?? 0) <= time() || ($s['connection'] ?? '') !== portal_sso_fingerprint($c)
        || portal_sso_assignment($c,$s['sub'] ?? null) === null) return false;
    $ticket=$s['services']??null;if(!is_array($ticket)||($ticket['expires']??0)<=time()||!is_string($ticket['ticket']??null)||empty($c['endpoints']['services']))return false;
    $notification=load_json_file_path(data_path('portal-notification.json'),[]);
    if (($s['checked'] ?? 0) > time()-60 && empty($notification['pending']) && ($s['checked']??0)>($notification['received']??0)) return true;
    try {
        $request ??= 'portal_sso_http';
        $services=$request($c,$c['endpoints']['services'],['sub'=>$s['sub'],'ticket'=>$ticket['ticket']]);
        if(($services['issuer']??null)!==$c['portal_url']||($services['client_id']??null)!==$c['client_id']||!is_array($services['services']??null))return false;
        $accounts = portal_sso_accounts($c, $request($c, $c['endpoints']['accounts'], []));
        if (!in_array($s['sub'], array_column($accounts,'sub'), true)) return false;
        $updated=portal_sso_sync_accounts($c,$accounts,$request);
        if(($_SESSION['portal_auth']['expires']??0)<=time()||($_SESSION['portal_auth']['connection']??'')!==portal_sso_fingerprint($updated))return false;
        if(!empty($notification['pending'])){ $notification['pending']=false;save_json('portal-notification.json',$notification); }
        $_SESSION['portal_auth']['checked'] = time(); return true;
    } catch (Throwable $e) { return false; }
}

function portal_sso_logo_url(array $c, string $url): string {
    $base=portal_sso_url($c['portal_url']); $p=portal_sso_url($url);
    if(strtolower($p['host'])!==strtolower($base['host'])) throw new DomainException('Das Logo muss von der gekoppelten Portalinstanz stammen.');
    return $url;
}
function portal_sso_branding(array $c, mixed $raw): array {
    if(!is_array($raw)) return [];
    $brand=[];
    foreach(['primary_color','header_color'] as $k) if(is_string($raw[$k]??null)&&preg_match('/^#[a-f0-9]{6}$/Di',$raw[$k]))$brand[$k]=strtolower($raw[$k]);
    if(is_string($raw['company_name']??null)&&preg_match('/^[^\x00-\x1f\x7f]{1,120}$/uD',$raw['company_name']))$brand['company_name']=$raw['company_name'];
    if(in_array($raw['theme']??null,['system','light','dark'],true))$brand['theme']=$raw['theme'];
    if(array_key_exists('logo_url',$raw)){
        $brand['logo_url']=null;
        if(is_string($raw['logo_url']))try{$brand['logo_url']=portal_sso_logo_url($c,$raw['logo_url']);}catch(DomainException $e){}
    }
    return $brand;
}
function portal_sso_store_logo(string $body): string {
    if(strlen($body)>5*1024*1024)throw new DomainException('Portal-Logo ist zu groß.');
    $size=@getimagesizefromstring($body); $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$size['mime']??'']??null;
    if(!$size||!$ext||$size[0]>8192||$size[1]>8192||$size[0]*$size[1]>25000000)throw new DomainException('Ungültiges Portal-Logo. PNG, JPEG oder WebP erforderlich.');
    $relative='/uploads/portal-logo-'.hash('sha256',$body).'.'.$ext;
    $path=__DIR__.'/..'.$relative;
    if(is_link($path))throw new DomainException('Unsicherer Logo-Pfad.');
    if(!is_file($path)){
        $tmp=tempnam(dirname($path),'.portal-logo-');
        if(!$tmp)throw new RuntimeException('Portal-Logo konnte nicht gespeichert werden.');
        try{if(file_put_contents($tmp,$body)!==strlen($body)||!chmod($tmp,0644)||!rename($tmp,$path))throw new RuntimeException('Portal-Logo konnte nicht gespeichert werden.');}
        finally{if(is_file($tmp))unlink($tmp);}
    }
    return $relative;
}
function portal_display_config(array $config, ?callable $request = null, ?callable $logo = null): array {
    $c=portal_sso_parse($config['portal_sso']??'');
    if(!is_array($c)||empty($c['enabled'])||empty($c['use_branding']))return $config;
    $fingerprint=portal_sso_fingerprint($c);
    $cache=load_json_file_path(data_path('portal-branding.json'),[]);
    if(($cache['connection']??'')!==$fingerprint)$cache=['connection'=>$fingerprint,'branding'=>portal_sso_branding($c,$c['branding']??[]),'checked'=>0];
    if(($cache['checked']??0)<=(load_json_file_path(data_path('portal-notification.json'),[])['received']??0))$cache['checked']=0;
    if(($cache['checked']??0)<time()-300 && portal_sso_https() && portal_sso_supported()){
        $cache['checked']=time(); save_json('portal-branding.json',$cache);
        try{
            $request??='portal_sso_http'; $reply=$request($c,$c['endpoints']['connection'],[]);
            if(($reply['version']??null)!==1||($reply['issuer']??null)!==$c['portal_url']||($reply['client_id']??null)!==$c['client_id']||($reply['redirect_uri']??null)!==portal_sso_callback_url())throw new DomainException('Portal-Design wurde nicht bestätigt.');
            $brand=portal_sso_branding($c,$reply['branding']??[]);
            if(!empty($brand['logo_url'])){
                $logo??=static fn($cfg,$url)=>portal_sso_fetch($cfg,$url,null,true);
                $brand['local_logo']=portal_sso_store_logo($logo($c,$brand['logo_url']));
            }
            $cache['branding']=$brand; $cache['status']='ok';
        }catch(Throwable $e){$cache['status']='unavailable';}
        save_json('portal-branding.json',$cache);
    }
    $b=portal_sso_branding($c,$cache['branding']??[]);
    foreach(['company_name'=>'company_name','primary_color'=>'company_color','header_color'=>'header_color'] as $from=>$to)if(isset($b[$from]))$config[$to]=$b[$from];
    if(($c['color_source']??'primary')==='header'&&isset($b['header_color']))$config['company_color']=$b['header_color'];
    if(isset($b['theme']))$config['theme_mode']=$b['theme']==='system'?'auto':$b['theme'];
    $image=$cache['branding']['local_logo']??'';
    if(is_string($image)&&preg_match('~^/uploads/portal-logo-[a-f0-9]{64}\.(png|jpg|webp)$~D',$image)&&is_file(__DIR__.'/..'.$image)&&!is_link(__DIR__.'/..'.$image))$config['company_logo']=$image;
    elseif(array_key_exists('logo_url',$b)&&$b['logo_url']===null)$config['company_logo']='';
    return $config;
}
function portal_sso_ticket(array $c, array $identity): ?array {
    $ticket=$identity['services_ticket']??null;
    if(($identity['iss']??null)!==$c['portal_url']||portal_sso_assignment($c,$identity['sub']??null)===null||!is_string($ticket)||!preg_match('/^([0-9]{1,12})\.([a-f0-9]{64})$/D',$ticket,$m))return null;
    $expiry=$identity['services_expires']??$m[1];
    if(!(is_int($expiry)||(is_string($expiry)&&ctype_digit($expiry))))return null;
    $expires=min((int)$expiry,(int)$m[1],time()+28800);
    return $expires>time()?['ticket'=>$ticket,'expires'=>$expires]:null;
}
// Match the exact service glyphs selected in the portal, independently of navigation icons.
function portal_sso_service_icon(string $name): string {
    return [
        'globe'=>'globe','website'=>'globe','production-cloud'=>'cloud-fill',
        'bolt'=>'lightning-charge-fill','cloud'=>'cloud-fill','users'=>'people-fill',
        'calendar'=>'calendar3-fill','folder'=>'folder-fill','film'=>'film','music'=>'music-note-beamed',
        'lightbulb'=>'lightbulb-fill','microphone'=>'mic-fill','plug'=>'plug-fill','server'=>'server',
        'toolbox'=>'tools','tv'=>'tv-fill','school'=>'building-fill',
        'exclamation-triangle'=>'exclamation-triangle-fill','box'=>'box-seam-fill','link'=>'link-45deg',
    ][$name]??'globe';
}
function portal_sso_service_reply(array $c, array $reply): array {
    if(($reply['issuer']??null)!==$c['portal_url']||($reply['client_id']??null)!==$c['client_id']||!is_array($reply['services']??null))throw new DomainException('Die Diensteliste wurde nicht bestätigt.');
    $links=[];
    foreach($reply['services'] as $s){
        if(!is_array($s)||!is_string($s['name']??null)||!is_string($s['url']??null))continue;
        if (array_key_exists('launch_url', $s)) {
            $prefix=$c['portal_url'].(str_contains($c['portal_url'],'?')?'&':'?').'launch=';
            if (!is_string($s['launch_url']) || !preg_match('/\A'.preg_quote($prefix,'/').'(?:client|link|sso)%3A[a-zA-Z0-9_-]{1,128}\z/',$s['launch_url'])) continue;
            $s['url']=$s['launch_url'];
        }
        $p=parse_url($s['url']);
        if(!filter_var($s['url'],FILTER_VALIDATE_URL)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||preg_match('/[\\\\\x00-\x20]/',$s['url']))continue;
        $icon=is_string($s['icon']??null)&&preg_match('/^[a-z0-9-]{1,40}$/D',$s['icon'])?$s['icon']:'grid';
        $links[]=['name'=>mb_substr($s['name'],0,150),'url'=>$s['url'],'icon'=>$icon];
    }
    return array_slice($links,0,100);
}
function portal_sso_menu(?array $c, ?callable $request = null): array {
    if(!$c||!portal_sso_enabled($c))return ['status'=>'off','links'=>[]];
    $auth=$_SESSION['portal_auth']??[]; $ticket=$auth['services']??[];
    if(($auth['connection']??'')!==portal_sso_fingerprint($c)||($auth['expires']??0)<=time()||($ticket['expires']??0)<=time()||portal_sso_assignment($c,$auth['sub']??null)===null)return ['status'=>'login','links'=>[]];
    if(empty($c['endpoints']['services']))return ['status'=>'configure','links'=>[]];
    $cached=$auth['services_menu']??[];
    if(($cached['checked']??0)>time()-60&&($cached['checked']??0)>(load_json_file_path(data_path('portal-notification.json'),[])['received']??0))return $cached;
    $result=['status'=>'ok','links'=>[],'checked'=>time()];
    try{
        $request??='portal_sso_http';
        $result['links']=portal_sso_service_reply($c,$request($c,$c['endpoints']['services'],['sub'=>$auth['sub'],'ticket'=>$ticket['ticket']]));
    }catch(Throwable $e){$result['status']=in_array($e->getCode(),[401,403],true)?'login':'unavailable';}
    $_SESSION['portal_auth']['services_menu']=$result;
    return $result;
}
function portal_header_text(string $color): string {
    if(!preg_match('/^#[a-f0-9]{6}$/Di',$color))return '#ffffff';
    $channels=[];
    foreach([1,3,5] as $i){$v=hexdec(substr($color,$i,2))/255;$channels[]=$v<=0.04045?$v/12.92:(($v+0.055)/1.055)**2.4;}
    $l=0.2126*$channels[0]+0.7152*$channels[1]+0.0722*$channels[2];
    return 1.05/($l+0.05)>=($l+0.05)/0.05?'#ffffff':'#000000';
}
function portal_sso_avatar_file(string $name): string {
    if(!preg_match('/^[a-f0-9]{64}\.img$/D',$name))throw new DomainException('Ungültiger Profilbild-Pfad.');
    $dir=data_path('portal-avatars');
    if(is_link($dir))throw new DomainException('Unsicheres Profilbild-Verzeichnis.');
    if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Profilbild-Verzeichnis nicht beschreibbar.');
    $path=$dir.'/'.$name;
    if(is_link($path))throw new DomainException('Unsicherer Profilbild-Pfad.');
    return $path;
}
function portal_sso_avatar_reply(array $c, string $sub, array $reply): ?array {
    if(($reply['issuer']??null)!==$c['portal_url']||($reply['client_id']??null)!==$c['client_id']||($reply['sub']??null)!==$sub||!array_key_exists('avatar',$reply))throw new DomainException('Das Profilbild wurde nicht für dieses Konto bestätigt.');
    if($reply['avatar']===null)return null;
    $avatar=$reply['avatar'];
    if(!is_array($avatar)||!in_array($avatar['type']??null,['image/png','image/jpeg','image/webp'],true)||!is_string($avatar['data']??null)||strlen($avatar['data'])>7*1024*1024)throw new DomainException('Ungültiges Profilbild.');
    $body=base64_decode($avatar['data'],true);
    if($body===false||strlen($body)>5*1024*1024)throw new DomainException('Ungültiges Profilbild.');
    $size=@getimagesizefromstring($body);
    if(!$size||($size['mime']??'')!==$avatar['type']||$size[0]>8192||$size[1]>8192||$size[0]*$size[1]>25000000)throw new DomainException('Ungültiges Profilbildformat oder zu große Bildabmessungen.');
    return ['body'=>$body,'type'=>$avatar['type']];
}
function portal_sso_avatar(?array $c, ?callable $request = null): ?array {
    $auth=$_SESSION['portal_auth']??[]; $ticket=$auth['services']??[];
    if(!$c||!portal_sso_enabled($c)||empty($c['endpoints']['avatar'])||($auth['connection']??'')!==portal_sso_fingerprint($c)
        ||($auth['expires']??0)<=time()||($ticket['expires']??0)<=time()||portal_sso_assignment($c,$auth['sub']??null)===null)return null;
    $name=hash('sha256',portal_sso_fingerprint($c)."\0".$auth['sub']).'.img';
    $cached=$auth['avatar']??[];
    try{
        $path=portal_sso_avatar_file($name);
        if(($cached['checked']??0)>time()-300 && ($cached['checked']??0)>(load_json_file_path(data_path('portal-notification.json'),[])['received']??0) && ($cached['file']??'')===$name){
            if(($cached['status']??'')!=='ok')return null;
            if(is_file($path))return ['path'=>$path,'type'=>$cached['type']];
            // Another session may have logged out and removed the shared cache file.
            // Fetch again instead of hiding the image for the remaining cache lifetime.
        }
        $request??='portal_sso_http';
        $reply=$request($c,$c['endpoints']['avatar'],['sub'=>$auth['sub'],'ticket'=>$ticket['ticket']]);
        $image=portal_sso_avatar_reply($c,$auth['sub'],$reply);
        if($image===null){
            if(is_file($path))unlink($path);
            $_SESSION['portal_auth']['avatar']=['file'=>$name,'checked'=>time(),'status'=>'none']; return null;
        }
        $tmp=tempnam(dirname($path),'.avatar-');
        if(!$tmp)throw new RuntimeException('Profilbild konnte nicht gespeichert werden.');
        try{if(file_put_contents($tmp,$image['body'])!==strlen($image['body'])||!chmod($tmp,0600)||!rename($tmp,$path))throw new RuntimeException('Profilbild konnte nicht gespeichert werden.');}
        finally{if(is_file($tmp))unlink($tmp);}
        $_SESSION['portal_auth']['avatar']=['file'=>$name,'checked'=>time(),'status'=>'ok','type'=>$image['type']];
        foreach(glob(dirname($path).'/*.img')?:[] as $old)if(!is_link($old)&&filemtime($old)<time()-28800)unlink($old);
        return ['path'=>$path,'type'=>$image['type']];
    }catch(Throwable $e){
        $_SESSION['portal_auth']['avatar']=['file'=>$name,'checked'=>time(),'status'=>'unavailable']; return null;
    }
}
function portal_sso_forget_avatar(): void {
    $file=$_SESSION['portal_auth']['avatar']['file']??null;
    if(is_string($file))try{$path=portal_sso_avatar_file($file);if(is_file($path))unlink($path);}catch(Throwable $e){}
    unset($_SESSION['portal_auth']['avatar']);
}
function portal_sso_draft_photo(array $image): string {
    $extension=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$image['type']];
    $name='sso-'.hash('sha256',$image['body']).'.'.$extension;
    $dir=__DIR__.'/../uploads';$target=$dir.'/'.$name;
    if(is_link($dir)||is_link($target))throw new DomainException('Unsicherer Bildpfad.');
    if(is_file($target)&&hash_file('sha256',$target)===hash('sha256',$image['body']))return '/uploads/'.$name;
    $tmp=tempnam($dir,'.sso-');
    if(!$tmp)throw new RuntimeException('SSO-Profilbild konnte nicht gespeichert werden.');
    try{
        if(file_put_contents($tmp,$image['body'])!==strlen($image['body'])||!chmod($tmp,0644)||!rename($tmp,$target))throw new RuntimeException('SSO-Profilbild konnte nicht gespeichert werden.');
    }finally{if(is_file($tmp))unlink($tmp);}
    return '/uploads/'.$name;
}
function portal_sso_draft(array $c, array $account, array &$contacts, ?callable $request=null): string {
    $binding=hash('sha256',$c['portal_url']."\0".$account['sub']);
    foreach(array_merge($contacts,reserved_contact_records()) as $existing)if(($existing['_portal_binding']??'')===$binding){
        if(!empty($existing['_deleted_at']))throw new DomainException('Die SSO-vCard liegt im Papierkorb. Bitte wiederherstellen, statt einen zweiten Entwurf anzulegen.');
        return $existing['id'];
    }
    $photo='';
    if(!empty($account['avatar_available'])){
        $request??='portal_sso_http';
        $endpoint=$c['endpoints']['profile']??portal_sso_query($c['portal_url'],['api'=>'v1/profile']);
        $reply=$request($c,$endpoint,['sub'=>$account['sub']]);
        // Validate all identity claims before accepting binary data.
        $image=portal_sso_avatar_reply($c,$account['sub'],$reply);
        if($image!==null)$photo=portal_sso_draft_photo($image);
    }
    $first=trim($account['first_name']??'');$last=trim($account['last_name']??'');
    if($first===''&&$last===''){
        $display=trim($account['name']??'');
        if($display==='')$display=trim($account['username']??$account['sub']);
        $parts=preg_split('/\s+/u',$display,2);
        $first=$parts[0]??'';$last=$parts[1]??'';
    }
    $email=is_string($account['email']??null)&&filter_var($account['email'],FILTER_VALIDATE_EMAIL)?$account['email']:'';
    $id=make_contact_id($first,$last,$contacts);
    $contacts[]=['id'=>$id,'vorname'=>$first,'nachname'=>$last,'position'=>$account['job_title']??'',
        'telefon'=>$account['phone']??'','email'=>$email,'email_override'=>true,'bild'=>$photo,'fields'=>[],
        '_draft'=>true,'_portal_binding'=>$binding,'_portal_username'=>$account['username']??'', '_portal_name'=>$account['name']??''];
    return $id;
}
function portal_sso_provision(array &$c, array $accounts, array &$contacts, ?callable $request=null): int {
    $known=array_column($c['accounts']??[],'sub');$created=0;
    if(!isset($c['members'])){
        $c['members']=array_map(static fn($sub)=>['sub'=>$sub,'role'=>'admin','card_id'=>''],$c['admins']);
    }
    foreach($c['admins'] as $legacyAdmin){
        $legacyAdmin=(string)$legacyAdmin;
        if(!in_array($legacyAdmin,array_column($c['members'],'sub'),true))$c['members'][]=['sub'=>$legacyAdmin,'role'=>'admin','card_id'=>''];
    }
    $c['blocked']=$c['blocked']??[];
    foreach($known as $sub)if(portal_sso_assignment($c,$sub)===null)$c['blocked'][]=$sub;
    $c['blocked']=array_values(array_unique($c['blocked']));
    foreach($accounts as $account){
        $sub=$account['sub'];
        if(in_array($sub,$known,true)||in_array($sub,$c['blocked'],true)||portal_sso_assignment($c,$sub)!==null)continue;
        $id=portal_sso_draft($c,$account,$contacts,$request);
        $c['members'][]=['sub'=>$sub,'role'=>'user','card_id'=>$id];$created++;
    }
    $c['accounts']=$accounts;
    return $created;
}
function portal_sso_sync_accounts(array $c, array $accounts, ?callable $request=null): array {
    $contacts=load_json('contacts.json',[]);$before=$contacts;$old=$c;
    portal_sso_provision($c,$accounts,$contacts,$request);
    if($contacts!==$before)save_contacts($contacts);
    if($c!==$old){
        $config=get_config();$config['portal_sso']=json_encode($c,JSON_THROW_ON_ERROR);save_json('config.json',$config);
    }
    portal_sso_rebind_session($old,$c);
    return $c;
}
function portal_sso_notification(?array $c,mixed $token,string $body): void {
    if(!$c||empty($c['enabled'])||!portal_sso_https()||!portal_sso_token($token)||!portal_sso_token($c['notify_token']??null)||!hash_equals($c['notify_token'],$token)||strlen($body)>16384)throw new DomainException('Invalid notification.');
    $event=json_decode($body,true);
    if(!is_array($event)||($event['issuer']??null)!==$c['portal_url']||($event['client_id']??null)!==$c['client_id']||!portal_sso_token($event['event']??null))throw new DomainException('Invalid notification.');
    $old=load_json_file_path(data_path('portal-notification.json'),[]);
    if(($old['event']??'')===$event['event'])return;
    save_json('portal-notification.json',['event'=>$event['event'],'received'=>time(),'pending'=>true]);
    save_json('portal-sync.json',['connection'=>portal_sso_fingerprint($c),'checked'=>0,'status'=>'pending']);
}
function portal_sso_refresh_accounts(bool $force=false, ?callable $request=null): int {
    $c=portal_sso_config();
    if(!$c||empty($c['enabled'])||!portal_sso_supported())return 0;
    $state=load_json_file_path(data_path('portal-sync.json'),[]);
    if(!$force&&($state['connection']??'')===portal_sso_fingerprint($c)&&($state['checked']??0)>time()-60)return 0;
    $state=['connection'=>portal_sso_fingerprint($c),'checked'=>time(),'status'=>'unavailable'];save_json('portal-sync.json',$state);
    try{
        $request??='portal_sso_http';
        $endpoint=$c['endpoints']['accounts']??null;
        if(!is_string($endpoint))return 0;
        $accounts=portal_sso_accounts($c,$request($c,$endpoint,[]));
        $before=count($c['members']??$c['admins']);$c=portal_sso_sync_accounts($c,$accounts,$request);
        save_json('portal-sync.json',['connection'=>portal_sso_fingerprint($c),'checked'=>time(),'status'=>'ok']);
        $notice=load_json_file_path(data_path('portal-notification.json'),[]);if($notice){$notice['pending']=false;save_json('portal-notification.json',$notice);}
        return max(0,count($c['members'])-$before);
    }catch(Throwable $e){return 0;}
}
