# Tennis Club de Saint-Soupplets

## Lancer le site

Installez PHP 8.2 ou supérieur et activez l’extension PDO SQLite. Sous Windows avec Laravel Herd, ouvrez le dossier extrait dans VS Code, puis lancez dans son terminal :

```powershell
php -m
php -S localhost:8000 -t public
```

Vérifiez que `pdo_sqlite` figure dans la liste des modules, puis ouvrez http://localhost:8000.

Le répertoire servi est `public/`. Il faut conserver le dossier `data/` à côté de `public/` et autoriser PHP à y écrire. La base SQLite fournie a été adaptée aux pages actuelles. Aucune importation SQL n’est nécessaire.

## Accéder au back-office

Créez un compte sur la page Inscription, puis ouvrez un deuxième terminal à la racine du projet :

```powershell
php make_admin.php votre-adresse@example.com
```

Remplacez l’adresse d’exemple par celle du compte créé. Déconnectez-vous, puis reconnectez-vous. Le lien Back-Office apparaît dans la navigation.

## Utiliser les tournois

Créez un tournoi dans le back-office. Les adhérents s’inscrivent depuis Tournois. À partir de deux inscrits, générez le premier tour ou créez les matchs manuellement. La saisie des scores et des vainqueurs se fait depuis Gérer. Ajoutez les matchs des tours suivants depuis la même page. Une fois la finale et les autres résultats saisis, utilisez Terminer le tournoi.

Les réservations sont enregistrées dans la base locale et apparaissent dans Mon profil ainsi que dans le back-office.

## Actualités et inscription

La page Actualités propose une rubrique Veille technologique avec trois analyses datées, leurs sources et les points à surveiller. La page Rejoindre le club explique les étapes et donne accès au formulaire de création de compte. Après validation, le nouvel adhérent arrive dans son profil.

## Lien de réservation

Pour envoyer les visiteurs vers un service externe depuis « Réserver un court », ouvrez le fichier `public/commun.php` à la racine du projet et collez votre adresse HTTPS entre les apostrophes de la constante `LIEN_RESERVATION`. Tant que ce champ est vide, le bouton ouvre la réservation intégrée. Les photos d’illustration générées sont incluses dans le dossier `public/images/`.

## Publier les annonces du club

Le lien Back-office donne accès à « Publier une actualité ». Les publications sont visibles dans Actualités, et les plus récentes remontent à l’accueil. Les tournois ouverts apparaissent automatiquement dans « À ne pas manquer ». En fermant leurs inscriptions depuis Gérer, vous les retirez de cette section. La page Tournois reste accessible aux visiteurs, et l’inscription demande un compte.

## Calendrier et suivi des matchs

L’administrateur peut renseigner la date du tournoi et la date limite d’inscription à la création. Ces dates apparaissent dans le calendrier. Après génération du tableau, l’administrateur renseigne l’heure d’un match depuis Gérer. Chaque adhérent retrouve ses inscriptions et ses résultats dans Mes tournois. Le tableau public est accessible depuis chaque tournoi.

Les colonnes sont déjà présentes dans la base fournie. Si vous gardez votre ancienne base SQLite, exécutez `php migrer-calendrier.php` à la racine du projet. Ce script conserve les données et peut être relancé.

## Compte de démonstration

Cette copie locale contient le compte administrateur de test `admin@tennis.test`. Utilisez cette copie uniquement pour vos essais.

## Gestion des accès

Depuis Administration du club, ouvrez Gestion des accès pour donner ou retirer les droits admin d’un compte existant. Chaque personne conserve son compte. Le rôle est revérifié côté serveur et le compte connecté ne peut pas modifier son propre rôle.

Les pages regroupées utilisent de nouvelles URL. La base SQLite de cette copie vient de la version complète précédente. Si vous avez des données plus récentes, remplacez la base fournie par votre propre fichier `data/club_tennis.sqlite`, puis exécutez `php migrer-calendrier.php` si nécessaire.
