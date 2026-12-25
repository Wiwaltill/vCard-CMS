<?php
require_once __DIR__.'/functions.php';
require_once __DIR__.'/portal-sso.php';
$headerConfig=portal_display_config(get_config());
$portalNavConfig=portal_sso_config();
$portalMenu=portal_sso_menu($portalNavConfig);
$portalAvatar=portal_sso_avatar($portalNavConfig);
$isAdmin=account_is_admin();
$activePage=basename($_SERVER['SCRIPT_NAME']??'index.php','.php');
$accountName=$_SESSION['portal_auth']['name']??$headerConfig['admin_user']??'Portal-Konto';
$accountRole=$isAdmin?'Admin':maintenance_t('Nutzer','User');
$systemLinks=[
    ['settings','gear',admin_t('settings',$headerConfig)],
    ['datatypes','list-check',admin_t('data_types',$headerConfig)],
    ['import_export','filetype-csv','CSV'],
    ['api','braces','API'],
    ['backup','archive',admin_t('backup',$headerConfig)],
    ['trash','trash',maintenance_t('Papierkorb','Trash')],
    ['maintenance','image',maintenance_t('Bildoptimierung','Image optimization')],
];
$systemActive=in_array($activePage,array_column($systemLinks,0),true);
?>
<!DOCTYPE html>
<html lang="<?= h(admin_lang($headerConfig)) ?>" data-bs-theme="<?= h(initial_bs_theme($headerConfig)) ?>" data-bs-theme-mode="<?= h(theme_mode($headerConfig)) ?>">
<head><link rel="stylesheet" href="/assets/js/password-visibility.css?v=2"><script src="/assets/js/password-visibility.js?v=2" defer></script>
<meta charset="UTF-8">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h('vCard CMS' . ($headerConfig['company_name'] !== '' ? ' · ' . $headerConfig['company_name'] : '')) ?></title><link rel="icon" type="image/svg+xml" href="/assets/icons/vcard-cms.svg?v=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<?php $uiConfig=$headerConfig; include __DIR__.'/admin-theme.php'; ?>
</head>
<body class="vcard-admin">
<a class="skip-link" href="#main-content"><?= h(maintenance_t('Zum Inhalt springen','Skip to content')) ?></a>
<nav class="navbar navbar-expand-xl sticky-top shadow-sm portal-navbar app-navbar" aria-label="<?= h(maintenance_t('Hauptnavigation','Main navigation')) ?>">
<div class="container admin-container">
    <a class="navbar-brand" href="/admin">
        <?php if(!empty($headerConfig['company_logo'])): ?><img class="portal-logo" src="<?= h($headerConfig['company_logo']) ?>" alt="<?= h($headerConfig['company_name']) ?>">
        <?php else: ?><span class="portal-brand-symbol"><i class="bi bi-person-vcard" aria-hidden="true"></i></span><?php endif; ?>
        <span class="corporate-name"><?= h(($headerConfig['company_name']!==''?$headerConfig['company_name'].' · ':'').'vCard CMS') ?></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar" aria-controls="adminNavbar" aria-expanded="false" aria-label="<?= h(maintenance_t('Navigation öffnen','Open navigation')) ?>"><i class="bi bi-list" aria-hidden="true"></i></button>
    <div class="collapse navbar-collapse" id="adminNavbar">
        <div class="navbar-nav ms-xl-3 me-auto mb-2 mb-xl-0 portal-nav-main">
            <?php if($isAdmin): ?>
            <a class="nav-link<?= in_array($activePage,['index','edit','new'],true)?' active':'' ?>" href="/admin" <?= in_array($activePage,['index','edit','new'],true)?'aria-current="page"':'' ?>><i class="bi bi-people" aria-hidden="true"></i><?= h(admin_t('contacts',$headerConfig)) ?></a>
            <a class="nav-link<?= $activePage==='portal'?' active':'' ?>" href="/admin/portal" <?= $activePage==='portal'?'aria-current="page"':'' ?>><i class="bi bi-person-gear" aria-hidden="true"></i>Team</a>
            <?php else: ?><a class="nav-link active" href="/admin" aria-current="page"><i class="bi bi-person-vcard" aria-hidden="true"></i><?= h(maintenance_t('Meine vCard','My vCard')) ?></a><?php endif; ?>
        </div>
    <div class="navbar-nav ms-auto align-items-xl-center portal-nav-tools">
        <?php if($isAdmin): ?>
            <div class="dropdown">
                <button class="nav-link dropdown-toggle<?= $systemActive?' active':'' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-gear" aria-hidden="true"></i><?= h(maintenance_t('System','System')) ?></button>
                <ul class="dropdown-menu portal-system-menu">
                <?php foreach($systemLinks as [$navPage,$navIcon,$navLabel]): ?><li><a class="dropdown-item<?= $activePage===$navPage?' active':'' ?>" href="/admin/<?= h($navPage) ?>" <?= $activePage===$navPage?'aria-current="page"':'' ?>><i class="bi bi-<?= h($navIcon) ?>" aria-hidden="true"></i><?= h($navLabel) ?></a></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if($portalMenu['status']!=='off'): ?>
        <div class="dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= h(maintenance_t('Dienste öffnen','Open services')) ?>"><i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i><span class="portal-tool-label"><?= h(maintenance_t('Dienste','Services')) ?></span></button>
            <ul class="dropdown-menu dropdown-menu-end portal-services-list" aria-label="<?= h(maintenance_t('Freigegebene Dienste','Available services')) ?>">
                <li><a class="dropdown-item" href="<?= h($portalNavConfig['portal_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-house-door" aria-hidden="true"></i>Produktionsportal<span class="visually-hidden"> (<?= h(maintenance_t('neuer Tab','new tab')) ?>)</span></a></li>
                <li><hr class="dropdown-divider"></li>
                <?php foreach($portalMenu['links'] as $service): ?><li><a class="dropdown-item" href="<?= h($service['url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-<?= h(portal_sso_service_icon($service['icon'])) ?>" aria-hidden="true"></i><span dir="auto"><?= h($service['name']) ?></span><span class="visually-hidden"> (<?= h(maintenance_t('neuer Tab','new tab')) ?>)</span></a></li><?php endforeach; ?>
                <?php if($portalMenu['status']==='login'): ?><li><a class="dropdown-item" href="/portal-login"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i><?= h(maintenance_t('Für die Diensteliste erneut anmelden','Sign in again for services')) ?></a></li>
                <?php elseif($portalMenu['status']==='configure'): ?><?php if($isAdmin): ?><li><a class="dropdown-item" href="/admin/portal">Portalverbindung erneut speichern</a></li><?php else: ?><li><span class="dropdown-item-text">Bitte einen Admin bitten, die Portalverbindung zu aktualisieren.</span></li><?php endif; ?>
                <?php elseif($portalMenu['status']==='unavailable'): ?><li><span class="dropdown-item-text"><?= h(maintenance_t('Diensteliste vorübergehend nicht verfügbar.','Service list temporarily unavailable.')) ?></span></li>
                <?php elseif(!$portalMenu['links']): ?><li><span class="dropdown-item-text"><?= h(maintenance_t('Keine weiteren Dienste freigegeben.','No other services available.')) ?></span></li><?php endif; ?>
            </ul>
        </div>
        <?php endif; ?>
        <div class="dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= h(maintenance_t('Darstellung wählen','Choose appearance')) ?>"><i class="bi bi-circle-half" data-theme-current-icon aria-hidden="true"></i><span class="visually-hidden" data-theme-mode-label><?= h(admin_t('auto',$headerConfig)) ?></span></button>
            <div class="dropdown-menu dropdown-menu-end">
                <?php foreach(['auto'=>['circle-half','auto'],'light'=>['sun','light'],'dark'=>['moon-stars','dark']] as $navMode=>[$navIcon,$navLabel]): ?><button class="dropdown-item" type="button" data-theme-value="<?= $navMode ?>"><i class="bi bi-<?= $navIcon ?>" aria-hidden="true"></i><?= h(admin_t($navLabel,$headerConfig)) ?></button><?php endforeach; ?>
            </div>
        </div>
        <div class="dropdown">
            <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= h(maintenance_t('Kontomenü öffnen','Open account menu')) ?>">
                <?php if($portalAvatar): ?><img src="/admin/portal-avatar" alt="Profilbild" width="32" height="32" class="profile-avatar" referrerpolicy="no-referrer" onerror="this.hidden=true;this.nextElementSibling.hidden=false;"><span class="profile-avatar profile-avatar-placeholder" hidden><i class="bi bi-person" aria-hidden="true"></i></span>
                <?php else: ?><span class="profile-avatar profile-avatar-placeholder"><i class="bi bi-person" aria-hidden="true"></i></span><?php endif; ?>
                <span>Profil</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end portal-account-menu">
                <div class="portal-account-heading"><strong dir="auto"><?= h($accountName) ?></strong><small><?= h($accountRole) ?> · <?= isset($_SESSION['portal_auth'])?'SSO':h(maintenance_t('Lokales Konto','Local account')) ?></small></div>
                <?php if(!$isAdmin): ?><a class="dropdown-item" href="/admin"><i class="bi bi-person-vcard" aria-hidden="true"></i><?= h(maintenance_t('Meine vCard','My vCard')) ?></a><?php endif; ?>
            </div>
        </div>
        <form method="post" action="/admin/logout"><?= csrf_field() ?><button class="nav-link" aria-label="Abmelden" title="Abmelden" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="d-xl-none"><?= h(admin_t('logout',$headerConfig)) ?></span></button></form>
    </div>
    </div>
</div>
</nav>
<?php if (!empty($_SESSION['image_upload_warning'])): $imageWarning = $_SESSION['image_upload_warning']; unset($_SESSION['image_upload_warning']); ?>
<div class="alert alert-warning m-3" role="status"><?= h(maintenance_t('Das Bild wurde im Originalformat gespeichert, weil die Optimierung nicht möglich war. Die Fehlerdetails stehen unten.', 'The original image was saved because optimization was unavailable. See the error details below.')) ?> <?php if ($isAdmin): ?><a href="/admin/settings#server-check"><?= h(maintenance_t('Server-Check', 'Server check')) ?></a><?php endif; ?><details class="mt-2"><summary><?= h(maintenance_t('Fehlerdetails', 'Error details')) ?></summary><pre class="mt-2 mb-0" style="white-space: pre-wrap"><?= h(is_string($imageWarning) ? $imageWarning : maintenance_t('Keine Details aus dem vorherigen Upload verfügbar.', 'No details available from the previous upload.')) ?></pre></details></div>
<?php endif; ?>

<main id="main-content" tabindex="-1"><div class="container py-4">
