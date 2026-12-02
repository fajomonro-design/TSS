<?php
function afficherArticle(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';
$stmt = $pdo->prepare('SELECT * FROM actualites WHERE id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$article = $stmt->fetch();
if (!$article) {
    http_response_code(404);
}
afficherEntete($pdo);
?>
<main class="container section-club lecture">
    <a href="actualites.php<?= ($article['categorie'] ?? '') === 'Veille technologique' ? '?rubrique=veille' : '' ?>">← Retour aux actualités</a>
    <?php if ($article): ?>
        <article>
            <p class="meta-actualite"><span><?= htmlspecialchars($article['categorie']) ?></span>
                <time datetime="<?= htmlspecialchars($article['date_publication']) ?>"><?= date('d/m/Y', strtotime($article['date_publication'])) ?></time></p>
            <h1><?= htmlspecialchars($article['titre']) ?></h1>
                <?php if (!empty($article['image_url'])): ?>
                    <img class="photo-actualite" src="<?= htmlspecialchars($article['image_url']) ?>" alt="" loading="lazy" decoding="async">
                <?php endif; ?>
            <?php foreach (explode("\n\n", $article['contenu']) as $paragraphe): ?>
                <?php if (str_starts_with($paragraphe, '## ') && str_contains($paragraphe, "\n")): ?>
                    <?php [$titre, $texte] = explode("\n", $paragraphe, 2); ?>
                    <h2><?= htmlspecialchars(substr($titre, 3)) ?></h2>
                    <p><?= nl2br(htmlspecialchars($texte)) ?></p>
                <?php else: ?>
                    <p><?= nl2br(htmlspecialchars($paragraphe)) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!empty($article['source_url']) && parse_url($article['source_url'], PHP_URL_SCHEME) === 'https'): ?>
                <p class="encadre-veille"><a href="<?= htmlspecialchars($article['source_url']) ?>">Lire la publication officielle</a></p>
            <?php endif; ?>
        </article>
    <?php else: ?>
        <h1>Actualité introuvable</h1>
    <?php endif; ?>
</main>
<?php afficherPied(); ?>
<?php
}


if (($_GET['vue'] ?? '') === 'article') {
    require_once __DIR__ . '/commun.php';
    afficherArticle($pdo);
    return;
}


require_once __DIR__ . '/commun.php';
$veille = ($_GET['rubrique'] ?? '') === 'veille';
$sql = 'SELECT id, titre, categorie, date_publication, image_url FROM actualites';
if ($veille) {
    $sql .= " WHERE categorie = 'Veille technologique'";
}
$actualites = $pdo->query($sql . ' ORDER BY date_publication DESC, id DESC')->fetchAll();
afficherEntete($pdo);
?>
<main class="container section-club">
    <h1><?= $veille ? 'Veille technologique du tennis' : 'Actualités du club' ?></h1>
    <nav class="filtres-actualites" aria-label="Rubriques des actualités">
        <a href="actualites.php" <?= !$veille ? 'aria-current="page"' : '' ?>>Toutes les actualités</a>
        <a href="actualites.php?rubrique=veille" <?= $veille ? 'aria-current="page"' : '' ?>>Veille technologique</a>
    </nav>
    <?php if ($veille): ?>
        <div class="encadre-veille">
            <h2>Ce que nous suivons</h2>
            <p>Comment les outils d’analyse et d’arbitrage passent-ils du tennis professionnel à la pratique en club ? La veille suit les annonces de World Tennis, les règlements de l’ITF et leurs documents d’homologation.</p>
            <p>Chaque article relève le changement observé, ses limites et un point à vérifier ensuite. Dernière revue des sources le 30 novembre 2026.</p>
        </div>
    <?php endif; ?>
    <?php afficherCartesActualites($actualites); ?>
</main>
<?php afficherPied(); ?>
