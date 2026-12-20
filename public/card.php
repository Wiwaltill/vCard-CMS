<?php
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/functions.php';
require_installed();

header('X-Robots-Tag: noindex, nofollow', true);

$config = get_config();
$contacts = public_contacts();

$id = $_GET['id'] ?? '';

$card=public_contact_by_link($id);

if (!$card) {
    require __DIR__ . '/contact-not-found.php';
    exit;
}

redirect_contact_alias($card,$id);
require __DIR__ . '/includes/card-view.php';
