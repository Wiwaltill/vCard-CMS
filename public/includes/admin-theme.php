<?php
$uiPrimary=is_string($uiConfig['company_color']??null)&&preg_match('/^#[a-f0-9]{6}$/Di',$uiConfig['company_color'])?$uiConfig['company_color']:'#0d6efd';
$uiHeader=is_string($uiConfig['header_color']??null)&&preg_match('/^#[a-f0-9]{6}$/Di',$uiConfig['header_color'])?$uiConfig['header_color']:$uiPrimary;
$uiDarkLinkRgb=implode(', ',array_map(static fn($offset)=>(int)round(hexdec(substr($uiPrimary,$offset,2))*.35+255*.65),[1,3,5]));
$uiRgb=implode(', ',array_map(static fn($offset)=>hexdec(substr($uiPrimary,$offset,2)),[1,3,5]));
?>
<style>:root { --portal-primary: <?= $uiPrimary ?>; --portal-primary-rgb: <?= $uiRgb ?>; --portal-dark-link-rgb: <?= $uiDarkLinkRgb ?>; --portal-primary-ink: <?= portal_header_text($uiPrimary) ?>; --portal-header: <?= $uiHeader ?>; --portal-header-ink: <?= portal_header_text($uiHeader) ?>; --company-color: <?= $uiPrimary ?>; }</style>
<script src="/assets/js/admin-theme.js"></script>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= filemtime(__DIR__.'/../assets/css/admin.css') ?>">

<link rel="stylesheet" href="/assets/css/suite-ui.css?v=<?= filemtime(__DIR__.'/../assets/css/suite-ui.css') ?>">
<script src="/assets/js/suite-ui.js?v=<?= filemtime(__DIR__.'/../assets/js/suite-ui.js') ?>" defer></script>
