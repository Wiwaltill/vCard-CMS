<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/portal-sso.php';
require_installed(); require_login();
if ($_SERVER['REQUEST_METHOD']==='GET') portal_sso_refresh_accounts();
$config = get_config(); $message=''; $error='';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['action'] ?? '')==='sync') {
            $currentPortal=portal_sso_config();
            if (!$currentPortal || empty($currentPortal['enabled'])) throw new DomainException('Bitte zuerst die Portalanmeldung aktivieren.');
            $count=portal_sso_refresh_accounts(true);
            $state=load_json_file_path(data_path('portal-sync.json'),[]);
            if (($state['status']??'')!=='ok') throw new DomainException('Die Freigaben konnten nicht bestätigt werden. Bestehende Karten bleiben unverändert.');
            $message=$count.' neue Kontozuordnungen abgeglichen. Neue Karten stehen als Entwurf bereit.';
        } else {
            $input=$_POST;
            if(isset($input['portal_status_present'])){
                $current=portal_sso_config();$central=array_column(array_filter($current['accounts']??[],static fn($a)=>($a['is_admin']??false)===true),'sub');
                foreach($input['portal_roles']??[] as $sub=>$role)if(!isset($input['portal_active'][$sub])&&!in_array((string)$sub,$central,true))$input['portal_roles'][$sub]='';
            }
            portal_sso_save_assignments($input);
        }
        if ($message==='') $message='Zuordnungen gespeichert.';
    } catch (DomainException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { $error='Die Verbindung konnte nicht geprüft werden. Die bisherigen Einstellungen bleiben erhalten.'; }
}
// Never render a restricted menu from a session invalidated during this request.
require_login();
$c=portal_sso_config();
include __DIR__.'/../includes/header.php';
require_once __DIR__.'/../includes/AccountUi.php';
?>
<h1 class="h3 mb-3">Team</h1>
<p class="text-body-secondary">Konten, Rollen und persönliche vCards verwalten.</p>
<?php if($message): ?><div class="alert alert-success" role="status"><?= h($message) ?></div><?php endif; ?>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if($c): ?>
<form method="post" data-suite-async class="card mb-4"><div class="card-body"><?= csrf_field() ?>
<fieldset class="mb-3"><legend class="h5">Konten</legend>
<p class="text-body-secondary">Ordne jedem Konto eine Rolle und bei Bedarf eine persönliche vCard zu. SSO-Admins haben automatisch vollständigen Zugriff.</p>
<div class="suite-team">
<?php $activeCards=load_contacts(); foreach($c['accounts'] ?? [] as $i=>$account): $localRoles=$c;$localRoles['accounts']=[];$assignment=portal_sso_assignment($localRoles,$account['sub']); ?>
<div class="suite-account-row"><input type="hidden" name="portal_status_present" value="1"><?php if(($account['is_admin']??false)===true): ?><input type="hidden" name="portal_roles[<?= h($account['sub']) ?>]" value="<?= h($assignment['role']??'admin') ?>"><input type="hidden" name="portal_active[<?= h($account['sub']) ?>]" value="1"><?php endif ?>
<?php PortalSuiteUi\AccountUi::row(['name'=>$account['name'],'username'=>$account['username']??'','email'=>$account['email']??'','self'=>($_SESSION['portal_auth']['sub']??null)===$account['sub']],function()use($account,$assignment){PortalSuiteUi\AccountUi::controls(['name'=>$account['name'],'roles'=>['admin'=>'Admin','user'=>'Nutzer'],'role'=>($account['is_admin']??false)?'admin':($assignment['role']??'user'),'role_name'=>'portal_roles['.$account['sub'].']','status_name'=>'portal_active['.$account['sub'].']','active'=>($account['is_admin']??false)||$assignment!==null,'disabled'=>($account['is_admin']??false)===true]);}); ?>
<div class="mt-2"><label class="small" for="portal_card_<?= $i ?>">Persönliche vCard</label>
<div><label class="visually-hidden" for="portal_card_<?= $i ?>">vCard für <?= h($account['name']) ?></label><select class="form-select form-select-sm" id="portal_card_<?= $i ?>" name="portal_cards[<?= h($account['sub']) ?>]">
<option value="">Automatisch SSO-Entwurf anlegen</option>
<?php if(!empty($assignment['card_id']) && !in_array($assignment['card_id'],array_column($activeCards,'id'),true)): ?><option value="<?= h($assignment['card_id']) ?>" selected>Nicht verfügbar (<?= h($assignment['card_id']) ?>) – wiederherstellen oder neu zuordnen</option><?php endif; ?>
<?php foreach($activeCards as $card): ?><option value="<?= h($card['id']) ?>" <?= ($assignment['card_id']??'')===$card['id']?'selected':'' ?>><?= h(trim(($card['vorname']??'').' '.($card['nachname']??''))) ?> (<?= h(contact_slug($card)) ?>)<?= !empty($card['_draft'])?' · Entwurf':'' ?></option><?php endforeach; ?>
</select></div></div></div>
<?php endforeach; ?></div>

<p class="small text-body-secondary"><?php if(!empty($c['notifications_registered'])): ?>Automatische SSO-Benachrichtigungen sind eingerichtet.<?php else: ?>Für direkte Änderungsbenachrichtigungen das SSO aktualisieren und die Verbindung erneut speichern.<?php endif; ?></p>
</fieldset>
<button class="btn btn-primary">Zuordnungen speichern</button>
</div></form>
<section class="card card-body mb-3"><h2 class="h5">Rollen</h2><p>Im SSO bestätigte Admins erhalten automatisch vollständige Adminrechte im CMS. Die lokale Rollenzuordnung bleibt als Grundlage für reguläre Konten erhalten. Neue reguläre Freigaben aus dem SSO erhalten automatisch die Rolle Nutzer und eine vCard als Entwurf. Admin hat vollständigen Zugriff und kann ebenfalls eine persönliche vCard zugeordnet bekommen. Nutzer kann nur die ausgewählte aktive vCard bearbeiten. Ohne Rolle ist keine Anmeldung möglich; ausdrücklich gesperrte Konten bleiben gesperrt. Wird für Nutzer keine vorhandene Karte gewählt, wird ein SSO-Entwurf angelegt beziehungsweise wiederverwendet. Bestehende Administrator-Zuordnungen bleiben erhalten.</p></section>
<form method="post" data-suite-async class="mb-3"><?= csrf_field() ?><button name="action" value="sync" class="btn btn-outline-primary">Freigaben jetzt abgleichen</button></form>
<?php else: ?><section class="card card-body mb-3 suite-team"><h2 class="h5">Konten</h2><div class="suite-account-row"><?php PortalSuiteUi\AccountUi::row(['name'=>$accountName,'username'=>$headerConfig['admin_user']??'','email'=>$headerConfig['admin_email']??'','self'=>true],fn()=>PortalSuiteUi\AccountUi::controls(['name'=>$accountName,'roles'=>['admin'=>'Admin'],'role'=>'admin','active'=>true,'disabled'=>true])); ?><a class="small" href="/admin/profile">Mein Profil</a></div></section><section class="card card-body mb-3"><h2 class="h5">Rollen</h2><p class="small mb-0">Admin verwaltet das CMS. Über SSO können zusätzlich persönliche Nutzerzugänge mit einer zugeordneten vCard freigegeben werden.</p></section><div class="alert alert-info">Die SSO-Kopplung wird in den <a href="/admin/settings#settings-portal">Einstellungen</a> eingerichtet. Danach können hier Rollen und vCards zugeordnet werden.</div><?php endif; ?>
<?php if(empty($c['enabled'])): ?><section class="card card-body"><h2 class="h5">Lokaler Zugang</h2><p>Bei aktivierter Portalverbindung ist der lokale Passwortlogin gesperrt; die Anmeldung erfolgt über SAML. Portal-Sitzungen gelten höchstens acht Stunden; Kontofreigaben werden spätestens nach 60 Sekunden beim nächsten Admin-Aufruf erneut geprüft. Bei Portal-Ausfall wird kein neuer SSO-Zugriff gewährt. Beim Abmelden wird nur die Sitzung dieser Anwendung beendet.</p></section><?php endif ?>

<?php include __DIR__.'/../includes/footer.php'; ?>
