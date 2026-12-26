<?php
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/../includes/functions.php';
require_installed();
require_login();

$config = get_config();
$success = false;
$portalMessage=''; $portalError='';
require_once __DIR__.'/../includes/portal-sso.php';
$settingsPortal=portal_sso_config();
require __DIR__.'/../includes/portal-pairing-adapter.php';
$brandingLocked=!empty($settingsPortal['enabled'])&&!empty($settingsPortal['use_branding']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action']??'')==='portal-save') {
    try {
        portal_sso_save($_POST, null, true);
        $portalMessage='SSO-Verbindung gespeichert. Bestehende Zuordnungen dieser Verbindung bleiben erhalten. Das aktualisierte Design erscheint beim nächsten Seitenaufruf.';
    } catch (DomainException $e) { $portalError=$e->getMessage(); }
    catch (Throwable $e) { $portalError='Die Verbindung konnte nicht geprüft werden. Die bisherigen Einstellungen bleiben erhalten.'; }
    require_login();
    if (($_SERVER['HTTP_ACCEPT']??'')==='application/json') {
        header('Content-Type: application/json');
        http_response_code($portalError!==''?422:200);
        echo json_encode(['message'=>$portalError!==''?$portalError:$portalMessage,'enabled'=>!empty(portal_sso_config()['enabled'])]); exit;
    }
    $config=get_config(); $settingsPortal=portal_sso_config();
    $brandingLocked=!empty($settingsPortal['enabled'])&&!empty($settingsPortal['use_branding']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $oldLogo = $config['company_logo'] ?? '';
    if(!$brandingLocked){
        $config['company_name'] = trim($_POST['company_name']);
        $config['company_color'] = trim($_POST['company_color']);
    }
    $config['logo_link'] = trim($_POST['logo_link']);
    $config['privacy_url'] = trim($_POST['privacy_url']);
    $config['imprint_url'] = trim($_POST['imprint_url']);
    $config['home_redirect_url'] = trim($_POST['home_redirect_url']);
    $config['contact_email'] = trim($_POST['contact_email']);
    $config['email_domain'] = strtolower(trim($_POST['email_domain']));
    $config['email_domain'] = preg_replace('/^@/', '', $config['email_domain']);
    $config['email_pattern'] = $_POST['email_pattern'];
    $config['admin_user'] = trim($_POST['admin_user']);
    $adminEmail = $_POST['admin_email'] ?? ($config['admin_email'] ?? '');
    if (!is_string($adminEmail) || strlen($adminEmail) > 254 || (trim($adminEmail) !== '' && !filter_var(trim($adminEmail), FILTER_VALIDATE_EMAIL))) {
        http_response_code(422); exit('Bitte eine gültige Admin-E-Mail-Adresse eingeben.');
    }
    $config['admin_email'] = strtolower(trim($adminEmail));
    $config['language'] = in_array(($_POST['language'] ?? 'auto'), ['auto', 'de', 'en'], true) ? $_POST['language'] : 'auto';
    $config['theme'] = in_array(($_POST['theme'] ?? 'classic'), ['classic', 'minimal', 'glass'], true) ? $_POST['theme'] : 'classic';
    if(!$brandingLocked)$config['theme_mode'] = in_array(($_POST['theme_mode'] ?? 'auto'), ['auto', 'light', 'dark'], true) ? $_POST['theme_mode'] : 'auto';
    $config['darkmode_default'] = ($config['theme_mode'] === 'dark');
    $config['pwa_enabled'] = isset($_POST['pwa_enabled']);

    if (!empty($_POST['admin_password'])) {
        if (!is_string($_POST['admin_password']) || strlen($_POST['admin_password']) < 8) {
            http_response_code(422);
            exit('Password must contain at least 8 characters.');
        }
        $config['admin_password_hash'] = password_hash($_POST['admin_password'], PASSWORD_DEFAULT);
    }

    if (!$brandingLocked && isset($_POST['delete_company_logo']) && !empty($config['company_logo'])) {
        $config['company_logo'] = '';
    }

    $logo = ($brandingLocked || isset($_POST['delete_company_logo'])) ? '' : upload_image('company_logo', 'logo');
    if ($logo !== '') {
        $config['company_logo'] = $logo;
    }

    save_json('config.json', $config);
    if ($oldLogo !== ($config['company_logo'] ?? '')) remove_unreferenced_image($oldLogo);
    if (empty($_SESSION['portal_auth'])) $_SESSION['admin_fingerprint'] = auth_fingerprint($config);
    $success = true;
}

$displayBrand=portal_display_config($config);
include __DIR__ . '/../includes/header.php';

?>


<h1 class="mb-4"><?= h(admin_t('settings', $config)) ?></h1>

<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Bereiche der Einstellungen">
<a class="btn btn-sm btn-outline-secondary" href="#settings-company"><i class="bi bi-building me-1" aria-hidden="true"></i>Firmendaten</a>
<a class="btn btn-sm btn-outline-secondary" href="#settings-portal"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>SSO-Kopplung</a>
<a class="btn btn-sm btn-outline-secondary" href="#settings-links"><i class="bi bi-link me-1" aria-hidden="true"></i>Links</a>
<a class="btn btn-sm btn-outline-secondary" href="#settings-email"><i class="bi bi-envelope me-1" aria-hidden="true"></i>E-Mail-Automatik</a>
<a class="btn btn-sm btn-outline-secondary" href="#settings-account"><i class="bi bi-person-gear me-1" aria-hidden="true"></i>Notfallzugang</a>
<a class="btn btn-sm btn-outline-secondary" href="#settings-appearance"><i class="bi bi-palette me-1" aria-hidden="true"></i>Darstellung & Sprache</a>
<a class="btn btn-sm btn-outline-secondary" href="#server-check"><i class="bi bi-heart-pulse me-1" aria-hidden="true"></i>Server-Check</a>
</nav>
<?php if ($success): ?>
    <div class="alert alert-success"><?= h(admin_t('saved', $config)) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" data-unsaved-warning><?= csrf_field() ?>

    <div id="settings-company" class="card bg-body shadow-sm mb-4 settings-anchor">
        <div class="card-header"><?= h(admin_t('company_data', $config)) ?></div>
        <div class="card-body">
            <?php if($brandingLocked): ?><p class="text-body-secondary">Firmenname, Logo, Farben und Farbmodus werden vom SSO übernommen. Änderungen erfolgen im Produktionsportal. Die lokalen Werte bleiben als Rückfall erhalten. <a href="#settings-portal">Übernahme verwalten</a></p><?php endif; ?>
            <fieldset <?= $brandingLocked?'disabled':'' ?>>
            <div class="row">
                <div class="col-md-8 mb-3">
                    <label class="form-label"><?= h(admin_t('company_name', $config)) ?></label>
                    <input type="text" name="company_name" value="<?= h(($brandingLocked?$displayBrand:$config)['company_name']) ?>" class="form-control" required>
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label"><?= h(admin_t('company_color', $config)) ?></label>
                    <input type="color" name="company_color" value="<?= h(($brandingLocked?$displayBrand:$config)['company_color']) ?>" class="form-control form-control-color">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label"><?= h(admin_t('company_logo', $config)) ?></label>

                <?php if (!empty(($brandingLocked?$displayBrand:$config)['company_logo'])): ?>
                    <div class="mb-2 d-flex align-items-center gap-3">
                        <img src="<?= h(($brandingLocked?$displayBrand:$config)['company_logo']) ?>" height="70" alt="Logo">
                        <button type="submit" name="delete_company_logo" value="1" class="btn btn-danger btn-sm" onclick="return confirm('<?= h(admin_t('company_logo', $config)) ?> <?= h(admin_t('delete_file_confirm', $config)) ?>');">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <input type="file" name="company_logo" class="form-control" accept=".png,.jpg,.jpeg,.webp">
                <div class="form-text"><?= h(admin_t('logo_replace', $config)) ?></div>
            </div>

            </fieldset>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('logo_link', $config)) ?></label>
                    <input type="url" name="logo_link" value="<?= h($config['logo_link']) ?>" class="form-control">
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('home_redirect', $config)) ?></label>
                    <input type="url" name="home_redirect_url" value="<?= h($config['home_redirect_url']) ?>" class="form-control">
                    <div class="form-text"><?= h(admin_t('home_redirect_help', $config)) ?></div>
                </div>
            </div>

        </div>
    </div>

    <div id="settings-links" class="card bg-body shadow-sm mb-4 settings-anchor">
        <div class="card-header"><?= h(admin_t('links', $config)) ?></div>
        <div class="card-body">

            <div class="row">

                <div class="col-12 mb-3">
                    <label class="form-label"><?= h(admin_t('contact_email_404', $config)) ?></label>
                    <input type="email" name="contact_email" value="<?= h($config['contact_email']) ?>" class="form-control">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('imprint_link', $config)) ?></label>
                    <input type="url" name="imprint_url" value="<?= h($config['imprint_url']) ?>" class="form-control">
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('privacy_link', $config)) ?></label>
                    <input type="url" name="privacy_url" value="<?= h($config['privacy_url']) ?>" class="form-control">
                </div>
            </div>

        </div>
    </div>

    <div id="settings-email" class="card bg-body shadow-sm mb-4 settings-anchor">
        <div class="card-header"><?= h(admin_t('email_auto', $config)) ?></div>
        <div class="card-body">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('mail_domain', $config)) ?></label>
                    <div class="input-group">
                        <span class="input-group-text">@</span>
                        <input type="text" name="email_domain" value="<?= h($config['email_domain']) ?>" class="form-control" required>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('mail_pattern', $config)) ?></label>
                    <select name="email_pattern" class="form-select">
                        <option value="vorname" <?= ($config['email_pattern'] === 'vorname') ? 'selected' : '' ?>><?= h(admin_t('first_name_pattern', $config)) ?> — alex@domain.de</option>
                        <option value="nachname" <?= ($config['email_pattern'] === 'nachname') ? 'selected' : '' ?>><?= h(admin_t('last_name_pattern', $config)) ?> — mustermann@domain.de</option>
                        <option value="initialen" <?= ($config['email_pattern'] === 'initialen') ? 'selected' : '' ?>><?= h(admin_t('initials_pattern', $config)) ?> — am@domain.de</option>
                        <option value="vorname.nachname" <?= ($config['email_pattern'] === 'vorname.nachname') ? 'selected' : '' ?>><?= h(admin_t('first_last_pattern', $config)) ?> — alex.mustermann@domain.de</option>
                        <option value="v.nachname" <?= ($config['email_pattern'] === 'v.nachname') ? 'selected' : '' ?>><?= h(admin_t('initial_last_pattern', $config)) ?> — a.mustermann@domain.de</option>
                        <option value="vorname_nachname" <?= ($config['email_pattern'] === 'vorname_nachname') ? 'selected' : '' ?>><?= h(admin_t('first_last_underscore_pattern', $config)) ?> — alex_mustermann@domain.de</option>
                        <option value="vornamenachname" <?= ($config['email_pattern'] === 'vornamenachname') ? 'selected' : '' ?>><?= h(admin_t('firstlast_pattern', $config)) ?> — alexmustermann@domain.de</option>
                    </select>
                </div>
            </div>

        </div>
    </div>

    <div id="settings-account" class="card bg-body shadow-sm mb-4 settings-anchor">
        <div class="card-header"><?= h(admin_t('user_admin', $config)) ?></div>
        <div class="card-body">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('admin_username', $config)) ?></label>
                    <input type="text" name="admin_user" value="<?= h($config['admin_user']) ?>" class="form-control" required>
                    <label class="form-label mt-3"><?= h(maintenance_t('Admin-E-Mail (optional)', 'Admin email (optional)')) ?></label>
                    <input type="email" name="admin_email" value="<?= h($config['admin_email'] ?? '') ?>" maxlength="254" class="form-control" autocomplete="email">
                    <div class="form-text"><?= h(maintenance_t('Alternativ zum Benutzernamen für die lokale Anmeldung.', 'Alternative to the username for local sign-in.')) ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label"><?= h(admin_t('new_password', $config)) ?></label>
                    <input type="password" name="admin_password" class="form-control" autocomplete="new-password">
                    <div class="form-text"><?= h(admin_t('password_empty_help', $config)) ?></div>
                </div>
            </div>

        </div>
    </div>


    <div id="settings-appearance" class="card bg-body shadow-sm mb-4 settings-anchor">
        <div class="card-header"><?= h(admin_t('appearance_language', $config)) ?></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3"><label class="form-label"><?= h(admin_t('language', $config)) ?></label><select name="language" class="form-select">
                        <option value="auto" <?= ($config['language'] ?? 'auto') === 'auto' ? 'selected' : '' ?>><?= h(admin_t('language_auto', $config)) ?></option>
                        <option value="de" <?= ($config['language'] ?? 'auto') === 'de' ? 'selected' : '' ?>><?= h(admin_t('german', $config)) ?></option>
                        <option value="en" <?= ($config['language'] ?? 'auto') === 'en' ? 'selected' : '' ?>><?= h(admin_t('english', $config)) ?></option>
                    </select></div>
                <div class="col-md-3 mb-3"><label class="form-label"><?= h(admin_t('theme', $config)) ?></label><select name="theme" class="form-select">
                        <option value="classic" <?= ($config['theme'] ?? 'classic') === 'classic' ? 'selected' : '' ?>>Classic</option>
                        <option value="minimal" <?= ($config['theme'] ?? 'classic') === 'minimal' ? 'selected' : '' ?>>Minimal</option>
                        <option value="glass" <?= ($config['theme'] ?? 'classic') === 'glass' ? 'selected' : '' ?>>Glass</option>
                    </select></div>
                <div class="col-md-3 mb-3"><label class="form-label"><?= h(admin_t('color_mode', $config)) ?></label><select name="theme_mode" class="form-select" <?= $brandingLocked?'disabled':'' ?>>
                        <option value="auto" <?= theme_mode($brandingLocked?$displayBrand:$config) === 'auto' ? 'selected' : '' ?>><?= h(admin_t('auto', $config)) ?></option>
                        <option value="light" <?= theme_mode($brandingLocked?$displayBrand:$config) === 'light' ? 'selected' : '' ?>><?= h(admin_t('light', $config)) ?></option>
                        <option value="dark" <?= theme_mode($brandingLocked?$displayBrand:$config) === 'dark' ? 'selected' : '' ?>><?= h(admin_t('dark', $config)) ?></option>
                    </select></div>
                <div class="col-md-3 mb-3 d-flex align-items-end">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="pwa_enabled" id="pwa_enabled" <?= !empty($config['pwa_enabled']) ? 'checked' : '' ?>><label class="form-check-label" for="pwa_enabled"><?= h(admin_t('pwa_enable', $config)) ?></label></div>
                </div>
            </div>
        </div>
    </div>

    <button class="btn btn-success"><?= h(admin_t('save', $config)) ?></button>

</form>


<section id="settings-portal" class="card bg-body shadow-sm mt-4 settings-anchor">
<div class="card-header"><h2 class="h5 mb-0">SSO-Kopplung und Firmenauftritt</h2></div>
<div class="card-body">
<p class="text-body-secondary">Verbindung zum Produktionsportal und Designübernahme verwalten. Rollen und persönliche Karten werden unter Team zugeordnet.</p>
<?php if(!portal_sso_https() || !portal_sso_supported()): ?><div class="alert alert-warning">Zur Kopplung werden HTTPS, PHP ab 8.2 und cURL benötigt. Der lokale Login bleibt verfügbar.</div><?php endif; ?>
<?php $brandCache=load_json_file_path(data_path('portal-branding.json'),[]); if($settingsPortal && !empty($settingsPortal['use_branding']) && ($brandCache['connection']??'')===portal_sso_fingerprint($settingsPortal) && ($brandCache['status']??'')==='unavailable'): ?><div class="alert alert-warning">Das Portal-Design konnte zuletzt nicht aktualisiert werden. Der letzte gültige Stand beziehungsweise das lokale Design bleibt erhalten.</div><?php endif; ?>
<?php if($portalMessage): ?><div class="alert alert-success" role="status"><?= h($portalMessage) ?></div><?php endif; ?>
<?php if($portalError): ?><div class="alert alert-danger" role="alert"><?= h($portalError) ?></div><?php endif; ?>
<?php PortalSuitePairing\Wizard::render(); ?>
<form method="post" data-portal-settings><?= csrf_field() ?><input type="hidden" name="action" value="portal-save">
<?php $c=$settingsPortal; ?>
<p>SSO-Kachelziel: <code><?= h(str_replace('/portal-login','/admin',portal_sso_callback_url())) ?></code></p><div class="alert alert-info">Im Portal unter <strong>System → Dienste koppeln</strong> einen Dienst für diese Anwendung anlegen und unter <strong>Team → Freigegebene Konten</strong> Konten freigeben. Rücksprungadresse: <code><?= h(portal_sso_callback_url()) ?></code></div><div class="mb-3"><label class="form-label" for="portal_url">Portal-Adresse</label><input id="portal_url" name="portal_url" type="url" class="form-control" required value="<?= h($c['portal_url'] ?? '') ?>" autocomplete="url"></div>
<div class="mb-3"><label class="form-label" for="portal_client">Dienst-ID</label><input id="portal_client" name="portal_client" class="form-control" required value="<?= h($c['client_id'] ?? '') ?>" autocomplete="off"></div>
<div class="mb-3"><label class="form-label" for="portal_key">Kopplungsschlüssel</label><input id="portal_key" name="portal_key" type="password" class="form-control" autocomplete="new-password" placeholder="<?= $c ? 'Leer lassen, um den vorhandenen Schlüssel zu behalten' : '' ?>"></div>

<div class="form-check mb-3"><input type="checkbox" class="form-check-input" id="portal_enabled" name="portal_enabled" <?= !empty($c['enabled'])?'checked':'' ?>><label class="form-check-label" for="portal_enabled">Portalanmeldung aktivieren</label><div class="form-text">Die erste Kopplung bleibt deaktiviert. Danach können unter Team die Zuordnungen geprüft und die Anmeldung hier aktiviert werden.</div></div>
<div class="form-check mb-3"><input type="checkbox" class="form-check-input" id="portal_branding" name="portal_branding" <?= ($c['use_branding'] ?? true)?'checked':'' ?>><label class="form-check-label" for="portal_branding">Logo, Firmenname und Farben vom Portal übernehmen</label></div>
<div class="mb-3"><label class="form-label" for="portal_color_source">SSO-Farbe für Buttons, Links und Karten</label>
<select class="form-select" name="portal_color_source" id="portal_color_source">
<option value="primary" <?= ($c['color_source']??'primary')==='primary'?'selected':'' ?>>Primärfarbe (Hauptfarbe im SSO)</option>
<option value="header" <?= ($c['color_source']??'primary')==='header'?'selected':'' ?>>Sekundärfarbe (Headerfarbe im SSO)</option>
</select><div class="form-text">Gilt bei aktiver Designübernahme. Der Header verwendet weiterhin die Headerfarbe aus dem SSO. Andere Gestaltungsmerkmale bleiben unverändert.</div></div>


<button class="btn btn-primary">Verbindung prüfen und speichern</button>
</form>
<p class="small text-body-secondary mt-3 mb-0">Der lokale Login bleibt als Notfallzugang bestehen. Zum Aktivieren muss mindestens ein freigegebenes Administratorkonto vorhanden sein. Die Kachel im SSO führt direkt in den Adminbereich.</p>
</div></section>
<script src="/assets/js/portal-settings.js" defer></script>

<section id="server-check" class="card mt-4">
<div class="card-header"><h2 class="h5 mb-0"><?= h(maintenance_t('Server-Check', 'Server check')) ?></h2></div>
<div class="card-body">
<p><?= h(maintenance_t('Die Werte gelten für die PHP-Laufzeit dieser Website. Der Speicherbedarf eines Fotos hängt von den Pixelmaßen ab, nicht allein von der Dateigröße. Ein Hinweis beim Speicherlimit bedeutet, dass große Fotos eventuell nur im Original gespeichert werden können.', 'These values apply to the PHP runtime of this website. Photo memory usage depends on pixel dimensions, not just file size. A memory warning means large photos may have to be stored as originals.')) ?></p>
<div class="table-responsive"><table class="table"><thead><tr><th><?= h(maintenance_t('Prüfung', 'Check')) ?></th><th><?= h(maintenance_t('Wert', 'Value')) ?></th><th>Status</th></tr></thead><tbody>
<?php foreach (server_checks() as $check): [$label, $value, $ok, $hint] = array_pad($check, 4, ''); ?>
<tr><td><?= h($label) ?></td><td><?= h((string)$value) ?><?php if ($hint): ?><div class="small text-body-secondary mt-1" style="max-width: 42rem"><?= h($hint) ?></div><?php endif; ?></td><td><span class="badge <?= $ok ? 'text-bg-success' : 'text-bg-warning' ?>"><?= h($ok ? 'OK' : maintenance_t('Prüfen', 'Review')) ?></span></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<a class="btn btn-outline-primary" href="/admin/maintenance"><?= h(maintenance_t('Bestehende Bilder optimieren', 'Optimize existing images')) ?></a>
</div></section>
<?php include __DIR__ . '/../includes/footer.php'; ?>