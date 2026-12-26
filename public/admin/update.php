<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/../includes/functions.php';
require_installed();require_login();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
require_once __DIR__.'/../includes/portal-updater/controller.php';
require_once __DIR__.'/../includes/portal-updater/bootstrap-guard.php';
$rootGuardReady=PortalSuiteUpdater\ensure_private_root_guard(dirname(__DIR__,2));
$updateState=PortalSuiteUpdater\run([
 'root'=>dirname(__DIR__,2),'webroot'=>dirname(__DIR__),'state'=>dirname(__DIR__,2).'/data',
 'name'=>'vCard CMS','repository'=>'Wiwaltill/vCard-CMS','manifest'=>'public/includes/version.json',
 'allowed'=>['.htaccess','public/','scripts/','data/config.sample.json','data/contacts.sample.json'],
 'protected'=>['public/uploads/'], 'retired'=>['public/includes/updater.php'],
 'required'=>['public/assets/js/session-watch.js','public/includes/AccountUi.php','public/includes/portal-updater/brand.php','public/admin/profile.php','public/includes/portal-pairing/Http.php','public/includes/portal-pairing/Wizard.php','public/includes/portal-pairing-adapter.php','public/assets/js/portal-pairing.js','public/portal-setup.php','public/includes/portal-updater/cleanup.php','public/includes/portal-updater/program-files.php','public/includes/saml/AuthUi.php','public/includes/saml/SamlSp.php','public/includes/saml/vendor/autoload.php','public/includes/saml/vendor/onelogin/php-saml/src/Saml2/Response.php','public/assets/js/suite-ui.js','public/assets/css/suite-ui.css','public/includes/portal-updater/bootstrap-guard.php','.htaccess','public/includes/portal-sso.php','public/includes/admin-theme.php','public/includes/editor-publication.php','public/portal-login.php','public/portal-sync.php','public/admin/portal.php','public/assets/js/admin-theme.js','public/assets/css/admin.css','public/includes/portal-updater/footer.php','public/assets/js/updater-ui.js','public/includes/functions.php','public/includes/version.json','public/admin/update.php','public/.htaccess','public/includes/portal-updater/maintenance.php','public/includes/portal-updater/engine.php','public/includes/portal-updater/controller.php','public/includes/portal-updater/view.php','public/includes/portal-updater/ui.js'],
 'url'=>'/admin/update','is_admin'=>true,'csrf_name'=>'csrf_token','csrf'=>$_SESSION['csrf'],
 'data_backup'=>static fn()=>make_backup_zip()
]);
if (!$rootGuardReady) $updateState['error']=trim(($updateState['error'] ?? '').' Die zusätzliche Server-Schutzdatei konnte nicht eingerichtet werden. Bitte Dateirechte prüfen.');
include __DIR__.'/../includes/header.php';
PortalSuiteUpdater\render($updateState);
?>
<script src="/assets/js/updater-ui.js" defer></script>
<?php include __DIR__.'/../includes/footer.php'; ?>
