# Tennis Club de Saint-Soupplets · version PHP

## Ouvrir le site sur son PC

1. Extrais le ZIP. Dans VS Code, ouvre le dossier qui contient ce README et vercel.json.
2. Dans le terminal, vérifie avec `php -m` que PHP 8.2 ou supérieur dispose de PDO et pdo_sqlite.
3. Lance le serveur depuis ce dossier.

```powershell
php -S localhost:8000 -t public api/index.php
```

[Accueil](http://localhost:8000/) · [Inscription](http://localhost:8000/inscription) · [Connexion](http://localhost:8000/connexion) · [Calendrier](http://localhost:8000/calendrier)

En local, la base est le fichier `data/club_tennis.sqlite`. Il provient du projet d’origine. Conserve une sauvegarde avant de le remplacer. Les sélections de base passent par `app/base.php`. Si ton terminal contient déjà une variable DATABASE_URL, le site utilisera cette base distante. Pour utiliser SQLite dans ce terminal PowerShell, exécute `Remove-Item Env:DATABASE_URL -ErrorAction SilentlyContinue`.

## Ouvrir le back-office en local

Crée ton compte sur le site. Dans un deuxième terminal, placé dans le même dossier et connecté à la même base, lance la commande suivante avec ton adresse.

```powershell
php make_admin.php ton-adresse@example.com
```

Recharge le site et ouvre **Back-office**. Une actualité publiée apparaît dans Actualités. Un tournoi ouvert apparaît aussi dans À ne pas manquer. Pour une ancienne base SQLite, le script facultatif `php migrer-calendrier.php` ajoute les colonnes du calendrier.

## Publier le site PHP sur Vercel

1. Garde une copie du projet actuellement déployé. Place ce projet dans une branche Git dédiée pour essayer la version PHP sur un déploiement Preview. Utilise le dossier contenant vercel.json comme racine. Le dossier public contient seulement le CSS et les illustrations. Les scripts PHP sont dans app et la fonction Vercel dans api.
2. Dans les réglages Vercel de la branche ou du projet, choisis le preset **Other** et Node **22.x** pour le runtime communautaire vercel-php. Enlève les anciennes commandes de build et d’installation Express si tu les avais définies. Le fichier vercel.json définit le répertoire de sortie public.
3. Pour commencer avec les pages publiques uniquement, ajoute `CLUB_VITRINE` avec la valeur `1` dans les variables du projet pour l’environnement testé, puis redéploie. Cette option fonctionne même si Neon a déjà ajouté DATABASE_URL. L’accueil, les articles, le calendrier et les tournois se consultent. Le site bloque les envois de formulaires. La copie de présentation base/vitrine.sqlite contient les articles et aucun compte.
4. Teste le lien Visit du nouveau déploiement. Le fichier local data/club_tennis.sqlite reste sur ton PC et doit rester hors du dépôt. Les exclusions .gitignore et .vercelignore sont fournies. Si une ancienne branche suit déjà des fichiers privés, vérifie les fichiers suivis avant d’envoyer tes changements.

## Brancher Neon plus tard

1. Ouvre [la console Neon](https://console.neon.tech/), sélectionne **neon-fulvous-park**, puis **SQL Editor**. Vérifie la branche et la base utilisées par le déploiement. Pour un essai, choisis une base de test.
2. Ouvre `base/neon.sql` dans VS Code, copie tout son contenu dans SQL Editor et clique sur **Run**. Le script crée les tables du club et des sessions PHP et ajoute les trois articles. Tu peux le relancer. Il est prévu pour une base vide ou le schéma PostgreSQL du projet tennis.
3. Dans [les variables du projet Vercel](https://vercel.com/louis-4c43/tennis-saint-soupplets/settings/environment-variables), vérifie que **DATABASE_URL** est présente pour l’environnement voulu. Utilise le nouvel identifiant après la rotation du mot de passe déjà partagé. Garde cette valeur dans l’intégration Neon/Vercel.
4. Enlève CLUB_VITRINE ou passe sa valeur à 0. Redéploie, ouvre le calendrier, puis crée ton propre compte depuis **Connexion → Créer un compte**.
5. Pour devenir administrateur sur cette base Neon, ouvre son SQL Editor. Remplace l’adresse d’exemple par l’adresse exacte du compte que tu viens d’inscrire et exécute cette requête. Une ligne retournée confirme le changement. Recharge le site.

```sql
UPDATE adherents
SET role = 'Admin'
WHERE email = 'ton-adresse@example.com'
RETURNING email, role;
```

La création des tables et le passage à Neon ne transfèrent pas les membres, les tournois ou les réservations de ta base SQLite. Les données existantes restent dans le fichier local fourni. Si tu veux réutiliser ces comptes en production, prévois leur migration avant d’ouvrir les inscriptions. Le lien du service externe de réservation se règle au besoin avec la variable LIEN_RESERVATION (adresse HTTPS).

[Réglages et déploiements du projet](https://vercel.com/louis-4c43/tennis-saint-soupplets) · [Documentation du runtime PHP](https://github.com/vercel-community/php)
