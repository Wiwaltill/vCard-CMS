<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
return ['root_levels'=>3,'repository'=>'Wiwaltill/vCard-CMS','scope'=>['.htaccess','public/','scripts/','data/config.sample.json','data/contacts.sample.json'],'protected'=>['public/uploads/']];
