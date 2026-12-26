#!/usr/bin/env python3
"""Real HTTP role isolation tests against an isolated PHP fixture.
The loopback router simulates trusted HTTPS; cookies are sent explicitly.
No external SSO requests, live data or actual credentials are used.
"""
import http.client
from http.cookies import SimpleCookie
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
checks = 0


def check(ok, message):
    global checks
    if not ok:
        raise AssertionError(message)
    checks += 1


with tempfile.TemporaryDirectory(prefix="vcard-team-") as temporary:
    fixture = Path(temporary)
    shutil.copytree(ROOT / "public", fixture / "public", ignore=shutil.ignore_patterns("uploads"))
    (fixture / "public/uploads").mkdir()
    (fixture / "data").mkdir()
    for name in ("config.sample.json", "contacts.sample.json"):
        shutil.copy(ROOT / "data" / name, fixture / "data" / name)
    config = json.loads((fixture / "data/config.sample.json").read_text())
    config.update(installed=True, admin_user="owner")
    config["admin_password_hash"] = subprocess.check_output(["php", "-r", "echo password_hash('test-password', PASSWORD_DEFAULT);"], text=True)
    portal = {"portal_url":"https://portal.example.test/", "client_id":"a"*64, "key":"b"*64,
              "enabled":True, "admins":["1"], "generation":"f"*64, "use_branding":False,
              "endpoints":{}, "accounts":[], "members":[{"sub":"1","role":"admin","card_id":""}, {"sub":"2","role":"user","card_id":"bb"}]}
    config["portal_sso"] = json.dumps(portal)
    (fixture / "data/config.json").write_text(json.dumps(config))
    (fixture / "data/contacts.json").write_text(json.dumps([{"id":"aa","vorname":"Foreign","nachname":"Card"},{"id":"bb","vorname":"Own","nachname":"Card"}]))
    (fixture / "router.php").write_text('''<?php
$_SERVER['HTTPS']='on';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if($path==='/portal-login')$path='/portal-login.php';
$file=realpath(__DIR__.'/public'.$path);
if(!$file||!str_starts_with($file,__DIR__.'/public/')||!is_file($file)){http_response_code(404);exit;}
$_SERVER['SCRIPT_NAME']=$path;
require $file;
''')
    # This fixture-only endpoint simulates a verified SSO exchange for route tests.
    (fixture / "public/seed-team.php").write_text('''<?php
require __DIR__.'/includes/functions.php';require __DIR__.'/includes/portal-sso.php';start_admin_session();if(!hash_equals(trim(file_get_contents(__DIR__.'/../data/test-seed-token')), $_SERVER['HTTP_X_FIXTURE_SEED']??'')){http_response_code(403);exit;}
$c=portal_sso_config();session_regenerate_id(true);
$_SESSION=['csrf'=>bin2hex(random_bytes(32)),'portal_auth'=>['sub'=>'2','connection'=>portal_sso_fingerprint($c),'expires'=>time()+600,'checked'=>time(),'services'=>['ticket'=>(time()+600).'.'.str_repeat('e',64),'expires'=>time()+600]]];
echo $_SESSION['csrf'];
''')
    # Offline API contract for a complete SSO-admin settings POST and subsequent requests.
    portal_source = fixture / "public/includes/portal-sso.php"
    portal_source.write_text(portal_source.read_text().replace("function portal_sso_http(", "function portal_sso_network_http(") + '''
function portal_sso_http(array $c,string $url,?array $data=null):array {
    parse_str(parse_url($url,PHP_URL_QUERY)??'', $q);
    if(($q['api']??'')==='v1'){
        $r=['version'=>1,'issuer'=>$c['portal_url'],'authorization_endpoint'=>$c['portal_url']];
        foreach(['connection','exchange','accounts','services','avatar'] as $a)$r[$a.'_endpoint']=portal_sso_query($c['portal_url'],['api'=>'v1/'.$a]);return $r;
    }
    if(($q['api']??'')==='v1/connection')return ['saml'=>load_json_file_path(data_path('saml-metadata.json'),[]),'version'=>1,'issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'redirect_uri'=>portal_sso_callback_url(),'launch_uri'=>$data['launch_uri']??null];
    if(in_array($q['api']??'', ['v1/exchange','v1/saml-session'],true))return ['iss'=>$c['portal_url'],'sub'=>($data['code']??'')===str_repeat('d',64)?'2':'1','name'=>'Portal Account','services_ticket'=>(time()+600).'.'.str_repeat('e',64),'services_expires'=>time()+600];
    if(($q['api']??'')==='v1/accounts')return ['issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'accounts'=>[['sub'=>'1','name'=>'SSO Admin','is_admin'=>1],['sub'=>'2','name'=>'User','is_admin'=>0]]];
    if(($q['api']??'')==='v1/services'&&is_file(data_path('session-revoked')))throw new RuntimeException('Session revoked');
    if(($q['api']??'')==='v1/services')return ['issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'services'=>[['name'=>'Other service','url'=>'https://cloud.example.test/','icon'=>'cloud']]];
    if(($q['api']??'')==='v1/avatar')return ['issuer'=>$c['portal_url'],'client_id'=>$c['client_id'],'sub'=>'1','avatar'=>['type'=>'image/png','data'=>'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jeb8AAAAASUVORK5CYII=']];
    throw new RuntimeException('Unexpected fixture endpoint');
}
''')
    (fixture / "public/seed-admin.php").write_text('''<?php
require __DIR__.'/includes/functions.php';require __DIR__.'/includes/portal-sso.php';start_admin_session();if(!hash_equals(trim(file_get_contents(__DIR__.'/../data/test-seed-token')), $_SERVER['HTTP_X_FIXTURE_SEED']??'')){http_response_code(403);exit;}
$c=portal_sso_config();foreach(['connection','exchange','accounts','services','avatar'] as $a)$c['endpoints'][$a]=portal_sso_query($c['portal_url'],['api'=>'v1/'.$a]);$c['endpoints']['authorization']=$c['portal_url'];
$c['accounts']=[['sub'=>'1','name'=>'SSO Admin','is_admin'=>true],['sub'=>'2','name'=>'User','is_admin'=>false]];
$cfg=get_config();$cfg['portal_sso']=json_encode($c);save_json('config.json',$cfg);
$_SESSION=['csrf'=>bin2hex(random_bytes(32)),'portal_auth'=>['sub'=>'1','name'=>'SSO Admin','connection'=>portal_sso_fingerprint($c),'expires'=>time()+600,'checked'=>time(),'services'=>['ticket'=>(time()+600).'.'.str_repeat('e',64),'expires'=>time()+600]]];echo $_SESSION['csrf'];
''')
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    import secrets, base64, zlib, xml.etree.ElementTree as ET
    seed_token=secrets.token_hex(32)
    (fixture / 'data/test-seed-token').write_text(seed_token)
    callback=f'https://127.0.0.1:{port}/portal-login'
    subprocess.check_call(['php',str(ROOT / 'tests/saml-http-fixture.php'),str(fixture / 'data'),callback,'init'])
    server = subprocess.Popen(["php","-S",f"127.0.0.1:{port}",str(fixture / "router.php")], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    cookies = {}

    def request(path, method="GET", data=None, extra_headers=None):
        body = data.encode() if isinstance(data,str) else urllib.parse.urlencode(data).encode() if data is not None else None
        headers = {"Cookie":"; ".join(f"{k}={v}" for k,v in cookies.items())}
        if body is not None:
            headers["Content-Type"] = "application/json" if isinstance(data,str) else "application/x-www-form-urlencoded"
        if path.startswith('/seed-'): headers['X-Fixture-Seed']=seed_token
        headers.update(extra_headers or {})
        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=10)
        conn.request(method, path, body=body, headers=headers)
        response = conn.getresponse()
        for name,value in response.getheaders():
            if name.lower()=="set-cookie":
                jar=SimpleCookie();jar.load(value)
                for key,morsel in jar.items(): cookies[key]=morsel.value
        result=(response.status,response.read().decode("utf-8",errors="replace"),response.headers)
        conn.close()
        return result

    def public_request(path):
        result=request(path)
        for _ in range(3):
            if result[0] not in (301,302,307,308): return result
            destination=result[2]['Location']
            if destination.startswith('/qr/'):
                parts=destination.split('?')[0].split('/')
                destination='/qr.php?'+urllib.parse.urlencode({'id':parts[2],'format':parts[3]})
            elif destination.startswith('/manifest.webmanifest'):
                destination=destination.replace('/manifest.webmanifest','/manifest.php',1)
            elif destination.endswith('/vcard'):
                destination='/vcard.php?id='+destination.split('/')[1]
            elif destination.count('/')==1:
                destination='/card.php?id='+destination[1:]
            result=request(destination)
        raise AssertionError('Public redirect chain did not converge')

    try:
        for attempt in range(100):
            try:
                request("/admin/login.php?local=1")
                break
            except OSError:
                time.sleep(0.05)
        import re
        status,body,headers=request('/admin/login.php?local=1')
        check(status==303 and 'name="password"' not in body,'Active SSO allowed a local bypass')
        status,csrf,_=request('/seed-admin.php')
        check(status==200 and len(csrf)==64,'Verified SSO administrator setup failed')
        check(request("/admin/settings.php")[0]==200,"Admin cannot open settings")
        status,body,_=request('/admin/settings.php',extra_headers={'X-Portal-Session-Check':'1'})
        check(status==200 and json.loads(body)['active'],'Background check did not confirm active SSO')
        (fixture / 'data/session-revoked').write_text('1')
        status,body,_=request('/admin/settings.php',extra_headers={'X-Portal-Session-Check':'1'})
        check(status==200 and json.loads(body)['active'] is False,'Background check retained a revoked central session')
        (fixture / 'data/session-revoked').unlink()
        status,csrf,_=request('/seed-admin.php')
        check(status==200,'Unable to restore independent test session')
        _,body,_=request("/admin/index.php")
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        status,csrf,_=request("/seed-team.php","POST",{"csrf_token":csrf})
        check(status==200 and len(csrf)==64,"User session setup failed")
        status,_,headers=request("/admin/index.php")
        check(status==302 and headers.get("Location")=="/admin/edit?id=bb","User not redirected to assigned card")
        status,body,_=request("/admin/edit.php?id=bb")
        check(status==200 and 'Meine vCard' in body and '/admin/settings' not in body and '/admin/update' not in body,"User editor or navigation incorrect")
        status,profile,_=request('/admin/profile.php')
        check(status==200 and 'Mein Profil' in profile and 'Profil im Produktionsportal verwalten' in profile,'Regular SSO user cannot open own central profile overview')
        check('data-suite-profile' in profile and 'Kontomenü öffnen' not in profile and 'href="/admin/profile"' in profile,'Profile must use the shared view and a direct header link')
        check(request("/admin/edit.php?id=aa")[0]==403,"User can read foreign editor")
        original=json.loads((fixture / "data/contacts.json").read_text())[0]
        check(request("/admin/edit.php?id=aa","POST",{"csrf_token":csrf,"vorname":"Hacked"})[0]==403,"User can write foreign card")
        check(request("/admin/preview.php","POST",{"csrf_token":csrf,"preview_id":"aa"})[0]==403,"User can preview foreign card")
        check(request("/admin/preview.php","POST",{"csrf_token":csrf,"preview_id":"bb","vorname":"Draft","nachname":"Own"})[0]==200,"User cannot preview own card")
        for page in ["new.php","delete.php","settings.php","datatypes.php","import_export.php","api.php","backup.php","trash.php","maintenance.php","update.php","portal.php"]:
            check(request("/admin/"+page)[0]==403,"User can access admin page "+page)
            check(request("/admin/"+page,"POST",{"csrf_token":csrf,"id":"bb","action":"delete"})[0]==403,"User can submit admin action "+page)
        check(request("/admin/edit.php?id=bb","POST",{"vorname":"No CSRF"})[0]==403,"User edit missing CSRF accepted")
        status,_,headers=request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"id":"aa","vorname":"Changed","nachname":"Own"})
        contacts=json.loads((fixture / "data/contacts.json").read_text())
        check(status==302 and headers.get("Location")=="/admin/edit?id=bb","User save did not return to own card")
        check(contacts[0]==original and contacts[1]["id"]=="bb" and contacts[1]["vorname"]=="Changed","User changed another record or contact ID")
        # Owners can publish/retract their card; foreign cards remain inaccessible.
        contacts[1]["_draft"]=True
        (fixture / "data/contacts.json").write_text(json.dumps(contacts))
        for path in ["/card.php?id=bb","/vcard.php?id=bb","/qr.php?id=bb&format=svg","/qr.php?id=bb&format=png","/manifest.php?id=bb"]:
            check(request(path)[0]==404,"Draft leaked at "+path)
        status,body,_=request("/admin/edit.php?id=bb")
        check(status==200 and 'name="publication"' in body,"Owner publication field missing")
        check('Entwurf · nicht öffentlich' in body and 'Öffentliche vCard öffnen' not in body,'Draft editor displayed public status or open action')
        check(request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"vorname":"Changed","nachname":"Own","publication":"published","_draft":"0"})[0]==302,"User cannot save draft")
        check(json.loads((fixture / "data/contacts.json").read_text())[1]["_draft"] is False,"Owner could not publish own draft")
        check(public_request("/card.php?id=bb")[0]==200 and public_request("/vcard.php?id=bb")[0]==200,"Owner publication not publicly available")
        check(request("/admin/edit.php?id=aa","POST",{"csrf_token":csrf,"publication":"draft"})[0]==403,"Owner could retract a foreign card")
        check(request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"publication":"invalid"})[0]==422,"Invalid publication accepted")
        check(request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"vorname":"Changed","nachname":"Own","publication":"draft"})[0]==302,"Owner could not retract own card")
        for path in ["/card.php?id=bb","/vcard.php?id=bb","/qr.php?id=bb&format=svg","/manifest.php?id=bb"]:
            check(request(path)[0]==404,"Retracted card remained public at "+path)
        check(public_request("/card.php?id=aa")[0]==200,"Existing published card became hidden")
        check(request("/admin/preview.php","POST",{"csrf_token":csrf,"preview_id":"bb","vorname":"Draft","nachname":"Preview"})[0]==200,"Private draft preview failed")
        request("/admin/logout.php","POST",{"csrf_token":csrf})
        _,csrf,_=request('/seed-admin.php')
        _,body,_=request("/admin/edit.php?id=bb")
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        check(request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"vorname":"Published","nachname":"Own","publication":"published"})[0]==302,"Admin cannot publish draft")
        check(public_request("/card.php?id=bb")[0]==200 and public_request("/vcard.php?id=bb")[0]==200,"Published draft did not become available")
        check(request("/admin/edit.php?id=bb","POST",{"csrf_token":csrf,"vorname":"Published","nachname":"Own","publication":"draft"})[0]==302,"Admin cannot retract any card")
        check(public_request("/card.php?id=bb")[0]==404,"Admin retraction left card public")
        _,body,_=request("/admin/index.php")
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        _,csrf,_=request("/seed-team.php","POST",{"csrf_token":csrf})
        # Changing assignments must invalidate already-open sessions.
        changed=dict(portal);changed["members"]=[dict(m) for m in portal["members"]];changed["members"][1]["card_id"]="aa"
        config["portal_sso"]=json.dumps(changed);(fixture / "data/config.json").write_text(json.dumps(config))
        check(request("/admin/edit.php?id=bb")[0]==302,"Reassignment retained old session permissions")
        _,csrf,_=request('/seed-admin.php')
        _,body,_=request("/admin/index.php")
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        _,csrf,_=request("/seed-admin.php","POST",{"csrf_token":csrf})
        status,body,_=request("/admin/portal.php")
        check(status==200 and 'SSO-Admin' in body and '/admin/settings' in body,"SSO admin team navigation unavailable")
        check('src="/admin/portal-avatar"' in body and 'Other service' in body,"SSO profile or services missing before save")
        status,body,_=request("/admin/portal.php","POST",{"csrf_token":csrf,"portal_url":portal['portal_url'],"portal_client":portal['client_id'],"portal_key":"","portal_enabled":"1","portal_roles[1]":"admin","portal_roles[2]":"user","portal_cards[1]":"aa","portal_cards[2]":"bb"})
        check(status==200 and 'Zuordnungen gespeichert' in body,"SSO admin card assignment failed")
        check('/admin/settings' in body and 'Meine vCard</a>' not in body,"Saving replaced admin navigation with restricted user menu")
        check('src="/admin/portal-avatar"' in body and 'Other service' in body,"Saving removed avatar or services")
        check(request("/admin/settings.php")[0]==200,"Saving invalidated next administrator request")
        check(request("/admin/portal-avatar.php")[0]==200,"Saving made avatar endpoint inaccessible")
        # Follow the actual SAML callback using independently signed synthetic assertions.
        def saml_login(subject):
            status,_,headers=request('/portal-login')
            authorization=urllib.parse.parse_qs(urllib.parse.urlparse(headers['Location']).query)
            check(status==303 and len(authorization['RelayState'][0])==64,'SAML start did not create an authorization redirect')
            xml=zlib.decompress(base64.b64decode(authorization['SAMLRequest'][0]),-15)
            request_id=ET.fromstring(xml).attrib['ID']
            response=subprocess.check_output(['php',str(ROOT / 'tests/saml-http-fixture.php'),str(fixture / 'data'),callback,'response',request_id,subject],text=True)
            post={'SAMLResponse':response,'RelayState':authorization['RelayState'][0],'portal_saml_bridge':'1'}
            result=request('/portal-login','POST',post)
            return result,post
        (status,_,headers),posted=saml_login('1')
        check(status==302 and headers['Location']=='/admin','SAML admin callback did not use internal destination')
        check(request('/admin/settings.php')[0]==200,'SAML callback lost inherited administrator rights')
        check(request('/admin/portal-avatar.php')[0]==200,'SAML callback lost avatar ticket')
        _,logout_body,_=request('/admin/settings.php')
        logout_csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',logout_body)[1]
        check(request('/admin/logout.php','POST',{'csrf_token':logout_csrf})[0]==302,'SAML logout failed')
        for path in ['/admin/login.php','/admin/login.php?local=1']:
            status,body,_=request(path)
            check(status==200 and 'Erneut anmelden' in body and 'Überall abmelden' in body and 'page=logout' in body and 'name="password"' not in body,'Logout failed to remain signed out without local bypass')
        (status,_,headers),posted=saml_login('1')
        check(status==302 and headers['Location']=='/admin','Explicit re-login after logout failed')
        check(request('/portal-login','POST',posted)[0]==302,'Consumed SAML callback was not rejected')
        (status,_,headers),posted=saml_login('2')
        check(status==302 and headers['Location']=='/admin','User SAML callback did not reach admin dispatcher')
        status,_,headers=request('/admin/index.php')
        check(status==302 and headers['Location']=='/admin/edit?id=bb','SAML user not redirected to assigned card')
        check(request('/admin/edit.php?id=aa')[0]==403 and request('/admin/settings.php')[0]==403,'SAML callback elevated a regular user')
        # Consume the old callback once more to show the retry-only error page.
        request('/portal-login','POST',posted)
        status,body,_=request('/admin/login.php')
        check(status==200 and 'Mit dem Produktionsportal anmelden' in body and 'name="password"' not in body,'SAML error exposed a local password form')
        status,body,headers=request('/admin/login.php?local=1')
        check(status==303 and 'name="password"' not in body,'local=1 bypassed mandatory SSO')
        notification_config=json.loads(json.loads((fixture / "data/config.json").read_text())['portal_sso'])
        event=json.dumps({'issuer':portal['portal_url'],'client_id':portal['client_id'],'event':'f'*64})
        check(request('/portal-sync.php')[0]==405,'Notification endpoint accepted GET')
        check(request('/portal-sync.php','POST',event)[0]==403,'Notification endpoint accepted missing credential')
        notify_headers={'X-Portal-Notify':notification_config['notify_token']}
        check(request('/portal-sync.php','POST',event,notify_headers)[0]==202,'Authenticated notification not accepted')
        check(request('/portal-sync.php','POST',event,notify_headers)[0]==202,'Duplicate notification not idempotent')
        check(request('/admin/edit.php?id=bb')[0]==200,'Notification broke unchanged user card access')
        # Canonical initials change while the internal SSO card ID stays stable.
        _,body,_=request('/admin/edit.php?id=bb')
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        check(request('/admin/edit.php?id=bb','POST',{'csrf_token':csrf,'vorname':'Till','nachname':'Esser','publication':'published'})[0]==302,'Owner rename failed')
        status,_,headers=request('/card.php?id=bb')
        check(status==308 and headers['Location']=='/te','Old printed link did not redirect to initials')
        check(request('/card.php?id=te')[0]==200,'Canonical initials card missing')
        _,body,_=request('/admin/edit.php?id=bb')
        section=re.search(r'<section class="card mb-4" aria-labelledby="publication-status-heading">(.*?)</section>',body,re.S)[1]
        check('Öffentlich' in section and 'Öffentliche vCard öffnen' in section,'Published editor status/open action missing')
        check('/te' in section and '/bb' in section and 'Alte Adressen und Weiterleitungen' in section,'Editor omitted main address or historical redirect')
        for path,target in [('/vcard.php?id=bb','/te/vcard'),('/qr.php?id=bb&format=svg','/qr/te/svg'),('/manifest.php?id=bb','/manifest.webmanifest?id=te')]:
            status,_,headers=request(path)
            check(status==308 and headers['Location']==target,'Old endpoint not redirected: '+path)
        check(request('/admin/edit.php?id=bb')[0]==200,'Canonical URL change broke SSO card ownership')
        request('/admin/edit.php?id=bb','POST',{'csrf_token':csrf,'vorname':'Till','nachname':'Muster','publication':'published'})
        check(request('/card.php?id=te')[2]['Location']=='/tm' and request('/card.php?id=bb')[2]['Location']=='/tm','Historical addresses did not point directly to newest slug')
        request('/admin/edit.php?id=bb','POST',{'csrf_token':csrf,'vorname':'Till','nachname':'Muster','publication':'draft'})
        check(request('/card.php?id=te')[0]==404 and request('/card.php?id=tm')[0]==404,'Historical alias exposed a retracted card')
        _,body,_=request('/admin/edit.php?id=bb')
        section=re.search(r'<section class="card mb-4" aria-labelledby="publication-status-heading">(.*?)</section>',body,re.S)[1]
        check('Entwurf · nicht öffentlich' in section and '<a href=' not in section and '/te' in section,'Retracted editor exposed clickable public addresses or lost history')
        # SSO branding locks the visible fields and ignores forged local overrides.
        _,csrf,_=request('/seed-admin.php')
        raw=json.loads((fixture / 'data/config.json').read_text());brand_portal=json.loads(raw['portal_sso']);brand_portal['use_branding']=True;raw['portal_sso']=json.dumps(brand_portal)
        (fixture / 'data/config.json').write_text(json.dumps(raw))
        status,body,_=request('/admin/settings.php')
        check(status==200 and '<fieldset disabled>' in body and 'name="theme_mode" class="form-select" disabled' in body,'SSO branding fields not disabled')
        csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
        settings={key:raw.get(key,'') for key in ['logo_link','privacy_url','imprint_url','home_redirect_url','contact_email','email_domain','email_pattern','admin_user']}
        settings.update(csrf_token=csrf,company_name='FORGED',company_color='#ff0000',delete_company_logo='1',theme_mode='dark')
        check(request('/admin/settings.php','POST',settings)[0]==200,'Locked branding prevented saving unrelated settings')
        saved=json.loads((fixture / 'data/config.json').read_text())
        check(all(saved.get(key)==raw.get(key) for key in ['company_name','company_color','company_logo','theme_mode']),'Forged POST changed SSO-managed local branding fallback')
        print(f"OK: {checks} team HTTP checks passed.")
    finally:
        server.terminate()
        server.wait(timeout=10)
