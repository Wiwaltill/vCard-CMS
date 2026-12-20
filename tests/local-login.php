<?php
require __DIR__.'/../public/includes/functions.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$config = ['admin_user'=>'admin','admin_email'=>'Alex@Example.test'];
foreach (['admin',' admin ','alex@example.test',' ALEX@EXAMPLE.TEST '] as $identifier) check(local_login_identifier_matches($config,$identifier),'Username and email accepted');
foreach (['','other','other@example.test',str_repeat('a',255)] as $identifier) check(!local_login_identifier_matches($config,$identifier),'Invalid identifier rejected');
check(local_login_identifier_matches(['admin_user'=>'legacy'],'legacy'),'Existing username-only configuration preserved');
check(!local_login_identifier_matches(['admin_user'=>'legacy','contact_email'=>'public@example.test'],'public@example.test'),'Public contact email must not grant admin login');
check(!local_login_identifier_matches(['admin_user'=>'admin','admin_email'=>''],'other@example.test'),'Empty email does not match');
echo "Local admin username/email regression checks passed.\n";
