<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/portal-sso.php';
require_installed();require_login('account');
include __DIR__.'/../includes/header.php';
?>
<div class="suite-profile"><h1 class="h3 mb-3">Mein Profil</h1><section class="card card-body"><div class="d-flex align-items-center gap-3 flex-wrap">
<?php if($portalAvatar): ?><img src="/admin/portal-avatar" alt="" width="64" height="64" class="rounded-circle object-fit-cover"><?php else: ?><span class="profile-avatar profile-avatar-placeholder"><i class="bi bi-person-fill" aria-hidden="true"></i></span><?php endif ?>
<div class="text-break"><h2 class="h5 mb-1"><?= h($accountName) ?></h2><p class="small text-body-secondary mb-0"><?= h($accountRole) ?> · <?= isset($_SESSION['portal_auth'])?'SSO':'Lokales Konto' ?></p></div></div>
<?php if(isset($_SESSION['portal_auth']) && $portalNavConfig): ?><p class="small text-body-secondary mt-3">Name, Profilbild und Passwort werden zentral im Produktionsportal verwaltet.</p><a class="btn btn-outline-primary align-self-start" href="<?= h($portalNavConfig['portal_url']) ?>" target="_blank" rel="noopener noreferrer">Profil im Produktionsportal verwalten<span class="visually-hidden"> (öffnet in einem neuen Tab)</span></a>
<?php elseif($isAdmin): ?><p class="small text-body-secondary mt-3">Verwalte die Zugangsdaten deines lokalen Administratorkontos in den Einstellungen.</p><a class="btn btn-outline-primary align-self-start" href="/admin/settings">Kontoeinstellungen</a><?php endif ?>
</section></div>
<?php include __DIR__.'/../includes/footer.php'; ?>
