<?php
define('LIEN_RESERVATION', getenv('LIEN_RESERVATION') ?: '');
$vitrineForcee = getenv('CLUB_VITRINE') === '1';
$url = $vitrineForcee ? false : getenv('DATABASE_URL');
$root = dirname(__DIR__);
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
try {
    if ($url) {
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['postgres', 'postgresql'], true)
            || empty($parts['host']) || empty($parts['user']) || empty($parts['pass']) || empty($parts['path'])) {
            throw new RuntimeException('URL PostgreSQL invalide');
        }
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=require;connect_timeout=8',
            $parts['host'], $parts['port'] ?? 5432, rawurldecode(substr($parts['path'], 1)));
        $user = rawurldecode($parts['user']);
        $password = rawurldecode($parts['pass']);
        $pdo = new PDO($dsn, $user, $password, $options);
        if (PHP_SAPI !== 'cli') {
            require_once __DIR__ . '/sessions.php';
            installerSessions(new PDO($dsn, $user, $password, $options));
        }
    } else {
        $vitrine = (bool) getenv('VERCEL') || $vitrineForcee;
        $file = $root . ($vitrine ? '/base/vitrine.sqlite' : '/data/club_tennis.sqlite');
        if (!is_file($file)) { throw new RuntimeException('Fichier SQLite absent'); }
        $pdo = new PDO('sqlite:' . $file, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys=ON');
        if ($vitrine) {
            $pdo->exec('PRAGMA query_only=ON');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                http_response_code(503);
                exit('Les inscriptions et les modifications ouvriront après la connexion de la base du club. <a href="/">Accueil</a>');
            }
        }
    }
} catch (Throwable $e) {
   $message = strtolower($e->getMessage());
$cause = match (true) {
    str_contains($message, 'password authentication failed') => 'mot de passe refusé',
    str_contains($message, 'endpoint id') => 'identifiant du point de connexion Neon',
    str_contains($message, 'could not translate host name') => 'nom du serveur introuvable',
    str_contains($message, 'timeout'), str_contains($message, 'timed out') => 'délai de connexion dépassé',
    str_contains($message, 'ssl'), str_contains($message, 'tls') => 'connexion chiffrée',
    str_contains($message, 'could not find driver') => 'pilote PHP manquant',
    default => 'cause non identifiée',
};
error_log('Connexion base du club : ' . $e->getCode() . ' | ' . $cause);
    http_response_code(503);
    exit('Connexion à la base indisponible. Vérifiez la configuration du serveur.');
}

function doublon(PDOException $e): bool
{
    return $e->getCode() === '23505' || str_contains($e->getMessage(), 'UNIQUE constraint failed');
}
