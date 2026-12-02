# Tennis Club de Saint-Soupplets

Site Node.js 24 et Express pour Vercel, avec une base PostgreSQL externe. Les pages sont rendues côté serveur. Les images et la feuille de style sont dans `public/`.

## Déployer sur Vercel

1. Sur la branche reliée à ton projet Vercel, place le contenu de cette archive à la racine du dépôt. Remplace les anciens fichiers du site et l’ancienne configuration de déploiement. Conserve le dossier `.git` de ton dépôt. Vérifie que le répertoire racine de Vercel contient bien `package.json`, `app.js` et `vercel.json`.
2. Connecte une base PostgreSQL, par exemple Neon depuis le Marketplace de Vercel. Dans **Settings → Environment Variables**, vérifie que **`DATABASE_URL`** existe pour l’environnement **Production**. Si ton intégration lui a donné un autre nom, crée cette variable avec la chaîne de connexion PostgreSQL fournie par le service. Conserve les paramètres TLS présents dans l’URL. Tu peux aussi définir **`LIEN_RESERVATION`** avec l’adresse HTTPS de ton service de réservation externe.
3. Sur ton PC, ouvre un terminal dans le projet et lance `npm ci`. Copie `.env.example` en `.env` et renseigne `DATABASE_URL` avec la même URL. Ce fichier est ignoré par Git. Une base de prévisualisation distincte évite que tes tests modifient les données de production.
4. Si tu pars de zéro, crée les tables et ajoute les articles fournis avec :

   ```bash
   node --env-file=.env maintenance.js init
   ```

   Pour reprendre une base SQLite existante, suis la section « Reprendre les données SQLite » avant de créer le moindre compte.
5. Envoie tes changements sur la branche de production depuis VS Code ou Git. Une fois le déploiement terminé, teste les pages avec la protection Vercel encore active. Retire cette protection uniquement quand tu souhaites ouvrir le site au public.

## Donner le rôle administrateur

Inscris ton propre compte depuis le site, puis lance cette commande avec son adresse et avec la connexion de la bonne base :

```bash
node --env-file=.env maintenance.js admin ton-email@example.com
```

Le lien **Back-office** apparaît après rechargement. Pour vérifier le parcours, publie une actualité, crée un tournoi et vérifie qu’il apparaît sur l’accueil dans **À ne pas manquer**. Avec un autre compte, inscris-toi au tournoi et utilise l’espace **Mes tournois**. Le back-office génère le premier tour. Les tours suivants peuvent être ajoutés manuellement à partir des résultats.

## Reprendre les données SQLite

Avec une base PostgreSQL vide et une copie du fichier SQLite d’origine conservée sur ton PC :

```bash
node --env-file=.env maintenance.js init --sans-veille
node --env-file=.env maintenance.js import "C:/chemin/club_tennis.sqlite"
```

L’import cible le schéma SQLite de la dernière version fournie. Il reprend les comptes, rôles, mots de passe hachés avec bcrypt, articles, tournois, inscriptions, matchs et réservations. Il normalise les adresses email en minuscules. Si deux anciens comptes ne diffèrent que par la casse de leur adresse, l’import s’annule et il faut résoudre le doublon dans une copie de la base source. La cible doit rester vide jusqu’à l’import. Vérifie les comptes de démonstration et les rôles avant l’ouverture publique.

## Tester en local

```bash
npm ci
node --env-file=.env app.js
```

Ouvre http://localhost:3000.
