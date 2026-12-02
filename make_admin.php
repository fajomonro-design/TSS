<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/public/commun.php';

$email = trim($argv[1] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage : php make_admin.php admin@tennis.test\n");
    exit(1);
}

$stmt = $pdo->prepare("UPDATE adherents SET role = 'Admin' WHERE email = ?");
$stmt->execute([$email]);
if (!$stmt->rowCount()) {
    fwrite(STDERR, "Inscrivez d’abord le compte sur le site.\n");
    exit(1);
}
echo "Compte administrateur activé. Reconnectez-vous au site.\n";
