<?php
function afficherProfil(PDO $pdo): void
{
require_once __DIR__ . '/commun.php';
session_start();

// --- SÉCURITÉ ---
// Si l'utilisateur n'est pas connecté, on le renvoie vers la page de connexion
if (!isset($_SESSION['user_id'])) {
    header('Location: compte.php');
    exit();
}

// On récupère l'ID de l'utilisateur depuis la session
$userId = $_SESSION['user_id'] ?? null;

// Initialisation des variables
$user = null;
$classement = null;
$reservations = [];

if ($userId) {
    // 1. Récupérer les informations complètes de l'adhérent
    $stmtUser = $pdo->prepare("SELECT * FROM adherents WHERE id = ?");
    $stmtUser->execute([$userId]);
    $user = $stmtUser->fetch();
    if (!$user) {
        $_SESSION = [];
        header('Location: compte.php');
        exit;
    }

    // 2. Récupérer son classement (s'il en a un)
    $stmtClass = $pdo->prepare("SELECT points, (SELECT COUNT(*) FROM matchs WHERE vainqueur_id = adherents.id AND joueur2_id IS NOT NULL) AS victoires FROM adherents WHERE id = ?");
    $stmtClass->execute([$userId]);
    $classement = $stmtClass->fetch();

    // 3. Récupérer ses réservations (triées de la plus récente à la plus ancienne)
    $stmtResa = $pdo->prepare("SELECT * FROM reservations WHERE adherent_id = ? ORDER BY date_resa DESC, heure_debut DESC");
    $stmtResa->execute([$userId]);
    $reservations = $stmtResa->fetchAll();
}

// Tableau pour traduire l'ID du court (enregistré en base) en un nom lisible
$nomsCourts = [
    1 => 'Court 1 (Terre battue - Extérieur)',
    2 => 'Court 2 (Résine - Couvert)'
];
afficherEntete($pdo);
?>

<main class="container" style="padding: 60px 20px; min-height: 70vh;">
    
    <div style="display: flex; gap: 30px; flex-wrap: wrap;">
        
        <!-- ==============================================
             COLONNE GAUCHE : Informations de l'utilisateur
             ============================================== -->
        <div style="flex: 1; min-width: min(300px, 100%); background: var(--blanc); padding: 30px; border-radius: 8px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); border-top: 5px solid var(--couleur-vert-sombre); height: fit-content;">
            
            <div style="text-align: center; margin-bottom: 20px;">
                <!-- Avatar par défaut généré en CSS -->
                <div style="width: 80px; height: 80px; background: var(--couleur-fond); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; color: var(--couleur-orange); margin: 0 auto 15px auto;">
                    <i class="fas fa-user"></i>
                </div>
                <h2 style="color: var(--couleur-vert-sombre); margin-bottom: 5px;">
                    <?= htmlspecialchars($user['prenom'] . ' ' . $user['nom']) ?>
                </h2>
                <!-- Affichage du rôle (Joueur ou Admin) -->
                <span class="tag-orange" style="font-size: 0.75rem;"><?= htmlspecialchars($user['role']) ?></span>
            </div>
            
            <hr style="border: none; border-top: 1px solid #edf2f7; margin: 20px 0;">
            
            <div style="color: var(--couleur-texte); font-size: 1.05rem; line-height: 2;">
                <p><i class="fas fa-envelope" style="color: #7f8c8d; width: 25px;"></i> <strong>Email :</strong> <br><span style="color: #555;"><?= htmlspecialchars($user['email']) ?></span></p>
                
                <p style="margin-top: 15px;"><i class="fas fa-trophy" style="color: var(--couleur-orange); width: 25px;"></i> <strong>Points Tournoi :</strong> <br><span style="font-weight: bold; font-size: 1.2rem; color: var(--couleur-vert-sombre);"><?= $classement ? $classement['points'] : '0' ?></span></p>
                
                <p><i class="fas fa-medal" style="color: #f1c40f; width: 25px;"></i> <strong>Matchs gagnés :</strong> <br><span style="font-weight: bold; font-size: 1.2rem; color: var(--couleur-vert-sombre);"><?= $classement ? $classement['victoires'] : '0' ?></span></p>
            </div>

        </div>

        <!-- ==============================================
             COLONNE DROITE : Historique des réservations
             ============================================== -->
        <div style="flex: 2; min-width: min(400px, 100%); background: var(--blanc); padding: 30px; border-radius: 8px; box-shadow: 0 5px 20px rgba(0,0,0,0.05);">
            
            <h3 style="color: var(--couleur-vert-sombre); border-bottom: 2px solid var(--couleur-orange); padding-bottom: 10px; margin-bottom: 25px; margin-top: 0;">
                <i class="fas fa-calendar-check"></i> Mes Réservations
            </h3>
            
            <?php if (count($reservations) > 0): ?>
                <div class="table-responsive" style="box-shadow: none; border: 1px solid #edf2f7;">
                    <table class="grille-reservation" style="margin: 0;">
                        <thead style="background-color: #f8f9fa; border-bottom: 2px solid #edf2f7;">
                            <tr>
                                <th style="background-color: transparent; color: var(--couleur-texte); text-align: left; padding: 15px;">Date</th>
                                <th style="background-color: transparent; color: var(--couleur-texte); text-align: left; padding: 15px;">Heure</th>
                                <th style="background-color: transparent; color: var(--couleur-texte); text-align: left; padding: 15px;">Terrain</th>
                                <th style="background-color: transparent; color: var(--couleur-texte); text-align: center; padding: 15px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($reservations as $resa): ?>
                                <tr>
                                    <td style="text-align: left; padding: 15px; font-weight: bold;">
                                        <?= date('d/m/Y', strtotime($resa['date_resa'])) ?>
                                    </td>
                                    <td style="text-align: left; padding: 15px; color: var(--couleur-orange); font-weight: bold;">
                                        <?= str_replace(':', 'h', $resa['heure_debut']) ?>
                                    </td>
                                    <td style="text-align: left; padding: 15px; color: #555;">
                                        <?= $nomsCourts[$resa['court_id']] ?? 'Court Inconnu' ?>
                                    </td>
                                    <td style="text-align: center; padding: 15px;">
                                        <!-- Le bouton d'annulation -->
                                        <a href="#" style="color: #e74c3c; text-decoration: none; font-size: 0.9rem; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: all 0.3s ease;">
                                            Annuler
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 60px 20px; background: var(--couleur-fond); border-radius: 8px; border: 1px dashed #cbd5e0;">
                    <i class="far fa-calendar-times" style="font-size: 3.5rem; color: #a0aec0; margin-bottom: 20px;"></i>
                    <p style="color: #4a5568; font-size: 1.1rem; margin-bottom: 20px;">Vous n'avez effectué aucune réservation pour le moment.</p>
                    <a href="espace-membre.php?vue=reservation" class="bouton-primaire">Réserver mon premier court</a>
                </div>
            <?php endif; ?>

        </div>
    </div>
</main>

<?php
afficherPied();
?>
<?php
}
function afficherMesTournois(PDO $pdo): void
{
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: compte.php');
    exit;
}
require_once __DIR__ . '/commun.php';

$adherentId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT t.id, t.nom, t.statut, t.date_tournoi
    FROM inscriptions_tournoi i JOIN tournois t ON t.id = i.tournoi_id
    WHERE i.adherent_id = ? ORDER BY t.id DESC');
$stmt->execute([$adherentId]);
$inscriptions = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT m.*, t.nom, t.statut,
        CASE WHEN m.joueur1_id = :joueur THEN j2.prenom ELSE j1.prenom END AS adversaire
    FROM matchs m JOIN tournois t ON t.id = m.tournoi_id
    JOIN adherents j1 ON j1.id = m.joueur1_id
    LEFT JOIN adherents j2 ON j2.id = m.joueur2_id
    WHERE m.joueur1_id = :joueur OR m.joueur2_id = :joueur
    ORDER BY m.vainqueur_id IS NOT NULL, m.prevu_le IS NULL, m.prevu_le, m.id DESC');
$stmt->execute(['joueur' => $adherentId]);
$matchsAdherent = $stmt->fetchAll();
afficherEntete($pdo);
?>
<main class="container section-club">
    <h1>Mes tournois</h1>
    <section class="section-club">
        <h2>Mes inscriptions</h2>
        <?php if (!$inscriptions): ?>
            <p>Vous n’êtes inscrit à aucun tournoi.</p>
            <a href="tournois.php">Voir les tournois du club</a>
        <?php endif; ?>
        <div class="cartes-actualites">
            <?php foreach ($inscriptions as $inscription): ?>
                <article class="carte-actualite">
                    <h3><a href="tournois.php#tournoi-<?= (int) $inscription['id'] ?>"><?= htmlspecialchars($inscription['nom']) ?></a></h3>
                    <p><?= htmlspecialchars($inscription['statut'] ?? '') ?></p>
                    <?php if ($inscription['date_tournoi']): ?><p><?= date('d/m/Y', strtotime($inscription['date_tournoi'])) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <section>
        <h2>Mes matchs et résultats</h2>
        <?php if (!$matchsAdherent): ?><p>Aucun match dans votre tableau.</p><?php endif; ?>
        <div class="cartes-actualites">
            <?php foreach ($matchsAdherent as $match): ?>
                <article class="carte-actualite">
                    <p class="meta-actualite"><?= htmlspecialchars($match['nom']) ?> · <?= htmlspecialchars($match['tour']) ?></p>
                    <h3><?= $match['adversaire'] === null ? 'Exempté de ce tour' : 'Contre ' . htmlspecialchars($match['adversaire']) ?></h3>
                    <?php if ($match['vainqueur_id'] && $match['adversaire'] !== null): ?>
                        <p><?= (int) $match['vainqueur_id'] === $adherentId ? 'Victoire' : 'Défaite' ?> · <?= htmlspecialchars($match['score'] ?: 'Score non renseigné') ?></p>
                    <?php elseif ($match['adversaire'] !== null): ?>
                        <p><?= $match['prevu_le'] ? date('d/m/Y à H\hi', strtotime($match['prevu_le'])) : 'Horaire à confirmer' ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<?php afficherPied(); ?>
<?php
}
function afficherReservation(PDO $pdo): void
{
$lienReservation = LIEN_RESERVATION;
if (filter_var($lienReservation, FILTER_VALIDATE_URL) && parse_url($lienReservation, PHP_URL_SCHEME) === 'https') {
    header('Location: ' . $lienReservation, true, 302);
    exit;
}

session_start();
require_once __DIR__ . '/commun.php';
verifierCsrf();
require_once __DIR__ . '/commun.php';

// Sécurité : réservé aux membres connectés
if (!isset($_SESSION['user_id'])) {
    header('Location: compte.php');
    exit();
}

$message = '';
$horaires = ['09:00', '10:00', '11:00', '14:00', '15:00', '16:00', '17:00'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reserver'])) {
    $court = $_POST['court_id'] ?? '';
    $date = $_POST['date_resa'] ?? '';
    $heure = $_POST['heure_debut'] ?? '';
    $creneau = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $heure");

    if (!in_array($court, ['1', '2'], true) || !in_array($heure, $horaires, true)
        || !$creneau || $creneau->format('Y-m-d H:i') !== "$date $heure"
        || $creneau <= new DateTimeImmutable()) {
        $message = 'Choisissez un court et un créneau à venir.';
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO reservations (adherent_id, court_id, date_resa, heure_debut, heure_fin)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT(court_id, date_resa, heure_debut) DO NOTHING
        ");
        $stmt->execute([$_SESSION['user_id'], $court, $date, $heure, $creneau->modify('+1 hour')->format('H:i')]);
        $message = $stmt->rowCount() ? 'Réservation confirmée.' : 'Ce créneau est déjà réservé.';
    }
}

afficherEntete($pdo);
?>

<main class="container" style="padding: 40px 20px;">
    <h2>Réserver un Court de Tennis</h2>
    <?php if ($message): ?><p role="status"><?= htmlspecialchars($message) ?></p><?php endif; ?>

    <form method="POST" action="espace-membre.php?vue=reservation" class="form-container" style="max-width: 600px; margin: 20px auto;">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <div class="form-group">
            <label for="court_id">Choisir le Court :</label>
            <select name="court_id" id="court_id" required>
                <option value="1">Court 1 (Terre Battue - Extérieur)</option>
                <option value="2">Court 2 (Resine - Couvert)</option>
            </select>
        </div>

        <div class="form-group">
            <label for="date_resa">Date :</label>
            <input type="date" id="date_resa" name="date_resa" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
            <label for="heure_debut">Créneau Horaire :</label>
            <select name="heure_debut" id="heure_debut" required>
                <option value="09:00">09:00 - 10:00</option>
                <option value="10:00">10:00 - 11:00</option>
                <option value="11:00">11:00 - 12:00</option>
                <option value="14:00">14:00 - 15:00</option>
                <option value="15:00">15:00 - 16:00</option>
                <option value="16:00">16:00 - 17:00</option>
                <option value="17:00">17:00 - 18:00</option>
            </select>
        </div>

        <button type="submit" name="reserver" class="btn btn-primary plein-largeur">Valider ma réservation</button>
    </form>
</main>

<?php afficherPied(); ?>
<?php
}

require_once __DIR__ . '/commun.php';
match ($_GET['vue'] ?? '') {
    'mes-tournois' => afficherMesTournois($pdo),
    'reservation' => afficherReservation($pdo),
    default => afficherProfil($pdo),
};
