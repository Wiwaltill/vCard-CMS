<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/portal-sso.php';
require_installed();require_login('account');
include __DIR__.'/../includes/header.php';
require_once __DIR__.'/../includes/AccountUi.php';
?>
<?php PortalSuiteUi\AccountUi::profile(['name'=>$accountName,'username'=>isset($_SESSION['portal_auth'])?($_SESSION['portal_auth']['username']??''):($headerConfig['admin_user']??''),'email'=>isset($_SESSION['portal_auth'])?($_SESSION['portal_auth']['email']??''):($headerConfig['admin_email']??''),'avatar'=>$portalAvatar?'/admin/portal-avatar':'','role'=>$isAdmin?'Admin':'Nutzer','sso'=>isset($_SESSION['portal_auth'])],isset($_SESSION['portal_auth'])?($portalNavConfig['portal_url']??null):null); ?>
<?php if(!isset($_SESSION['portal_auth']) && $isAdmin): ?><div class="suite-profile"><section class="card card-body suite-profile-card"><p class="small text-body-secondary">Verwalte die Zugangsdaten deines lokalen Kontos.</p><a class="btn btn-outline-primary align-self-start" href="/admin/settings">Kontoeinstellungen</a></section></div><?php endif ?>
<?php include __DIR__.'/../includes/footer.php'; ?>
