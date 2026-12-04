<?php
function gererTournoi(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';

// --- SÉCURITÉ ---
if (!isset($_SESSION['user_email']) || $_SESSION['role'] !== 'Admin') {
    header('Location: compte.php');
    exit();
}

// Vérifier qu'un ID de tournoi a bien été transmis dans l'URL (ex: admin.php?vue=tournoi&id=1)
if (!isset($_GET['id'])) {
    die("Aucun tournoi sélectionné.");
}
$tournoi_id = (int) $_GET['id'];
$message = htmlspecialchars($_SESSION['message_tableau'] ?? '');
unset($_SESSION['message_tableau']);

// --- ACTIONS ADMIN ---

// Action 1 : Fermer les inscriptions (Passer le statut à 'En cours')
if (isset($_POST['fermer_inscriptions'])) {
    $stmt = $pdo->prepare("UPDATE tournois SET statut = 'En cours' WHERE id = ? AND statut = 'Inscriptions ouvertes'");
    $stmt->execute([$tournoi_id]);
    $message = "<div style='color: green; margin-bottom: 15px;'>Les inscriptions sont fermées. Le tournoi est En cours !</div>";
}


if (isset($_POST['terminer_tournoi'])) {
    $stmt = $pdo->prepare("UPDATE tournois SET statut = 'Terminé'
        WHERE id = ? AND statut = 'En cours'
        AND EXISTS (SELECT 1 FROM matchs WHERE tournoi_id = tournois.id AND tour = 'Finale' AND vainqueur_id IS NOT NULL)
        AND NOT EXISTS (SELECT 1 FROM matchs WHERE tournoi_id = tournois.id AND joueur2_id IS NOT NULL AND vainqueur_id IS NULL)");
    $stmt->execute([$tournoi_id]);
    $message = $stmt->rowCount() ? 'Tournoi terminé.' : 'Enregistrez les résultats et le vainqueur de la finale.';
}

// Action 2 : Créer un match manuel
if (isset($_POST['creer_match'])) {
    $tour = $_POST['tour'];
    $joueur1_id = $_POST['joueur1_id'];
    $joueur2_id = $_POST['joueur2_id'] !== '' ? $_POST['joueur2_id'] : null;

    $stmt = $pdo->prepare("INSERT INTO matchs (tournoi_id, tour, joueur1_id, joueur2_id) SELECT t.id, ?, a.adherent_id, b.adherent_id
        FROM tournois t
        JOIN inscriptions_tournoi a ON a.tournoi_id = t.id AND a.adherent_id = ?
        LEFT JOIN inscriptions_tournoi b ON b.tournoi_id = t.id AND b.adherent_id = ?
        WHERE t.id = ? AND t.statut = 'En cours' AND (CAST(? AS INTEGER) IS NULL OR (b.adherent_id IS NOT NULL AND a.adherent_id <> b.adherent_id))");
    $stmt->execute([$tour, $joueur1_id, $joueur2_id, $tournoi_id, $joueur2_id]);
    $message = $stmt->rowCount() ? 'Match ajouté au tableau.' : 'Vérifiez les joueurs et le statut du tournoi.';
}

// Action 3 : Enregistrer un score et un vainqueur
if (isset($_POST['sauvegarder_score'])) {
    $match_id = $_POST['match_id'];
    $score = $_POST['score'];
    $vainqueur_id = $_POST['vainqueur_id'];

    $stmt = $pdo->prepare("UPDATE matchs SET score = ?, vainqueur_id = ? WHERE id = ? AND tournoi_id = ? AND (? = joueur1_id OR ? = joueur2_id)");
    $stmt->execute([$score, $vainqueur_id, $match_id, $tournoi_id, $vainqueur_id, $vainqueur_id]);
    $message = "<div style='color: green; margin-bottom: 15px;'>Score mis à jour !</div>";
}

if (isset($_POST['programmer_match'])) {
    $idMatch = filter_input(INPUT_POST, 'match_id', FILTER_VALIDATE_INT);
    $horaire = (string) filter_input(INPUT_POST, 'prevu_le', FILTER_UNSAFE_RAW);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $horaire);
    if (!$idMatch || !$date || $date->format('Y-m-d\TH:i') !== $horaire) {
        $message = 'Choisissez une date et une heure valides.';
    } else {
        $stmt = $pdo->prepare("UPDATE matchs SET prevu_le = ? WHERE id = ? AND tournoi_id = ?
            AND joueur2_id IS NOT NULL AND vainqueur_id IS NULL
            AND EXISTS (SELECT 1 FROM tournois WHERE id = matchs.tournoi_id AND statut = 'En cours')");
        $stmt->execute([$date->format('Y-m-d H:i'), $idMatch, $tournoi_id]);
        $message = $stmt->rowCount() ? 'Horaire enregistré.' : 'Ce match ne peut pas être programmé.';
    }
}

// --- RÉCUPÉRATION DES DONNÉES ---
// 1. Infos du tournoi
$stmtTournoi = $pdo->prepare("SELECT * FROM tournois WHERE id = ?");
$stmtTournoi->execute([$tournoi_id]);
$tournoi = $stmtTournoi->fetch();
if (!$tournoi) {
    http_response_code(404);
    exit('Tournoi introuvable.');
}

// 2. Joueurs inscrits à ce tournoi précis
$stmtInscrits = $pdo->prepare("
    SELECT a.id, a.nom, a.prenom, a.classement_fft 
    FROM adherents a
    JOIN inscriptions_tournoi i ON a.id = i.adherent_id
    WHERE i.tournoi_id = ?
");
$stmtInscrits->execute([$tournoi_id]);
$inscrits = $stmtInscrits->fetchAll();

// 3. Matchs du tableau déjà créés
$stmtMatchs = $pdo->prepare("
    SELECT m.*, 
           j1.nom as j1_nom, j1.prenom as j1_prenom,
           j2.nom as j2_nom, j2.prenom as j2_prenom
    FROM matchs m
    LEFT JOIN adherents j1 ON m.joueur1_id = j1.id
    LEFT JOIN adherents j2 ON m.joueur2_id = j2.id
    WHERE m.tournoi_id = ?
    ORDER BY m.id ASC
");
$stmtMatchs->execute([$tournoi_id]);
$matchs = $stmtMatchs->fetchAll();
?>
<?php afficherEntete($pdo); ?>
<main class="container" style="padding: 40px 20px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid var(--primary); padding-bottom: 15px; margin-bottom: 30px;">
        <h1><?= htmlspecialchars($tournoi['nom']) ?> (Saison <?= htmlspecialchars($tournoi['saison']) ?>)</h1>
        <span class="tag-orange">Statut : <?= htmlspecialchars($tournoi['statut']) ?></span>
    </div>

    <?= $message ?>

    <div class="grille-gestion">
        
        <!-- COLONNE GAUCHE : Gestion Globale -->
        <div>
            <!-- ÉTAPE 1 : Clôture -->
            <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: var(--shadow-sm); margin-bottom: 20px;">
                <h3>1. Contrôle des Inscriptions</h3>
                <p>Joueurs inscrits : <strong><?= count($inscrits) ?></strong></p>
                <?php if (!$matchs && count($inscrits) >= 2 && $tournoi['statut'] !== 'Terminé'): ?>
                    <form method="POST" action="admin.php?vue=tableau">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <input type="hidden" name="tournoi_id" value="<?= $tournoi_id ?>">
                        <button class="btn-primary" type="submit">Générer le premier tour</button>
                    </form>
                <?php endif; ?>
                <?php if ($tournoi['statut'] === 'Inscriptions ouvertes'): ?>
                    <form method="POST">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <button type="submit" name="fermer_inscriptions" class="btn-primary plein-largeur" style="background-color: #ef4444;">Fermer les inscriptions</button>
                    </form>
                <?php else: ?>
                    <?php if ($tournoi['statut'] === 'En cours'): ?>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                            <button type="submit" name="terminer_tournoi" class="btn-primary">Terminer le tournoi</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- ÉTAPE 2 : Création Manuelle de Match -->
            <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: var(--shadow-sm);">
                <h3>2. Créer un match manuellement</h3>
                <form method="POST">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <div class="form-group">
                        <label>Sélectionner le Tour :</label>
                        <select name="tour" required>
                            <option value="1er Tour">1er Tour</option>
                            <option value="1/8 de finale">1/8 de finale</option>
                            <option value="1/4 de finale">1/4 de finale</option>
                            <option value="Demi-finale">Demi-finale</option>
                            <option value="Finale">Finale</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Joueur 1 :</label>
                        <select name="joueur1_id" required>
                            <option value="">-- Choisir un joueur --</option>
                            <?php foreach($inscrits as $joueur): ?>
                                <option value="<?= $joueur['id'] ?>"><?= htmlspecialchars($joueur['prenom'].' '.$joueur['nom']) ?> (<?= htmlspecialchars($joueur['classement_fft']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Joueur 2 (Laisser vide si exempté / BYE) :</label>
                        <select name="joueur2_id">
                            <option value="">-- Pas d'adversaire (BYE) --</option>
                            <?php foreach($inscrits as $joueur): ?>
                                <option value="<?= $joueur['id'] ?>"><?= htmlspecialchars($joueur['prenom'].' '.$joueur['nom']) ?> (<?= htmlspecialchars($joueur['classement_fft']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" name="creer_match" class="btn-primary plein-largeur">Ajouter le match au tableau</button>
                </form>
            </div>
        </div>

        <!-- COLONNE DROITE : Le Tableau (Bracket) -->
        <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: var(--shadow-sm);">
            <h3>Le Tableau du Tournoi</h3>
            
            <?php if (count($matchs) === 0): ?>
                <p style="color: #6B7280; text-align: center; margin-top: 50px;">Aucun match n'a encore été défini.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 15px; margin-top: 20px;">
                    <?php foreach($matchs as $match): ?>
                        <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 15px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                                <span class="tag-orange" style="font-size: 0.75rem; padding: 3px 8px; margin: 0;"><?= htmlspecialchars($match['tour']) ?></span>
                                <?php if ($match['score']): ?>
                                    <strong style="color: var(--primary);">Score: <?= htmlspecialchars($match['score']) ?></strong>
                                <?php endif; ?>
                            </div>

                            <?php if ($match['joueur2_id'] && !$match['vainqueur_id'] && $tournoi['statut'] === 'En cours'): ?>
                                <form method="post" class="form-group">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="match_id" value="<?= (int) $match['id'] ?>">
                                    <label for="horaire-<?= (int) $match['id'] ?>">Date et heure du match</label>
                                    <input id="horaire-<?= (int) $match['id'] ?>" type="datetime-local" name="prevu_le"
                                        value="<?= htmlspecialchars(str_replace(' ', 'T', $match['prevu_le'] ?? '')) ?>" required>
                                    <button class="btn-primary" type="submit" name="programmer_match">Enregistrer l’horaire</button>
                                </form>
                            <?php endif; ?>

                            <!-- Formulaire pour mettre à jour le match -->
                            <form method="POST" style="display: flex; gap: 10px; align-items: center;">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                <input type="hidden" name="match_id" value="<?= $match['id'] ?>">
                                
                                <select name="vainqueur_id" style="flex: 1; padding: 8px;" required>
                                    <option value="">-- Qui a gagné ? --</option>
                                    <option value="<?= $match['joueur1_id'] ?>" <?= $match['vainqueur_id'] == $match['joueur1_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($match['j1_prenom'].' '.$match['j1_nom']) ?>
                                    </option>
                                    <?php if ($match['joueur2_id']): ?>
                                        <option value="<?= $match['joueur2_id'] ?>" <?= $match['vainqueur_id'] == $match['joueur2_id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($match['j2_prenom'].' '.$match['j2_nom']) ?>
                                        </option>
                                    <?php endif; ?>
                                </select>

                                <input type="text" name="score" placeholder="ex: 6/4 6/2" value="<?= htmlspecialchars($match['score'] ?? '') ?>" style="width: 120px; padding: 8px;">
                                
                                <button type="submit" name="sauvegarder_score" class="btn-primary" style="padding: 8px 15px; font-size: 0.9rem;">OK</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>
<?php afficherPied(); ?>
<?php
}

function genererTableau(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';

if (($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(403);
    exit('Accès refusé.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$id = (int) ($_POST['tournoi_id'] ?? 0);
$postgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
$pdo->exec($postgres ? 'BEGIN' : 'BEGIN IMMEDIATE');
try {
    if ($postgres) {
        $pdo->prepare('SELECT id FROM tournois WHERE id = ? FOR UPDATE')->execute([$id]);
    }
    $tournoi = $pdo->prepare("SELECT id FROM tournois WHERE id = ? AND statut <> 'Terminé'
        AND NOT EXISTS (SELECT 1 FROM matchs WHERE tournoi_id = tournois.id)");
    $tournoi->execute([$id]);
    $eligible = $tournoi->fetchColumn();
    $tournoi->closeCursor();

    $liste = $pdo->prepare("SELECT a.id FROM adherents a
        JOIN inscriptions_tournoi i ON i.adherent_id = a.id
        WHERE i.tournoi_id = ? ORDER BY a.points DESC, a.id");
    $liste->execute([$id]);
    $joueurs = $liste->fetchAll(PDO::FETCH_COLUMN);
    $nombre = count($joueurs);

    if (!$eligible || $nombre < 2) {
        $_SESSION['message_tableau'] = 'La génération exige au moins deux inscrits et un tableau vide.';
    } else {
        $tour = $nombre === 2 ? 'Finale' : '1er Tour';
        $insertion = $pdo->prepare('INSERT INTO matchs (tournoi_id, tour, joueur1_id, joueur2_id, vainqueur_id) VALUES (?, ?, ?, ?, ?)');
        for ($i = 0; $i < ($nombre / 2); $i++) {
            $oppose = $nombre - 1 - $i;
            $exempt = $oppose === $i;
            $insertion->execute([$id, $tour, $joueurs[$i], $exempt ? null : $joueurs[$oppose], $exempt ? $joueurs[$i] : null]);
        }
        $pdo->prepare("UPDATE tournois SET statut = 'En cours' WHERE id = ?")->execute([$id]);
        $_SESSION['message_tableau'] = 'Premier tour généré.';
    }
    $pdo->exec('COMMIT');
} catch (Throwable $e) {
    $pdo->exec('ROLLBACK');
    error_log($e->getMessage());
    $_SESSION['message_tableau'] = 'La génération du tableau a échoué.';
}
header('Location: admin.php?vue=tournoi&id=' . $id, true, 303);
}


session_start();
require_once __DIR__ . '/commun.php';
actualiserRole($pdo);
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(403);
    exit('Accès réservé à l’administration.');
}
verifierCsrf();

if (($_GET['vue'] ?? '') === 'tournoi') {
    gererTournoi($pdo);
    return;
}
if (($_GET['vue'] ?? '') === 'tableau') {
    genererTableau($pdo);
    return;
}


$messageAdmin = $_SESSION['message_admin'] ?? '';
unset($_SESSION['message_admin']);
$erreurAdmin = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier_role'])) {
    $idCible = filter_input(INPUT_POST, 'adherent_id', FILTER_VALIDATE_INT);
    $nouveauRole = filter_input(INPUT_POST, 'nouveau_role', FILTER_UNSAFE_RAW);
    $idAdmin = (int) $_SESSION['user_id'];

    if (!$idCible || $idCible === $idAdmin || !in_array($nouveauRole, ['Admin', 'Joueur'], true)) {
        $erreurAdmin = 'Le changement de rôle est invalide.';
    } else {
        // Vérifier le rôle de l’auteur dans la même opération que la modification.
        $stmt = $pdo->prepare("UPDATE adherents SET role = :role WHERE id = :cible AND EXISTS
            (SELECT 1 FROM adherents AS auteur WHERE auteur.id = :auteur
             AND auteur.role = 'Admin' AND auteur.id <> adherents.id)");
        $stmt->execute(['role' => $nouveauRole, 'cible' => $idCible, 'auteur' => $idAdmin]);
        $_SESSION['message_admin'] = $stmt->rowCount() ? 'Droits du compte mis à jour.' : 'Compte inaccessible.';
        header('Location: admin.php#gestion-acces', true, 303);
        exit;
    }
}


$edition = $_GET['modifier'] ?? '';
$fiche = [];
if ($edition !== '') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $tables = ['publication' => 'actualites', 'tournoi' => 'tournois'];
    if (!is_string($edition) || !isset($tables[$edition]) || !$id) {
        http_response_code(400);
        exit('Fiche invalide.');
    }
    $stmt = $pdo->prepare('SELECT * FROM ' . $tables[$edition] . ' WHERE id = ?');
    $stmt->execute([$id]);
    $fiche = $stmt->fetch();
    if (!$fiche) { http_response_code(404); exit('Cette fiche a déjà été supprimée.'); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer'])) {
    $idCible = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $typeCible = $_POST['supprimer'];
    if (!$idCible || !in_array($typeCible, ['publication','tournoi'], true)) {
        http_response_code(400);
        exit('Suppression invalide.');
    }
    $pdo->beginTransaction();
    try {
        if ($typeCible === 'tournoi') {
            $pdo->prepare('DELETE FROM inscriptions_tournoi WHERE tournoi_id = ?')->execute([$idCible]);
            $pdo->prepare('DELETE FROM matchs WHERE tournoi_id = ?')->execute([$idCible]);
            $stmt = $pdo->prepare('DELETE FROM tournois WHERE id = ?');
        } else {
            $stmt = $pdo->prepare('DELETE FROM actualites WHERE id = ?');
        }
        $stmt->execute([$idCible]);
        $pdo->commit();
        $_SESSION['message_admin'] = 'Suppression effectuée.';
        header('Location: admin.php#gestion-contenus', true, 303);
        exit;
    } catch (Throwable $e) {
        $pdo->rollBack();
        $erreurAdmin = 'Suppression interrompue. Rechargez la liste puis réessayez.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publier_actualite'])) {
    $titre = trim((string) filter_input(INPUT_POST, 'titre'));
    $contenu = trim((string) filter_input(INPUT_POST, 'contenu'));
    $type = filter_input(INPUT_POST, 'categorie');
    $jour = (string) filter_input(INPUT_POST, 'date_evenement');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $jour);
    $image = null;
    $photo = $_FILES['photo'] ?? [];
    if (!in_array($type, ['Vie du club', 'Événement', $fiche['categorie'] ?? 'Vie du club'], true) || $titre === '' || strlen($titre) > 400
        || $contenu === '' || strlen($contenu) > 30000) {
        $erreurAdmin = 'Vérifiez le titre, le type et le contenu de la publication.';
    } elseif ($type === 'Événement' && (!$date || $date->format('Y-m-d') !== $jour)) {
        $erreurAdmin = 'Choisissez la date de l’événement.';
    } elseif (($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ($photo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($photo['tmp_name']) || filesize($photo['tmp_name']) > 512000) {
            $erreurAdmin = 'Choisissez une image de 500 Ko maximum.';
        } else {
            $info = @getimagesize($photo['tmp_name']);
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                || max($info[0], $info[1]) > 4096) {
                $erreurAdmin = 'Utilisez une image JPEG, PNG ou WebP de 4096 pixels de côté maximum.';
            } else {
                $image = 'data:' . $info['mime'] . ';base64,' . base64_encode(file_get_contents($photo['tmp_name']));
            }
        }
    }
    if ($erreurAdmin === '') {
        if ($edition === 'publication') {
            $stmt = $pdo->prepare('UPDATE actualites SET titre = ?, contenu = ?, categorie = ?, date_evenement = ?,
                image_url = COALESCE(?, image_url) WHERE id = ?');
            $stmt->execute([$titre, $contenu, $type, $type === 'Événement' ? $jour : null, $image, $id]);
            $_SESSION['message_admin'] = 'Publication modifiée.';
            header('Location: admin.php#gestion-contenus', true, 303);
            exit;
        }
        $stmt = $pdo->prepare('INSERT INTO actualites (titre, categorie, date_publication, contenu, image_url, date_evenement)
            VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$titre, $type, date('Y-m-d'), $contenu, $image, $type === 'Événement' ? $jour : null]);
        $_SESSION['message_admin'] = $type === 'Événement' ? 'Événement publié au calendrier.' : 'Actualité publiée.';
        header('Location: admin.php#publier-actualite', true, 303);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_tournoi'])) {
    $nom = trim((string) filter_input(INPUT_POST, 'nom_tournoi', FILTER_UNSAFE_RAW));
    $saison = trim((string) filter_input(INPUT_POST, 'saison', FILTER_UNSAFE_RAW));

    $dateTournoi = (string) filter_input(INPUT_POST, 'date_tournoi', FILTER_UNSAFE_RAW);
    $finInscriptions = (string) filter_input(INPUT_POST, 'fin_inscriptions', FILTER_UNSAFE_RAW);
    $dateValide = static function (string $valeur): bool {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
        return $date !== false && $date->format('Y-m-d') === $valeur;
    };

    if ($nom === '' || $saison === '') {
        $erreurAdmin = 'Renseignez le nom et la saison du tournoi.';
    } elseif (($dateTournoi !== '' && !$dateValide($dateTournoi))
        || ($finInscriptions !== '' && (!$dateValide($finInscriptions) || ($edition !== 'tournoi' && $finInscriptions < date('Y-m-d'))))
        || ($finInscriptions !== '' && $dateTournoi !== '' && $finInscriptions > $dateTournoi)) {
        $erreurAdmin = 'Vérifiez les dates du tournoi et la date limite d’inscription.';
    } else {
        if ($edition === 'tournoi') {
            $stmt = $pdo->prepare('UPDATE tournois SET nom = ?, saison = ?, date_tournoi = ?, fin_inscriptions = ? WHERE id = ?');
            $stmt->execute([$nom, $saison, $dateTournoi ?: null, $finInscriptions ?: null, $id]);
            $_SESSION['message_admin'] = 'Tournoi modifié.';
            header('Location: admin.php#gestion-contenus', true, 303);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO tournois (nom, saison, statut, date_tournoi, fin_inscriptions)
            VALUES (?, ?, 'Inscriptions ouvertes', ?, ?)" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' RETURNING id' : ''));
        $stmt->execute([$nom, $saison, $dateTournoi ?: null, $finInscriptions ?: null]);
        $idTournoi = (int) ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? $stmt->fetchColumn() : $pdo->lastInsertId());
        $_SESSION['message_tableau'] = 'Tournoi créé. Il est visible sur l’accueil et les inscriptions sont ouvertes.';
        header('Location: admin.php?vue=tournoi&id=' . $idTournoi, true, 303);
        exit;
    }
}

$publications = $pdo->query('SELECT id, titre AS nom, categorie AS statut FROM actualites ORDER BY date_publication DESC, id DESC')->fetchAll();
$article = $edition === 'publication' ? $fiche : [];
$tournoiEdite = $edition === 'tournoi' ? $fiche : [];
// Récupération des données
$adherents = $pdo->query("SELECT id, nom, prenom, email, role FROM adherents ORDER BY nom ASC")->fetchAll();
$reservations = $pdo->query("SELECT r.*, a.nom, a.prenom FROM reservations r JOIN adherents a ON r.adherent_id = a.id ORDER BY date_resa DESC LIMIT 10")->fetchAll();
$tournois = $pdo->query("SELECT * FROM tournois ORDER BY id DESC")->fetchAll();
?>
<?php afficherEntete($pdo); ?>
<main class="container" style="padding: 40px 20px;">

    <h1>Administration du club</h1>
    <nav class="admin-raccourcis" aria-label="Raccourcis du back-office">
        <a href="#gestion-contenus">Gérer les contenus</a>
        <a href="#publier-actualite">Publication</a>
        <a href="#organisation-tournois">Tournois</a>
        <a href="#gestion-acces">Gestion des accès</a>
    </nav>
    <?php if ($messageAdmin !== ''): ?><p role="status"><?= htmlspecialchars($messageAdmin) ?></p><?php endif; ?>
    <?php if ($erreurAdmin !== ''): ?><p role="alert"><?= htmlspecialchars($erreurAdmin) ?></p><?php endif; ?>

    <section id="gestion-contenus" class="gestion-contenus">
        <?php foreach (['publication' => $publications, 'tournoi' => $tournois] as $genre => $lignes): ?>
        <div class="panneau-liste">
            <h2><?= $genre === 'publication' ? 'Actualités et événements' : 'Tournois' ?></h2>
            <?php if (!$lignes): ?><p>Aucun contenu pour le moment.</p><?php endif; ?>
            <ul><?php foreach ($lignes as $ligne): ?>
                <li><strong><?= htmlspecialchars($ligne['nom']) ?></strong>
                    <small><?= htmlspecialchars($ligne['statut'] ?? '') ?></small>
                    <div class="outils-fiche">
                        <a href="admin.php?modifier=<?= $genre ?>&amp;id=<?= (int)$ligne['id'] ?>#<?= $genre === 'tournoi' ? 'organisation-tournois' : 'publier-actualite' ?>">Modifier</a>
                        <?php if ($genre === 'tournoi'): ?><a href="admin.php?vue=tournoi&amp;id=<?= (int)$ligne['id'] ?>">Gérer les matchs</a><?php endif; ?>
                        <details><summary>Supprimer</summary>
                            <form method="post" action="admin.php">
                                <p>Supprimer définitivement « <?= htmlspecialchars($ligne['nom']) ?> »<?= $genre === 'tournoi' ? ', ses inscriptions et ses matchs' : '' ?> ?</p>
                                <input type="hidden" name="id" value="<?= (int)$ligne['id'] ?>">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                                <button name="supprimer" value="<?= $genre ?>">Confirmer la suppression</button>
                            </form>
                        </details>
                    </div>
                </li>
            <?php endforeach; ?></ul>
        </div>
        <?php endforeach; ?>
    </section>
    <section class="carte-actualite panneau-edition" id="publier-actualite">
        <h2><?= $article ? 'Modifier la publication' : 'Publier une actualité ou un événement' ?></h2>
        <form class="edition-publication" method="post" enctype="multipart/form-data" action="admin.php<?= $article ? '?modifier=publication&amp;id=' . (int)$article['id'] : '' ?>#publier-actualite">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
            <div class="form-group">
                <label for="categorie">Type de publication</label>
                <select id="categorie" name="categorie"><?php foreach (array_unique(['Vie du club', 'Événement', $article['categorie'] ?? 'Vie du club']) as $categorie): ?><option <?= ($article['categorie'] ?? '') === $categorie ? 'selected' : '' ?>><?= htmlspecialchars($categorie) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label for="jour">Date de l’événement (pour un événement)</label>
                <input type="date" name="date_evenement" id="jour" value="<?= htmlspecialchars($article['date_evenement'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="photo">Photo facultative · JPEG, PNG ou WebP · 500 Ko maximum</label>
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="form-group">
                <label for="titre-actualite">Titre</label>
                <input id="titre-actualite" type="text" name="titre" value="<?= htmlspecialchars($article['titre'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="contenu-actualite">Article</label>
                <textarea id="contenu-actualite" name="contenu" rows="6" required><?= htmlspecialchars($article['contenu'] ?? '') ?></textarea>
            </div>
            <button type="submit" name="publier_actualite" class="btn-primary"><?= $article ? 'Enregistrer les modifications' : 'Publier' ?></button>
            <?php if ($article): ?><a href="admin.php#gestion-contenus">Annuler</a><?php endif; ?>
        </form>
    </section>


    <div class="panneaux-admin">
        
        <!-- Bloc 1: Créer un Tournoi -->
        <div style="background: white; padding: 20px; border-radius: 8px; border-top: 4px solid var(--primary);">
            <h3 id="organisation-tournois"><?= $tournoiEdite ? 'Modifier le tournoi' : 'Créer un tournoi' ?></h3>
            <form method="POST" action="admin.php<?= $tournoiEdite ? '?modifier=tournoi&amp;id=' . (int)$tournoiEdite['id'] : '' ?>#organisation-tournois" style="margin-top: 15px;">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <div class="form-group">
                    <label>Nom du Tournoi</label>
                    <input type="text" name="nom_tournoi" value="<?= htmlspecialchars($tournoiEdite['nom'] ?? '') ?>" placeholder="ex: Tournoi de Printemps" required>
                </div>
                <div class="form-group">
                    <label>Saison</label>
                    <input type="text" name="saison" value="<?= htmlspecialchars($tournoiEdite['saison'] ?? date('Y')) ?>" required>
                </div>
                <div class="form-group">
                    <label for="date-tournoi">Date du tournoi</label>
                    <input type="date" id="date-tournoi" name="date_tournoi" value="<?= htmlspecialchars($tournoiEdite['date_tournoi'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="fin-inscriptions">Date limite d’inscription</label>
                    <input type="date" id="fin-inscriptions" name="fin_inscriptions" value="<?= htmlspecialchars($tournoiEdite['fin_inscriptions'] ?? '') ?>">
                </div>
                <button type="submit" name="creer_tournoi" class="btn btn-primary plein-largeur"><?= $tournoiEdite ? 'Enregistrer les modifications' : 'Créer le tournoi' ?></button>
                <?php if ($tournoiEdite): ?><a href="admin.php#gestion-contenus">Annuler</a><?php endif; ?>
            </form>


        </div>

        <!-- Bloc 2: Liste des Adhérents -->
        <div style="background: white; padding: 20px; border-radius: 8px; border-top: 4px solid var(--dark-bg);">
            <h3 id="gestion-acces">Gestion des accès (<?= count($adherents) ?>)</h3>
            <table style="width: 100%; margin-top: 15px; border-collapse: collapse;">
                <thead>
                    <tr style="border-bottom: 2px solid #ccc; text-align: left;">
                        <th>Nom</th>
                        <th>Email</th>
                        <th>Rôle</th>
                        <th>Accès</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($adherents as $adh): ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding: 8px 0;"><?= htmlspecialchars($adh['prenom'] . ' ' . $adh['nom']) ?></td>
                            <td><?= htmlspecialchars($adh['email']) ?></td>
                            <td><?= htmlspecialchars($adh['role'] ?? 'Joueur') ?></td>
                            <td>
                                <?php if ((int) $adh['id'] === (int) $_SESSION['user_id']): ?>
                                    Votre compte
                                <?php else: ?>
                                    <?php $estAdmin = $adh['role'] === 'Admin'; ?>
                                    <form method="post" action="admin.php#gestion-acces">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="adherent_id" value="<?= (int) $adh['id'] ?>">
                                        <input type="hidden" name="nouveau_role" value="<?= $estAdmin ? 'Joueur' : 'Admin' ?>">
                                        <button class="btn-primary" type="submit" name="modifier_role">
                                            <?= $estAdmin ? 'Retirer les droits admin' : 'Donner les droits admin' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div>

    <!-- Bloc 3: Réservations récentes -->
    <div style="background: white; padding: 20px; border-radius: 8px; margin-top: 30px; border-top: 4px solid green;">
        <h3><i class="fas fa-calendar-alt"></i> Historique des réservations sur ce site</h3>
        <table style="width: 100%; margin-top: 15px; border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 2px solid #ccc; text-align: left;">
                    <th>Adhérent</th>
                    <th>Court</th>
                    <th>Date</th>
                    <th>Heure</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($reservations as $r): ?>
                    <tr style="border-bottom: 1px solid #eee;">
                        <td style="padding: 8px 0;"><?= htmlspecialchars($r['prenom'] . ' ' . $r['nom']) ?></td>
                        <td>Court n°<?= $r['court_id'] ?></td>
                        <td><?= $r['date_resa'] ?></td>
                        <td><?= $r['heure_debut'] ?> - <?= $r['heure_fin'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</main>

<?php afficherPied(); ?>
