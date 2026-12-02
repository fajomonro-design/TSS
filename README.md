# Tennis Club de Saint-Soupplets — PHP et MariaDB

## Installer sur alwaysdata

1. Dans **Bases de données → MySQL**, crée une base et un utilisateur avec accès à cette base. Ouvre phpMyAdmin, sélectionne la base, puis importe `schema.sql`.
2. Pour une installation de test vierge, importe aussi `veille.sql` **une seule fois**. Ce fichier ajoute les trois articles et leurs liens sources. Pour reprendre l’ancienne base complète, passe directement à la section Migration.
3. Copie `config.exemple.php` vers `config.local.php`. Renseigne le serveur, le nom de la base, l’utilisateur et son mot de passe MySQL. Le lien du service de réservation est facultatif. Envoie le dossier en SFTP dans `www/tennis/`.
4. Dans **Web → Sites**, choisis le type PHP (8.2 ou ultérieur), avec l’extension `pdo_mysql`, et définis **`www/tennis/public`** comme racine du site. Les scripts de maintenance, les fichiers SQL et la configuration restent au-dessus de cette racine.
5. Ouvre ton adresse alwaysdata.net en HTTPS. Fais les premiers tests avec des données fictives.

## Créer le premier administrateur

Inscris ton compte depuis le site avec un mot de passe personnel. Depuis le terminal SSH de l’hébergement, remplace l’adresse d’exemple par celle du compte créé.

```bash
cd ~/www/tennis
php make_admin.php admin@example.com
```

Déconnecte-toi puis reconnecte-toi pour ouvrir le back-office.

## Migration de l’ancienne base SQLite

Utilise une base MariaDB nouvellement créée, initialise-la avec `schema.sql` seulement et effectue la migration avant d’ouvrir le site aux visiteurs. Fais une sauvegarde de la base SQLite après avoir arrêté les écritures sur l’ancien site. Place la sauvegarde hors de la racine publique. PHP en ligne de commande doit charger les extensions `pdo_mysql` et `pdo_sqlite`.

```bash
cd ~/www/tennis
php migrer-sqlite.php ~/club_tennis.sqlite
```

Le script est prévu pour le schéma du fichier SQLite fourni. Il conserve les identifiants, les mots de passe hachés, les rôles et les données du club. Il refuse une base cible déjà remplie et annule l’import si une insertion échoue. Vérifie les rôles et les comptes de démonstration avant l’ouverture aux adhérents.
