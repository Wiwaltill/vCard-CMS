<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/portal-sso.php';
require_installed(); require_login('account');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
if($_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET');http_response_code(405);exit('Method not allowed.');}
$image=portal_sso_avatar(portal_sso_config());
if(!$image){http_response_code(404);exit('No profile image.');}
header('Content-Type: '.$image['type']);
header('Content-Length: '.filesize($image['path']));
readfile($image['path']);
