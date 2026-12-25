<?php
declare(strict_types=1);
// Synthetic signing material for isolated HTTP tests; never use instance data.
require __DIR__.'/../public/includes/saml/vendor/autoload.php';
$dir=$argv[1];$callback=$argv[2];$mode=$argv[3];
if($mode==='init'){
    $config=$dir.'/openssl.cnf';file_put_contents($config,"[req]\ndistinguished_name=dn\n[dn]\n");
    $options=['config'=>$config,'digest_alg'=>'sha256'];
    $key=openssl_pkey_new($options+['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    $csr=openssl_csr_new(['commonName'=>'Synthetic SAML fixture'],$key,$options);
    $cert=openssl_csr_sign($csr,null,$key,1,$options);
    openssl_pkey_export($key,$private,null,$options);openssl_x509_export($cert,$public);
    file_put_contents($dir.'/saml-private.pem',$private);chmod($dir.'/saml-private.pem',0600);
    file_put_contents($dir.'/saml-metadata.json',json_encode(['entity_id'=>'https://portal.example.test/','sso_url'=>'https://portal.example.test/?saml=sso','certificate'=>$public,'sp_entity_id'=>$callback,'acs_url'=>$callback]));exit;
}
$metadata=json_decode(file_get_contents($dir.'/saml-metadata.json'),true);
$request=$argv[4];$sub=$argv[5];$now=time();
$e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
$instant=gmdate('Y-m-d\TH:i:s\Z',$now);$end=gmdate('Y-m-d\TH:i:s\Z',$now+120);$start=gmdate('Y-m-d\TH:i:s\Z',$now-30);
$id='_'.bin2hex(random_bytes(24));$assertion='_'.bin2hex(random_bytes(24));
$xml='<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="'.$id.'" Version="2.0" IssueInstant="'.$instant.'" Destination="'.$e($callback).'" InResponseTo="'.$e($request).'"><saml:Issuer>https://portal.example.test/</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status><saml:Assertion ID="'.$assertion.'" Version="2.0" IssueInstant="'.$instant.'"><saml:Issuer>https://portal.example.test/</saml:Issuer><saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">'.$e($sub).'</saml:NameID><saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData Recipient="'.$e($callback).'" InResponseTo="'.$e($request).'" NotOnOrAfter="'.$end.'"/></saml:SubjectConfirmation></saml:Subject><saml:Conditions NotBefore="'.$start.'" NotOnOrAfter="'.$end.'"><saml:AudienceRestriction><saml:Audience>'.$e($callback).'</saml:Audience></saml:AudienceRestriction></saml:Conditions><saml:AuthnStatement AuthnInstant="'.$instant.'" SessionIndex="'.$assertion.'"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement><saml:AttributeStatement><saml:Attribute Name="portal_api_code"><saml:AttributeValue>'.str_repeat($sub==='2'?'d':'a',64).'</saml:AttributeValue></saml:Attribute></saml:AttributeStatement></saml:Assertion></samlp:Response>';
$key=file_get_contents($dir.'/saml-private.pem');$cert=$metadata['certificate'];
// Both signatures use the same toolkit used by real SPs, not custom cryptography.
$doc=new DOMDocument();$doc->loadXML($xml);$assert=$doc->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion','Assertion')->item(0);
$part=new DOMDocument();$part->appendChild($part->importNode($assert,true));
$signed=OneLogin\Saml2\Utils::addSign($part,$key,$cert,'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256','http://www.w3.org/2001/04/xmlenc#sha256');
$fragment=new DOMDocument();$fragment->loadXML($signed);
$signature=$fragment->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#','Signature')->item(0);
$issuer=$fragment->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion','Issuer')->item(0);
$fragment->documentElement->insertBefore($signature,$issuer->nextSibling);
$assert->parentNode->replaceChild($doc->importNode($fragment->documentElement,true),$assert);
$xml=OneLogin\Saml2\Utils::addSign($doc,$key,$cert,'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256','http://www.w3.org/2001/04/xmlenc#sha256');
echo base64_encode($xml);
