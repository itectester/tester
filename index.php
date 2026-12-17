<?php
header('Content-Type: application/json');
$emaili = 'luisjr.chavez@icloud.com'; 
$passii = 'Mason6767$';
require_once __DIR__ . "/auth.php";
$manager = new SessionManager($emaili , $passii);
$identity = $manager->authenticate();
// Return the result
echo $identity;
?>