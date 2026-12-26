<?php
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/../includes/functions.php';
start_admin_session();
require_installed();

$config = get_config();
require_once __DIR__ . '/../includes/portal-sso.php';
$error = $_SESSION['portal_error'] ?? '';
unset($_SESSION['portal_error']);
$portal = portal_sso_config();
require_once __DIR__.'/../includes/saml/AuthUi.php';
$localLogin=empty($portal['enabled']);
if(!$localLogin&&$_SERVER['REQUEST_METHOD']==='GET'&&$error===''&&empty($_SESSION['portal_signed_out'])){header('Location: /portal-login',true,303);exit;}
if(!$localLogin&&$_SERVER['REQUEST_METHOD']==='POST'){http_response_code(403);exit('Bitte über das Produktionsportal anmelden.');}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $user = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    if (!is_string($user) || !is_string($password)) {
        http_response_code(422);
        exit('Invalid credentials.');
    }

    $retryAfter = reserve_admin_login_attempt($_SERVER['REMOTE_ADDR'] ?? '');
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        $error = maintenance_t('Zu viele Anmeldeversuche. Bitte später erneut versuchen.', 'Too many sign-in attempts. Please try again later.');
    } else {
    $validUser = local_login_identifier_matches($config, $user);
    $validPassword = false;

    if (!empty($config['admin_password_hash'])) {
        $validPassword = password_verify($password, $config['admin_password_hash']);
    }

    if ($validUser && $validPassword) {
        start_admin_session();
        session_regenerate_id(true);
        portal_sso_forget_avatar();
        unset($_SESSION['portal_auth'], $_SESSION['portal_pending'], $_SESSION['portal_signed_out']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['admin_fingerprint'] = auth_fingerprint($config);
        $_SESSION['admin_expires'] = time() + 8 * 3600;
        $tokens = load_json('remember.json', []);
        $old = $_COOKIE['vcard_remember'] ?? '';
        if (is_string($old)) unset($tokens[hash('sha256', $old)]);
        $tokens = array_filter($tokens, static fn($entry) => ($entry['expires'] ?? 0) > time());
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            $expires = time() + 30 * 86400;
            $tokens[hash('sha256', $token)] = ['expires' => $expires, 'fingerprint' => auth_fingerprint($config)];
            remember_cookie($token, $expires);
        } else remember_cookie('', time() - 3600);
        save_json('remember.json', $tokens);

        header('Location: /admin');
        exit;
    }

    $error = admin_t('login_failed', $config);
    }
}

$config = portal_display_config($config);

?>
<!DOCTYPE html>
<html lang="<?= h(admin_lang($config)) ?>">

<head><link rel="stylesheet" href="/assets/js/password-visibility.css?v=2"><script src="/assets/js/password-visibility.js?v=2" defer></script>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <title><?= h(maintenance_t('Anmelden', 'Sign in') . ' · vCard CMS' . ($config['company_name'] !== '' ? ' · ' . $config['company_name'] : '')) ?></title><link rel="icon" type="image/svg+xml" href="/assets/icons/vcard-cms.svg?v=1">
<?php $uiConfig=$config; include __DIR__.'/../includes/admin-theme.php'; ?>
</head>

<body class="vcard-admin vcard-login">

    <main id="main-content">

        <div class="card portal-login-card shadow-sm">
            <div class="card-body">

                <?php if (!empty($config['company_logo'])): ?>
                    <div class="text-center mb-4">
                        <a href="<?= h($config['logo_link']) ?>" target="_blank" rel="noopener">
                            <img src="<?= h($config['company_logo']) ?>" alt="Logo" class="portal-login-logo">
                        </a>
                    </div>
                <?php endif; ?>

                <?php if(!$localLogin && !empty($_SESSION['portal_signed_out'])): PortalSuiteUi\AuthUi::logoutPanel('/portal-login',$portal['portal_url']); else: ?>
                <h1 class="h4 mb-4 text-center"><?= h(maintenance_t('Anmelden', 'Sign in')) ?></h1>
                <p class="text-center text-body-secondary mb-4">vCard CMS · <?= h($config['company_name']) ?></p>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= h($error) ?></div>
                <?php endif; ?>

                <?php if (!empty($portal['enabled'])): ?>
                    <a class="btn btn-primary w-100 mb-3" href="/portal-login">Mit dem Produktionsportal anmelden</a>

                <?php endif; ?>
                <?php if($localLogin): ?>
                <form method="post"><?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label" for="username"><?= h(maintenance_t('Benutzername oder E-Mail', 'Username or email')) ?></label>
                        <input type="text" id="username" name="username" class="form-control" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password"><?= h(admin_t('password', $config)) ?></label>
                        <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember">
                        <label class="form-check-label" for="remember">
                            <?= h(admin_t('remember_login', $config)) ?>
                        </label>
                    </div>

                    <button class="btn <?= portal_sso_enabled($portal)?'btn-outline-primary':'btn-primary' ?> w-100">
                        <?= h(admin_t('login', $config)) ?>
                    </button>

                </form>
                <?php endif; ?>
                <?php endif ?>

            </div>
        </div>

    </main>

</body>

</html>