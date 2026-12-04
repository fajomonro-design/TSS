<?php
date_default_timezone_set('Europe/Paris');

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com; img-src 'self' https: data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (getenv('VERCEL') || ($_SERVER['HTTPS'] ?? '') === 'on') {
    ini_set('session.cookie_secure', '1');
}
require_once __DIR__ . '/base.php';


function urlReservation(): ?string
{
    $url = trim(LIEN_RESERVATION)
        ?: 'https://tenup.fft.fr/club/57770080/reservations';

    return filter_var($url, FILTER_VALIDATE_URL)
        && parse_url($url, PHP_URL_SCHEME) === 'https'
        && !parse_url($url, PHP_URL_USER)
        ? $url : null;
}



function executerInsertionUnique(PDOStatement $stmt, array $valeurs): bool
{
    try {
        $stmt->execute($valeurs);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        if (doublon($e)) {
            return false;
        }
        throw $e;
    }
}

function verifierCsrf(): void
{
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    http_response_code(403);
    exit('Formulaire expiré. Rechargez la page.');
}
}

function actualiserRole(PDO $pdo): void
{
    if (!isset($_SESSION['user_id'])) {
        return;
    }
    $stmt = $pdo->prepare('SELECT role FROM adherents WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $role = $stmt->fetchColumn();
    if ($role === false) {
        $_SESSION = [];
        return;
    }
    $_SESSION['role'] = $role;
}

function afficherEntete(PDO $pdo): void
{
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
actualiserRole($pdo);
$page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $vue = $_GET['vue'] ?? '';
    if (is_string($vue) && $vue !== '') {
        $page .= '?vue=' . $vue;
    }
$connecte = isset($_SESSION['user_id']);
$navigation = ['index.php' => 'Accueil', 'actualites.php' => 'Actualités', 'tournois.php' => 'Tournois', 'tournois.php?vue=calendrier' => 'Calendrier'];
$navigation['actualites.php?rubrique=veille'] = 'Veille tennis';
if ($url = urlReservation()) { $navigation[$url] = 'Réserver'; }
if ($connecte) {
    $navigation += [ 'espace-membre.php' => 'Mon profil', 'espace-membre.php?vue=mes-tournois' => 'Mes tournois'];
    if (($_SESSION['role'] ?? '') === 'Admin') {
        $navigation['admin.php'] = 'Back-office';
    }
} else {
    $navigation['compte.php?vue=rejoindre'] = 'Rejoindre le club';
}
$pageMenu = ['actualites.php?vue=article' => 'actualites.php', 'compte.php?vue=inscription' => 'compte.php?vue=rejoindre', 'admin.php?vue=tournoi' => 'admin.php'][$page] ?? $page;
?>
<!DOCTYPE html>
<html lang="fr">
<!-- Vercel Web Analytics -->
<script src="/analytics.js"></script>
<script defer src="/_vercel/insights/script.js"></script>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Tennis Club de Saint-Soupplets</title>

    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <!-- Application mobile PWA -->
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#174a32">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
</head>

<body>
<header class="entete-club">
    <div class="container barre-club">
        <a class="marque-club" href="index.php">
            <img src="Tennis.png" alt="" width="52" height="52">
            <span>Tennis Club<br>Saint-Soupplets</span>
        </a>
        <nav aria-label="Navigation principale">
            <?php foreach ($navigation as $lien => $libelle): ?>
                <a href="<?= htmlspecialchars($lien) ?>" <?= $pageMenu === $lien ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($libelle) ?></a>
            <?php endforeach; ?>
            <?php if ($connecte): ?>
                <?php $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); ?>
                <form action="compte.php?vue=deconnexion" method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                    <button class="btn-connexion" type="submit">Déconnexion</button>
                </form>
            <?php else: ?>
                <a class="btn-connexion" href="compte.php">Connexion</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php
}

function afficherPied(): void
{
?>
<footer class="pied-club">
    <div class="container barre-club">
        <strong>Tennis Club de Saint-Soupplets</strong>
        <a href="actualites.php?rubrique=veille">Veille tennis</a>
    </div>
</footer>
</body>
</html>
<?php
}

function afficherCartesActualites(array $actualites): void
{
?>
<?php if (!$actualites): ?>
    <p>Aucun article publié pour le moment.</p>
<?php else: ?>
    <div class="cartes-actualites publications-club">
        <?php foreach ($actualites as $actu): ?>
            <article class="carte-actualite">
                <?php if (!empty($actu['image_url'])): ?>
                    <img class="photo-actualite" src="<?= htmlspecialchars($actu['image_url']) ?>" alt="" loading="lazy" decoding="async">
                <?php endif; ?>
                <p class="meta-actualite">
                    <span><?= htmlspecialchars($actu['categorie']) ?></span>
                    <time datetime="<?= htmlspecialchars($actu['date_publication']) ?>"><?= date('d/m/Y', strtotime($actu['date_publication'])) ?></time>
                </p>
                <h3><a href="actualites.php?vue=article&id=<?= (int) $actu['id'] ?>"><?= htmlspecialchars($actu['titre']) ?></a></h3>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php
}
