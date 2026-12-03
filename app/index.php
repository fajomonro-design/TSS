<?php
require_once __DIR__ . '/commun.php';
$actualites = $pdo->query("SELECT id, titre, categorie, date_publication, image_url FROM actualites WHERE categorie <> 'Veille technologique' ORDER BY date_publication DESC, id DESC LIMIT 3")->fetchAll();
$stmtTournois = $pdo->prepare("SELECT id, nom, saison FROM tournois
    WHERE statut = 'Inscriptions ouvertes' AND (fin_inscriptions IS NULL OR fin_inscriptions >= ?)
    ORDER BY id DESC");
$stmtTournois->execute([date('Y-m-d')]);
$tournoisOuverts = $stmtTournois->fetchAll();
afficherEntete($pdo);
?>
<main>
    <section class="hero-club">
        <div class="container">
            <p class="surtitre">Tennis club de Saint-Soupplets</p>
            <h1>Le tennis<br>près de chez vous.</h1>
            <p>Réservez votre court, retrouvez les tournois et suivez les évolutions du tennis.</p>
            <div class="actions-adhesion">
                <?php if ($url = urlReservation()): ?><a class="bouton-accent" href="<?= htmlspecialchars($url) ?>">Réserver un court</a><?php endif; ?>
                <a class="bouton-contour" href="<?= isset($_SESSION['user_id']) ? 'espace-membre.php' : 'compte.php?vue=rejoindre' ?>"><?= isset($_SESSION['user_id']) ? 'Mon profil' : 'Rejoindre le club' ?></a>
            </div>
        </div>
    </section>
    <?php if ($tournoisOuverts): ?>
        <section class="container section-club" id="important">
            <div class="section-entete">
                <h2>À ne pas manquer</h2>
                <a href="tournois.php">Tous les tournois</a>
            </div>
            <div class="cartes-actualites">
                <?php foreach ($tournoisOuverts as $tournoiOuvert): ?>
                    <article class="carte-actualite">
                        <p class="meta-actualite"><span>Inscriptions ouvertes</span></p>
                        <h3><a href="tournois.php#tournoi-<?= (int) $tournoiOuvert['id'] ?>"><?= htmlspecialchars($tournoiOuvert['nom']) ?></a></h3>
                        <p>Saison <?= htmlspecialchars($tournoiOuvert['saison']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <section class="container section-club">
        <div class="section-entete">
            <h2>Actualités du club</h2>
            <a href="actualites.php">Toutes les actualités →</a>
        </div>
        <?php afficherCartesActualites($actualites); ?>
    </section>
    <section class="container section-club section-tournois">
        <div>
            <h2>Tournois du club</h2>
            <p>Consultez les prochaines épreuves et inscrivez-vous depuis votre compte.</p>
        </div>
        <a class="btn-primary" href="tournois.php">Voir les tournois</a>
    </section>
</main>
<?php afficherPied(); ?>
