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
        } else portal_sso_save_assignments($_POST);
        if ($message==='') $message='Zuordnungen gespeichert.';
    } catch (DomainException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { $error='Die Verbindung konnte nicht geprüft werden. Die bisherigen Einstellungen bleiben erhalten.'; }
}
// Never render a restricted menu from a session invalidated during this request.
require_login();
$c=portal_sso_config();
include __DIR__.'/../includes/header.php';
?>
<h1 class="mb-3">Team</h1>
<p class="text-body-secondary">Konten, Rollen und persönliche vCards verwalten.</p>
<?php if($message): ?><div class="alert alert-success" role="status"><?= h($message) ?></div><?php endif; ?>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if($c): ?>
<form method="post" data-suite-async class="card mb-4"><div class="card-body"><?= csrf_field() ?>
<fieldset class="mb-3"><legend class="h5">Konten</legend>
<p class="text-body-secondary">Ordne jedem Konto eine Rolle und bei Bedarf eine persönliche vCard zu. SSO-Admins haben automatisch vollständigen Zugriff.</p>
<div class="suite-team">
<?php $activeCards=load_contacts(); foreach($c['accounts'] ?? [] as $i=>$account): $localRoles=$c;$localRoles['accounts']=[];$assignment=portal_sso_assignment($localRoles,$account['sub']); ?>
<details class="suite-account-row border-top py-2"><summary data-suite-edit-details><strong><?= h($account['name']) ?></strong><?php if(($account['is_admin']??false)===true): ?> <span class="badge text-bg-primary">SSO-Admin</span><?php endif; ?><small class="text-body-secondary ms-2"><?= h($account['sub']) ?></small></summary>
<div class="row g-2 mt-1"><div class="col-sm-6"><?php if(($account['is_admin']??false)===true): ?><p class="small text-body-secondary mb-1">Admin über SSO; Auswahl gilt nach Entzug der SSO-Adminrolle.</p><?php endif; ?><label class="visually-hidden" for="portal_role_<?= $i ?>">Rolle für <?= h($account['name']) ?></label><select class="form-select" id="portal_role_<?= $i ?>" data-portal-card="portal_card_<?= $i ?>" name="portal_roles[<?= h($account['sub']) ?>]">
<option value="">Kein Zugang</option><option value="admin" <?= ($assignment['role']??'')==='admin'?'selected':'' ?>>Admin</option><option value="user" <?= ($assignment['role']??'')==='user'?'selected':'' ?>>Nutzer</option></select></div>
<div class="col-sm-6"><label class="visually-hidden" for="portal_card_<?= $i ?>">vCard für <?= h($account['name']) ?></label><select class="form-select" id="portal_card_<?= $i ?>" name="portal_cards[<?= h($account['sub']) ?>]">
<option value="">Automatisch SSO-Entwurf anlegen</option>
<?php if(!empty($assignment['card_id']) && !in_array($assignment['card_id'],array_column($activeCards,'id'),true)): ?><option value="<?= h($assignment['card_id']) ?>" selected>Nicht verfügbar (<?= h($assignment['card_id']) ?>) – wiederherstellen oder neu zuordnen</option><?php endif; ?>
<?php foreach($activeCards as $card): ?><option value="<?= h($card['id']) ?>" <?= ($assignment['card_id']??'')===$card['id']?'selected':'' ?>><?= h(trim(($card['vorname']??'').' '.($card['nachname']??''))) ?> (<?= h(contact_slug($card)) ?>)<?= !empty($card['_draft'])?' · Entwurf':'' ?></option><?php endforeach; ?>
</select></div></div><button class="btn btn-primary mt-3">Änderungen speichern</button></details>
<?php endforeach; ?></div>

<p class="small text-body-secondary"><?php if(!empty($c['notifications_registered'])): ?>Automatische SSO-Benachrichtigungen sind eingerichtet.<?php else: ?>Für direkte Änderungsbenachrichtigungen das SSO aktualisieren und die Verbindung erneut speichern.<?php endif; ?></p>
</fieldset>
<button class="btn btn-primary">Zuordnungen speichern</button>
</div></form>
<details class="card card-body mb-3"><summary>Rollen</summary><p>Im SSO bestätigte Admins erhalten automatisch vollständige Adminrechte im CMS. Die lokale Rollenzuordnung bleibt als Grundlage für reguläre Konten erhalten. Neue reguläre Freigaben aus dem SSO erhalten automatisch die Rolle Nutzer und eine vCard als Entwurf. Admin hat vollständigen Zugriff und kann ebenfalls eine persönliche vCard zugeordnet bekommen. Nutzer kann nur die ausgewählte aktive vCard bearbeiten. Ohne Rolle ist keine Anmeldung möglich; ausdrücklich gesperrte Konten bleiben gesperrt. Wird für Nutzer keine vorhandene Karte gewählt, wird ein SSO-Entwurf angelegt beziehungsweise wiederverwendet. Bestehende Administrator-Zuordnungen bleiben erhalten.</p></details>
<form method="post" data-suite-async class="mb-3"><?= csrf_field() ?><button name="action" value="sync" class="btn btn-outline-primary">Freigaben jetzt abgleichen</button></form>
<?php else: ?><div class="alert alert-info">Die SSO-Kopplung wird in den <a href="/admin/settings#settings-portal">Einstellungen</a> eingerichtet. Danach können hier Rollen und vCards zugeordnet werden.</div><?php endif; ?>
<section class="card card-body"><h2 class="h5">Lokaler Zugang</h2><p>Bei aktivierter Portalverbindung ist der lokale Passwortlogin gesperrt; die Anmeldung erfolgt über SAML. Portal-Sitzungen gelten höchstens acht Stunden; Kontofreigaben werden spätestens nach 60 Sekunden beim nächsten Admin-Aufruf erneut geprüft. Bei Portal-Ausfall wird kein neuer SSO-Zugriff gewährt. Beim Abmelden wird nur die Sitzung dieser Anwendung beendet.</p></section>

<?php include __DIR__.'/../includes/footer.php'; ?>
