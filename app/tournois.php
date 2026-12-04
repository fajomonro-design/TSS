<?php
function afficherCalendrier(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';
$stmt = $pdo->prepare("SELECT id, nom, date_tournoi AS jour, 'Tournoi' AS type FROM tournois WHERE date_tournoi >= ?
    UNION ALL SELECT id, nom, fin_inscriptions, 'Fin des inscriptions' FROM tournois
    WHERE fin_inscriptions >= ? AND statut = 'Inscriptions ouvertes'
    UNION ALL SELECT id, titre, date_evenement, 'Événement' FROM actualites WHERE date_evenement >= ?
    ORDER BY jour, nom");
$stmt->execute([date('Y-m-d'), date('Y-m-d'), date('Y-m-d')]);
$evenements = $stmt->fetchAll();
afficherEntete($pdo);
?>
<main class="container section-club">
    <h1>Calendrier du club</h1>
    <?php if (!$evenements): ?><p>Aucune date à venir.</p><?php endif; ?>
    <div class="cartes-actualites">
        <?php foreach ($evenements as $evenement): ?>
            <article class="carte-actualite">
                <p class="meta-actualite"><span><?= htmlspecialchars($evenement['type']) ?></span>
                    <time datetime="<?= htmlspecialchars($evenement['jour']) ?>"><?= date('d/m/Y', strtotime($evenement['jour'])) ?></time></p>
                <h3><a href="<?= $evenement['type'] === 'Événement' ? 'actualites.php?vue=article&amp;id=' : 'tournois.php#tournoi-' ?><?= (int) $evenement['id'] ?>"><?= htmlspecialchars($evenement['nom']) ?></a></h3>
            </article>
        <?php endforeach; ?>
    </div>
</main>
<?php afficherPied(); ?>
<?php
}

function afficherResultats(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';
$idTournoi = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
require_once __DIR__ . '/tableau-manuel.php';
$t = tourManuel($pdo, (int)$idTournoi);
if (isset($t['tableau_manuel'])) {
    afficherManuel($pdo,$t,false);
    return;
}
$stmt = $pdo->prepare('SELECT nom FROM tournois WHERE id = ?');
$stmt->execute([$idTournoi]);
$nomTournoi = $stmt->fetchColumn();
if ($nomTournoi === false) {
    http_response_code(404);
}
$stmt = $pdo->prepare('SELECT m.*, j1.prenom AS premier, j2.prenom AS second
    FROM matchs m JOIN adherents j1 ON j1.id = m.joueur1_id
    LEFT JOIN adherents j2 ON j2.id = m.joueur2_id
    WHERE m.tournoi_id = ? ORDER BY m.id');
$stmt->execute([$idTournoi]);
$tableau = $stmt->fetchAll();
afficherEntete($pdo);
?>
<main class="container section-club">
    <a href="tournois.php">Retour aux tournois</a>
    <h1><?= htmlspecialchars($nomTournoi ?: 'Tournoi introuvable') ?></h1>
    <?php if ($nomTournoi !== false): ?>
        <h2>Matchs et résultats</h2>
        <?php if (!$tableau): ?><p>Le tableau sera disponible après la création des matchs.</p><?php endif; ?>
        <div class="cartes-actualites">
            <?php foreach ($tableau as $match): ?>
                <article class="carte-actualite">
                    <p class="meta-actualite"><?= htmlspecialchars($match['tour']) ?></p>
                    <h3><?= htmlspecialchars($match['premier']) ?> · <?= htmlspecialchars($match['second'] ?? 'Exemption') ?></h3>
                    <?php if ($match['vainqueur_id']): ?>
                        <p>Vainqueur : <?= htmlspecialchars($match['vainqueur_id'] == $match['joueur1_id'] ? $match['premier'] : $match['second']) ?></p>
                        <?php if ($match['score']): ?><p>Score : <?= htmlspecialchars($match['score']) ?></p><?php endif; ?>
                    <?php else: ?>
                        <p><?= $match['prevu_le'] ? date('d/m/Y à H\hi', strtotime($match['prevu_le'])) : 'Horaire à confirmer' ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php afficherPied(); ?>
<?php
}


$vue = $_GET['vue'] ?? '';
if ($vue === 'calendrier' || $vue === 'resultats') {
    require_once __DIR__ . '/commun.php';
    if ($vue === 'calendrier') {
        afficherCalendrier($pdo);
    } else {
        afficherResultats($pdo);
    }
    return;
}


session_start();
require_once __DIR__ . '/commun.php';
verifierCsrf();
require_once __DIR__ . '/commun.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_tournoi'])) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: compte.php');
        exit;
    }
    $verrou = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare("
        INSERT INTO inscriptions_tournoi (tournoi_id, adherent_id)
        SELECT id, ? FROM tournois WHERE id = ? AND statut = 'Inscriptions ouvertes'
          AND (fin_inscriptions IS NULL OR fin_inscriptions >= ?) $verrou
    ");
    $inscrit = executerInsertionUnique($stmt, [$_SESSION['user_id'], (int) ($_POST['tournoi_id'] ?? 0), date('Y-m-d')]);
    $message = $inscrit ? 'Inscription confirmée !' : 'Tournoi fermé, introuvable ou inscription déjà enregistrée.';
}

// --- RÉCUPÉRATION DES TOURNOIS ---
$stmt = $pdo->query("SELECT * FROM tournois ORDER BY id DESC");
$liste_tournois = $stmt->fetchAll();

afficherEntete($pdo);
?>

<main class="container" style="padding: 60px 20px; min-height: 70vh;">
    <div style="text-align: center; margin-bottom: 40px;">
        <h1 style="color: var(--dark-bg); font-size: 2.8rem; font-weight: 800;">Tournois du Club</h1>
        <p style="color: var(--text-muted); font-size: 1.15rem;">Mesurez-vous aux autres membres et gravissez les échelons du classement !</p>
    </div>

    <?php if ($message): ?><p role="status"><?= htmlspecialchars($message) ?></p><?php endif; ?>

    <!-- Grille des tournois -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 30px;">
        <?php if (count($liste_tournois) > 0): ?>
            <?php foreach ($liste_tournois as $t): ?>
                <?php $inscriptionsOuvertes = $t['statut'] === 'Inscriptions ouvertes'
                    && ($t['fin_inscriptions'] === null || $t['fin_inscriptions'] >= date('Y-m-d')); ?>
                <div id="tournoi-<?= (int) $t['id'] ?>" style="background: white; border-radius: 12px; padding: 30px; box-shadow: var(--shadow-md); border-top: 5px solid var(--primary); display: flex; flex-direction: column; transition: transform 0.2s ease;">
                    
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                        <h3 style="margin: 0; color: var(--dark-bg); font-size: 1.5rem;"><?= htmlspecialchars($t['nom']) ?></h3>
                        <span style="background-color: rgba(224, 82, 6, 0.1); color: var(--primary); padding: 4px 10px; border-radius: 20px; font-size: 0.8rem; font-weight: bold;">
                            Saison <?= htmlspecialchars($t['saison']) ?>
                        </span>
                    </div>

                    <p style="margin-bottom: 30px; font-size: 1.05rem;">
                        <strong>Statut :</strong> 
                        <?php if ($inscriptionsOuvertes): ?>
                            <span style="color: #10B981; font-weight: 600;"><i class="fas fa-door-open"></i> Ouvert</span>
                        <?php elseif ($t['statut'] === 'En cours'): ?>
                            <span style="color: #F59E0B; font-weight: 600;"><i class="fas fa-play-circle"></i> En cours</span>
                        <?php else: ?>
                            <span style="color: #6B7280; font-weight: 600;"><i class="fas fa-lock"></i> Terminé</span>
                        <?php endif; ?>
                    </p>

                    <?php if ($t['date_tournoi']): ?><p>Tournoi le <?= date('d/m/Y', strtotime($t['date_tournoi'])) ?></p><?php endif; ?>
                    <?php if ($t['fin_inscriptions']): ?><p>Inscription jusqu’au <?= date('d/m/Y', strtotime($t['fin_inscriptions'])) ?></p><?php endif; ?>
                    <p><a href="tournois.php?vue=resultats&id=<?= (int) $t['id'] ?>">Voir le tableau et les résultats</a></p>

                    <!-- Bouton d'action dynamique -->
                    <div style="margin-top: auto;">
                        <?php if ($inscriptionsOuvertes): ?>
                            <?php if (isset($_SESSION['user_email'])): ?>
                                <!-- Formulaire d'inscription -->
                                <form method="POST">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="tournoi_id" value="<?= $t['id'] ?>">
                                    <button type="submit" name="inscription_tournoi" class="btn-primary plein-largeur" style="font-size: 1.1rem; padding: 14px;">Je m'inscris !</button>
                                </form>
                            <?php else: ?>
                                <!-- Redirection vers la connexion si non connecté -->
                                <a href="compte.php" class="btn-primary plein-largeur" style="text-align: center; background-color: var(--dark-bg);">Connectez-vous pour participer</a>
                            <?php endif; ?>
                        <?php else: ?>
                            <!-- Bouton désactivé si les inscriptions sont fermées -->
                            <button class="btn-primary plein-largeur" style="background-color: #E5E7EB; color: #9CA3AF; cursor: not-allowed; box-shadow: none;" disabled>
                                Inscriptions closes
                            </button>
                        <?php endif; ?>
                    </div>

                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align: center; color: var(--text-muted); grid-column: 1 / -1; font-size: 1.2rem;">Aucun tournoi n'est programmé pour le moment.</p>
        <?php endif; ?>
    </div>
</main>

<?php afficherPied(); ?>
