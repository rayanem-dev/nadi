<?php
require_once __DIR__ . '/bd.php';

function schema_central(): void
{
    $t = [
        'clubs' => "id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, nom VARCHAR(120) NOT NULL,
            impaye VARCHAR(10) NOT NULL DEFAULT 'avertir', contact_email VARCHAR(160) NULL,
            statut VARCHAR(10) NOT NULL DEFAULT 'actif', licence_type VARCHAR(10) NOT NULL DEFAULT 'autre',
            licence_debut DATE NULL, licence_fin DATE NULL, limite_utilisateurs INT NULL,
            demo_jour DATE NULL, cree DATETIME NOT NULL, derniere_connexion DATETIME NULL",
        'editeurs' => "id INT AUTO_INCREMENT PRIMARY KEY, identifiant VARCHAR(60) NOT NULL UNIQUE, passe VARCHAR(255) NOT NULL",
        'journal_editeur' => "id INT AUTO_INCREMENT PRIMARY KEY, quand DATETIME NOT NULL, auteur VARCHAR(60) NOT NULL,
            action VARCHAR(40) NOT NULL, club VARCHAR(40) NOT NULL DEFAULT '', detail VARCHAR(200) NOT NULL DEFAULT ''",
        'liens_passe' => "empreinte CHAR(64) PRIMARY KEY, club_id INT NOT NULL, utilisateur_id INT NOT NULL, expire DATETIME NOT NULL",
        'jawla_nonces' => "nonce VARCHAR(64) PRIMARY KEY, quand INT NOT NULL",
        'jawla_idem' => "cle VARCHAR(64) PRIMARY KEY, code INT NOT NULL, reponse MEDIUMTEXT NOT NULL, quand DATETIME NOT NULL",
        'tentatives' => "cle CHAR(64) NOT NULL, quand DATETIME NOT NULL, INDEX (cle, quand)",
    ];
    foreach ($t as $nom => $def) Bd::pdo()->exec("CREATE TABLE IF NOT EXISTS $nom ($def) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function schema_club(int $id): void
{
    $avant = Bd::$prefixe;
    Bd::$prefixe = 'c' . $id . '_';
    $t = [
        'utilisateurs' => "id INT AUTO_INCREMENT PRIMARY KEY, identifiant VARCHAR(60) NOT NULL UNIQUE, nom VARCHAR(120) NOT NULL,
            role VARCHAR(10) NOT NULL, passe VARCHAR(255) NOT NULL, actif TINYINT NOT NULL DEFAULT 1",
        'adherents' => "id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(80) NOT NULL, prenom VARCHAR(80) NOT NULL, sexe CHAR(1) NOT NULL,
            naissance DATE NULL, telephone VARCHAR(30) NOT NULL DEFAULT '', responsable VARCHAR(160) NOT NULL DEFAULT '',
            jeton CHAR(32) NOT NULL UNIQUE, cree DATETIME NOT NULL",
        'formules' => "id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, jours INT NOT NULL, seances INT NULL,
            prix BIGINT NOT NULL, actif TINYINT NOT NULL DEFAULT 1",
        'abonnements' => "id INT AUTO_INCREMENT PRIMARY KEY, adherent_id INT NOT NULL, formule VARCHAR(120) NOT NULL, debut DATE NOT NULL,
            fin DATE NOT NULL, prix BIGINT NOT NULL, seances INT NULL, restantes INT NULL, INDEX (adherent_id)",
        'gels' => "id INT AUTO_INCREMENT PRIMARY KEY, abonnement_id INT NOT NULL, debut DATE NOT NULL, fin DATE NOT NULL, motif VARCHAR(200) NOT NULL, INDEX (abonnement_id)",
        'recus' => "id INT AUTO_INCREMENT PRIMARY KEY, annee SMALLINT NOT NULL, numero INT NOT NULL, abonnement_id INT NOT NULL,
            montant BIGINT NOT NULL, mode VARCHAR(10) NOT NULL, quand DATETIME NOT NULL, auteur VARCHAR(120) NOT NULL,
            annule DATETIME NULL, annule_par VARCHAR(120) NULL, motif VARCHAR(200) NULL, UNIQUE (annee, numero), INDEX (abonnement_id)",
        'compteurs' => "annee SMALLINT PRIMARY KEY, dernier INT NOT NULL",
        'creneaux' => "id INT AUTO_INCREMENT PRIMARY KEY, jour TINYINT NOT NULL, debut TIME NOT NULL, fin TIME NOT NULL, public CHAR(1) NOT NULL",
        'presences' => "id INT AUTO_INCREMENT PRIMARY KEY, adherent_id INT NOT NULL, quand DATETIME NOT NULL, resultat VARCHAR(8) NOT NULL,
            motif VARCHAR(200) NOT NULL DEFAULT '', agent VARCHAR(120) NOT NULL, INDEX (adherent_id, quand), INDEX (quand)",
        'coachs' => "id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, tarif BIGINT NOT NULL, utilisateur_id INT NULL, actif TINYINT NOT NULL DEFAULT 1",
        'cours' => "id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, coach_id INT NOT NULL, salle VARCHAR(60) NOT NULL DEFAULT '',
            jour TINYINT NOT NULL, debut TIME NOT NULL, duree SMALLINT NOT NULL DEFAULT 60, places INT NOT NULL, public CHAR(1) NOT NULL, actif TINYINT NOT NULL DEFAULT 1",
        'seances' => "id INT AUTO_INCREMENT PRIMARY KEY, cours_id INT NOT NULL, date DATE NOT NULL, coach_id INT NOT NULL, annulee TINYINT NOT NULL DEFAULT 0,
            tarif BIGINT NULL, versee DATETIME NULL, UNIQUE (cours_id, date), INDEX (date)",
        'inscriptions' => "id INT AUTO_INCREMENT PRIMARY KEY, seance_id INT NOT NULL, adherent_id INT NOT NULL, present TINYINT NOT NULL DEFAULT 0, UNIQUE (seance_id, adherent_id)",
        'rappels' => "id INT AUTO_INCREMENT PRIMARY KEY, abonnement_id INT NOT NULL, type VARCHAR(8) NOT NULL, quand DATETIME NOT NULL, auteur VARCHAR(120) NOT NULL, INDEX (abonnement_id, type)",
    ];
    foreach ($t as $nom => $def) Bd::q("CREATE TABLE IF NOT EXISTS {{$nom}} ($def) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    Bd::$prefixe = $avant;
}

/** Crée un club et son compte gérant. Retourne l'identifiant du club. */
function creer_club(string $code, string $nom, string $gerant, string $passe): int
{
    schema_central();
    if (in_array($code, ['admin', 'tous'], true)) throw new InvalidArgumentException('code réservé');
    if (!preg_match('/^[a-z0-9-]{2,40}$/', $code)) throw new InvalidArgumentException('code : a-z, 0-9 et - (2 à 40)');
    if (strlen($passe) < 8) throw new InvalidArgumentException('mot de passe : 8 caractères au moins');
    Bd::$prefixe = '';
    Bd::q('INSERT INTO clubs (code, nom, cree) VALUES (?, ?, NOW())', [$code, $nom]);
    $id = (int) Bd::pdo()->lastInsertId();
    schema_club($id);
    Bd::$prefixe = 'c' . $id . '_';
    Bd::inserer('utilisateurs', ['identifiant' => $gerant, 'nom' => $gerant, 'role' => 'gerant', 'passe' => password_hash($passe, PASSWORD_DEFAULT)]);
    return $id;
}
