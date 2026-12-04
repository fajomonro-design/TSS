<?php
require dirname(__DIR__).'/vendor/autoload.php';
$keys=\Minishlink\WebPush\VAPID::createVapidKeys();
echo 'VAPID_PUBLIC_KEY='.$keys['publicKey'].PHP_EOL.'VAPID_PRIVATE_KEY='.$keys['privateKey'].PHP_EOL;
