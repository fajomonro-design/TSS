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
            <?php if (!empty($article['date_evenement'])): ?><p>Événement du <?= date('d/m/Y', strtotime($article['date_evenement'])) ?></p><?php endif; ?>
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
afficherEntete($pdo);
?>
<main class="container section-club">
<?php if ($veille): ?>
    <h1>Veille tennis</h1>
    <p>Les derniers titres de la rubrique tennis de L’Équipe. Chaque lien ouvre l’article chez l’éditeur.</p>
    <?php require __DIR__ . '/veille.php'; ?>
<?php else: ?>
    <h1>Actualités du club</h1>
    <?php $actualites = $pdo->query("SELECT id, titre, categorie, date_publication, image_url FROM actualites WHERE categorie <> 'Veille technologique' ORDER BY date_publication DESC, id DESC")->fetchAll(); ?>
    <?php afficherCartesActualites($actualites); ?>
<?php endif; ?>
</main>
<?php afficherPied(); ?>
