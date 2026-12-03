<?php
function afficherConnexion(PDO $pdo): void
{
// 1. On démarre la session en premier
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

// 2. On fait la redirection AVANT d'afficher le moindre HTML
if (isset($_SESSION['user_email'])) {
    header('Location: index.php');
    exit();
}

// 3. SEULEMENT ENSUITE, on charge le header qui contient le visuel
afficherEntete($pdo);
?>

<!-- Le reste de ton HTML avec la balise <main>... -->
<main class="container form-page">
    <div class="form-container">
        <h2>Espace Membre</h2>
        <p>Connectez-vous pour gérer vos réservations.</p>
        
        <form action="compte.php" method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
            <div class="form-group">
                <label for="email">Adresse Email</label>
                <input type="email" id="email" name="email" placeholder="votre@email.com" required>
            </div>
            <div class="form-group">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password" placeholder="Votre mot de passe" required>
            </div>
            <button type="submit" class="bouton-primaire plein-largeur">Se connecter</button>
        </form>
        <p style="text-align: center; margin-top: 20px; font-size: 0.9rem;">
            Pas encore de compte ? <a href="compte.php?vue=inscription" style="color: var(--couleur-orange); font-weight: bold; text-decoration: none;">Créer un compte</a>
        </p>
    </div>
</main>
<?php afficherPied(); ?>
<?php
}
function afficherInscription(PDO $pdo): void
{
// 1. On démarre la session en premier
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

// 2. On fait la redirection AVANT d'afficher le moindre HTML
if (isset($_SESSION['user_email'])) {
    header('Location: index.php');
    exit();
}

// 3. SEULEMENT ENSUITE, on charge le header qui contient le visuel
afficherEntete($pdo);
?>

<main class="container form-page">
    <div class="form-container">
        <h2>Créer un compte</h2>
        <p>Créez votre espace adhérent pour réserver un court et participer aux tournois ouverts.</p>
        
        <form action="compte.php?vue=inscription" method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
            <div class="form-group">
                <label for="prenom">Prénom</label>
                <input type="text" id="prenom" name="prenom" placeholder="Votre prénom" required>
            </div>
            <div class="form-group">
                <label for="nom">Nom</label>
                <input type="text" id="nom" name="nom" placeholder="Votre nom" required>
            </div>
            <div class="form-group">
                <label for="email">Adresse Email</label>
                <input type="email" id="email" name="email" placeholder="votre@email.com" required>
            </div>
            <div class="form-group">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password" autocomplete="new-password" minlength="12" placeholder="12 caractères minimum" required>
            </div>
            <button type="submit" class="bouton-primaire plein-largeur">S'inscrire</button>
        </form>
        <p style="text-align: center; margin-top: 20px; font-size: 0.9rem;">
            Déjà membre ? <a href="compte.php" style="color: var(--couleur-orange); font-weight: bold; text-decoration: none;">Se connecter</a>
        </p>
    </div>
</main>
<?php afficherPied(); ?>
<?php
}
function afficherAdhesion(PDO $pdo): void
{
afficherEntete($pdo); ?>
<main class="container rejoindre">
    <h1>Rejoindre le Tennis Club de Saint-Soupplets</h1>
    <p>Créez votre espace adhérent pour réserver un court, retrouver vos réservations et vous inscrire aux tournois ouverts.</p>
    <ol class="etapes-adhesion">
        <li><strong>Créez votre compte.</strong> Renseignez votre prénom, votre nom et votre adresse e-mail.</li>
        <li><strong>Accédez à votre espace.</strong> Vous êtes connecté dès la création du compte.</li>
        <li><strong>Choisissez votre activité.</strong> Réservez un créneau ou inscrivez-vous à un tournoi.</li>
    </ol>
    <div class="actions-adhesion">
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="espace-membre.php" class="btn-primary">Mon profil</a>
            <a href="espace-membre.php?vue=reservation">Réserver un court</a>
        <?php else: ?>
            <a href="compte.php?vue=inscription" class="btn-primary">Créer mon compte</a>
            <a href="compte.php">J’ai déjà un compte</a>
        <?php endif; ?>
    </div>
    <p>La création du compte donne accès au site. Pour la cotisation et la licence FFT, renseignez-vous auprès du club.</p>
</main>
<?php afficherPied(); ?>
<?php
}
function deconnecter(PDO $pdo): void
{
// 1. On indique qu'on veut manipuler la session en cours
session_start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php', true, 303);
    exit;
}
verifierCsrf();

// 2. On vide toutes les variables stockées (user_email, role, prenom, etc.)
session_unset();

// 3. On détruit complètement la session côté serveur
session_destroy();

// 4. On redirige l'utilisateur vers la page d'accueil (index.php)
header('Location: index.php');
exit();
?>
<?php
}
function connecter(PDO $pdo): void
{
session_start();
require_once __DIR__ . '/commun.php';
verifierCsrf();
require_once __DIR__ . '/commun.php';

// On vérifie que le formulaire a bien été soumis en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Récupération et nettoyage des données
    $email = trim((string) filter_input(INPUT_POST, 'email', FILTER_UNSAFE_RAW));
    $password = (string) filter_input(INPUT_POST, 'password', FILTER_UNSAFE_RAW);

    if (!empty($email) && !empty($password)) {
        try {
            // On cherche l'utilisateur via son adresse email
            $stmt = $pdo->prepare("SELECT * FROM adherents WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                $maintenant = time();
                $limite = $pdo->prepare("UPDATE adherents
                    SET essais_connexion = CASE WHEN fin_fenetre <= ? THEN 1 ELSE essais_connexion + 1 END,
                        fin_fenetre = CASE WHEN fin_fenetre <= ? THEN ? ELSE fin_fenetre END
                    WHERE id = ? AND (fin_fenetre <= ? OR essais_connexion < 12)");
                $limite->execute([$maintenant, $maintenant, $maintenant + 300, $user['id'], $maintenant]);
                if ($limite->rowCount() === 0) {
                    http_response_code(429);
                    header('Retry-After: 300');
                    exit('Trop de tentatives. Réessayez dans cinq minutes.');
                }
            }

            // Si l'utilisateur existe ET que le mot de passe correspond
            if ($user && password_verify($password, $user['password'])) {
                
                $pdo->prepare('UPDATE adherents SET essais_connexion = 0, fin_fenetre = 0 WHERE id = ?')->execute([$user['id']]);
                // Remplissage des variables de session
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['prenom'] = $user['prenom'];
                $_SESSION['nom'] = $user['nom'];

                // Redirection intelligente en fonction du rôle
                if ($user['role'] === 'Admin') {
                    header('Location: admin.php'); // L'admin atterrit sur le dashboard
                } else {
                    header('Location: index.php'); // Le joueur atterrit sur l'accueil
                }
                exit();
                
            } else {
                die("<div style='text-align:center; margin-top:50px; font-family:sans-serif;'>
                        <h3>Échec de la connexion</h3>
                        <p>L'adresse email ou le mot de passe est incorrect.</p>
                        <a href='compte.php' style='color:#d35400;'>Réessayer</a>
                     </div>");
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            exit("Connexion temporairement indisponible.");
        }
    } else {
        die("Veuillez remplir tous les champs. <a href='compte.php'>Retour</a>");
    }
} else {
    // Si on accède à cette page sans passer par le formulaire, on redirige
    header('Location: compte.php');
    exit();
}
?>
<?php
}
function inscrireCompte(PDO $pdo): void
{
session_start();
require_once __DIR__ . '/commun.php';
verifierCsrf();
require_once __DIR__ . '/commun.php';

// On vérifie que le formulaire a bien été soumis en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Récupération et nettoyage des données
    $prenom = trim((string) filter_input(INPUT_POST, 'prenom', FILTER_UNSAFE_RAW));
    $nom = trim((string) filter_input(INPUT_POST, 'nom', FILTER_UNSAFE_RAW));
    $email = trim((string) filter_input(INPUT_POST, 'email', FILTER_UNSAFE_RAW));
    $password = (string) filter_input(INPUT_POST, 'password', FILTER_UNSAFE_RAW);

    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        http_response_code(422);
        exit('Choisissez un mot de passe de 12 à 72 octets. <a href="compte.php?vue=inscription">Retour à l’inscription</a>');
    }
    // Vérification que tous les champs sont remplis
    if (!empty($prenom) && !empty($nom) && filter_var($email, FILTER_VALIDATE_EMAIL) && !empty($password)) {
        
        // Hachage du mot de passe pour ne jamais stocker un mot de passe en clair dans la BDD
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        try {
            // Préparation de la requête d'insertion
            $stmt = $pdo->prepare("INSERT INTO adherents (prenom, nom, email, password, role) VALUES (?, ?, ?, ?, 'Joueur')" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' RETURNING id' : ''));
            $stmt->execute([$prenom, $nom, $email, $hashed_password]);

            // Inscription réussie : on connecte l'utilisateur automatiquement
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? $stmt->fetchColumn() : $pdo->lastInsertId());
            $_SESSION['user_email'] = $email;
            $_SESSION['role'] = 'Joueur';
            $_SESSION['prenom'] = $prenom;
            $_SESSION['nom'] = $nom;

            // Redirection vers la page d'accueil
            header('Location: espace-membre.php', true, 303);
            exit();

        } catch (PDOException $e) {
            // Une adresse email identique existe déjà.
            if (doublon($e)) {
                die("<div style='text-align:center; margin-top:50px; font-family:sans-serif;'>
                        <h3>Erreur</h3>
                        <p>Cette adresse email est déjà utilisée par un autre compte.</p>
                        <a href='compte.php?vue=inscription' style='color:#d35400;'>Retour à l'inscription</a>
                     </div>");
            } else {
                error_log($e->getMessage());
                exit("Inscription temporairement indisponible.");
            }
        }
    } else {
        die("Veuillez remplir tous les champs. <a href='compte.php?vue=inscription'>Retour</a>");
    }
} else {
    // Si on accède à cette page sans passer par le formulaire, on redirige
    header('Location: compte.php?vue=inscription');
    exit();
}
?>
<?php
}

require_once __DIR__ . '/commun.php';
$vue = $_GET['vue'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
match ($vue) {
    'inscription' => $post ? inscrireCompte($pdo) : afficherInscription($pdo),
    'rejoindre' => afficherAdhesion($pdo),
    'deconnexion' => deconnecter($pdo),
    default => $post ? connecter($pdo) : afficherConnexion($pdo),
};
