CREATE TABLE IF NOT EXISTS `adherents` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `nom` TEXT NOT NULL,
    `prenom` TEXT NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `password` TEXT NOT NULL,
    `role` TEXT DEFAULT 'Joueur',
    `classement_fft` TEXT NOT NULL DEFAULT 'NC',
    `points` BIGINT NOT NULL DEFAULT 0,
    UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `actualites` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `titre` TEXT NOT NULL,
    `categorie` TEXT NOT NULL,
    `date_publication` TEXT NOT NULL,
    `contenu` TEXT NOT NULL,
    `image_url` TEXT,
    `source_url` TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `tournois` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `nom` TEXT NOT NULL,
    `saison` TEXT NOT NULL,
    `statut` TEXT DEFAULT 'Ouvert',
    `format` TEXT NOT NULL DEFAULT 'Élimination directe',
    `date_tournoi` TEXT,
    `fin_inscriptions` TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `classements` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `adherent_id` BIGINT NOT NULL,
    `points` BIGINT DEFAULT 0,
    `victoires` BIGINT DEFAULT 0,
    FOREIGN KEY (`adherent_id`) REFERENCES `adherents` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `inscriptions_tournoi` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `tournoi_id` BIGINT NOT NULL,
    `adherent_id` BIGINT NOT NULL,
    `date_inscription` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`adherent_id`) REFERENCES `adherents` (`id`),
    FOREIGN KEY (`tournoi_id`) REFERENCES `tournois` (`id`),
    UNIQUE (tournoi_id, adherent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `matchs` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `tournoi_id` BIGINT NOT NULL,
    `tour` TEXT NOT NULL,
    `joueur1_id` BIGINT NOT NULL,
    `joueur2_id` BIGINT,
    `vainqueur_id` BIGINT,
    `score` TEXT DEFAULT '',
    `prevu_le` TEXT,
    FOREIGN KEY (`tournoi_id`) REFERENCES `tournois` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `reservations` (
    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `adherent_id` BIGINT NOT NULL,
    `court_id` BIGINT NOT NULL,
    `date_resa` VARCHAR(10) NOT NULL,
    `heure_debut` VARCHAR(5) NOT NULL,
    `heure_fin` VARCHAR(5) NOT NULL,
    FOREIGN KEY (`adherent_id`) REFERENCES `adherents` (`id`),
    UNIQUE (court_id, date_resa, heure_debut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
